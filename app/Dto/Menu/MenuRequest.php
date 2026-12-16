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

namespace App\Dto\Menu;

use App\Dto\BaseRequestDto;

/**
 * 菜单模块请求参数.
 *
 * permission_codes 在接口层是数组，落库时由 Service 转成逗号分隔的 permission_code。
 */
class MenuRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $menu_code;

    public readonly ?string $menu_name;

    public readonly ?int $parent_id;

    public readonly ?int $type;

    public readonly ?string $title;

    public readonly ?string $path;

    public readonly ?string $component;

    public readonly ?string $external_url;

    public readonly ?string $icon;

    public readonly ?int $status;

    public readonly ?int $is_hidden;

    public readonly ?int $is_public;

    public readonly ?int $sort_order;

    public readonly ?array $permission_codes;

    /**
     * 批量删除的菜单 ID 集合.
     */
    public readonly ?array $ids;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'menu_code' => 'required|string|max:50',
                'menu_name' => 'required|string|max:50',
                'parent_id' => 'nullable|integer|min:0',
                'type' => 'nullable|integer|in:0,1,2,3',
                'title' => 'nullable|string|max:50',
                'path' => 'nullable|string|max:255',
                'component' => 'nullable|string|max:255',
                'external_url' => 'nullable|string|max:300',
                'icon' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
                'is_hidden' => 'nullable|in:0,1',
                'is_public' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
                'permission_codes' => 'nullable|array',
                'permission_codes.*' => 'string|max:100',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'menu_code' => 'nullable|string|max:50',
                'menu_name' => 'nullable|string|max:50',
                'parent_id' => 'nullable|integer|min:0',
                'type' => 'nullable|integer|in:0,1,2,3',
                'title' => 'nullable|string|max:50',
                'path' => 'nullable|string|max:255',
                'component' => 'nullable|string|max:255',
                'external_url' => 'nullable|string|max:300',
                'icon' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
                'is_hidden' => 'nullable|in:0,1',
                'is_public' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
                'permission_codes' => 'nullable|array',
                'permission_codes.*' => 'string|max:100',
            ],
            'tree' => [
                ...$this->paginationRules(),
                'parent_id' => 'nullable|integer|min:0',
                'type' => 'nullable|integer|in:0,1,2,3',
                'status' => 'nullable|in:0,1',
                'is_hidden' => 'nullable|in:0,1',
                'is_public' => 'nullable|in:0,1',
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

    protected function virtualFields(): array
    {
        // permission_codes 由 Action 拼成 permission_code 落库，表里没有这一列
        return ['id', 'ids', 'permission_codes'];
    }
}
