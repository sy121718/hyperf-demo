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

class GetList
{
    public function __construct(
        protected SysFileCategoryModel $categoryModel,
    ) {
    }

    public function handle(FileCategoryRequest $request): mixed
    {
        return $this->categoryModel
            ->filter($request->toQueryArray())
            ->when($request->search, fn ($q) => $q->whereAny(
                $this->categoryModel->getSearchableFields(),
                'like',
                "%{$request->search}%"
            ))
            ->sort($request->toQueryArray())
            ->paginate($request->pageSize(), ['*'], 'page', $request->pageNumber());
    }
}
