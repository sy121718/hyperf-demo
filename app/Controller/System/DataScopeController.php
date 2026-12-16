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
use App\Dto\DataScope\DataScopeRequest;
use App\Dto\DataScope\DataScopeResponse;
use App\Service\DataScope as DataScopeAction;

class DataScopeController extends AbstractController
{
    public function list(DataScopeRequest $request): array
    {
        $result = container()->get(DataScopeAction\GetList::class)->handle($request);
        return $this->success(DataScopeResponse::page($result), '获取成功');
    }

    public function tables(): array
    {
        $result = container()->get(DataScopeAction\Tables::class)->handle();
        return $this->success(DataScopeResponse::tables($result), '获取成功');
    }

    public function info(DataScopeRequest $request): array
    {
        $result = container()->get(DataScopeAction\GetInfo::class)->handle($request);
        return $this->success(DataScopeResponse::detail($result), '获取成功');
    }

    public function create(DataScopeRequest $request): array
    {
        $result = container()->get(DataScopeAction\Create::class)->handle($request);
        return $this->success(DataScopeResponse::saved($result), '创建成功');
    }

    public function update(DataScopeRequest $request): array
    {
        $result = container()->get(DataScopeAction\Update::class)->handle($request);
        return $this->success(DataScopeResponse::saved($result), '更新成功');
    }

    public function delete(DataScopeRequest $request): array
    {
        container()->get(DataScopeAction\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }
}
