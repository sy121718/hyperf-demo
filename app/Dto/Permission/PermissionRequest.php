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

namespace App\Dto\Permission;

use App\Dto\BaseRequestDto;

/**
 * 权限字典模块请求参数.
 *
 * 批量创建/更新以 items 数组提交，每项结构同单条创建。
 */
class PermissionRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $perm_code;

    public readonly ?string $perm_name;

    public readonly ?int $parent_id;

    public readonly ?string $api_path;

    public readonly ?string $http_method;

    public readonly ?string $controller_method;

    public readonly ?int $is_public;

    public readonly ?int $rate_limit;

    public readonly ?int $route_priority;

    public readonly ?string $remark;

    public readonly ?int $status;

    public readonly ?array $items;

    public readonly ?array $ids;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => $this->itemRules(required: true),
            'update' => ['id' => 'required|integer|min:1', ...$this->itemRules(required: false)],
            'tree' => [
                ...$this->paginationRules(),
                'parent_id' => 'nullable|integer|min:0',
                'status' => 'nullable|in:0,1',
                'is_public' => 'nullable|in:0,1',
            ],
            // 批量操作逐条处理，封顶 200 防止超大 payload 拖垮单请求
            'batchCreate' => [
                'items' => 'required|array|min:1|max:200',
            ],
            'batchUpdate' => [
                'items' => 'required|array|min:1|max:200',
            ],
            'batchDelete' => [
                'ids' => 'required|array|min:1|max:200',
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
        return ['id', 'items', 'ids'];
    }

    /**
     * 单条权限的字段规则，创建与更新共用.
     */
    private function itemRules(bool $required): array
    {
        return [
            'perm_code' => $required ? 'required|string|max:100' : 'nullable|string|max:100',
            'perm_name' => $required ? 'required|string|max:100' : 'nullable|string|max:100',
            'parent_id' => 'nullable|integer|min:0',
            'api_path' => 'nullable|string|max:255',
            'http_method' => 'nullable|string|max:10',
            'controller_method' => 'nullable|string|max:255',
            'is_public' => 'nullable|in:0,1',
            'rate_limit' => 'nullable|integer|min:0',
            'route_priority' => 'nullable|integer|min:0',
            'remark' => 'nullable|string|max:500',
            'status' => 'nullable|in:0,1',
        ];
    }
}
