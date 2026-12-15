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

namespace App\Service\Role;

use App\Common\CacheKeys;
use App\Dto\Role\RoleRequest;
use App\Model\Rbac\SysRoleModel;

class Update
{
    public function __construct(
        protected SysRoleModel $roleModel,
    ) {
    }

    public function handle(RoleRequest $request): array
    {
        $id = (int) $request->id;
        $role = $this->roleModel->findOrNotFound($id, '角色');

        if ($request->role_code && $request->role_code !== $role->role_code) {
            ! $this->roleModel->isFieldUnique(['role_code' => $request->role_code], $id)
                && paramError("角色标识 {$request->role_code} 已存在");
        }

        $updateData = $request->toDbArrayFiltered();

        if (isset($updateData['permission_codes'])) {
            $updateData['permission_codes'] = $updateData['permission_codes'] ?: [];
        }

        $role->update($updateData);

        // permission_codes 可能变更：持有该角色的管理员其权限码集合与菜单
        // 过滤结果都会变，连同角色下拉/全量一起失效（收敛到统一矩阵）
        CacheKeys::flushPermissionRelated();

        return $role->fresh()->toArray();
    }
}
