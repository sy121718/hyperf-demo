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

use App\Dto\BaseRequestDto;

/**
 * 角色模块请求参数.
 *
 * page/limit/search/sort 已由基类提供，这里只声明角色自己的字段。
 */
class RoleRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $role_code;

    public readonly ?string $role_name;

    public readonly ?string $role_type;

    public readonly ?int $sort_order;

    public readonly ?int $status;

    public readonly ?string $remark;

    public readonly ?array $permission_codes;

    public readonly ?int $admin_id;

    public readonly ?array $role_ids;

    public readonly ?int $role_id;

    public readonly ?array $menu_ids;

    /**
     * 批量删除的角色 ID 集合.
     */
    public readonly ?array $ids;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'role_code' => 'required|string|max:50',
                'role_name' => 'required|string|max:50',
                'role_type' => 'nullable|string|in:1,2,3',
                'sort_order' => 'nullable|integer|min:0',
                'status' => 'nullable|in:0,1',
                'remark' => 'nullable|string|max:200',
                'permission_codes' => 'nullable|array',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'role_name' => 'nullable|string|max:50',
                'role_code' => 'nullable|string|max:50',
                'role_type' => 'nullable|string|in:1,2,3',
                'sort_order' => 'nullable|integer|min:0',
                'status' => 'nullable|in:0,1',
                'remark' => 'nullable|string|max:200',
                // 编辑弹窗里有「权限码」多选，Update 也会读它；规则里漏掉这一条，
                // 字段会在校验层被丢弃——表现为保存返回成功、权限码却纹丝不动
                'permission_codes' => 'nullable|array',
            ],
            'list' => [
                ...$this->paginationRules(),
                'status' => 'nullable|in:0,1',
            ],
            'assignMenus' => [
                'role_code' => 'required|string|max:50',
                'menu_ids' => 'nullable|array',
                'menu_ids.*' => 'integer|min:1',
            ],
            'assignToAdmin' => [
                'admin_id' => 'required|integer|min:1',
                'role_ids' => 'required|array|min:1',
                'role_ids.*' => 'integer|min:1',
            ],
            'removeFromAdmin' => [
                'admin_id' => 'required|integer|min:1',
                'role_id' => 'required|integer|min:1',
            ],
            'batchDelete' => [
                'ids' => 'required|array|min:1',
                'ids.*' => 'integer|min:1',
            ],
            // 单行操作：主键在路由参数里，由基类 validationData() 并入校验数据
            'delete', 'info' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    /**
     * 只用于业务、不写 sys_role 表的属性（page/limit/search/sort 由基类另行处理）.
     */
    protected function virtualFields(): array
    {
        return ['id', 'admin_id', 'role_ids', 'role_id', 'menu_ids', 'ids'];
    }
}
