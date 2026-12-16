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
use App\Service\Ops\Session\CleanExpired;
use App\Service\Ops\Session\Purge;
use Hyperf\Command\Annotation\AsCommand;

/**
 * 会话表自动维护.
 *
 * 两步：先把过期会话置为停用（会话列表不再显示为在线），
 * 再物理清除过期超过保留窗口的行（表不再无限膨胀）。
 * 正常由 sys_cron_job 中的每日定时任务驱动，也可手动执行排查。
 * 保留窗口见 config/autoload/session.php。
 */
#[AsCommand(signature: 'session:cleanup', description: '置灰过期会话并物理清除超保留期的会话')]
class SessionCleanupCommand
{
    use ConsoleOutput;

    public function __construct(
        protected CleanExpired $cleanExpired,
        protected Purge $purge,
    ) {
    }

    public function handle(): void
    {
        $grayed = $this->cleanExpired->handle();
        $purged = $this->purge->handle();

        $this->line(sprintf(
            '清理完成：置灰过期会话 %d 个、物理清除 %d 行。',
            $grayed,
            $purged,
        ));
    }
}
