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

namespace App\Model\System;

use App\Common\Model\BaseModel;
use Hyperf\Database\Model\SoftDeletes;

/**
 * 行级数据范围规则.
 *
 * 规则本身不参与数据范围过滤（不挂 DataScoped）——它是对其他表设限的
 * 配置源，再被自己过滤就循环了。
 */
class SysDataScopeRuleModel extends BaseModel
{
    use SoftDeletes;

    protected const DELETED_AT = 'deleted_time';

    protected ?string $table = 'sys_data_scope_rule';

    protected array $fillable = [
        'rule_name', 'table_name', 'field', 'operator', 'value_source',
        'value', 'role_ids', 'admin_ids', 'api_pattern',
        'status', 'sort_order', 'remark', 'create_by', 'update_by',
    ];

    protected array $casts = [
        'id' => 'integer',
        'status' => 'integer',
        'sort_order' => 'integer',
        'value' => 'array',
        'role_ids' => 'array',
        'admin_ids' => 'array',
    ];

    protected array $whereableFields = [
        'table_name', 'operator', 'value_source', 'status',
    ];

    protected array $searchableFields = [
        'rule_name', 'table_name', 'field',
    ];

    protected array $orderableFields = [
        'id', 'sort_order', 'status', 'create_time', 'update_time',
    ];
}
