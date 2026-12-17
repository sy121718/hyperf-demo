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
use Hyperf\DbConnection\Db;
use Throwable;

class Create
{
    public function __construct(
        protected NoticeModel $noticeModel,
    ) {
    }

    public function handle(NoticeRequest $request): int
    {
        Db::beginTransaction();
        try {
            $dbData = $request->toDbArrayFiltered();
            $dbData['expire_time'] = $this->convertExpireTime($request->expire_time);

            // 直接建成已发布时补上发布时间：前台列表按 publish_time 倒序，
            // 缺了它这条公告会排到列表末尾，后台列表的「发布时间」列也是空的。
            // 发布动作（Publish）走的是另一条路径，这里只兜住「新建即发布」。
            if ((int) ($dbData['status'] ?? 0) === 1 && empty($dbData['publish_time'])) {
                $dbData['publish_time'] = date('Y-m-d H:i:s');
            }

            $notice = $this->noticeModel->create($dbData);
            ! $notice && paramError('创建通知失败');

            Db::commit();
            return (int) $notice->id;
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    /**
     * 兼容时间戳与日期字符串，统一存成 Y-m-d H:i:s.
     */
    private function convertExpireTime(mixed $expireTime): ?string
    {
        if ($expireTime === null || $expireTime === '') {
            return null;
        }

        if (is_numeric($expireTime) && (int) $expireTime > 1000000000) {
            $seconds = (int) $expireTime > 1000000000000 ? (int) $expireTime / 1000 : (int) $expireTime;
            return date('Y-m-d H:i:s', (int) $seconds);
        }

        return (string) $expireTime;
    }
}
