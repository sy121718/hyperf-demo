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

namespace App\Service\Notice;

use App\Dto\Notice\NoticeRequest;
use App\Model\Notify\NoticeModel;
use App\Model\Notify\NoticeReadModel;
use Hyperf\Contract\LengthAwarePaginatorInterface;

class GetUserNotices
{
    public function __construct(
        protected NoticeModel $noticeModel,
        protected NoticeReadModel $readModel,
    ) {
    }

    /**
     * 返回分页器本身，由响应层裁剪成 {total, list}.
     *
     * userId 在 Action 内部从登录态取，只用于标注 is_read，不接受请求体传入。
     */
    public function handle(NoticeRequest $request): LengthAwarePaginatorInterface
    {
        $userId = (int) currentUser('id');

        $paginator = $this->noticeModel
            ->published()
            ->when($request->notice_type, fn ($q, $v) => $q->where('notice_type', $v))
            ->orderBy('is_top', 'desc')
            ->orderBy('publish_time', 'desc')
            ->paginate($request->pageSize(), ['*'], 'page', $request->pageNumber());

        if ($userId <= 0) {
            return $paginator;
        }

        $collection = $paginator->getCollection();
        $ids = $collection->pluck('id')->all();
        if ($ids === []) {
            return $paginator;
        }

        // 有界查询：只取当前页通知的已读记录，避免把用户的全部已读历史拉出来
        $readNoticeIds = $this->readModel
            ->where('user_id', $userId)
            ->whereIn('notice_id', $ids)
            ->pluck('notice_id')
            ->toArray();

        // 翻成哈希做 O(1) 查找，避免逐项 in_array 线性扫描（列表页 N×M 放大）
        $readMap = array_flip(array_map('intval', $readNoticeIds));

        $collection->transform(function ($item) use ($readMap) {
            $item->is_read = isset($readMap[(int) $item->id]) ? 1 : 0;
            return $item;
        });

        return $paginator;
    }
}
