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

use App\Service\Email\Send\SendPending;
use Hyperf\Command\Annotation\AsCommand;
use Hyperf\Command\Concerns\InteractsWithIO;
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
    use InteractsWithIO;

    public function __construct(
        protected SendPending $sendPending,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(): void
    {
        if ((string) $this->config->get('email.host', '') === '') {
            $this->warn('未配置 EMAIL_HOST，跳过本次发送。');
            return;
        }

        try {
            $summary = $this->sendPending->handle();
        } catch (Throwable $e) {
            $this->error(sprintf('发送失败：%s', $e->getMessage()));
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

    /**
     * 覆盖 trait 实现：PHP 8.5 弃用 null 作数组下标，
     * 父 trait 的 isset($verbosityMap[$level]) 在 $level 为 null 时触发弃用告警，
     * 会被全局错误处理器升级成异常导致命令中断。
     * @param null|mixed $level
     */
    protected function parseVerbosity($level = null): int
    {
        if (is_int($level)) {
            return $level;
        }

        return is_string($level) && isset($this->verbosityMap[$level])
            ? $this->verbosityMap[$level]
            : $this->verbosity;
    }
}
