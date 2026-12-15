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

use App\Middleware\OperationLogMiddleware;
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 操作日志中间件必须能从容器解析（构造依赖 RecordOperation 与 StdoutLoggerInterface），
 * 否则路由注册后第一个写请求就会 500.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class OperationLogMiddlewareContainerTest extends TestCase
{
    public function testMiddlewareResolvesFromContainer(): void
    {
        $middleware = container()->get(OperationLogMiddleware::class);

        $this->assertInstanceOf(OperationLogMiddleware::class, $middleware);
    }
}
