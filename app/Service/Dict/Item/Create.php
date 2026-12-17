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
use App\Model\System\SysDictModel;

/**
 * 新增字典项.
 *
 * 字典项此前只能靠 SQL 插入：DictRequest 的注释里写明「没有独立的增删改接口」，
 * 于是后台的「字典管理」页只能建空字典、看字典项，项得自己去库里补。
 */
class Create
{
    public function __construct(
        protected SysDictModel $dictModel,
        protected SysDictItemModel $dictItemModel,
    ) {
    }

    public function handle(DictRequest $request): array
    {
        $dictId = (int) $request->dict_id;
        requireId($dictId, '字典');

        $this->dictModel->findOrNotFound($dictId, '字典');

        $itemValue = (string) $request->item_value;

        // 同一字典内 item_value 是前端取值的键，重复会让下拉出现两个同值选项
        $this->dictItemModel->where('dict_id', $dictId)
            ->where('item_value', $itemValue)
            ->exists()
            && paramError('该字典下已存在相同的值');

        $dbData = $request->toDbArrayFiltered();
        $dbData['dict_id'] = $dictId;
        $dbData['create_by'] = (int) currentUser('id');

        $item = $this->dictItemModel->create($dbData);

        CacheKeys::flush(CacheKeys::DICT_TREE, CacheKeys::dictItems($dictId));

        return $item->toArray();
    }
}
