<?php

declare(strict_types=1);
/**
 * This file is part of Hyperf.
 *
 * @link     https://www.hyperf.io
 * @document https://hyperf.wiki
 * @contact  group@hyperf.io
 * @license  https://github.com/hyperf/hyperf/blob/master/LICENSE
 */

namespace App\Middleware;

use App\Common\CacheKeys;
use App\Model\Admin\SysAdminModel;
use App\Model\Admin\SysAdminSessionsModel;
use DateTimeImmutable;
use DateTimeZone;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;
use UnexpectedValueException;

use function Hyperf\Support\env;

class JwtAuthMiddleware implements MiddlewareInterface
{
    /** last_active_time 落库节流间隔（秒）：会话列表仅展示与排序用，滞后无感 */
    private const LAST_ACTIVE_TOUCH_INTERVAL = 60;

    public function __construct(
        protected HttpResponse $response,
        protected SysAdminModel $adminModel,
        protected SysAdminSessionsModel $sessionModel,
        protected CacheInterface $cache,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $token = $this->getTokenFromRequest($request);
            if (! $token) {
                return $this->unauthorized('Token未提供', 'TOKEN_MISSING');
            }

            $secret = (string) env('JWT_SECRET', '');
            $algo = (string) env('JWT_ALGO', 'HS256');
            $payload = JWT::decode($token, new Key($secret, $algo));
            $adminId = (int) $payload->sub;

            // 缓存 key 由 token 哈希派生：会话表不再存明文，踢出等路径
            // 从行内 token_hash 派生，两边必须同口径
            $cacheKey = CacheKeys::authSession(tokenHash($token));
            $cached = $this->cache->get($cacheKey);

            if ($cached) {
                $admin = (object) $cached['admin'];
                $sessionStatus = $cached['session_status'];
                $sessionId = $cached['session_id'];
            } else {
                $admin = $this->adminModel->find($adminId);
                if (! $admin) {
                    return $this->unauthorized('用户不存在', 'USER_NOT_FOUND');
                }

                $session = $this->sessionModel
                    ->where('token_hash', tokenHash($token))
                    ->where('admin_id', $admin->id)
                    ->first();

                if (! $session) {
                    return $this->unauthorized('会话不存在，请重新登录', 'SESSION_NOT_FOUND');
                }

                $sessionStatus = $session->status;
                $sessionId = $session->id;

                $this->cache->set($cacheKey, [
                    'admin' => [
                        'id' => $admin->id,
                        'admin_code' => $admin->admin_code,
                        'username' => $admin->username,
                        'name' => $admin->name ?? $admin->username,
                        'email' => $admin->email,
                        'is_admin' => $admin->is_admin,
                        'status' => $admin->status,
                    ],
                    'session_status' => $sessionStatus,
                    'session_id' => $sessionId,
                ], 300);
            }

            if ($sessionStatus != 1) {
                $this->cache->delete($cacheKey);
                return $this->unauthorized('会话已失效，请重新登录', 'SESSION_INACTIVE');
            }

            $adminArr = $cached ? $cached['admin'] : [
                'id' => $admin->id,
                'admin_code' => $admin->admin_code,
                'username' => $admin->username,
                'name' => $admin->name ?? $admin->username,
                'email' => $admin->email,
                'is_admin' => $admin->is_admin,
                'status' => $admin->status,
            ];

            if (($adminArr['status'] ?? 0) != 1) {
                $this->cache->delete($cacheKey);
                return $this->unauthorized('账号已被禁用', 'USER_STATUS_INVALID');
            }

            $this->touchLastActive($sessionId);

            Context::set('auth_user', $adminArr);
            Context::set('auth_token', $token);
        } catch (ExpiredException) {
            return $this->unauthorized('Token已过期', 'TOKEN_EXPIRED');
        } catch (UnexpectedValueException) {
            return $this->unauthorized('Token无效', 'TOKEN_INVALID');
        } catch (Throwable) {
            return $this->unauthorized('认证失败', 'AUTH_ERROR');
        }

        $response = $handler->handle($request);

        return $this->maybeRefreshToken($response, $payload, $token, $sessionId, $secret, $algo);
    }

    /**
     * 刷新会话最后活跃时间（带落库节流）.
     *
     * last_active_time 只用于会话列表的展示与排序，每个请求都写一次库
     * 不值得：用缓存标记把落库频率压到每会话每分钟最多一次。
     * 并发下两个请求同时错过节流窗口会各写一次，写入幂等，无正确性问题。
     *
     * 写库失败不拒绝请求：认证已通过，活跃时间只是展示字段。
     */
    private function touchLastActive(int $sessionId): void
    {
        try {
            $throttleKey = CacheKeys::sessionActiveTouch($sessionId);
            if ($this->cache->has($throttleKey)) {
                return;
            }

            $now = millisecond();
            $this->cache->set($throttleKey, $now, self::LAST_ACTIVE_TOUCH_INTERVAL);
            $this->sessionModel->where('id', $sessionId)
                ->update(['last_active_time' => $now]);
        } catch (Throwable $e) {
            $this->logger->warning('会话活跃时间更新失败: ' . $e->getMessage());
        }
    }

    /**
     * 滑动过期：token 剩余时间 < REFRESH_WINDOW 时自动签发新 token.
     *
     * 刷新是尽力而为的优化：任何一步失败（库、缓存）都退回原响应，
     * 不能让一次 Redis/DB 抖动把已经成功的业务响应变成 500。
     */
    private function maybeRefreshToken(
        ResponseInterface $response,
        object $payload,
        string $oldToken,
        int $sessionId,
        string $secret,
        string $algo,
    ): ResponseInterface {
        $refreshWindow = (int) env('JWT_REFRESH_WINDOW', 1800);
        $remaining = ($payload->exp ?? 0) - time();

        if ($remaining >= $refreshWindow || $remaining <= 0) {
            return $response;
        }

        try {
            $ttl = (int) env('JWT_TTL', 7200);
            $now = time();
            $newPayload = [
                'sub' => $payload->sub,
                'iat' => $now,
                'exp' => $now + $ttl,
                'username' => $payload->username ?? '',
                // 与登录签发同口径：jti 保证新 token 与旧 token 必然不同，
                // 否则同秒刷新会签出相同 token，行更新与缓存轮换都失去意义
                'jti' => bin2hex(random_bytes(16)),
            ];
            $newToken = JWT::encode($newPayload, $secret, $algo);

            $expiresTime = (new DateTimeImmutable("+{$ttl} seconds", new DateTimeZone('UTC')))
                ->format('Y-m-d H:i:s.v');

            $this->sessionModel->where('id', $sessionId)->update([
                'token_hash' => tokenHash($newToken),
                'expires_time' => $expiresTime,
            ]);

            // 先写新缓存再删旧缓存：中途失败时旧 key 仍在，下个请求不至于 401
            $oldCacheKey = CacheKeys::authSession(tokenHash($oldToken));
            $cachedData = $this->cache->get($oldCacheKey);
            if ($cachedData) {
                $newCacheKey = CacheKeys::authSession(tokenHash($newToken));
                $this->cache->set($newCacheKey, $cachedData, 300);
            }
            $this->cache->delete($oldCacheKey);

            Context::set('auth_token', $newToken);

            return $response
                ->withHeader('Access-Control-Expose-Headers', 'New-Token, New-Token-Expires-In')
                ->withHeader('New-Token', $newToken)
                ->withHeader('New-Token-Expires-In', (string) $ttl);
        } catch (Throwable $e) {
            $this->logger->warning('JWT 滑动刷新失败，沿用旧 token: ' . $e->getMessage());
            return $response;
        }
    }

    private function getTokenFromRequest(ServerRequestInterface $request): ?string
    {
        $authHeader = $request->getHeaderLine('Authorization');
        if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
            return substr($authHeader, 7);
        }

        $queryParams = $request->getQueryParams();
        return $queryParams['token'] ?? null;
    }

    private function unauthorized(string $message, string $errorCode = 'UNAUTHORIZED'): ResponseInterface
    {
        // 真实 401：调用方按 HTTP 状态走错误分支，响应体仍携带 code 与 error_code
        return $this->response->json([
            'success' => false,
            'code' => 401,
            'message' => $message,
            'error_code' => $errorCode,
            'data' => null,
        ])->withStatus(401);
    }
}
