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

namespace App\Dto\Role;

use App\Dto\BaseResponse;

/**
 * 角色模块响应字段白名单.
 */
class RoleResponse extends BaseResponse
{
    protected static function listFields(): array
    {
        return ['id', 'role_code', 'role_name', 'status', 'sort_order', 'remark', 'create_time'];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'role_code', 'role_name', 'role_type', 'sort_order',
            'status', 'remark', 'permission_codes', 'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'role_code', 'role_name'];
    }

    /**
     * 下拉全量角色：[{ id, role_name, role_code, remark, status }].
     *
     * @param array<int, mixed> $rows
     */
    public static function all(array $rows): array
    {
        $fields = ['id', 'role_name', 'role_code', 'remark', 'status'];

        return array_map(static fn ($row) => static::pick(static::normalize($row), $fields), $rows);
    }

    /**
     * 角色选项：[{ value, label, code }].
     *
     * @param array<int, mixed> $rows
     */
    public static function options(array $rows): array
    {
        $fields = ['value', 'label', 'code'];

        return array_map(static fn ($row) => static::pick(static::normalize($row), $fields), $rows);
    }

    /**
     * 分配菜单回执：{ role_code, menu_ids, permission_codes }.
     */
    public static function assigned(array $result): array
    {
        return static::pick($result, ['role_code', 'menu_ids', 'permission_codes']);
    }

    /**
     * 分配给管理员回执：{ admin_id, role_ids }.
     */
    public static function assignedToAdmin(array $result): array
    {
        return static::pick($result, ['admin_id', 'role_ids']);
    }

    /**
     * 从管理员移除角色回执：{ admin_id, role_id }.
     */
    public static function roleRemoved(array $result): array
    {
        return static::pick($result, ['admin_id', 'role_id']);
    }

    /**
     * 批量删除回执：{ deleted }.
     */
    public static function batchDeleted(mixed $result): array
    {
        return ['deleted' => $result];
    }
}
