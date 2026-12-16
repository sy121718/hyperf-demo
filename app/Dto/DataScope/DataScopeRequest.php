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

use App\Dto\BaseRequestDto;

/**
 * 数据范围模块请求参数.
 */
class DataScopeRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $rule_name;

    public readonly ?string $table_name;

    public readonly ?string $field;

    public readonly ?string $operator;

    public readonly ?string $value_source;

    /**
     * 静态取值列表（value_source=static 时使用）.
     *
     * @var null|array<int, mixed>
     */
    public readonly ?array $value;

    /**
     * 适用角色 ID 列表，空 = 不限角色.
     *
     * @var null|array<int, int>
     */
    public readonly ?array $role_ids;

    /**
     * 适用管理员 ID 列表，空 = 不限管理员.
     *
     * @var null|array<int, int>
     */
    public readonly ?array $admin_ids;

    public readonly ?string $api_pattern;

    public readonly ?int $status;

    public readonly ?int $sort_order;

    public readonly ?string $remark;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'rule_name' => 'required|string|max:50',
                'table_name' => 'required|string|max:60',
                'field' => 'required|string|max:60',
                'operator' => 'required|in:in,not_in,eq,neq,gt,gte,lt,lte,like',
                'value_source' => 'required|in:static,self,role_ids',
                'value' => 'nullable|array',
                'role_ids' => 'nullable|array',
                'role_ids.*' => 'integer|min:1',
                'admin_ids' => 'nullable|array',
                'admin_ids.*' => 'integer|min:1',
                'api_pattern' => 'nullable|string|max:100',
                'status' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
                'remark' => 'nullable|string|max:200',
            ],
            // 更新全部可空：toDbArrayFiltered 只写提交了的字段，
            // 未提交的保留原值；表/字段合法性由 Action 按「更新后的
            // 最终状态」校验（只改字段时也要对原表校验）
            'update' => [
                'id' => 'required|integer|min:1',
                'rule_name' => 'nullable|string|max:50',
                'table_name' => 'nullable|string|max:60',
                'field' => 'nullable|string|max:60',
                'operator' => 'nullable|in:in,not_in,eq,neq,gt,gte,lt,lte,like',
                'value_source' => 'nullable|in:static,self,role_ids',
                'value' => 'nullable|array',
                'role_ids' => 'nullable|array',
                'role_ids.*' => 'integer|min:1',
                'admin_ids' => 'nullable|array',
                'admin_ids.*' => 'integer|min:1',
                'api_pattern' => 'nullable|string|max:100',
                'status' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
                'remark' => 'nullable|string|max:200',
            ],
            'list' => [
                ...$this->paginationRules(),
                'table_name' => 'nullable|string|max:60',
                'status' => 'nullable|in:0,1',
            ],
            'info', 'delete' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }
}
