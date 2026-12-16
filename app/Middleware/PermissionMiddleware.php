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

use App\Common\CacheKeys;
use App\Model\Admin\SysAdminModel;
use App\Model\Rbac\SysPermissionDictModel;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Hyperf\HttpServer\Router\Dispatched;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;

class PermissionMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected HttpResponse $response,
        protected SysPermissionDictModel $permissionModel,
        protected CacheInterface $cache,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = Context::get('auth_user');
        if (! $user) {
            return $this->forbidden('用户未登录');
        }

        if ($user['status'] != 1) {
            return $this->forbidden('账户已被禁用');
        }

        if ($user['is_admin']) {
            return $handler->handle($request);
        }

        $apiPath = $this->resolveApiPath($request);
        $httpMethod = $request->getMethod();

        // 获取接口所需的权限码
        $permCode = $this->getPermCode($httpMethod, $apiPath);
        if ($permCode) {
            // 供 OperationLogMiddleware 作为操作日志的 operation 名，避免二次查库
            Context::set('resolved_perm_code', $permCode);
        }
        if (! $permCode) {
            return $handler->handle($request);
        }

        // 公开权限直接放行
        if ($this->isPublicPerm($permCode)) {
            return $handler->handle($request);
        }

        // 检查用户权限码列表
        if (! $this->hasPermission($user['admin_code'], $permCode)) {
            return $this->forbidden('权限不足，无法访问该资源');
        }

        return $handler->handle($request);
    }

    /**
     * 取用于权限匹配的路由 pattern（已剥掉正则约束）.
     *
     * 必须用路由 pattern 而不是原始 URI：带参路由（如 /api/admin/info/1）的真实路径
     * 与 sys_permission_dict.api_path 里存的 /api/admin/info/{id} 永远不相等，
     * 等值匹配落空后 getPermCode() 返回 null，调用方会当成「无需鉴权」直接放行，
     * 导致全部带参接口对普通管理员敞开。
     *
     * 路由 pattern 带正则约束（/api/admin/info/{id:\d+}），字典里不带，
     * 所以还要剥掉约束部分。
     *
     * 公开静态供 OperationLogMiddleware 复用：操作日志的兜底 operation 名
     * 需要与权限匹配同一种 pattern 形式，按 ID 分组的真实路径会让排行碎片化。
     */
    public static function resolveApiPath(ServerRequestInterface $request): string
    {
        $dispatched = $request->getAttribute(Dispatched::class);

        if ($dispatched instanceof Dispatched && $dispatched->handler !== null) {
            $pattern = $dispatched->handler->route;
            if ($pattern !== '') {
                return (string) preg_replace('/\{(\w+)(?::[^}]+)?\}/', '{$1}', $pattern);
            }
        }

        return '/' . ltrim($request->getUri()->getPath(), '/');
    }

    private function getPermCode(string $httpMethod, string $apiPath): ?string
    {
        $cacheKey = CacheKeys::permApi($httpMethod, $apiPath);
        $cached = $this->cache->get($cacheKey);

        if ($cached !== null) {
            return $cached ?: null;
        }

        $perm = $this->permissionModel
            ->where('api_path', $apiPath)
            ->where('http_method', $httpMethod)
            ->where('status', 1)
            ->first(['perm_code', 'is_public']);

        $permCode = $perm?->perm_code;

        if (! $permCode) {
            // 字典未登记的路由默认放行（fail-open）：登记错 api_path 会让接口
            // 静默敞开，这里打告警让遗漏可见。未命中结果已写缓存，
            // 同一路由在 TTL 内最多告警一次。
            $this->logger->warning(sprintf('权限字典未登记路由，默认放行: %s %s', $httpMethod, $apiPath));
        }

        $this->cache->set($cacheKey, $permCode ?: '', CacheKeys::TTL_MEDIUM);

        return $permCode ?: null;
    }

    private function isPublicPerm(string $permCode): bool
    {
        $cacheKey = CacheKeys::permApi('PUBLIC', $permCode);
        $cached = $this->cache->get($cacheKey);

        if ($cached !== null) {
            return (bool) $cached;
        }

        $isPublic = (bool) $this->permissionModel
            ->where('perm_code', $permCode)
            ->where('is_public', 1)
            ->exists();

        $this->cache->set($cacheKey, $isPublic, CacheKeys::TTL_MEDIUM);

        return $isPublic;
    }

    private function hasPermission(string $adminCode, string $permCode): bool
    {
        // 权限码解析与缓存收敛到 SysAdminModel，Gate 共用同一份 perm:codes 缓存
        $codes = SysAdminModel::cachedPermissionCodes($adminCode, $this->cache);

        return in_array($permCode, $codes, true);
    }

    private function forbidden(string $message): ResponseInterface
    {
        // 真实 403：调用方按 HTTP 状态走错误分支
        return $this->response->json([
            'success' => false,
            'code' => 403,
            'message' => $message,
            'data' => null,
        ])->withStatus(403);
    }
}
