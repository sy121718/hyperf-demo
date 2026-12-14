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
use App\Model\Rbac\SysMenuModel;
use App\Model\Rbac\SysRoleModel;

class AssignMenus
{
    public function __construct(
        protected SysRoleModel $roleModel,
        protected SysMenuModel $menuModel,
    ) {
    }

    public function handle(RoleRequest $request): array
    {
        $roleCode = (string) $request->role_code;
        $menuIds = $request->menu_ids ?? [];

        ! empty($roleCode) || paramError('角色标识不能为空');

        $role = $this->roleModel->firstOrNotFound(['role_code' => $roleCode], '角色');

        // 获取菜单的 permission_code（目录类型没有 permission_code）
        $permissionCodes = [];
        if (! empty($menuIds)) {
            $menus = $this->menuModel->whereIn('id', $menuIds)->get();
            foreach ($menus as $menu) {
                if (! empty($menu->permission_code)) {
                    $permissionCodes[] = $menu->permission_code;
                }
            }
        }

        // 去重
        $permissionCodes = array_unique($permissionCodes);

        // 模型已配 'array' cast，无需手动 json_encode
        $role->update(['permission_codes' => $permissionCodes]);

        CacheKeys::flushPermissionRelated();

        return ['role_code' => $roleCode, 'menu_ids' => $menuIds, 'permission_codes' => $permissionCodes];
    }
}
