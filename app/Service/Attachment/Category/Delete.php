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
use App\Model\Attachment\SysAttachmentModel;
use App\Model\Attachment\SysFileCategoryModel;

class Delete
{
    public function __construct(
        protected SysFileCategoryModel $categoryModel,
        protected SysAttachmentModel $attachmentModel,
    ) {
    }

    public function handle(FileCategoryRequest $request): bool
    {
        $id = (int) $request->id;
        $category = $this->categoryModel->findOrNotFound($id, '文件分类');

        // 有子分类时先删子分类，避免留下找不到上级的孤儿行
        $this->categoryModel->where('parent_id', $id)->exists()
            && paramError('该分类下还有子分类，请先删除子分类');

        // 附件按分类筛选与归属，直接删会让这些附件的分类引用悬空
        $this->attachmentModel->where('category_id', $id)->exists()
            && paramError('还有附件挂在该分类下，请先移动或删除这些附件');

        $category->delete();

        return true;
    }
}
