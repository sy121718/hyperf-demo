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
/*
 * 行级数据范围配置.
 *
 * tables 是参与过滤的表注册表，是唯一事实来源：
 * - 后台「数据范围」页的目标表下拉、字段校验都基于它；
 * - DataScopeResolver 只接受注册表的表，未注册的表即使模型挂了作用域也不过滤。
 *
 * 新增一张受控表需要两步：
 * 1. 在这里登记 '表名' => '后台展示的中文名'；
 * 2. 对应 Model 里 use App\Common\Model\Scope\DataScoped（打开注入口）。
 * 缺任何一步都不生效——这是有意的，避免「配了规则却不起作用」的静默失败。
 *
 * 值为空数组或规则表为空时，全部查询不加任何条件，行为与没有本功能时一致。
 */
return [
    'tables' => [
        'notice' => '通知公告',
        'sys_operation_log' => '操作日志',
    ],
];
