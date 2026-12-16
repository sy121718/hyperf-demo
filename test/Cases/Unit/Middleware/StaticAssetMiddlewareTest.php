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

use App\Middleware\StaticAssetMiddleware;
use Hyperf\Contract\ConfigInterface;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Uri\Uri;
use Hyperf\HttpServer\Contract\ResponseInterface;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 静态资源直出:缓存头、MIME、越权回溯与缺失文件兜底.
 * @internal
 */
#[CoversNothing]
#[Internal]
class StaticAssetMiddlewareTest extends TestCase
{
    private string $publicPath;

    protected function setUp(): void
    {
        $this->publicPath = sys_get_temp_dir() . '/hyperf-static-' . bin2hex(random_bytes(8));
        mkdir($this->publicPath . '/assets', 0700, true);
        mkdir($this->publicPath . '/admin/assets', 0700, true);
        mkdir($this->publicPath . '/uploads', 0700, true);
        file_put_contents($this->publicPath . '/assets/app-abc123.js', 'console.log(1)');
        file_put_contents($this->publicPath . '/admin/assets/app-def456.css', 'body{}');
        file_put_contents($this->publicPath . '/uploads/d41d8cd9.png', 'PNGDATA');
        file_put_contents($this->publicPath . '/uploads/mystery.unknownext', '???');
        file_put_contents($this->publicPath . '/.env', 'DB_PASSWORD=root');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        foreach (['/assets/app-abc123.js', '/admin/assets/app-def456.css', '/uploads/d41d8cd9.png', '/uploads/mystery.unknownext', '/.env'] as $file) {
            unlink($this->publicPath . $file);
        }
        foreach (['/assets', '/admin/assets', '/uploads', '/admin'] as $dir) {
            @rmdir($this->publicPath . $dir);
        }
        @rmdir($this->publicPath);
        parent::tearDown();
    }

    public function testServesFrontendAssetWithImmutableCache(): void
    {
        $result = $this->process('GET', '/assets/app-abc123.js');

        self::assertSame(200, $result->getStatusCode());
        self::assertSame('public, max-age=31536000, immutable', $result->getHeaderLine('Cache-Control'));
        self::assertSame('text/javascript', $result->getHeaderLine('Content-Type'));
        self::assertSame((string) filesize($this->publicPath . '/assets/app-abc123.js'), $result->getHeaderLine('Content-Length'));
        self::assertSame('console.log(1)', (string) $result->getBody());
    }

    public function testServesAdminAssetAndUpload(): void
    {
        $css = $this->process('GET', '/admin/assets/app-def456.css');
        self::assertSame('text/css', $css->getHeaderLine('Content-Type'));

        $png = $this->process('GET', '/uploads/d41d8cd9.png');
        self::assertSame('image/png', $png->getHeaderLine('Content-Type'));
        self::assertSame('public, max-age=31536000, immutable', $png->getHeaderLine('Cache-Control'));
    }

    public function testUnknownExtensionFallsBackToOctetStream(): void
    {
        $result = $this->process('GET', '/uploads/mystery.unknownext');

        self::assertSame('application/octet-stream', $result->getHeaderLine('Content-Type'));
    }

    public function testHeadReturnsHeadersWithoutBody(): void
    {
        $result = $this->process('HEAD', '/assets/app-abc123.js');

        self::assertSame(200, $result->getStatusCode());
        self::assertSame('', (string) $result->getBody());
        self::assertNotSame('', $result->getHeaderLine('Content-Length'));
    }

    /**
     * ../ 回溯、缺失文件、非 GET/HEAD、非受管前缀都交给后续管线.
     */
    public function testFallThroughCases(): void
    {
        $expected = new Response();
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->times(5)->andReturn($expected);
        $middleware = new StaticAssetMiddleware($this->mockResponse(), $this->mockConfig());

        foreach (['GET /assets/../.env', 'GET /assets/missing.js', 'POST /assets/app-abc123.js', 'GET /api/x', 'GET /uploads'] as $case) {
            [$method, $path] = explode(' ', $case);
            self::assertSame($expected, $middleware->process(new Request($method, new Uri($path)), $handler), $case);
        }
    }

    private function process(string $method, string $path): Response
    {
        $response = $this->mockResponse();
        $response->shouldReceive('raw')->once()->with(Mockery::type('string'))->andReturnUsing(
            static function (string $body): Response {
                $result = new Response();
                $result->getBody()->write($body);

                return $result;
            },
        );
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldNotReceive('handle');

        $result = (new StaticAssetMiddleware($response, $this->mockConfig()))->process(new Request($method, new Uri($path)), $handler);

        self::assertInstanceOf(Response::class, $result);

        return $result;
    }

    private function mockResponse(): Mockery\MockInterface&ResponseInterface
    {
        return Mockery::mock(ResponseInterface::class);
    }

    private function mockConfig(): ConfigInterface&Mockery\MockInterface
    {
        $config = Mockery::mock(ConfigInterface::class);
        $config->shouldReceive('get')->with('server.settings.document_root', '')->andReturn($this->publicPath);

        return $config;
    }
}
