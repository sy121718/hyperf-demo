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

use Hyperf\Contract\ConfigInterface;

/**
 * 数据范围规则的表/字段合法性校验.
 *
 * DTO 的 rules 只能校验字符串格式，「表是否注册、字段是否真实存在」
 * 要查配置与表结构，放在 Action 写入前统一拦住，避免配出永不生效
 * 或注入必报错的规则。
 */
final class DataScopeRuleValidator
{
    /**
     * 目标表必须在 data_scope 配置注册表内.
     */
    public static function assertTable(ConfigInterface $config, string $table): void
    {
        $registry = $config->get('data_scope.tables', []);
        if (! is_array($registry) || ! array_key_exists($table, $registry)) {
            paramError("表 {$table} 未登记数据范围，请先在 config/autoload/data_scope.php 注册");
        }
    }

    /**
     * 字段必须真实存在于目标表.
     */
    public static function assertField(string $table, string $field): void
    {
        $fields = DataScopeTableSchema::fields($table);
        if (! in_array($field, $fields, true)) {
            paramError("表 {$table} 不存在字段 {$field}");
        }
    }

    /**
     * 静态取值规则必须至少带一个值.
     *
     * 空值列表的 in 规则在 SQL 里是恒假（0=1），配出来多半是手误；
     * 与其静默过滤掉全部数据，不如当场报错。
     */
    public static function assertStaticValue(string $valueSource, mixed $value): void
    {
        if ($valueSource === 'static' && (empty($value) || ! is_array($value))) {
            paramError('静态取值规则至少需要一个值');
        }
    }
}
