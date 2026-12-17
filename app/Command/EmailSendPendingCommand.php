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

namespace App\Command;

use App\Command\Concerns\ConsoleOutput;
use App\Service\Email\Send\SendPending;
use Hyperf\Command\Annotation\AsCommand;
use Hyperf\Contract\ConfigInterface;
use Throwable;

/**
 * 发送待处理邮件记录.
 *
 * 正常由 sys_cron_job 中的定时任务驱动（每分钟一次），也可手动执行排查。
 */
#[AsCommand(signature: 'email:send-pending', description: '发送待处理的邮件记录')]
class EmailSendPendingCommand
{
    use ConsoleOutput;

    public function __construct(
        protected SendPending $sendPending,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(): void
    {
        // EMAIL_HOST 未配置时 SendPending 只回收卡死的 SENDING 记录、
        // 不执行发送（守卫在 handle 内部）。这里不能提前 return，
        // 否则未配置期间卡住的记录无人回收
        $hostConfigured = (string) $this->config->get('email.host', '') !== '';
        if (! $hostConfigured) {
            $this->warn('未配置 EMAIL_HOST：仅回收超时记录，不执行发送。');
        }

        try {
            $summary = $this->sendPending->handle();
        } catch (Throwable $e) {
            $this->error(sprintf('发送失败：%s', $e->getMessage()));
            return;
        }

        if (! $hostConfigured) {
            return;
        }

        if ($summary['records'] === 0) {
            $this->info('没有待发送的邮件记录。');
            return;
        }

        $this->line(sprintf(
            '处理 %d 条记录：收件人成功 %d、失败 %d。',
            $summary['records'],
            $summary['success'],
            $summary['failed'],
        ));
    }
}
