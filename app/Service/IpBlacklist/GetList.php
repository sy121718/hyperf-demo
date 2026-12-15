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

namespace App\Service\IpBlacklist;

use App\Dto\IpBlacklist\IpBlacklistRequest;
use App\Model\System\IpBlacklistModel;

class GetList
{
    public function __construct(
        protected IpBlacklistModel $model,
    ) {
    }

    public function handle(IpBlacklistRequest $request): mixed
    {
        return $this->model
            ->when($request->ip_address, fn ($q, $v) => $q->where('ip_address', 'like', "%{$v}%"))
            ->when($request->error_type !== null, fn ($q) => $q->where('error_type', $request->error_type))
            ->when($request->status !== null, fn ($q) => $q->where('status', $request->status))
            ->when($request->start_date, fn ($q, $v) => $q->where('banned_time', '>=', $v))
            // banned_time 为 DATETIME(3)：end_date 只给日期时补到当天 .999，
            // 否则 '<= 2026-12-15' 会被解析成 00:00:00.000，漏掉当天封禁的记录
            ->when($request->end_date, fn ($q, $v) => $q->where(
                'banned_time',
                '<=',
                strlen($v) <= 10 ? $v . ' 23:59:59.999' : $v
            ))
            ->orderByDesc('banned_time')
            ->paginate($request->pageSize(), ['*'], 'page', $request->pageNumber());
    }
}
