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

/**
 * 行级数据范围接入标记.
 *
 * Model use 本 trait 即自动注册 DataScopeScope（Hyperf 的 bootTraits 约定：
 * 模型首次 boot 时调用 boot{Trait 名}）。是否真正过滤仍由 data_scope 配置
 * 注册表与规则决定——挂 trait 只打开注入口，配置未登记的表不会被过滤。
 */
trait DataScoped
{
    protected static function bootDataScoped(): void
    {
        static::addGlobalScope(new DataScopeScope());
    }
}
