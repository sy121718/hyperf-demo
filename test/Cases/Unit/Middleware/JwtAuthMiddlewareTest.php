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

namespace HyperfTest\Cases\Unit\Middleware;

use App\Common\CacheKeys;
use App\Middleware\JwtAuthMiddleware;
use App\Model\Admin\SysAdminModel;
use App\Model\Admin\SysAdminSessionsModel;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

use function Hyperf\Support\env;

/**
 * JWT 认证中间件：会话缓存、活跃时间落库节流、滑动刷新容错.
 * @internal
 */
#[Internal]
#[CoversNothing]
class JwtAuthMiddlewareTest extends TestCase
{
    /** @var null|array<string, mixed> 最近一次 401 响应体 */
    private ?array $capturedBody = null;

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        Context::destroy('auth_token');
        parent::tearDown();
    }

    /**
     * 节流窗口内：不写库，请求照常放行.
     */
    public function testTouchThrottledSkipsDbWrite(): void
    {
        $sessionModel = Mockery::mock(SysAdminSessionsModel::class);
        $sessionModel->shouldNotReceive('where');

        $response = $this->runAuthed($this->token(expOffset: 7200), sessionId: 5, throttled: true, sessionModel: $sessionModel);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, Context::get('auth_user')['id']);
    }

    /**
     * 节流窗口外：落库一次 last_active_time.
     */
    public function testTouchWritesDbWhenThrottleMiss(): void
    {
        $throttleKey = CacheKeys::sessionActiveTouch(5);

        $builder = Mockery::mock();
        $builder->shouldReceive('update')->once()->with(Mockery::on(
            static fn (array $data): bool => isset($data['last_active_time'])
        ))->andReturn(1);

        $sessionModel = Mockery::mock(SysAdminSessionsModel::class);
        $sessionModel->shouldReceive('where')->once()->with('id', 5)->andReturn($builder);

        $cache = $this->baseCache(throttleHas: false);
        $cache->shouldReceive('set')->once()->with($throttleKey, Mockery::any(), 60);

        $response = $this->runAuthed($this->token(expOffset: 7200), sessionId: 5, throttled: false, sessionModel: $sessionModel, cache: $cache);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * 活跃时间写库失败不拒绝请求，只告警.
     */
    public function testTouchFailureDoesNotRejectRequest(): void
    {
        $builder = Mockery::mock();
        $builder->shouldReceive('update')->andThrow(new RuntimeException('db down'));

        $sessionModel = Mockery::mock(SysAdminSessionsModel::class);
        $sessionModel->shouldReceive('where')->andReturn($builder);

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once();

        $cache = $this->baseCache(throttleHas: false);
        $cache->shouldReceive('set');

        $response = $this->runAuthed(
            $this->token(expOffset: 7200),
            sessionId: 5,
            throttled: false,
            sessionModel: $sessionModel,
            cache: $cache,
            logger: $logger
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * 剩余有效期低于刷新窗口：签发新 token 并回写响应头与新缓存.
     */
    public function testRefreshIssuesNewTokenWithinWindow(): void
    {
        $oldToken = $this->token(expOffset: 600);
        // 缓存 key 由 token 哈希派生，与中间件口径一致
        $oldKey = CacheKeys::authSession(tokenHash($oldToken));

        $snapshot = $this->snapshot(5);

        $builder = Mockery::mock();
        $builder->shouldReceive('update')->once()->with(Mockery::on(
            static fn (array $data): bool => isset($data['token_hash']) && isset($data['expires_time'])
        ))->andReturn(1);

        $sessionModel = Mockery::mock(SysAdminSessionsModel::class);
        $sessionModel->shouldReceive('where')->once()->with('id', 5)->andReturn($builder);

        $cache = $this->baseCache(throttleHas: true, snapshot: $snapshot, oldKey: $oldKey);
        $cache->shouldReceive('set')->once()->with(
            Mockery::on(static fn (string $key): bool => $key !== $oldKey && str_starts_with($key, 'auth:session:')),
            $snapshot,
            300
        );
        $cache->shouldReceive('delete')->once()->with($oldKey);

        $response = $this->runAuthed($oldToken, sessionId: 5, throttled: true, sessionModel: $sessionModel, cache: $cache);

        $newToken = $response->getHeaderLine('New-Token');
        $this->assertNotSame('', $newToken);
        $this->assertSame('7200', $response->getHeaderLine('New-Token-Expires-In'));

        // 新 token 的有效期应为完整 TTL
        $payload = JWT::decode($newToken, new Key((string) env('JWT_SECRET'), 'HS256'));
        $this->assertEqualsWithDelta(time() + 7200, (int) $payload->exp, 5);
        $this->assertSame($newToken, Context::get('auth_token'));
    }

    /**
     * 刷新过程写库失败：退回原响应（不带 New-Token），只告警，不 500.
     */
    public function testRefreshFailureFallsBackToOriginalResponse(): void
    {
        $oldToken = $this->token(expOffset: 600);
        $snapshot = $this->snapshot(5);

        $builder = Mockery::mock();
        $builder->shouldReceive('update')->andThrow(new RuntimeException('db down'));

        $sessionModel = Mockery::mock(SysAdminSessionsModel::class);
        $sessionModel->shouldReceive('where')->andReturn($builder);

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once();

        $cache = $this->baseCache(throttleHas: true, snapshot: $snapshot, oldKey: CacheKeys::authSession(tokenHash($oldToken)));

        $response = $this->runAuthed(
            $oldToken,
            sessionId: 5,
            throttled: true,
            sessionModel: $sessionModel,
            cache: $cache,
            logger: $logger
        );

        $this->assertSame('', $response->getHeaderLine('New-Token'));
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * 过期 token 直接 401.
     */
    public function testExpiredTokenGets401(): void
    {
        $response = $this->runAuthed($this->token(expOffset: -10), sessionId: 5, throttled: true);

        $this->assertSame(401, $this->capturedBody['code']);
        $this->assertSame('TOKEN_EXPIRED', $this->capturedBody['error_code']);
    }

    /**
     * 基础缓存 mock：会话快照命中 + 节流开关.
     */
    private function baseCache(bool $throttleHas, ?array $snapshot = null, ?string $oldKey = null): CacheInterface
    {
        $snapshot ??= $this->snapshot(5);
        $oldKey ??= '';

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->with(Mockery::any())->andReturn($snapshot);
        $cache->shouldReceive('has')->with(Mockery::any())->andReturn($throttleHas);

        return $cache;
    }

    /**
     * 会话缓存快照.
     */
    private function snapshot(int $sessionId): array
    {
        return [
            'admin' => [
                'id' => 1,
                'admin_code' => 'admin',
                'username' => 'admin',
                'name' => '超级管理员',
                'email' => null,
                'is_admin' => 1,
                'status' => 1,
            ],
            'session_status' => 1,
            'session_id' => $sessionId,
        ];
    }

    /**
     * 用真实密钥签发测试 token.
     */
    private function token(int $expOffset): string
    {
        $now = time();
        return JWT::encode(
            ['sub' => 1, 'iat' => $now, 'exp' => $now + $expOffset, 'username' => 'admin'],
            (string) env('JWT_SECRET'),
            (string) env('JWT_ALGO', 'HS256')
        );
    }

    /**
     * 走一遍中间件：会话缓存命中路径.
     */
    private function runAuthed(
        string $token,
        int $sessionId,
        bool $throttled,
        ?SysAdminSessionsModel $sessionModel = null,
        ?CacheInterface $cache = null,
        ?StdoutLoggerInterface $logger = null,
    ): ResponseInterface {
        /** @var HttpResponse|MockInterface $httpResponse */
        $httpResponse = Mockery::mock(HttpResponse::class);
        $httpResponse->shouldReceive('json')->andReturnUsing(
            function (array $body): Response {
                $this->capturedBody = $body;
                return (new Response())
                    ->withStatus(401)
                    ->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)));
            }
        );

        $sessionModel ??= Mockery::mock(SysAdminSessionsModel::class);
        $cache ??= $this->baseCache($throttled);
        $logger ??= Mockery::mock(StdoutLoggerInterface::class);

        $adminModel = Mockery::mock(SysAdminModel::class);

        $middleware = new JwtAuthMiddleware($httpResponse, $adminModel, $sessionModel, $cache, $logger);

        $request = (new Request('GET', '/api/admin/list'))
            ->withHeader('Authorization', 'Bearer ' . $token);

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn(new Response());

        return $middleware->process($request, $handler);
    }
}
