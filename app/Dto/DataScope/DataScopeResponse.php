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

namespace App\Dto\DataScope;

use App\Dto\BaseResponse;

/**
 * 数据范围模块响应字段白名单.
 */
class DataScopeResponse extends BaseResponse
{
    /**
     * 表选项出口：[{ table_name, label, fields }]。
     *
     * 结构本身无敏感字段，但按 R4 纪律，success() 出口统一经响应 DTO。
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function tables(array $rows): array
    {
        return array_map(
            static fn (array $row) => static::pick($row, ['table_name', 'label', 'fields']),
            $rows
        );
    }

    protected static function listFields(): array
    {
        return [
            'id', 'rule_name', 'table_name', 'field', 'operator',
            'value_source', 'api_pattern', 'status', 'create_time',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'rule_name', 'table_name', 'field', 'operator',
            'value_source', 'value', 'role_ids', 'admin_ids', 'api_pattern',
            'status', 'sort_order', 'remark', 'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'rule_name'];
    }
}
