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

namespace App\Service\Dict\Item;

use App\Common\CacheKeys;
use App\Dto\Dict\DictRequest;
use App\Model\System\SysDictItemModel;

class Update
{
    public function __construct(
        protected SysDictItemModel $dictItemModel,
    ) {
    }

    public function handle(DictRequest $request): array
    {
        $id = (int) $request->id;
        $item = $this->dictItemModel->findOrNotFound($id, '字典项');

        if ($request->item_value !== null && $request->item_value !== $item->item_value) {
            $this->dictItemModel->where('dict_id', $item->dict_id)
                ->where('item_value', $request->item_value)
                ->where('id', '!=', $id)->exists()
                && paramError('该字典下已存在相同的值');
        }

        $item->update($request->toDbArrayFiltered());

        CacheKeys::flush(CacheKeys::DICT_TREE, CacheKeys::dictItems((int) $item->dict_id));

        return $item->fresh()->toArray();
    }
}
