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

use Hyperf\Context\Context;
use Hyperf\Contract\ConfigInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class CorsMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected ConfigInterface $config,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // 带凭证的请求按规范不允许通配符 *，浏览器会直接拒收响应；
        // 无条件回显任意 Origin 又等于让任何站点带着凭证读响应，
        // 因此只对白名单内的 Origin 回显（config/autoload/cors.php）。
        // 无 Origin（同源/工具请求）保持 *，CORS 头对其本就不生效。
        $origin = $request->getHeaderLine('Origin');
        $allowed = (array) $this->config->get('cors.allowed_origins', []);

        $response = Context::get(ResponseInterface::class);
        $response = $response
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withHeader('Access-Control-Allow-Headers', 'DNT,Keep-Alive,User-Agent,Cache-Control,Content-Type,Authorization,X-Requested-With')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS')
            ->withHeader('Access-Control-Expose-Headers', 'New-Token, New-Token-Expires-In');

        if ($origin === '') {
            $response = $response->withHeader('Access-Control-Allow-Origin', '*');
        } elseif (in_array($origin, $allowed, true)) {
            // 回显具体 Origin 时必须带 Vary: Origin，否则共享缓存
            // 会把 A 站的响应头发给 B 站
            $response = $response
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Vary', 'Origin');
        }
        // 白名单外的 Origin 不下发 ACAO 头，浏览器拦截跨域读取

        Context::set(ResponseInterface::class, $response);

        if ($request->getMethod() === 'OPTIONS') {
            return $response;
        }

        return $handler->handle($request);
    }
}
