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

use App\Common\CacheKeys;
use App\Common\Utils\Model\DescendantCollector;
use App\Dto\Menu\MenuRequest;
use App\Model\Rbac\SysMenuModel;
use Hyperf\DbConnection\Db;
use Throwable;

class Delete
{
    public function __construct(
        protected SysMenuModel $menuModel,
    ) {
    }

    public function handle(MenuRequest $request): bool
    {
        $id = (int) $request->id;
        $this->menuModel->findOrNotFound($id, '菜单');

        Db::beginTransaction();
        try {
            $childIds = DescendantCollector::withSelf($this->menuModel, $id);

            $this->menuModel->whereIn('id', $childIds)->delete();

            Db::commit();
            // 菜单变更不影响任何人的权限码集合，无需清 PERM_CODES
            CacheKeys::flushMenuRelated();
            return true;
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }
}
