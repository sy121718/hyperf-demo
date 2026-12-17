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

namespace App\Service\Attachment\Category;

use App\Dto\Attachment\FileCategoryRequest;
use App\Model\Attachment\SysFileCategoryModel;

class Create
{
    public function __construct(
        protected SysFileCategoryModel $categoryModel,
    ) {
    }

    public function handle(FileCategoryRequest $request): array
    {
        $categoryCode = (string) $request->category_code;

        // 分类编码是附件接口按分类取文件的键，重复会让归属产生歧义
        $this->categoryModel->where('category_code', $categoryCode)->exists()
            && paramError('分类编码已存在');

        $parentId = (int) ($request->parent_id ?? 0);
        if ($parentId > 0) {
            $this->categoryModel->findOrNotFound($parentId, '上级分类');
        }

        $dbData = $request->toDbArrayFiltered();
        $dbData['parent_id'] = $parentId;
        $dbData['sort_order'] ??= 0;
        $dbData['status'] ??= 1;
        $dbData['create_by'] = (int) currentUser('id');

        $category = $this->categoryModel->create($dbData);

        return $category->toArray();
    }
}
