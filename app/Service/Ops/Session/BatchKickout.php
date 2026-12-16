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

namespace App\Service\Ops\Session;

use App\Common\CacheKeys;
use App\Dto\Session\SessionRequest;
use App\Model\Admin\SysAdminSessionsModel;
use Psr\SimpleCache\CacheInterface;

class BatchKickout
{
    public function __construct(
        protected SysAdminSessionsModel $sessionModel,
        protected CacheInterface $cache,
    ) {
    }

    public function handle(SessionRequest $request): int
    {
        $ids = $request->ids ?? [];
        if ($ids === []) {
            return 0;
        }

        // 只取启用中的会话：批量 UPDATE 前需要知道哪些行活跃、要清哪些 token 缓存
        $sessions = $this->sessionModel->whereIn('id', $ids)->where('status', 1)->get();
        if ($sessions->isEmpty()) {
            return 0;
        }

        $cacheKeys = [];
        foreach ($sessions as $session) {
            if (! empty($session->token_hash)) {
                $cacheKeys[] = CacheKeys::authSession($session->token_hash);
            }
        }

        // 一条 UPDATE 替代逐行 save；where status=1 保证返回数是真正被踢的行数，
        // 并发重复踢不会多计
        $count = $this->sessionModel
            ->whereIn('id', $sessions->pluck('id')->all())
            ->where('status', 1)
            ->update(['status' => 0]);

        if ($cacheKeys !== []) {
            $this->cache->deleteMultiple($cacheKeys);
        }

        return $count;
    }
}
