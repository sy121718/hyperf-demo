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

use App\Middleware\RateLimitMiddleware;
use Hyperf\Config\Config;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Hyperf\Redis\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * 接口限流中间件：规则匹配、窗口计数、429 响应与 Redis 故障放行.
 * @internal
 */
#[CoversNothing]
#[Internal]
class RateLimitMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 非 /api/ 路径直接放行，不触碰 Redis.
     */
    public function testNonApiPathPassesThrough(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldNotReceive('incr');

        $response = $this->sentinel();
        $result = $this->middleware($this->fullConfig(), $redis)->process(
            $this->request('GET', '/health'),
            $this->handler($response)
        );

        $this->assertSame($response, $result);
    }

    /**
     * 窗口内首次请求：设置过期时间并放行，key 为 IP + 路径.
     */
    public function testUnderLimitSetsWindowAndPasses(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->with('rate:0.0.0.0:/api/auth/login')->andReturn(1);
        $redis->shouldReceive('expire')->once()->with('rate:0.0.0.0:/api/auth/login', 60)->andReturn(true);

        $response = $this->sentinel();
        $result = $this->middleware($this->fullConfig(), $redis)->process(
            $this->request('POST', '/api/auth/login'),
            $this->handler($response)
        );

        $this->assertSame($response, $result);
    }

    /**
     * 超过上限：真实 429 + 响应体结构 + Retry-After 取窗口剩余秒数.
     */
    public function testOverLimitReturns429(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->andReturn(11);
        // 超限路径会查两次 ttl（窗口自愈检查 + Retry-After 计算）
        $redis->shouldReceive('ttl')->andReturn(30);

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once();

        $http = Mockery::mock(HttpResponse::class);
        $http->shouldReceive('json')->once()->andReturnUsing(
            static fn (array $body): Response => (new Response())
                ->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)))
        );

        $middleware = new RateLimitMiddleware(
            new Config(['rate_limit' => $this->fullConfig()]),
            $redis,
            $http,
            $logger
        );

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldNotReceive('handle');

        $result = $middleware->process($this->request('POST', '/api/auth/login'), $handler);

        $this->assertSame(429, $result->getStatusCode());
        $this->assertSame('30', $result->getHeaderLine('Retry-After'));

        $body = json_decode((string) $result->getBody(), true);
        $this->assertFalse($body['success']);
        $this->assertSame(429, $body['code']);
        $this->assertSame('RATE_LIMITED', $body['error_code']);
    }

    /**
     * 精确规则优先于默认档：登录接口上限 10，第 11 次即拦
     * （若误用默认档 120 则会放行）。
     */
    public function testExactRuleOverridesDefault(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->andReturn(11);
        $redis->shouldReceive('ttl')->andReturn(5);

        $http = Mockery::mock(HttpResponse::class);
        $http->shouldReceive('json')->andReturnUsing(
            static fn (array $body): Response => (new Response())
                ->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)))
        );

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning');

        $middleware = new RateLimitMiddleware(
            new Config(['rate_limit' => $this->fullConfig()]),
            $redis,
            $http,
            $logger
        );

        $result = $middleware->process(
            $this->request('POST', '/api/auth/login'),
            $this->handler($this->sentinel())
        );

        $this->assertSame(429, $result->getStatusCode());
    }

    /**
     * 默认档对其它 /api/ 路径生效：未超限放行.
     */
    public function testDefaultRuleAppliesToOtherApiPaths(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->with('rate:0.0.0.0:/api/admin/create')->andReturn(50);
        $redis->shouldReceive('ttl')->once()->andReturn(40);

        $response = $this->sentinel();
        $result = $this->middleware($this->fullConfig(), $redis)->process(
            $this->request('POST', '/api/admin/create'),
            $this->handler($response)
        );

        $this->assertSame($response, $result);
    }

    /**
     * Redis 故障放行请求：宁可漏拦不可误杀.
     */
    public function testRedisFailurePassesThrough(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->andThrow(new RuntimeException('connection reset'));

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once();

        $response = $this->sentinel();
        $result = $this->middleware($this->fullConfig(), $redis, $logger)->process(
            $this->request('POST', '/api/auth/login'),
            $this->handler($response)
        );

        $this->assertSame($response, $result);
    }

    /**
     * 限流身份取 X-Forwarded-For 首段，与 clientIp 口径一致.
     */
    public function testUsesForwardedForIp(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('incr')->once()->with('rate:1.2.3.4:/api/auth/login')->andReturn(1);
        $redis->shouldReceive('expire')->once()->andReturn(true);

        $request = $this->request('POST', '/api/auth/login')
            ->withHeader('X-Forwarded-For', '1.2.3.4, 10.0.0.1');

        $response = $this->sentinel();
        $result = $this->middleware($this->fullConfig(), $redis)->process($request, $this->handler($response));

        $this->assertSame($response, $result);
    }

    /**
     * enabled=false 时整体放行.
     */
    public function testDisabledPassesThrough(): void
    {
        $redis = Mockery::mock(Redis::class);
        $redis->shouldNotReceive('incr');

        $config = $this->fullConfig();
        $config['enabled'] = false;

        $response = $this->sentinel();
        $result = $this->middleware($config, $redis)->process(
            $this->request('POST', '/api/auth/login'),
            $this->handler($response)
        );

        $this->assertSame($response, $result);
    }

    /**
     * 与 config/autoload/rate_limit.php 同构的配置.
     *
     * @return array<string, mixed>
     */
    private function fullConfig(): array
    {
        return [
            'enabled' => true,
            'rules' => [
                '/api/auth/login' => ['limit' => 10, 'window' => 60],
                '/api/auth/change-password' => ['limit' => 10, 'window' => 60],
            ],
            'default' => ['limit' => 120, 'window' => 60],
        ];
    }

    private function middleware(array $config, Redis $redis, ?StdoutLoggerInterface $logger = null): RateLimitMiddleware
    {
        return new RateLimitMiddleware(
            new Config(['rate_limit' => $config]),
            $redis,
            Mockery::mock(HttpResponse::class),
            $logger ?? Mockery::mock(StdoutLoggerInterface::class)
        );
    }

    private function sentinel(): Response
    {
        return new Response();
    }

    private function request(string $method, string $uri): Request
    {
        return new Request($method, $uri);
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn($response);
        return $handler;
    }
}
