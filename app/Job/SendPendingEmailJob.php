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

namespace App\Job;

use App\Service\Email\Send\SendPending;
use Hyperf\AsyncQueue\Job;

/**
 * 触发一批待发邮件的发送.
 *
 * Send 落库提交后立即推送本任务，把「等下一个 cron 周期」缩为即时。
 * email:send-pending 定时任务保留作兜底：SendPending 按原子认领
 * （UPDATE ... WHERE status=PENDING 看影响行数）取记录，队列任务与
 * cron 并发执行也不会重复发送同一批。
 */
class SendPendingEmailJob extends Job
{
    public function __construct()
    {
        // 重试上限钉在任务自身：SMTP/DB 瞬断时重试 2 次；最终失败也无碍——
        // 邮件记录仍是 PENDING，email:send-pending cron 会兜底补发
        $this->setMaxAttempts(2);
    }

    public function handle(): void
    {
        container()->get(SendPending::class)->handle();
    }
}
