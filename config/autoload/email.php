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

return [
    // SMTP 服务器配置；host 为空视为未配置，email:send-pending 命令直接跳过
    'host' => env('EMAIL_HOST', ''),
    'port' => (int) env('EMAIL_PORT', 587),
    'username' => env('EMAIL_USERNAME', ''),
    'password' => env('EMAIL_PASSWORD', ''),
    // none | tls（STARTTLS，常见端口 587）| ssl（隐式 SSL，常见端口 465）
    'encryption' => env('EMAIL_ENCRYPTION', 'tls'),
    'from_address' => env('EMAIL_FROM_ADDRESS', ''),
    'from_name' => env('EMAIL_FROM_NAME', '系统通知'),
    // 单次命令最多处理的发送记录数，避免一次占用过久
    'batch_limit' => (int) env('EMAIL_BATCH_LIMIT', 20),
];