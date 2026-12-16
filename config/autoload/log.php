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
use function Hyperf\Support\env;

/*
 * 日志保留配置.
 *
 * 操作日志与登录日志随请求/登录持续增长，由 log:cleanup 命令
 * （sys_cron_job 每日定时驱动）物理清理超过保留期的记录。
 */
return [
    // 保留天数：早于「当前时间 - 该天数」的记录会被清理，可用 env 覆盖
    'retention_days' => (int) env('LOG_RETENTION_DAYS', 90),

    // 每批删除行数：分批提交避免单条大 DELETE 长时间锁表
    'batch_size' => 5000,
];
