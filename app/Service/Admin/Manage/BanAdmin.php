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

class BanAdmin
{
    public function __construct(
        protected SysAdminModel $adminModel,
        protected SysAdminSessionsModel $sessionsModel,
        protected CacheInterface $cache,
    ) {
    }

    public function handle(AdminRequest $request): void
    {
        $id = (int) $request->id;
        $admin = $this->adminModel->findOrNotFound($id, '管理员');
        $admin->is_admin === 1 && paramError('超级管理员不能封禁', 403);

        // 封禁只改 sys_admin.status，会话保持原状以便解封后恢复；
        // 但要失效会话缓存快照，否则 JwtAuthMiddleware 最长 300 秒
        // 仍按封禁前的 status=1 放行，封禁形同延迟生效
        $tokens = $this->sessionsModel
            ->where('admin_id', $id)
            ->where('status', 1)
            ->pluck('jwt_token');

        $admin->status = 0;
        $admin->save();

        foreach ($tokens as $token) {
            if (! empty($token)) {
                $this->cache->delete(CacheKeys::authSession($token));
            }
        }
    }
}
