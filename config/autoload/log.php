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
 * 操作日志与登录日志随请求/登录持续增长，两张表按月分区
 * （migrations/2026_12_16_000012），log:cleanup 命令（sys_cron_job
 * 每日定时驱动）把上界早于保留期的分区整段 DROP，并保障未来分区。
 */
return [
    // 保留天数：上界早于「当前时间 - 该天数」的分区会被整段删除，可用 env 覆盖
    'retention_days' => (int) env('LOG_RETENTION_DAYS', 90),
];
