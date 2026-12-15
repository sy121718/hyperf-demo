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

namespace HyperfTest\Cases\Unit\Common\Model;

use App\Common\Utils\Model\TreeBuilder;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 树构建：正常嵌套不变；环组件与孤儿节点不再静默丢失.
 * @internal
 */
#[Internal]
#[CoversNothing]
class TreeBuilderTest extends TestCase
{
    /**
     * 正常父子数据：嵌套结构保持不变，不追加任何节点.
     */
    public function testNormalTreeUnchanged(): void
    {
        $items = [
            ['id' => 1, 'parent_id' => 0],
            ['id' => 2, 'parent_id' => 1],
            ['id' => 3, 'parent_id' => 2],
        ];

        $tree = TreeBuilder::build($items);

        $this->assertCount(1, $tree);
        $this->assertSame(1, $tree[0]['id']);
        $this->assertSame(2, $tree[0]['children'][0]['id']);
        $this->assertSame(3, $tree[0]['children'][0]['children'][0]['id']);
    }

    /**
     * 环组件（2→3→2）从根不可达：平铺追加，不再丢失.
     */
    public function testCycleComponentAppendedNotLost(): void
    {
        $items = [
            ['id' => 1, 'parent_id' => 0],
            ['id' => 2, 'parent_id' => 3],
            ['id' => 3, 'parent_id' => 2],
        ];

        $tree = TreeBuilder::build($items);

        $ids = array_column($tree, 'id');
        $this->assertContains(1, $ids);
        $this->assertContains(2, $ids);
        $this->assertContains(3, $ids);
        $this->assertCount(3, $tree);
    }

    /**
     * 自环（parent_id 指向自身）：单独成环也追加，不丢失.
     */
    public function testSelfLoopAppended(): void
    {
        $items = [
            ['id' => 5, 'parent_id' => 5],
        ];

        $tree = TreeBuilder::build($items);

        $this->assertCount(1, $tree);
        $this->assertSame(5, $tree[0]['id']);
    }

    /**
     * 真实根与孤儿父 ID 并存时，孤儿子节点平铺追加.
     */
    public function testOrphanAlongsideRealRootAppended(): void
    {
        $items = [
            ['id' => 1, 'parent_id' => 0],
            ['id' => 2, 'parent_id' => 1],
            ['id' => 9, 'parent_id' => 99],  // 99 不存在
        ];

        $tree = TreeBuilder::build($items);

        $topIds = array_column($tree, 'id');
        $this->assertContains(1, $topIds);
        $this->assertContains(9, $topIds);
        // 正常根的子树不受影响
        $this->assertSame(2, $tree[0]['children'][0]['id']);
    }

    /**
     * 空输入返回空树.
     */
    public function testEmptyItems(): void
    {
        $this->assertSame([], TreeBuilder::build([]));
    }
}
