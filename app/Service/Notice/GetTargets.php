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
 * 读取通知的目标人群.
 *
 * SetTargets 只有写入没有读取：弹窗回显、列表页展示当前目标都无从取值。
 * 这里把目标行折叠成 { target_type, target_ids } 一种形状：
 * - target_type 1 = 全体用户（target_id 恒为 0，无需展开）
 * - target_type 4 = 指定用户（target_ids 列出用户 ID）
 * - target_type 0 = 尚未设置
 */
class GetTargets
{
    public function __construct(
        protected NoticeModel $noticeModel,
        protected NoticeTargetModel $targetModel,
    ) {
    }

    public function handle(NoticeRequest $request): array
    {
        $id = (int) $request->id;
        $this->noticeModel->findOrNotFound($id, '通知');

        $rows = $this->targetModel->where('notice_id', $id)->get()->toArray();

        $isAll = false;
        $userIds = [];
        foreach ($rows as $row) {
            if ((int) $row['target_type'] === 1) {
                $isAll = true;
                continue;
            }
            $userIds[] = (int) $row['target_id'];
        }

        return [
            'notice_id' => $id,
            'target_type' => $isAll ? 1 : ($userIds !== [] ? 4 : 0),
            'target_ids' => array_values(array_unique($userIds)),
        ];
    }
}
