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

namespace App\Common\Model\Scope;

use App\Common\Utils\DataScope\DataScopeResolver;
use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Model;
use Hyperf\Database\Model\Scope;

/**
 * 行级数据范围全局作用域.
 *
 * 挂在「查询构建」阶段而不是模型生命周期事件上：事件只覆盖单实例写入，
 * 拦不住列表查询与批量 update/delete；全局作用域在 get()/cursor()/toBase()
 * 都会经 applyScopes() 注入，读写全覆盖。
 *
 * 条件由 DataScopeResolver 按当前协程的用户上下文实时计算，Swoole 常驻内存
 * 下每个请求各算各的。绕过方式：$model->newQueryWithoutScopes() 或
 * ->withoutGlobalScope(DataScopeScope::class)。
 */
class DataScopeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $table = $model->getTable();
        if ($table === '') {
            return;
        }

        $conditions = container()->get(DataScopeResolver::class)->conditionsFor($table);

        foreach ($conditions as [$field, $operator, $values]) {
            // 一律带表名前缀：join 查询里不带前缀的同名列会歧义
            $builder->where("{$table}.{$field}", $operator, $values);
        }
    }
}
