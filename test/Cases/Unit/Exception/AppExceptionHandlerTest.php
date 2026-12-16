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

namespace HyperfTest\Cases\Unit\Exception;

use App\Exception\BusinessException;
use App\Exception\Handler\AppExceptionHandler;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\RateLimit\Exception\RateLimitException;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * 全局异常处理器的状态码映射：HTTP 状态与 body.code 口径一致.
 * @internal
 */
#[CoversNothing]
#[Internal]
class AppExceptionHandlerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 未捕获异常：真实 500.
     *
     * 回归点：泛型分支曾漏设状态码，发出 HTTP 200 + body 500，
     * 按状态码走错误分支的客户端会把它误判为成功。
     */
    public function testGenericThrowableReturnsReal500(): void
    {
        $result = $this->handle(new RuntimeException('boom'));

        $this->assertSame(500, $result->getStatusCode());

        $body = json_decode((string) $result->getBody(), true);
        $this->assertFalse($body['success']);
        $this->assertSame(500, $body['code']);
        $this->assertSame('服务器内部错误', $body['message']);
    }

    public function testBusinessExceptionKeepsRealStatus(): void
    {
        $result = $this->handle(new BusinessException(404, '菜单不存在'));

        $this->assertSame(404, $result->getStatusCode());

        $body = json_decode((string) $result->getBody(), true);
        $this->assertSame(404, $body['code']);
        $this->assertSame('菜单不存在', $body['message']);
    }

    /**
     * 业务码越界兜底 500，避免发出非法状态码.
     */
    public function testBusinessExceptionCodeClamped(): void
    {
        $result = $this->handle(new BusinessException(999, '越界码'));

        $this->assertSame(500, $result->getStatusCode());
    }

    public function testRateLimitExceptionMapsTo429(): void
    {
        $result = $this->handle(new RateLimitException('Service Unavailable.', 503));

        $this->assertSame(429, $result->getStatusCode());

        $body = json_decode((string) $result->getBody(), true);
        $this->assertSame(429, $body['code']);
    }

    private function handle(Throwable $throwable): ResponseInterface
    {
        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('error');

        return (new AppExceptionHandler($logger))->handle($throwable, new Response());
    }
}
