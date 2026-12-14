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

namespace App\Service\Permission;

use App\Dto\Permission\PermissionRequest;
use App\Model\Rbac\SysPermissionDictModel;

class GetInfo
{
    public function __construct(
        protected SysPermissionDictModel $permissionModel,
    ) {
    }

    public function handle(PermissionRequest $request): array
    {
        $id = (int) $request->id;
        $permission = $this->permissionModel->findOrNotFound($id, '权限');

        return $permission->toArray();
    }
}
