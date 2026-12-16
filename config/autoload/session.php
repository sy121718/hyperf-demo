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
 * 会话表维护配置.
 *
 * 每次登录新增一行 sys_admin_sessions，过期后仅靠手动端点置灰，
 * 长期运行会持续膨胀。session:cleanup 命令（sys_cron_job 每日驱动）
 * 先把过期会话置为停用，再物理清除超过清除窗口的行。
 */
return [
    // 清除窗口：会话过期超过该天数后物理删除，可用 env 覆盖
    'purge_after_days' => (int) env('SESSION_PURGE_AFTER_DAYS', 30),

    // 每批删除行数：分批提交避免单条大 DELETE 长时间锁表
    'batch_size' => 5000,
];
