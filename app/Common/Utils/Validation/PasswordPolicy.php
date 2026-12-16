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

namespace App\Common\Utils\Validation;

/**
 * 密码基线校验（业务层）.
 *
 * 与请求 DTO rules 的分工：
 * - DTO rules 负责格式约束（长度、maxLength），HTTP 入口返回 422；
 * - 本类负责业务禁令（与用户名相同、与旧密码相同、纯数字），命中即 paramError。
 *
 * 写库前统一过这里：fromArray() 等绕过校验器的路径也兜得住。
 * 只管「能不能用」，不管「够不够强」——强度由 DTO 的 min/max 规则约束。
 */
final class PasswordPolicy
{
    /**
     * @param string $password 新密码明文
     * @param string $username 与该密码关联的用户名；空字符串跳过「与用户名相同」检查
     * @param null|string $oldPassword 旧密码明文；null 跳过「与旧密码相同」检查
     */
    public static function assert(string $password, string $username = '', ?string $oldPassword = null): void
    {
        if ($password === '') {
            // 空密码由调用方的必填/非空检查负责，这里不重复报错
            return;
        }

        if ($username !== '' && strcasecmp($password, $username) === 0) {
            paramError('密码不能与用户名相同');
        }

        if ($oldPassword !== null && $password === $oldPassword) {
            paramError('新密码不能与旧密码相同');
        }

        if (ctype_digit($password)) {
            paramError('密码不能为纯数字');
        }
    }
}
