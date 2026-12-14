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

use Hyperf\RateLimit\Storage\RedisStorage;

/**
 * 限流组件全局默认配置.
 *
 * 各路由可用 #[RateLimit] 注解覆盖其中的项；未加注解的切面目标不受影响。
 * 触发限流时抛 RateLimitException，由 AppExceptionHandler 统一返回 429。
 */
return [
    // 令牌生成速率（个/秒）
    'create' => 1,
    // 每次请求消耗的令牌数
    'consume' => 1,
    // 令牌桶容量（允许的突发峰值）
    'capacity' => 10,
    // 限流触发后的自定义回调，留空则抛异常
    'limitCallback' => [],
    // 桶空时的最长等待时间（秒）
    'waitTimeout' => 1,
    'storage' => [
        'class' => RedisStorage::class,
        'options' => [
            'pool' => 'default',
            // 桶 key 按 IP 隔离，数量随访问来源无限增长；
            // 每次消耗令牌都会续期，闲置超过 1 天的 key 自动清理
            'expired_time' => 86400,
        ],
    ],
];