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

class TreeBuilder
{
    public static function build(array $items, ?int $parentId = null, string $parentColumn = 'parent_id'): array
    {
        if (empty($items)) {
            return [];
        }

        // 根选择会把 $parentId 从 null 重赋值，顶层判定必须先取好
        $isTopLevel = $parentId === null;

        if ($parentId === null) {
            $allIds = array_column($items, 'id');
            $rootParentIds = [];
            foreach ($items as $item) {
                $itemParentId = $item[$parentColumn] ?? 0;
                if ($itemParentId == 0 || ! in_array($itemParentId, $allIds)) {
                    $rootParentIds[] = $itemParentId;
                }
            }
            $parentId = ! empty($rootParentIds) ? min($rootParentIds) : 0;
        }

        $tree = [];
        foreach ($items as $item) {
            if ($item[$parentColumn] == $parentId) {
                $children = static::build($items, $item['id'], $parentColumn);
                if (! empty($children)) {
                    $item['children'] = $children;
                }
                $tree[] = $item;
            }
        }

        // 仅顶层做兜底：脏数据里的环组件（A→B→A）与真实根并存的孤儿节点
        // 都从任何根不可达，原实现会静默丢弃。把未落位的节点平铺追加在
        // 末尾，前端至少能看到全部数据，而不是莫名其妙少几行。
        if ($isTopLevel) {
            $placed = [];
            self::collectPlacedIds($tree, $placed);
            foreach ($items as $item) {
                if (! in_array($item['id'] ?? null, $placed, true)) {
                    $tree[] = $item;
                }
            }
        }

        return $tree;
    }

    /**
     * 递归收集已落位节点的全部 ID.
     *
     * @param array<int, array<string, mixed>> $nodes
     * @param array<int, mixed> $placed
     */
    private static function collectPlacedIds(array $nodes, array &$placed): void
    {
        foreach ($nodes as $node) {
            $placed[] = $node['id'] ?? null;
            if (! empty($node['children'])) {
                self::collectPlacedIds($node['children'], $placed);
            }
        }
    }
}
