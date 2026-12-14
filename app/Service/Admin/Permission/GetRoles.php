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

namespace App\Service\Admin\Permission;

use App\Dto\Admin\AdminRequest;
use App\Model\Admin\SysAdminModel;

class GetRoles
{
    public function __construct(
        protected SysAdminModel $adminModel,
    ) {
    }

    public function handle(AdminRequest $request): array
    {
        $id = (int) $request->id;
        $admin = $this->adminModel->findOrNotFound($id, '管理员', ['roles']);

        $roles = $admin->roles->toArray();

        return [
            'admin_id' => $id,
            'roles' => $roles,
        ];
    }
}
