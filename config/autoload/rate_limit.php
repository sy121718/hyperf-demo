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
/*
 * 接口限流配置.
 *
 * 固定窗口计数（Redis INCR + EXPIRE），按 IP + 路径维度限流，
 * 由 RateLimitMiddleware 消费。分级基线参考 go_wp 项目：
 * 敏感接口 10 次/分钟（防爆破，与账号锁定互补——锁定只防单个
 * 账号，换 IP 仍可试，这里按 IP 拦），默认档只拦失控脚本。
 *
 * rules 为路径精确匹配；未命中走 default；default 也不存在则不限。
 * 仅 /api/ 前缀生效，/health、静态资源与前端页面豁免。
 */
return [
    // rate_limit 这个配置键同时被 hyperf/rate-limit 包占用：注解切面
    // RateLimitAnnotationAspect 把本数组整体当作 #[RateLimit] 注解的
    // 全局默认值（登录接口挂着该注解），其中 waitTimeout 缺失会让
    // RateLimitHandler::build() 收到 null 直接 TypeError 500。
    // 取值与包内置默认一致，配置有无行为等价，勿删。
    'create' => 1,
    'consume' => 1,
    'capacity' => 2,
    'waitTimeout' => 1,

    // ---- 以下供 RateLimitMiddleware（固定窗口限流）消费 ----
    'enabled' => true,

    'rules' => [
        '/api/auth/login' => ['limit' => 10, 'window' => 60],
        '/api/auth/change-password' => ['limit' => 10, 'window' => 60],
    ],

    'default' => ['limit' => 120, 'window' => 60],
];
