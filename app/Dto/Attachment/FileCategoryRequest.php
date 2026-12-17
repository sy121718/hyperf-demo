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

namespace App\Dto\Attachment;

use App\Dto\BaseRequestDto;

/**
 * 文件分类（sys_file_category）请求参数.
 *
 * 分类表此前只有 Model，没有路由与页面：附件的 category_id
 * 只能进库手工改，后台建的分类附件根本用不上。
 */
class FileCategoryRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $category_name;

    public readonly ?string $category_code;

    public readonly ?int $parent_id;

    public readonly ?int $sort_order;

    public readonly ?string $icon;

    public readonly ?int $status;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'categoryList' => [
                ...$this->paginationRules(),
                'status' => 'nullable|in:0,1',
            ],
            'categoryCreate' => [
                'category_name' => 'required|string|max:50',
                'category_code' => 'required|string|max:50',
                'parent_id' => 'nullable|integer|min:0',
                'sort_order' => 'nullable|integer|min:0',
                'icon' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            'categoryUpdate' => [
                'id' => 'required|integer|min:1',
                'category_name' => 'nullable|string|max:50',
                'category_code' => 'nullable|string|max:50',
                'parent_id' => 'nullable|integer|min:0',
                'sort_order' => 'nullable|integer|min:0',
                'icon' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            // 单行操作：主键在路由参数里，由基类 validationData() 并入校验数据
            'categoryDelete' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        return ['id'];
    }
}
