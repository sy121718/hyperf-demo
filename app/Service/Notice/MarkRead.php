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
     */
    public function handle(NoticeRequest $request): bool
    {
        $noticeId = (int) $request->notice_id;
        $userId = (int) currentUser('id');

        requireId($userId, '用户');

        $exists = $this->readModel
            ->where('notice_id', $noticeId)
            ->where('user_id', $userId)
            ->exists();

        if (! $exists) {
            $this->readModel->create([
                'notice_id' => $noticeId,
                'user_id' => $userId,
                'read_time' => date('Y-m-d H:i:s.v'),
            ]);

            $this->noticeModel->where('id', $noticeId)->increment('read_count');
        }

        return true;
    }
}
