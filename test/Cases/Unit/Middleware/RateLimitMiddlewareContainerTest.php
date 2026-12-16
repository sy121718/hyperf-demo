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
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 限流中间件注册在全局管道，必须能从容器解析（构造依赖
 * ConfigInterface、Redis、HttpResponse 与 StdoutLoggerInterface），
 * 否则每个请求都会 500.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class RateLimitMiddlewareContainerTest extends TestCase
{
    public function testMiddlewareResolvesFromContainer(): void
    {
        $middleware = container()->get(RateLimitMiddleware::class);

        $this->assertInstanceOf(RateLimitMiddleware::class, $middleware);
    }
}
