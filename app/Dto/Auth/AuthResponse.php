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

namespace App\Dto\Auth;

use App\Dto\Admin\AdminResponse;
use App\Dto\BaseResponse;

/**
 * 认证模块响应字段白名单.
 *
 * 登录回执与个人中心输出的管理员信息沿用 AdminResponse 的全字段口径，
 * 这里只负责认证自身的信封字段。
 */
class AuthResponse extends BaseResponse
{
    /**
     * 登录回执：{ token, token_type, expires_in, admin_info }.
     */
    public static function login(array $result): array
    {
        return [
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_in' => $result['expires_in'],
            'admin_info' => AdminResponse::adminInfo($result['admin_info']),
        ];
    }

    /**
     * 个人中心：管理员全字段 + roles 关联.
     */
    public static function profile(mixed $row): array
    {
        return AdminResponse::profile($row);
    }

    /**
     * 当前用户权限码：{ admin_id, is_admin, permission_codes }.
     */
    public static function permissions(array $result): array
    {
        return static::pick($result, ['admin_id', 'is_admin', 'permission_codes']);
    }
}
