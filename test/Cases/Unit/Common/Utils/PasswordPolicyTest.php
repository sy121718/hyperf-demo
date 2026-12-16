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

namespace HyperfTest\Cases\Unit\Common\Utils;

use App\Common\Utils\Validation\PasswordPolicy;
use App\Exception\BusinessException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 密码基线：与用户名相同 / 与旧密码相同 / 纯数字三条禁令.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class PasswordPolicyTest extends TestCase
{
    public function testValidPasswordPasses(): void
    {
        PasswordPolicy::assert('secret123', 'newuser');
        PasswordPolicy::assert('P@$$w0rd!中文🔐', 'admin');
        // 无用户名、无旧密码可比时只查纯数字
        PasswordPolicy::assert('any-pass');

        $this->addToAssertionCount(1);
    }

    #[DataProvider('sameAsUsernameProvider')]
    public function testPasswordEqualToUsernameRejected(string $password, string $username): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能与用户名相同');

        PasswordPolicy::assert($password, $username);
    }

    public static function sameAsUsernameProvider(): array
    {
        return [
            '完全相同' => ['admin', 'admin'],
            '大小写不同' => ['ADMIN', 'admin'],
            '混合大小写' => ['AdMiN', 'admin'],
        ];
    }

    public function testPasswordEqualToOldPasswordRejected(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('新密码不能与旧密码相同');

        PasswordPolicy::assert('same123', 'user', 'same123');
    }

    public function testOldPasswordComparisonIsCaseSensitive(): void
    {
        // 与用户名不同：旧密码比对区分大小写，Same123 ≠ same123
        PasswordPolicy::assert('Same123', 'user', 'same123');

        $this->addToAssertionCount(1);
    }

    #[DataProvider('digitPasswordProvider')]
    public function testAllDigitPasswordRejected(string $password): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能为纯数字');

        PasswordPolicy::assert($password);
    }

    public static function digitPasswordProvider(): array
    {
        return [
            '六位数' => ['123456'],
            '长数字' => ['000088889999'],
        ];
    }

    public function testDigitsWithLetterPasses(): void
    {
        PasswordPolicy::assert('123456a');
        PasswordPolicy::assert('a123456');

        $this->addToAssertionCount(1);
    }

    public function testEmptyPasswordSkipsAllChecks(): void
    {
        // 空密码由调用方的必填检查负责，策略层放行
        PasswordPolicy::assert('', 'admin', 'admin');
        PasswordPolicy::assert('');

        $this->addToAssertionCount(1);
    }

    public function testEmptyUsernameSkipsUsernameCheck(): void
    {
        // username 传空串表示无从比对，不应误伤
        PasswordPolicy::assert('admin', '');

        $this->addToAssertionCount(1);
    }
}
