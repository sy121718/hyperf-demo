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

namespace App\Dto\Admin;

use App\Dto\BaseResponse;

/**
 * 管理员模块响应字段白名单.
 */
class AdminResponse extends BaseResponse
{
    protected static function listFields(): array
    {
        return [
            'id', 'username', 'name', 'email', 'phone', 'avatar', 'status',
            'is_admin', 'last_login_ip', 'last_login_time', 'create_time',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'username', 'admin_code', 'name', 'email', 'phone', 'avatar',
            'status', 'is_admin', 'last_login_ip', 'last_login_location', 'last_login_isp',
            'last_login_time', 'locked_until_time', 'create_time', 'update_time', 'roles',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'username', 'admin_code'];
    }

    /**
     * 全字段（除 password）：登录回执、个人中心、详情共用的底座.
     *
     * 与 detailFields 的区别：这里不裁剪业务展示字段，因为这三个出口
     * 的既有消费方（前端登录态、个人中心页）依赖完整列集合。
     *
     * @return array<int, string>
     */
    protected static function fullFields(): array
    {
        return [
            'id', 'username', 'admin_code', 'name', 'avatar', 'email', 'phone',
            'status', 'is_admin', 'login_failure_count', 'locked_until_time', 'metadata',
            'last_failure_time', 'register_ip', 'register_location',
            'last_login_ip', 'last_login_location', 'last_login_isp', 'last_login_time',
            'create_by', 'create_time', 'update_by', 'update_time', 'deleted_time',
            'remark', 'super_slot',
        ];
    }

    /**
     * 登录回执里的管理员信息：全字段（除 password）.
     */
    public static function adminInfo(mixed $row): array
    {
        return static::pick(static::normalize($row), static::fullFields());
    }

    /**
     * 个人中心：全字段 + roles 关联.
     */
    public static function profile(mixed $row): array
    {
        return static::pick(static::normalize($row), [...static::fullFields(), 'roles']);
    }

    /**
     * 管理端详情：全字段 + roles + sessions 关联.
     */
    public static function fullInfo(mixed $row): array
    {
        return static::pick(static::normalize($row), [...static::fullFields(), 'roles', 'sessions']);
    }

    /**
     * 管理端「我的菜单」树：保留完整审计字段.
     *
     * 与 menu/tree 的裁剪口径不同——该出口的既有消费方按全量列渲染，
     * 这里只按白名单放行，不额外裁字段。
     *
     * @param array<int, mixed> $rows
     */
    public static function menuTree(array $rows): array
    {
        $fields = [
            'id', 'menu_code', 'menu_name', 'parent_id', 'type', 'title',
            'path', 'component', 'external_url', 'icon', 'status',
            'is_hidden', 'is_public', 'permission_code', 'sort_order',
            'create_by', 'create_time', 'update_by', 'update_time', 'deleted_time',
            'children',
        ];

        return array_map(static fn ($row) => static::pick(static::normalize($row), $fields), $rows);
    }

    /**
     * 管理员的角色清单：{ admin_id, roles }.
     */
    public static function rolesOf(array $result): array
    {
        return static::pick($result, ['admin_id', 'roles']);
    }

    /**
     * 管理员的权限矩阵：{ admin_id, admin_code, roles, permission_codes }.
     */
    public static function permissionsOf(array $result): array
    {
        return static::pick($result, ['admin_id', 'admin_code', 'roles', 'permission_codes']);
    }

    /**
     * 分配角色回执：{ admin_code, role_codes }.
     */
    public static function rolesAssigned(array $result): array
    {
        return static::pick($result, ['admin_code', 'role_codes']);
    }

    /**
     * 移除角色回执：{ admin_id, removed_role_ids }.
     */
    public static function roleRevoked(array $result): array
    {
        return static::pick($result, ['admin_id', 'removed_role_ids']);
    }
}
