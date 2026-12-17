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

class Update
{
    /** 祖先链回溯的安全上限：分类树不可能有几十层，防脏数据成环后死循环 */
    private const MAX_ANCESTOR_DEPTH = 20;

    public function __construct(
        protected SysFileCategoryModel $categoryModel,
    ) {
    }

    public function handle(FileCategoryRequest $request): array
    {
        $id = (int) $request->id;
        $category = $this->categoryModel->findOrNotFound($id, '文件分类');

        // 编码没改就不用查库；改了才查重，且排除自己
        if ($request->category_code !== null && $request->category_code !== $category->category_code) {
            $this->categoryModel
                ->where('category_code', $request->category_code)
                ->where('id', '!=', $id)
                ->exists()
                && paramError('分类编码已存在');
        }

        $newParentId = $request->parent_id ?? (int) $category->parent_id;
        $this->assertParentChainValid($id, $newParentId);

        $dbData = $request->toDbArrayFiltered();
        $dbData['parent_id'] = $newParentId;
        $dbData['update_by'] = (int) currentUser('id');

        $category->update($dbData);

        return $category->fresh()->toArray();
    }

    /**
     * 上级分类必须存在，且不能落在自己的子树里（否则整棵树成环，查询会绕圈）.
     */
    private function assertParentChainValid(int $id, int $newParentId): void
    {
        if ($newParentId === $id) {
            paramError('上级分类不能是自己');
        }

        $cursor = $newParentId;
        for ($depth = 0; $cursor > 0 && $depth < self::MAX_ANCESTOR_DEPTH; ++$depth) {
            if ($cursor === $id) {
                paramError('上级分类不能是自己的下级分类');
            }

            $parent = $this->categoryModel->find($cursor);
            $cursor = $parent !== null ? (int) $parent->parent_id : 0;
        }

        // 回溯到上限还没到根，说明祖先链本身已经成环，不再继续
        $cursor > 0 && paramError('上级分类所在的层级存在环状引用');
    }
}
