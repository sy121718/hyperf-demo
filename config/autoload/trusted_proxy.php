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
 * 受信任的反向代理地址.
 *
 * clientIp() 只在 remote_addr 命中本列表时才采信 X-Forwarded-For，
 * 否则 XFF 可被客户端伪造，进而绕过 IP 黑名单与限流。默认信任
 * 本机回环（nginx 与应用同机部署的常见形态），精确匹配 IP 字符串，
 * 不支持网段；云 LB / 跨机代理部署时把代理地址加进 TRUSTED_PROXIES，
 * 多个用逗号分隔。
 */
return [
    'trusted' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))
    ), fn (string $ip): bool => $ip !== '')),
];
