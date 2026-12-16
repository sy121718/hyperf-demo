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
use App\Service\Ops\Log\Cleanup;
use Hyperf\Command\Annotation\AsCommand;

/**
 * 清理过期的操作日志与登录日志.
 *
 * 正常由 sys_cron_job 中的每日定时任务驱动，也可手动执行排查。
 * 保留天数见 config/autoload/log.php。
 */
#[AsCommand(signature: 'log:cleanup', description: '清理过期的操作日志与登录日志')]
class LogCleanupCommand
{
    use ConsoleOutput;

    public function __construct(
        protected Cleanup $cleanup,
    ) {
    }

    public function handle(): void
    {
        $result = $this->cleanup->handle();

        $this->line(sprintf(
            '清理完成：操作日志 %d 条、登录日志 %d 条。',
            $result['operation_logs'],
            $result['login_logs'],
        ));
    }
}
