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
 * CORS 白名单.
 *
 * 中间件带 Allow-Credentials: true，此时浏览器不接受通配符 *，
 * 也不能无条件回显任意 Origin——否则任何站点都能带着用户凭证
 * （Authorization / cookie）发起跨域请求并读取响应。只有列表内的
 * Origin 才回显，其余不下发 Access-Control-Allow-Origin，由浏览器
 * 自行拦截。无 Origin 的请求（同源 / curl 等工具）不受影响。
 *
 * 前后端同域部署（本项目默认形态：/admin 与 /api 同走 9501）时
 * 列表可以为空；前端独立域名部署时把地址加进 CORS_ALLOWED_ORIGINS，
 * 多个用逗号分隔，如 https://admin.example.com,https://www.example.com。
 */
return [
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
    ), fn (string $origin): bool => $origin !== '')),
];
