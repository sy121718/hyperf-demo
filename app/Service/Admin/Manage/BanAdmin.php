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

use App\Dto\Admin\AdminRequest;
use App\Model\Admin\SysAdminModel;

class BanAdmin
{
    public function __construct(
        protected SysAdminModel $adminModel,
    ) {
    }

    public function handle(AdminRequest $request): void
    {
        $id = (int) $request->id;
        $admin = $this->adminModel->findOrNotFound($id, '管理员');
        $admin->is_admin === 1 && paramError('超级管理员不能封禁', 403);

        $admin->status = 0;
        $admin->save();
    }
}
