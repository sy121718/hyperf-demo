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
use App\Dto\Permission\PermissionRequest;
use App\Dto\Permission\PermissionResponse;
use App\Service\Permission as PermissionAction;

class PermissionController extends AbstractController
{
    public function tree(PermissionRequest $request): array
    {
        $result = container()->get(PermissionAction\GetTreeList::class)->handle($request);
        return $this->success(PermissionResponse::collection($result), '获取成功');
    }

    public function create(PermissionRequest $request): array
    {
        $result = container()->get(PermissionAction\Create::class)->handle($request);
        return $this->success(PermissionResponse::saved($result), '创建成功');
    }

    public function update(PermissionRequest $request): array
    {
        $result = container()->get(PermissionAction\Update::class)->handle($request);
        return $this->success(PermissionResponse::saved($result), '更新成功');
    }

    public function delete(PermissionRequest $request): array
    {
        container()->get(PermissionAction\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }

    public function info(PermissionRequest $request): array
    {
        $result = container()->get(PermissionAction\GetInfo::class)->handle($request);
        return $this->success(PermissionResponse::detail($result), '获取成功');
    }

    public function options(): array
    {
        $result = container()->get(PermissionAction\GetOptions::class)->handle();
        return $this->success(PermissionResponse::options($result), '获取成功');
    }

    public function batchDelete(PermissionRequest $request): array
    {
        $result = container()->get(PermissionAction\BatchDelete::class)->handle($request);
        return $this->success(PermissionResponse::batchDeleted($result), '批量删除成功');
    }

    public function batchCreate(PermissionRequest $request): array
    {
        $items = array_map(
            static fn (array $item) => PermissionRequest::fromArray($item),
            $request->items ?? []
        );

        $result = container()->get(PermissionAction\BatchCreate::class)->handle($items);
        return $this->success(PermissionResponse::batchCreated($result), '批量创建成功');
    }

    public function batchUpdate(PermissionRequest $request): array
    {
        $items = array_map(
            static fn (array $item) => PermissionRequest::fromArray($item),
            $request->items ?? []
        );

        $result = container()->get(PermissionAction\BatchUpdate::class)->handle($items);
        return $this->success(PermissionResponse::batchUpdated($result), '批量更新成功');
    }
}
