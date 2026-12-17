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

namespace HyperfTest\Cases\Unit\Service\Dict;

use App\Dto\Dict\DictRequest;
use App\Exception\BusinessException;
use App\Model\System\SysDictItemModel;
use App\Model\System\SysDictModel;
use App\Service\Dict\Item\Create;
use App\Service\Dict\Item\Delete;
use App\Service\Dict\Item\Update;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Builder;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use Psr\SimpleCache\CacheInterface;

/**
 * 字典项增删改.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class DictItemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Context::set('auth_user', ['id' => 1, 'username' => 'admin', 'is_admin' => 1]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    public function testCreateWritesDictIdAndOperator(): void
    {
        // dict_id 是虚拟字段，toDbArray() 会把它剔掉，必须由 Action 自己补回去；
        // create_by 同理，取自当前登录用户而不是请求体
        $captured = null;

        $dictModel = Mockery::mock(SysDictModel::class);
        $dictModel->shouldReceive('findOrNotFound')->once()->with(7, '字典')
            ->andReturn(Mockery::mock(SysDictModel::class)->makePartial());

        $itemModel = Mockery::mock(SysDictItemModel::class);
        $itemModel->shouldReceive('where')->with('dict_id', 7)->andReturn($this->builder(false));
        $itemModel->shouldReceive('create')->once()->withArgs(
            static function (array $data) use (&$captured): bool {
                $captured = $data;
                return true;
            }
        )->andReturn($this->itemRecord());

        $result = (new Create($dictModel, $itemModel))->handle(DictRequest::fromArray([
            'dict_id' => 7,
            'item_label' => '男',
            'item_value' => '1',
        ]));

        $this->assertSame(7, $captured['dict_id']);
        $this->assertSame(1, $captured['create_by']);
        $this->assertSame('男', $captured['item_label']);
        $this->assertArrayNotHasKey('status', $captured, '未提交 status 时不应凭空写出');
        $this->assertSame(21, $result['id']);
    }

    public function testCreateRejectsDuplicateValueWithinSameDict(): void
    {
        // item_value 是前端取值的键，同字典内重复会让下拉出现两个同值选项
        $dictModel = Mockery::mock(SysDictModel::class);
        $dictModel->shouldReceive('findOrNotFound')
            ->andReturn(Mockery::mock(SysDictModel::class)->makePartial());

        $itemModel = Mockery::mock(SysDictItemModel::class);
        $itemModel->shouldReceive('where')->andReturn($this->builder(true));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('该字典下已存在相同的值');

        (new Create($dictModel, $itemModel))->handle(DictRequest::fromArray([
            'dict_id' => 7, 'item_label' => '男', 'item_value' => '1',
        ]));
    }

    public function testCreateRejectsMissingDictId(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('字典ID不能为空');

        (new Create(
            Mockery::mock(SysDictModel::class),
            Mockery::mock(SysDictItemModel::class),
        ))->handle(DictRequest::fromArray([
            'item_label' => '男', 'item_value' => '1',
        ]));
    }

    public function testUpdateSkipsUniquenessCheckWhenValueUnchanged(): void
    {
        // 只改显示名时不该触发重名检查——否则「值没变」也会被判成重复
        $item = Mockery::mock(SysDictItemModel::class)->makePartial();
        $item->id = 21;
        $item->dict_id = 7;
        $item->item_value = '1';
        $item->shouldReceive('update')->once()->with(['item_label' => '男性'])->andReturn(true);
        $item->shouldReceive('fresh')->andReturnSelf();
        $item->shouldReceive('toArray')->andReturn(['id' => 21, 'item_label' => '男性']);

        $itemModel = Mockery::mock(SysDictItemModel::class);
        $itemModel->shouldReceive('findOrNotFound')->once()->with(21, '字典项')->andReturn($item);
        // 值没变就不该再查一次重名
        $itemModel->shouldNotReceive('where');

        $result = (new Update($itemModel))->handle(DictRequest::fromArray([
            'id' => 21, 'item_label' => '男性',
        ]));

        $this->assertSame(21, $result['id']);
    }

    public function testUpdateRejectsValueTakenByAnotherItem(): void
    {
        $item = Mockery::mock(SysDictItemModel::class)->makePartial();
        $item->id = 21;
        $item->dict_id = 7;
        $item->item_value = '1';

        $itemModel = Mockery::mock(SysDictItemModel::class);
        $itemModel->shouldReceive('findOrNotFound')->andReturn($item);
        $itemModel->shouldReceive('where')->with('dict_id', 7)->andReturn($this->builder(true));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('该字典下已存在相同的值');

        (new Update($itemModel))->handle(DictRequest::fromArray([
            'id' => 21, 'item_value' => '2',
        ]));
    }

    public function testDeleteFlushesBothCaches(): void
    {
        // 字典树里嵌着 items，字典项缓存里也有一份；只清一个会让页面与下拉不一致
        $item = Mockery::mock(SysDictItemModel::class)->makePartial();
        $item->id = 21;
        $item->dict_id = 7;
        $item->shouldReceive('delete')->once()->andReturn(true);

        $itemModel = Mockery::mock(SysDictItemModel::class);
        $itemModel->shouldReceive('findOrNotFound')->once()->with(21, '字典项')->andReturn($item);

        // CacheKeys::flush 是静态方法，缓存实例从容器取，必须注册进容器才拦得住
        /** @var CacheInterface|MockInterface $cache */
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('deleteMultiple')->once()->withArgs(
            static fn (array $keys): bool => $keys === ['biz:dict:tree', 'biz:dict:items:7']
        )->andReturn(true);
        $this->instance(CacheInterface::class, $cache);

        $this->assertTrue((new Delete($itemModel))->handle(DictRequest::fromArray(['id' => 21])));
    }

    /**
     * 造一个「链式 where 之后直接 exists」的查询构造器.
     */
    private function builder(bool $exists): Builder|MockInterface
    {
        /** @var Builder|MockInterface $builder */
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->andReturnSelf();
        $builder->shouldReceive('exists')->once()->andReturn($exists);

        return $builder;
    }

    private function itemRecord(): MockInterface|SysDictItemModel
    {
        /** @var MockInterface|SysDictItemModel $item */
        $item = Mockery::mock(SysDictItemModel::class)->makePartial();
        $item->id = 21;
        $item->shouldReceive('toArray')->andReturn(['id' => 21]);

        return $item;
    }
}
