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

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 安全响应头.
 *
 * 全量响应统一加三件套：
 * - X-Content-Type-Options: 禁止浏览器猜类型，杜绝「JSON 当 HTML 渲染」类 XSS；
 * - X-Frame-Options: 只允许同源嵌套，防点击劫持（两站点均为同源部署）；
 * - Referrer-Policy: 跨站只带 origin，不带完整路径，避免查询参数里的敏感信息外泄。
 *
 * HTML 响应（两站点 SPA 入口）额外下发 CSP。两站点入口均无内联脚本、
 * 资源全部同源，因此 script-src 不需要 unsafe-inline；style-src 保留
 * unsafe-inline 是因为 shadcn/Radix 运行时会写内联 style 属性。
 * 若后续构建引入内联脚本或外部 CDN 资源，需同步放宽对应指令。
 */
class SecurityHeadersMiddleware implements MiddlewareInterface
{
    private const CSP = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline';"
        . " img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self';"
        . " frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'";

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'SAMEORIGIN')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // CSP 只给 HTML：JSON/二进制响应加了无意义，还可能干扰下载场景
        if (str_contains($response->getHeaderLine('Content-Type'), 'text/html')) {
            $response = $response->withHeader('Content-Security-Policy', self::CSP);
        }

        return $response;
    }
}
