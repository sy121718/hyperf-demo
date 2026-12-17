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

class Delete
{
    public function __construct(
        protected SysDictItemModel $dictItemModel,
    ) {
    }

    public function handle(DictRequest $request): bool
    {
        $id = (int) $request->id;
        $item = $this->dictItemModel->findOrNotFound($id, '字典项');

        $item->delete();

        CacheKeys::flush(CacheKeys::DICT_TREE, CacheKeys::dictItems((int) $item->dict_id));

        return true;
    }
}
