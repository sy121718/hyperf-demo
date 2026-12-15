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

namespace App\Dto\Permission;

use App\Dto\BaseResponse;

/**
 * 权限字典模块响应字段白名单.
 */
class PermissionResponse extends BaseResponse
{
    /**
     * 权限选项：[{ id, perm_name, perm_code, parent_id }].
     *
     * @param array<int, mixed> $rows
     */
    public static function options(array $rows): array
    {
        $fields = ['id', 'perm_name', 'perm_code', 'parent_id'];

        return array_map(static fn ($row) => static::pick(static::normalize($row), $fields), $rows);
    }

    /**
     * 批量删除回执：{ deleted }.
     */
    public static function batchDeleted(mixed $result): array
    {
        return ['deleted' => $result];
    }

    /**
     * 批量创建回执：{ created_count, skipped_codes }.
     */
    public static function batchCreated(array $result): array
    {
        return static::pick($result, ['created_count', 'skipped_codes']);
    }

    /**
     * 批量更新回执：{ updated_count }.
     */
    public static function batchUpdated(array $result): array
    {
        return static::pick($result, ['updated_count']);
    }

    protected static function listFields(): array
    {
        return [
            'id', 'perm_name', 'perm_code', 'parent_id', 'api_path',
            'http_method', 'is_public', 'route_priority', 'status', 'children',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'perm_name', 'perm_code', 'parent_id', 'api_path', 'http_method',
            'controller_method', 'is_public', 'rate_limit', 'route_priority',
            'remark', 'status', 'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'perm_code', 'perm_name'];
    }
}
