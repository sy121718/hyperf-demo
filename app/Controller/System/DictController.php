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
use App\Dto\Dict\DictRequest;
use App\Dto\Dict\DictResponse;
use App\Service\Dict as DictAction;

class DictController extends AbstractController
{
    public function tree(DictRequest $request): array
    {
        $result = container()->get(DictAction\GetTreeList::class)->handle($request);
        return $this->success(DictResponse::collection($result), '获取成功');
    }

    public function info(DictRequest $request): array
    {
        $result = container()->get(DictAction\GetInfo::class)->handle($request);
        return $this->success(DictResponse::detail($result), '获取成功');
    }

    public function items(DictRequest $request): array
    {
        $result = container()->get(DictAction\GetItems::class)->handle($request);
        return $this->success(DictResponse::items($result), '获取成功');
    }

    public function create(DictRequest $request): array
    {
        $result = container()->get(DictAction\Create::class)->handle($request);
        return $this->success(DictResponse::saved($result), '创建成功');
    }

    public function update(DictRequest $request): array
    {
        $result = container()->get(DictAction\Update::class)->handle($request);
        return $this->success(DictResponse::saved($result), '更新成功');
    }

    public function delete(DictRequest $request): array
    {
        container()->get(DictAction\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }

    public function itemCreate(DictRequest $request): array
    {
        $result = container()->get(DictAction\Item\Create::class)->handle($request);
        return $this->success(DictResponse::saved($result), '创建成功');
    }

    public function itemUpdate(DictRequest $request): array
    {
        $result = container()->get(DictAction\Item\Update::class)->handle($request);
        return $this->success(DictResponse::saved($result), '更新成功');
    }

    public function itemDelete(DictRequest $request): array
    {
        container()->get(DictAction\Item\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }
}
