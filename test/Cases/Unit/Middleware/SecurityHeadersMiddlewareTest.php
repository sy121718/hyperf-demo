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

use App\Middleware\SecurityHeadersMiddleware;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 安全响应头：三件套全量下发，CSP 只给 HTML.
 *
 * @internal
 */
#[CoversNothing]
#[Internal]
class SecurityHeadersMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testHtmlResponseGetsAllHeaders(): void
    {
        $response = (new Response())->withHeader('Content-Type', 'text/html; charset=utf-8');

        $result = $this->process($response);

        $this->assertSame('nosniff', $result->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $result->getHeaderLine('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $result->getHeaderLine('Referrer-Policy'));

        $csp = $result->getHeaderLine('Content-Security-Policy');
        $this->assertNotSame('', $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        // 入口页无内联脚本，script-src 不应放开 unsafe-inline
        $this->assertStringContainsString("script-src 'self';", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString('frame-ancestors', $csp);
    }

    public function testJsonResponseGetsNoCsp(): void
    {
        $response = (new Response())->withHeader('Content-Type', 'application/json');

        $result = $this->process($response);

        $this->assertSame('nosniff', $result->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('', $result->getHeaderLine('Content-Security-Policy'));
    }

    public function testResponseWithoutContentTypeGetsNoCsp(): void
    {
        $result = $this->process(new Response());

        $this->assertSame('', $result->getHeaderLine('Content-Security-Policy'));
        $this->assertSame('nosniff', $result->getHeaderLine('X-Content-Type-Options'));
    }

    public function testExistingHeadersArePreserved(): void
    {
        $response = (new Response())
            ->withHeader('Content-Type', 'text/html')
            ->withHeader('X-Custom', 'keep-me');

        $result = $this->process($response);

        $this->assertSame('keep-me', $result->getHeaderLine('X-Custom'));
    }

    private function process(ResponseInterface $response): ResponseInterface
    {
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->once()->andReturn($response);

        return (new SecurityHeadersMiddleware())->process(new Request('GET', '/admin'), $handler);
    }
}
