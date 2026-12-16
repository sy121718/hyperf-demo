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

use App\Service\IpBlacklist\CheckIp;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * IP 黑名单中间件：被封禁的 IP 在一切业务逻辑之前直接 403.
 *
 * CheckIp::isBanned 此前零调用方，封禁只进不出——拉黑了也照常放行。
 * 挂在 API 路由组最前面（含登录），封禁期间连登录接口都进不来。
 *
 * 判定走 biz:ip:ban:{ip} 缓存（TTL_SHORT），Ban/Unban 变更时主动失效，
 * 每个请求最多一次 Redis GET。
 */
class IpBlacklistMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected HttpResponse $response,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (CheckIp::isBanned(clientIp($request))) {
            // 真实 403：调用方按 HTTP 状态走错误分支
            return $this->response->json([
                'success' => false,
                'code' => 403,
                'message' => 'IP 已被封禁，暂时无法访问',
                'data' => null,
            ])->withStatus(403);
        }

        return $handler->handle($request);
    }
}
