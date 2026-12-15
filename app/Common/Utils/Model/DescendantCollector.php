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

namespace App\Common\Utils\Model;

use Hyperf\Database\Model\Model;

/**
 * 子孙节点收集器.
 *
 * 菜单 / 权限字典的删除都要把整棵子树一并删掉。原实现按
 * `where('parent_id')->pluck()` 逐层递归，每个节点触发一次查询（N+1）。
 * 这里改为单次查询全表的 id + parent_id 两列，在内存里建父→子映射后
 * 广度优先收集，查询次数恒为 1。两类表都是几十到几百行的小表，
 * 全表两列查询的代价可以忽略。
 */
class DescendantCollector
{
    /**
     * 收集节点自身及全部子孙的 ID.
     *
     * 脏数据成环（A 的子孙里出现 A）不会死循环：
     * visited 集合保证每个节点只入队一次。
     *
     * @param Model $model 模型实例；全局作用域（如 SoftDeletes）照常生效
     * @param int $rootId 根节点 ID
     * @param string $parentColumn 父级列名，默认 parent_id
     * @return array<int, int> 根 ID 在前，子孙按广度优先顺序跟在后面
     */
    public static function withSelf(Model $model, int $rootId, string $parentColumn = 'parent_id'): array
    {
        $rows = $model->newQuery()->get(['id', $parentColumn]);

        // 内存建父→子映射
        $childrenMap = [];
        foreach ($rows as $row) {
            $childrenMap[(int) $row->{$parentColumn}][] = (int) $row->id;
        }

        // 广度优先收集，visited 防环
        $ids = [$rootId];
        $visited = [$rootId => true];
        $queue = [$rootId];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenMap[$current] ?? [] as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }

        return $ids;
    }
}
