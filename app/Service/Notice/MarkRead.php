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
use Hyperf\DbConnection\Db;

class MarkRead
{
    public function __construct(
        protected NoticeModel $noticeModel,
        protected NoticeReadModel $readModel,
    ) {
    }

    /**
     * 标记通知已读.
     *
     * userId 在 Action 内部从登录态取，不接受请求体：否则任何登录用户都能把
     * 别人的通知刷成已读，并且会污染对方的未读数。内化后连控制器也传不进来，
     * 这条保证是结构性的。
     *
     * 并发安全：notice_read 上有唯一键 uk_notice_user(notice_id, user_id)。
     * 用 insertOrIgnore 原子插入，按影响行数判断本次是否真正写入——只有插入
     * 成功才 increment read_count，避免并发下重复键报错与计数翻倍。已读行与
     * read_count 同事务提交，保持一致。
     */
    public function handle(NoticeRequest $request): bool
    {
        $noticeId = (int) $request->notice_id;
        $userId = (int) currentUser('id');

        requireId($userId, '用户');

        Db::transaction(function () use ($noticeId, $userId): void {
            $inserted = $this->readModel->insertOrIgnore([
                'notice_id' => $noticeId,
                'user_id' => $userId,
                'read_time' => date('Y-m-d H:i:s.v'),
            ]);

            // 影响行数为 0 表示该用户已读过（唯一键冲突被忽略），不再累加
            if ($inserted > 0) {
                $this->noticeModel->where('id', $noticeId)->increment('read_count');
            }
        });

        return true;
    }
}
