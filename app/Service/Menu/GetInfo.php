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

namespace App\Service\Menu;

use App\Dto\Menu\MenuRequest;
use App\Model\Rbac\SysMenuModel;

class GetInfo
{
    public function __construct(
        protected SysMenuModel $menuModel,
    ) {
    }

    public function handle(MenuRequest $request): array
    {
        $id = (int) $request->id;
        $menu = $this->menuModel->findOrNotFound($id, '菜单');

        return $menu->toArray();
    }
}
