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
 *
 * 去重交给唯一索引 uk_notice_target + INSERT IGNORE：先查后插在并发下
 * 挡不住两个请求同时推同一用户，IGNORE 由数据库裁决、天然抗竞态，
 * 返回的影响行数就是真实新增数；全部重复时直接报错，
 * 避免前端拿到「推送成功 0 人」的歧义回执。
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

        // 请求内部去重即可；与库中已有行的重复由唯一索引 + IGNORE 跳过
        $targets = [];
        foreach (array_unique($targetUsers) as $userId) {
            $targets[] = [
                'notice_id' => $noticeId,
                'target_type' => 4,
                'target_id' => (int) $userId,
            ];
        }

        // 影响行数 = 真实新增数：已存在的行被 IGNORE 跳过，不计入
        $affected = $this->targetModel->insertOrIgnore($targets);

        $affected > 0 || paramError('所选用户均已在目标人群中');

        return $affected;
    }
}
