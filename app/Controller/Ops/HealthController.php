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

namespace App\Controller\Ops;

use App\Controller\AbstractController;
use App\Dto\Health\HealthRequest;
use App\Dto\Health\HealthResponse;
use App\Service\Health\Check;

/**
 * 健康检查（公开路由，无需认证）.
 *
 * GET /health          浅检查：进程存活即 ok
 * GET /health?deep=1   深检查：追加 MySQL/Redis 连通性，失败项标 degraded
 *
 * 与全站一致：HTTP 状态恒 200，健康与否看 body 的 data.status。
 */
class HealthController extends AbstractController
{
    public function check(HealthRequest $request): array
    {
        $result = container()->get(Check::class)->handle($request);

        return $this->success(HealthResponse::detail($result), 'ok');
    }
}
