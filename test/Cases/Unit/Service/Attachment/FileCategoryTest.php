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

namespace HyperfTest\Cases\Unit\Service\Attachment;

use App\Dto\Attachment\FileCategoryRequest;
use App\Exception\BusinessException;
use App\Model\Attachment\SysAttachmentModel;
use App\Model\Attachment\SysFileCategoryModel;
use App\Service\Attachment\Category\Create;
use App\Service\Attachment\Category\Delete;
use App\Service\Attachment\Category\Update;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Builder;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 文件分类增删改.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class FileCategoryTest extends TestCase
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

    public function testCreateNormalizesParentAndDefaults(): void
    {
        // parent_id 未提交时要落成 0（顶级），sort_order / status 未提交时补默认值，
        // 否则入库是 NULL，列表按 sort_order 排序会把它排到最前或最末
        $captured = null;

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('where')->with('category_code', 'product')->andReturn(
            $this->builder(false)
        );
        $categoryModel->shouldReceive('create')->once()->withArgs(
            static function (array $data) use (&$captured): bool {
                $captured = $data;
                return true;
            }
        )->andReturn($this->categoryRecord(9));

        $result = (new Create($categoryModel))->handle(FileCategoryRequest::fromArray([
            'category_name' => '产品资料',
            'category_code' => 'product',
        ]));

        $this->assertSame(0, $captured['parent_id']);
        $this->assertSame(0, $captured['sort_order']);
        $this->assertSame(1, $captured['status']);
        $this->assertSame(1, $captured['create_by']);
        $this->assertSame(9, $result['id']);
    }

    public function testCreateChecksParentExists(): void
    {
        // 上级分类不存在时不能静默落库，否则附件按上级筛分类会查无此行
        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('where')->andReturn($this->builder(false));
        $categoryModel->shouldReceive('findOrNotFound')->once()->with(3, '上级分类')
            ->andThrow(new BusinessException(404, '上级分类不存在'));

        $this->expectException(BusinessException::class);

        (new Create($categoryModel))->handle(FileCategoryRequest::fromArray([
            'category_name' => '子分类',
            'category_code' => 'child',
            'parent_id' => 3,
        ]));
    }

    public function testCreateRejectsDuplicateCode(): void
    {
        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('where')->with('category_code', 'product')->andReturn(
            $this->builder(true)
        );

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('分类编码已存在');

        (new Create($categoryModel))->handle(FileCategoryRequest::fromArray([
            'category_name' => '产品资料',
            'category_code' => 'product',
        ]));
    }

    public function testUpdateSkipsUniquenessCheckWhenCodeUnchanged(): void
    {
        // 只改名称时不该触发重名检查，否则「编码没变」也会被判成重复
        $category = $this->categoryRecord(9, ['category_code' => 'product', 'parent_id' => 0]);
        $category->shouldReceive('update')->once()->with([
            'category_name' => '新产品资料',
            'parent_id' => 0,
            'update_by' => 1,
        ])->andReturn(true);
        // Action 更新后走 fresh()->toArray() 取最新行，mock 必须接住 fresh
        $category->shouldReceive('fresh')->andReturnSelf();

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->once()->with(9, '文件分类')->andReturn($category);
        // 编码没变就不该再查一次重名
        $categoryModel->shouldNotReceive('where');

        $result = (new Update($categoryModel))->handle(FileCategoryRequest::fromArray([
            'id' => 9,
            'category_name' => '新产品资料',
        ]));

        $this->assertSame(9, $result['id']);
    }

    public function testUpdateRejectsSelfAsParent(): void
    {
        $category = $this->categoryRecord(9, ['category_code' => 'product', 'parent_id' => 0]);

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->andReturn($category);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('上级分类不能是自己');

        (new Update($categoryModel))->handle(FileCategoryRequest::fromArray([
            'id' => 9,
            'parent_id' => 9,
        ]));
    }

    public function testUpdateRejectsDescendantAsParent(): void
    {
        // 9 → 6 → 9 成环后，按上级逐级找分类会绕圈，必须当场拒绝
        $category = $this->categoryRecord(9, ['category_code' => 'product', 'parent_id' => 0]);
        $grandChild = $this->categoryRecord(6, ['category_code' => 'child', 'parent_id' => 9]);

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->andReturn($category);
        $categoryModel->shouldReceive('find')->with(6)->andReturn($grandChild);
        $categoryModel->shouldNotReceive('update');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('上级分类不能是自己的下级分类');

        (new Update($categoryModel))->handle(FileCategoryRequest::fromArray([
            'id' => 9,
            'parent_id' => 6,
        ]));
    }

    public function testDeleteBlocksWhenChildrenExist(): void
    {
        $category = $this->categoryRecord(9);
        $category->shouldNotReceive('delete');

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->andReturn($category);
        $categoryModel->shouldReceive('where')->with('parent_id', 9)->andReturn($this->builder(true));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('该分类下还有子分类');

        (new Delete($categoryModel, Mockery::mock(SysAttachmentModel::class)))
            ->handle(FileCategoryRequest::fromArray(['id' => 9]));
    }

    public function testDeleteBlocksWhenAttachmentsReference(): void
    {
        // 附件按分类筛选与归属，直接删会让这些附件的分类引用悬空
        $category = $this->categoryRecord(9);
        $category->shouldNotReceive('delete');

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->andReturn($category);
        $categoryModel->shouldReceive('where')->with('parent_id', 9)->andReturn($this->builder(false));

        $attachmentModel = Mockery::mock(SysAttachmentModel::class);
        $attachmentModel->shouldReceive('where')->with('category_id', 9)->andReturn($this->builder(true));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('还有附件挂在该分类下');

        (new Delete($categoryModel, $attachmentModel))
            ->handle(FileCategoryRequest::fromArray(['id' => 9]));
    }

    public function testDeleteSucceedsWhenNoReferences(): void
    {
        $category = $this->categoryRecord(9);
        $category->shouldReceive('delete')->once()->andReturn(true);

        $categoryModel = Mockery::mock(SysFileCategoryModel::class);
        $categoryModel->shouldReceive('findOrNotFound')->andReturn($category);
        $categoryModel->shouldReceive('where')->with('parent_id', 9)->andReturn($this->builder(false));

        $attachmentModel = Mockery::mock(SysAttachmentModel::class);
        $attachmentModel->shouldReceive('where')->with('category_id', 9)->andReturn($this->builder(false));

        $this->assertTrue(
            (new Delete($categoryModel, $attachmentModel))->handle(
                FileCategoryRequest::fromArray(['id' => 9])
            )
        );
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

    /**
     * @param array<string, mixed> $attributes
     */
    private function categoryRecord(int $id, array $attributes = []): MockInterface|SysFileCategoryModel
    {
        /** @var MockInterface|SysFileCategoryModel $category */
        $category = Mockery::mock(SysFileCategoryModel::class)->makePartial();
        $category->id = $id;
        $category->category_code = $attributes['category_code'] ?? 'product';
        $category->category_name = $attributes['category_name'] ?? '产品资料';
        $category->parent_id = $attributes['parent_id'] ?? 0;
        $category->shouldReceive('toArray')->andReturn(['id' => $id]);

        return $category;
    }
}
