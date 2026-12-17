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

namespace App\Dto\Dict;

use App\Dto\BaseRequestDto;

/**
 * 字典模块请求参数.
 *
 * 字典主表与字典项（sys_dict_item）共用本类，用路由动作区分场景。
 */
class DictRequest extends BaseRequestDto
{
    public readonly ?int $id;

    /**
     * 字典项接口的主键：路由参数叫 dict_id（/api/dict/items/{dict_id}），不是 id.
     */
    public readonly ?int $dict_id;

    public readonly ?string $dict_name;

    public readonly ?string $dict_code;

    public readonly ?string $dict_type;

    public readonly ?int $status;

    public readonly ?string $item_label;

    public readonly ?string $item_value;

    public readonly ?int $sort_order;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'dict_name' => 'required|string|max:100',
                'dict_code' => 'required|string|max:50',
                'dict_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'dict_name' => 'nullable|string|max:100',
                'dict_code' => 'nullable|string|max:50',
                'dict_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            'tree' => [
                ...$this->paginationRules(),
                'dict_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            // 单行操作：主键在路由参数里，由基类 validationData() 并入校验数据
            'info', 'delete' => [
                'id' => 'required|integer|min:1',
            ],
            // 字典项列表：主键路由参数名是 dict_id
            'items' => [
                'dict_id' => 'required|integer|min:1',
            ],
            'itemCreate' => [
                'dict_id' => 'required|integer|min:1',
                'item_label' => 'required|string|max:100',
                'item_value' => 'required|string|max:100',
                'sort_order' => 'nullable|integer|min:0',
            ],
            'itemUpdate' => [
                'id' => 'required|integer|min:1',
                'item_label' => 'nullable|string|max:100',
                'item_value' => 'nullable|string|max:100',
                'sort_order' => 'nullable|integer|min:0',
            ],
            // 单行操作：主键在路由参数里
            'itemDelete' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        // 这两个字段都不写字典主表：id 是主键，dict_id 查询字典项与新增字典项时用，
        // 写字典项时由 Action 显式取值塞进去
        return ['id', 'dict_id'];
    }
}
