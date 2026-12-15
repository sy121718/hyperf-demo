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
use App\Service\CronJob\RunDue;
use Hyperf\Crontab\Crontab;

use function Hyperf\Support\env;

return [
    // 是否启用定时任务调度进程
    'enable' => (bool) env('CRON_TAB_ENABLE', true),

    /*
     * 静态任务只注册一个「调度入口」：每分钟扫描 sys_cron_job 表，
     * 用 Hyperf 的 Cron 解析器判断本分钟是否到期并执行。
     * 具体任务在界面上增删改，下一分钟自然生效，无需重启。
     */
    'crontab' => [
        (new Crontab())
            ->setName('db-cron-jobs')
            ->setRule('* * * * *')
            ->setCallback([RunDue::class, 'handle'])
            // 单轮执行超过 60 秒时，下一分钟的触发直接跳过而不是叠跑：
            // TaskMutex（Redis SET NX）在任务运行期间续期，结束后释放
            ->setSingleton(true)
            ->setMemo('扫描 sys_cron_job 表并执行到期任务'),
    ],
];
