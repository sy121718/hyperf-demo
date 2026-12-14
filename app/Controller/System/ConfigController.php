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

namespace App\Controller\System;

use App\Controller\AbstractController;
use App\Dto\Config\ConfigRequest;
use App\Dto\Config\ConfigResponse;
use App\Service\Config as ConfigAction;

class ConfigController extends AbstractController
{
    public function list(ConfigRequest $request): array
    {
        $result = container()->get(ConfigAction\GetList::class)->handle($request);
        return $this->success(ConfigResponse::page($result), '获取成功');
    }

    public function info(ConfigRequest $request): array
    {
        $result = container()->get(ConfigAction\GetInfo::class)->handle($request);
        return $this->success(ConfigResponse::detail($result), '获取成功');
    }

    public function create(ConfigRequest $request): array
    {
        $result = container()->get(ConfigAction\Create::class)->handle($request);
        return $this->success(ConfigResponse::saved($result), '创建成功');
    }

    public function update(ConfigRequest $request): array
    {
        $result = container()->get(ConfigAction\Update::class)->handle($request);
        return $this->success(ConfigResponse::saved($result), '更新成功');
    }

    public function delete(ConfigRequest $request): array
    {
        container()->get(ConfigAction\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }
}
