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

namespace App\Service\Admin\Manage;

use App\Common\CacheKeys;
use App\Dto\Admin\AdminRequest;
use App\Model\Admin\SysAdminModel;
use App\Model\Admin\SysAdminSessionsModel;
use Psr\SimpleCache\CacheInterface;

class KickUser
{
    public function __construct(
        protected SysAdminModel $adminModel,
        protected SysAdminSessionsModel $sessionsModel,
        protected CacheInterface $cache,
    ) {
    }

    public function handle(AdminRequest $request): void
    {
        $userId = (int) $request->id;
        $admin = $this->adminModel->findOrNotFound($userId, '用户');

        // 先取出活跃会话再按 id 更新，保证踢人集合与缓存失效集合一致；
        // JwtAuthMiddleware 缓存会话快照 300 秒，不删缓存被踢用户最长 5 分钟照常通行
        $sessions = $this->sessionsModel
            ->where('admin_id', $userId)
            ->where('status', 1)
            ->get(['id', 'token_hash']);

        if ($sessions->isEmpty()) {
            return;
        }

        $this->sessionsModel->whereIn('id', $sessions->pluck('id')->all())->update(['status' => 0]);

        foreach ($sessions as $session) {
            if (! empty($session->token_hash)) {
                $this->cache->delete(CacheKeys::authSession($session->token_hash));
            }
        }
    }
}
