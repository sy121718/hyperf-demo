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
use Hyperf\Crontab\Process\CrontabDispatcherProcess;

return [
    // 定时任务调度进程：消费 config/autoload/crontab.php 与 sys_cron_job 表中的任务
    CrontabDispatcherProcess::class,
];
