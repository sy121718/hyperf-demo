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

use App\Middleware\IpBlacklistMiddleware;
use App\Model\System\IpBlacklistModel;
use Hyperf\Context\Context;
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

/**
 * IP 黑名单中间件：封禁 IP 直接 403，未封禁放行，缓存命中不查库.
 * @internal
 */
#[Internal]
#[CoversNothing]
class IpBlacklistMiddlewareTest extends TestCase
{
    /** @var null|array<string, mixed> 最近一次 json() 收到的响应体 */
    private ?array $capturedBody = null;

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    /**
     * 封禁 IP 收到 403，处理器不被调用.
     */
    public function testBannedIpGets403(): void
    {
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->once()->with('biz:ip:ban:9.9.9.9')->andReturn(['banned' => true]);
        $this->instance(CacheInterface::class, $cache);

        // 缓存命中时不应查库
        $model = Mockery::mock(IpBlacklistModel::class);
        $model->shouldNotReceive('activeForIp');
        $this->instance(IpBlacklistModel::class, $model);

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldNotReceive('handle');

        $response = $this->middleware()->process($this->request('9.9.9.9'), $handler);

        $this->assertSame(403, $this->capturedBody['code']);
        $this->assertFalse($this->capturedBody['success']);
        $this->assertSame('IP 已被封禁，暂时无法访问', $this->capturedBody['message']);
        $this->assertInstanceOf(ResponseInterface::class, $response);
    }

    /**
     * 未封禁 IP 查库确认后放行，并回写空缓存.
     */
    public function testAllowedIpPassesAndCachesEmpty(): void
    {
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->once()->with('biz:ip:ban:8.8.8.8')->andReturn(null);
        $cache->shouldReceive('set')->once()->with('biz:ip:ban:8.8.8.8', [], Mockery::any());
        $this->instance(CacheInterface::class, $cache);

        $builder = Mockery::mock();
        $builder->shouldReceive('exists')->once()->andReturn(false);
        $model = Mockery::mock(IpBlacklistModel::class);
        $model->shouldReceive('activeForIp')->once()->with('8.8.8.8')->andReturn($builder);
        $this->instance(IpBlacklistModel::class, $model);

        $passthrough = new Response();
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->once()->andReturn($passthrough);

        $response = $this->middleware()->process($this->request('8.8.8.8'), $handler);

        $this->assertSame($passthrough, $response);
    }

    /**
     * 缓存命中「未封禁」空数组时不查库直接放行.
     */
    public function testCachedEmptyResultSkipsDb(): void
    {
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->once()->with('biz:ip:ban:7.7.7.7')->andReturn([]);
        $this->instance(CacheInterface::class, $cache);

        $model = Mockery::mock(IpBlacklistModel::class);
        $model->shouldNotReceive('activeForIp');
        $this->instance(IpBlacklistModel::class, $model);

        $passthrough = new Response();
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->once()->andReturn($passthrough);

        $response = $this->middleware()->process($this->request('7.7.7.7'), $handler);

        $this->assertSame($passthrough, $response);
    }

    private function middleware(): IpBlacklistMiddleware
    {
        /** @var HttpResponse|MockInterface $httpResponse */
        $httpResponse = Mockery::mock(HttpResponse::class);
        $httpResponse->shouldReceive('json')->andReturnUsing(
            function (array $body): Response {
                $this->capturedBody = $body;
                return (new Response())
                    ->withStatus(403)
                    ->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)));
            }
        );

        return new IpBlacklistMiddleware($httpResponse);
    }

    private function request(string $ip): Request
    {
        // remote_addr 须命中受信任代理列表，clientIp 才会采信 XFF
        return (new Request('GET', '/api/auth/login'))
            ->withHeader('X-Forwarded-For', $ip)
            ->withServerParams(['remote_addr' => '127.0.0.1']);
    }
}
