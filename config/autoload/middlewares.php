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
use App\Middleware\CorsMiddleware;
use App\Middleware\FrontendMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\StaticAssetMiddleware;
use Hyperf\Validation\Middleware\ValidationMiddleware;

return [
    'http' => [
        // 最外层：无论响应来自 SPA 入口、API 还是内层中间件的提前返回，都带上安全头
        SecurityHeadersMiddleware::class,
        // /assets/、/admin/assets/、/uploads/ 直出并下发缓存头（替代 Swoole 静态直出）
        StaticAssetMiddleware::class,
        FrontendMiddleware::class,
        // 必须启用：FormRequest/DTO 的 validateResolved() 依赖它触发，
        // 否则 required 等“字段缺失”规则永远不会生效
        ValidationMiddleware::class,
        CorsMiddleware::class,
        // 最内层：429 响应向外仍会被 Cors 与 SecurityHeaders 包装，
        // 跨域请求也能拿到完整错误体
        RateLimitMiddleware::class,
    ],
];
