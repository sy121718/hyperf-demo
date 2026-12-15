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

use App\Common\CacheKeys;
use App\Common\Utils\Model\DescendantCollector;
use App\Dto\Permission\PermissionRequest;
use App\Model\Rbac\SysPermissionDictModel;
use Hyperf\DbConnection\Db;
use Throwable;

class BatchDelete
{
    public function __construct(
        protected SysPermissionDictModel $permissionModel,
    ) {
    }

    public function handle(PermissionRequest $request): int
    {
        $isSuperAdmin = currentUser('is_admin') == 1;
        if (! $isSuperAdmin) {
            paramError('只有超级管理员可以批量删除权限', 403);
        }

        $ids = $request->ids ?? [];
        empty($ids) && paramError('权限ID不能为空');

        Db::beginTransaction();
        try {
            $deletedCount = 0;
            $allDeletedIds = [];

            foreach ($ids as $id) {
                $permission = $this->permissionModel->find($id);
                if (! $permission) {
                    continue;
                }

                $permIds = DescendantCollector::withSelf($this->permissionModel, (int) $id);
                $allDeletedIds = array_merge($allDeletedIds, $permIds);

                $deletedCount += $this->permissionModel->whereIn('id', $permIds)->delete();
            }

            Db::commit();
            CacheKeys::flush(CacheKeys::PERM_OPTIONS, CacheKeys::PERM_TREE, CacheKeys::PERM_API, CacheKeys::PERM_CODES, CacheKeys::MENU_USER, CacheKeys::MENU_SUPER);
            return $deletedCount;
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }
}
