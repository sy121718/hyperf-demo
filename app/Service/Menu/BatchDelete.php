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

class BatchDelete
{
    public function __construct(
        protected SysMenuModel $menuModel,
    ) {
    }

    public function handle(MenuRequest $request): int
    {
        $ids = $request->ids ?? [];
        empty($ids) && paramError('请选择要删除的菜单');

        Db::beginTransaction();
        try {
            $deletedCount = 0;
            foreach ($ids as $id) {
                $menu = $this->menuModel->find($id);
                if (! $menu) {
                    continue;
                }

                $isDirectory = ($menu->type === 'directory' || $menu->type === 0);
                if ($isDirectory) {
                    $this->menuModel->where('parent_id', $id)->update(['parent_id' => 0]);
                    $deletedCount += $this->menuModel->where('id', $id)->delete();
                } else {
                    $menuIds = DescendantCollector::withSelf($this->menuModel, (int) $id);
                    $deletedCount += $this->menuModel->whereIn('id', $menuIds)->delete();
                }
            }

            Db::commit();
            // 菜单变更不影响任何人的权限码集合，无需清 PERM_CODES
            CacheKeys::flushMenuRelated();
            return $deletedCount;
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }
}
