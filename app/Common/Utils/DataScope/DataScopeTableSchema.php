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

namespace App\Common\Utils\DataScope;

use Hyperf\DbConnection\Db;

/**
 * 数据范围受控表的字段元数据.
 *
 * 字段实时读 information_schema 而不是在模型里硬编码：表加了列，
 * 规则表单里就能选，不需要跟着改代码。表名来自 data_scope 配置
 * 注册表，不存在注入面。
 */
final class DataScopeTableSchema
{
    /**
     * 表的全部列名.
     *
     * @return array<int, string>
     */
    public static function fields(string $table): array
    {
        $rows = Db::select(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );

        return array_map(static fn (object $row): string => (string) $row->COLUMN_NAME, $rows);
    }
}
