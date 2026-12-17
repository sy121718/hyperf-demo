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

use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Hyperf\Redis\Redis;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * 接口限流中间件：固定窗口计数，按 IP + 路径限流.
 *
 * 与账号锁定（locked_until_time）互补：锁定只防单个账号，换 IP
 * 仍可爆破；这里按 IP 拦截。分级基线参考 go_wp 项目：敏感接口
 * 10 次/分钟，默认档 120 次/分钟只拦失控脚本，正常后台操作碰不到。
 *
 * - 只拦 /api/ 前缀，/health、静态资源与前端页面豁免
 * - 计数存 Redis，多 worker/多进程共享同一窗口
 * - 限流自身故障（如 Redis 不可用）放行请求只告警——宁可漏拦
 *   不可误杀，与操作日志队列同一原则
 * - 超限返回真实 429，响应体携带 code 与 error_code，Retry-After
 *   提示窗口剩余秒数
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected ConfigInterface $config,
        protected Redis $redis,
        protected HttpResponse $response,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $this->normalizePath($request->getUri()->getPath());
        if (! str_starts_with($path, '/api/')) {
            return $handler->handle($request);
        }

        $rule = $this->resolveRule($path);
        if ($rule === null) {
            return $handler->handle($request);
        }

        $window = (int) $rule['window'];
        $key = 'rate:' . clientIp($request) . ':' . $path;

        try {
            $count = (int) $this->redis->incr($key);
            if ($count === 1) {
                // 窗口 key 随首次请求创建，窗口内后续请求共用同一到期时间
                $this->redis->expire($key, $window);
            } elseif ($this->redis->ttl($key) < 0) {
                // 首次 expire 失败（如 Redis 瞬断）的兜底：key 永不过期会把
                // 该 IP 永久误杀，这里发现无 TTL 就补设
                $this->redis->expire($key, $window);
            }
        } catch (Throwable $e) {
            $this->logger->warning('限流计数失败，放行请求: ' . $e->getMessage());
            return $handler->handle($request);
        }

        if ($count > (int) $rule['limit']) {
            $this->logger->warning(sprintf(
                '触发限流: %s %s（窗口计数 %d，上限 %d）',
                $request->getMethod(),
                $path,
                $count,
                (int) $rule['limit']
            ));
            return $this->tooManyRequests($key, $window);
        }

        return $handler->handle($request);
    }

    /**
     * 路径归一化：纯数字段替换为 {id}.
     *
     * 不归一化的话 /api/notice/info/1 与 /api/notice/info/2 各自计数，
     * 攻击者轮换 ID 即可绕开按路径的限流；归一化后同一路由的所有
     * ID 共享一个计数器。规则配置仍是路径精确匹配，现有规则都是
     * 无参数路由，归一化后的路径照样命中。
     */
    private function normalizePath(string $path): string
    {
        return preg_replace('#/\d+(?=/|$)#', '/{id}', $path) ?? $path;
    }

    /**
     * 取该路径生效的限流规则；未配置或已停用返回 null（不限流）.
     *
     * @return null|array{limit: int, window: int}
     */
    private function resolveRule(string $path): ?array
    {
        $config = $this->config->get('rate_limit', []);
        if (! ($config['enabled'] ?? true)) {
            return null;
        }

        $rule = $config['rules'][$path] ?? $config['default'] ?? null;
        if (! is_array($rule) || (int) ($rule['limit'] ?? 0) <= 0 || (int) ($rule['window'] ?? 0) <= 0) {
            return null;
        }

        return ['limit' => (int) $rule['limit'], 'window' => (int) $rule['window']];
    }

    private function tooManyRequests(string $key, int $window): ResponseInterface
    {
        $ttl = (int) $this->redis->ttl($key);
        $retryAfter = $ttl > 0 ? $ttl : $window;

        // 真实 429：调用方按 HTTP 状态走错误分支，响应体仍携带 code 与 error_code
        return $this->response->json([
            'success' => false,
            'code' => 429,
            'message' => '请求过于频繁，请稍后再试',
            'error_code' => 'RATE_LIMITED',
            'data' => null,
        ])->withStatus(429)->withHeader('Retry-After', (string) $retryAfter);
    }
}
