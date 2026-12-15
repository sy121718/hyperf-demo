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

namespace HyperfTest\Cases;

/**
 * 项目测试基类.
 *
 * Hyperf\Testing\TestCase::refreshContainer() 在每个用例 setUp 时重建容器并
 * 触发 BootApplication，ErrorExceptionHandler 借此 set_error_handler 压入一个
 * 新 handler，但用例结束后无人弹出，导致 PHPUnit 把几乎所有用例标记为 risky
 * （"did not remove its own error handlers"），淹没真实告警。
 *
 * 这里在用例结束时弹掉该 handler，使 handler 栈深度回到 PHPUnit 用例前快照的水平。
 * 仅适用于继承 Hyperf\Testing\TestCase 的用例（纯 PHPUnit 用例不要继承本类，
 * 否则会把不属于本次用例的 handler 也弹掉）。
 */
abstract class TestCase extends \Hyperf\Testing\TestCase
{
    protected function tearDown(): void
    {
        restore_error_handler();

        parent::tearDown();
    }
}
