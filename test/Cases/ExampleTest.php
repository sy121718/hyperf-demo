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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class ExampleTest extends TestCase
{
    public function testUnauthenticatedProfile(): void
    {
        // 根路径已交给前端，后端冒烟测试不应依赖是否已构建静态页面。
        // 未认证返回真实 401 状态码，响应体携带 error_code 供前端区分场景
        $this->get('/api/auth/profile')->assertStatus(401)->assertSee('TOKEN_MISSING');
    }
}
