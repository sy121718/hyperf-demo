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

use App\Middleware\CorsMiddleware;
use Hyperf\Context\Context;
use Hyperf\Contract\ConfigInterface;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * CORS：白名单内的 Origin 回显（credentials 场景规范不允许 *），
 * 白名单外不下发 ACAO 头，无 Origin 保持 *.
 * @internal
 */
#[CoversNothing]
#[Internal]
class CorsMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy(ResponseInterface::class);
        parent::tearDown();
    }

    /**
     * 白名单内的 Origin：回显并带 Vary: Origin，兼容带凭证场景.
     */
    public function testAllowedOriginIsEchoed(): void
    {
        $response = $this->process('GET', 'https://admin.example.com');

        $this->assertSame('https://admin.example.com', $response->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertSame('Origin', $response->getHeaderLine('Vary'));
        $this->assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'));
    }

    /**
     * 白名单外的 Origin：不下发 ACAO 头，浏览器自行拦截跨域读取.
     */
    public function testUnknownOriginGetsNoAllowHeader(): void
    {
        $response = $this->process('GET', 'https://evil.example.org');

        $this->assertSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    /**
     * 白名单为空（默认同域部署）：任何 Origin 都不回显.
     */
    public function testEmptyWhitelistBlocksAllOrigins(): void
    {
        Context::set(ResponseInterface::class, new Response());

        $request = (new Request('GET', '/api/role/list'))
            ->withHeader('Origin', 'https://admin.example.com');
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn(new Response());

        $middleware = new CorsMiddleware($this->configMock([]));
        $middleware->process($request, $handler);

        /* @var Response $response */
        $response = Context::get(ResponseInterface::class);
        $this->assertSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    /**
     * 无 Origin 的请求：保持通配符（CORS 头对其本就不生效）.
     */
    public function testMissingOriginKeepsWildcard(): void
    {
        $response = $this->process('GET', null);

        $this->assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    /**
     * 预检请求直接返回，不进入后续处理器.
     */
    public function testPreflightShortCircuits(): void
    {
        Context::set(ResponseInterface::class, new Response());

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldNotReceive('handle');

        $request = (new Request('OPTIONS', '/api/role/list'))
            ->withHeader('Origin', 'https://admin.example.com');

        $response = (new CorsMiddleware($this->configMock(['https://admin.example.com'])))
            ->process($request, $handler);

        $this->assertSame('https://admin.example.com', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    /**
     * @param list<string> $allowed
     */
    private function configMock(array $allowed): ConfigInterface
    {
        $config = Mockery::mock(ConfigInterface::class);
        $config->shouldReceive('get')->with('cors.allowed_origins', Mockery::any())->andReturn($allowed);
        return $config;
    }

    private function process(string $method, ?string $origin): Response
    {
        Context::set(ResponseInterface::class, new Response());

        $request = new Request($method, '/api/role/list');
        if ($origin !== null) {
            $request = $request->withHeader('Origin', $origin);
        }

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn(new Response());

        (new CorsMiddleware($this->configMock(['https://admin.example.com'])))->process($request, $handler);

        // CORS 头写在 Context 响应上（服务端最终取 Context 响应发送），
        // 中间件返回值是 handler 的响应，断言要看 Context
        /* @var Response $response */
        return Context::get(ResponseInterface::class);
    }
}
