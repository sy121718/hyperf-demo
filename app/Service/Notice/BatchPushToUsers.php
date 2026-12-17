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
use App\Model\Notify\NoticeTargetModel;

/**
 * 向公告追加推送用户（追加语义）.
 *
 * 与 SetTargets 的「替换」语义互补：SetTargets 先删后插重写整个目标人群，
 * 本 Action 只把选中的用户追加为 target_type=4 的行，不动已有目标。
 * 追加前按 (notice_id, target_type=4, target_id) 去重，重复推送不产生冗余行；
 * 全部重复时直接报错，避免前端拿到「推送成功 0 人」的歧义回执。
 */
class BatchPushToUsers
{
    public function __construct(
        protected NoticeModel $noticeModel,
        protected NoticeTargetModel $targetModel,
    ) {
    }

    public function handle(NoticeRequest $request): int
    {
        $noticeId = (int) $request->notice_id;
        $targetUsers = $request->target_users ?? [];

        requireId($noticeId, '通知');
        ! empty($targetUsers) || paramError('目标用户不能为空');

        // 公告不存在时直接报错：目标表没有外键，缺了这一步会留下孤儿行
        $this->noticeModel->findOrNotFound($noticeId, '通知');

        // 已有指定用户 + 请求内部去重：重复追加同一用户不产生新行
        $existing = $this->targetModel
            ->where('notice_id', $noticeId)
            ->where('target_type', 4)
            ->get()
            ->toArray();
        $existingIds = array_column($existing, 'target_id');

        $targets = [];
        foreach (array_unique($targetUsers) as $userId) {
            if (in_array((int) $userId, array_map('intval', $existingIds), true)) {
                continue;
            }
            $targets[] = [
                'notice_id' => $noticeId,
                'target_type' => 4,
                'target_id' => (int) $userId,
            ];
        }

        $targets !== [] || paramError('所选用户均已在目标人群中');

        $this->targetModel->insert($targets);

        return count($targets);
    }
}
