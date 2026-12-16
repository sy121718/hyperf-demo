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

class ForceLogout
{
    public function __construct(
        protected SysAdminModel $adminModel,
        protected SysAdminSessionsModel $sessionsModel,
        protected CacheInterface $cache,
    ) {
    }

    public function handle(AdminRequest $request): void
    {
        $adminId = (int) $request->admin_id;
        $sessionId = (int) $request->session_id;

        $admin = $this->adminModel->findOrNotFound($adminId, '管理员');

        $query = $this->sessionsModel->where('admin_id', $adminId);

        if ($sessionId > 0) {
            $query->where('id', $sessionId);
        }

        // 先取出会话再按 id 更新，同步失效会话缓存快照，
        // 否则 JwtAuthMiddleware 最长 300 秒仍按强退前的状态放行
        $sessions = $query->get(['id', 'token_hash']);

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
