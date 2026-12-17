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
use Hyperf\DbConnection\Db;

class SetTargets
{
    public function __construct(
        protected NoticeModel $noticeModel,
        protected NoticeTargetModel $targetModel,
    ) {
    }

    public function handle(NoticeRequest $request): bool
    {
        $noticeId = (int) $request->id;
        $targetType = (int) $request->target_type;
        $targetIds = $request->target_ids ?? [];

        $this->noticeModel->findOrNotFound($noticeId, '通知');

        $targets = [];
        if ($targetType === 1) {
            // 全体用户：target_id 列是 NOT NULL DEFAULT 0，用 0 表示不指定对象
            $targets[] = [
                'notice_id' => $noticeId,
                'target_type' => $targetType,
                'target_id' => 0,
            ];
        } else {
            foreach ($targetIds as $targetId) {
                $targets[] = [
                    'notice_id' => $noticeId,
                    'target_type' => $targetType,
                    'target_id' => $targetId,
                ];
            }
        }

        // 先删后插必须在同一事务里，否则插入失败会留下「目标人群被清空」的中间态
        Db::transaction(function () use ($noticeId, $targets) {
            // 先锁公告行：把同一公告的并发「先删后插」串起来。不锁的话
            // 两个替换请求交错成 删→删→插→插，最终是两份人群取并集而非后者覆盖前者
            $locked = $this->noticeModel->where('id', $noticeId)->lockForUpdate()->first();
            $locked !== null || paramError('通知不存在', 404);

            $this->targetModel->where('notice_id', $noticeId)->delete();

            if (! empty($targets)) {
                // 批量推送可能与本事务并发插入相同行：唯一索引会抛 1062，
                // 用 IGNORE 把裁决交给数据库，已存在的行保持原值即可
                $this->targetModel->insertOrIgnore($targets);
            }
        });

        return true;
    }
}
