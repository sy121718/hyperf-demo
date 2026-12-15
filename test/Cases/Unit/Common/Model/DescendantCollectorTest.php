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

use App\Common\Utils\Model\DescendantCollector;
use App\Model\Rbac\SysMenuModel;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * 子孙收集器：单次查询 + 内存建图，验证多层展开、环防护与孤立节点排除.
 * @internal
 */
#[Internal]
#[CoversNothing]
class DescendantCollectorTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 无子节点时只返回自身.
     */
    public function testLeafReturnsOnlySelf(): void
    {
        $model = $this->modelWith([
            $this->row(1, 0),
            $this->row(2, 0),
        ]);

        $this->assertSame([1], DescendantCollector::withSelf($model, 1));
    }

    /**
     * 多层子孙全部收集：根在前，子孙广度优先.
     */
    public function testCollectsMultipleLevels(): void
    {
        // 1 → [2, 3]，2 → [4]
        $model = $this->modelWith([
            $this->row(1, 0),
            $this->row(2, 1),
            $this->row(3, 1),
            $this->row(4, 2),
            $this->row(9, 0),
        ]);

        $this->assertSame([1, 2, 3, 4], DescendantCollector::withSelf($model, 1));
    }

    /**
     * 脏数据成环不死循环，环上节点各收集一次.
     */
    public function testCycleDoesNotLoopForever(): void
    {
        // 1 → 2 → 1（环），另有一条正常子级 3 → 1 之外不扩散
        $model = $this->modelWith([
            $this->row(1, 2),
            $this->row(2, 1),
        ]);

        $this->assertSame([1, 2], DescendantCollector::withSelf($model, 1));
    }

    /**
     * 与根无亲缘关系的节点不收集.
     */
    public function testUnrelatedBranchExcluded(): void
    {
        $model = $this->modelWith([
            $this->row(1, 0),
            $this->row(2, 1),
            $this->row(3, 99),
            $this->row(4, 3),
        ]);

        $this->assertSame([1, 2], DescendantCollector::withSelf($model, 1));
    }

    /**
     * 构造一行 id/parent_id 数据.
     */
    private function row(int $id, int $parentId): stdClass
    {
        $row = new stdClass();
        $row->id = $id;
        $row->parent_id = $parentId;
        return $row;
    }

    /**
     * 把行数据装进 mock 模型：newQuery()->get() 返回给定行.
     *
     * @param array<int, stdClass> $rows
     */
    private function modelWith(array $rows): SysMenuModel
    {
        $query = Mockery::mock();
        $query->shouldReceive('get')->once()->with(['id', 'parent_id'])->andReturn($rows);

        $model = Mockery::mock(SysMenuModel::class);
        $model->shouldReceive('newQuery')->once()->andReturn($query);

        return $model;
    }
}
