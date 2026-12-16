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

namespace HyperfTest\Cases\Unit\Service\DataScope;

use App\Dto\DataScope\DataScopeRequest;
use App\Exception\BusinessException;
use App\Model\System\SysDataScopeRuleModel;
use App\Service\DataScope\Create;
use App\Service\DataScope\Delete;
use App\Service\DataScope\GetInfo;
use App\Service\DataScope\Tables;
use App\Service\DataScope\Update;
use Hyperf\Contract\ConfigInterface;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 数据范围规则管理：表/字段合法性校验与写操作.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class DataScopeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // ==================== 创建 ====================

    public function testCreateSuccess(): void
    {
        $request = DataScopeRequest::fromArray([
            'rule_name' => '只看自己创建的通知',
            'table_name' => 'notice',
            'field' => 'create_by',
            'operator' => 'in',
            'value_source' => 'self',
        ]);

        $created = Mockery::mock(SysDataScopeRuleModel::class)->makePartial();
        $created->shouldReceive('fresh->toArray')->andReturn(['id' => 1, 'rule_name' => '只看自己创建的通知']);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('create')->once()->withArgs(
            static fn (array $data) => $data['table_name'] === 'notice'
                && $data['status'] === 1
                && $data['sort_order'] === 0
        )->andReturn($created);

        $result = (new Create($model, $this->configMock(['notice' => '通知公告'])))->handle($request);

        $this->assertSame(1, $result['id']);
    }

    public function testCreateRejectsUnregisteredTable(): void
    {
        $request = DataScopeRequest::fromArray([
            'rule_name' => 'x',
            'table_name' => 'sys_config',
            'field' => 'id',
            'operator' => 'eq',
            'value_source' => 'static',
            'value' => [1],
        ]);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldNotReceive('create');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('未登记数据范围');

        (new Create($model, $this->configMock(['notice' => '通知公告'])))->handle($request);
    }

    public function testCreateRejectsUnknownField(): void
    {
        $request = DataScopeRequest::fromArray([
            'rule_name' => 'x',
            'table_name' => 'notice',
            'field' => 'no_such_column',
            'operator' => 'eq',
            'value_source' => 'static',
            'value' => [1],
        ]);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldNotReceive('create');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('不存在字段');

        (new Create($model, $this->configMock(['notice' => '通知公告'])))->handle($request);
    }

    public function testCreateRejectsEmptyStaticValue(): void
    {
        $request = DataScopeRequest::fromArray([
            'rule_name' => 'x',
            'table_name' => 'notice',
            'field' => 'create_by',
            'operator' => 'in',
            'value_source' => 'static',
        ]);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldNotReceive('create');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('至少需要一个值');

        (new Create($model, $this->configMock(['notice' => '通知公告'])))->handle($request);
    }

    // ==================== 更新 ====================

    public function testUpdateValidatesFieldAgainstExistingTable(): void
    {
        // 只改字段不改表：字段必须对「原规则所在表」合法
        $request = DataScopeRequest::fromArray([
            'id' => 1,
            'field' => 'ghost_column',
        ]);

        $rule = Mockery::mock(SysDataScopeRuleModel::class)->makePartial();
        $rule->table_name = 'notice';
        $rule->value_source = 'self';
        $rule->shouldNotReceive('update');

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '数据范围规则')->andReturn($rule);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('不存在字段');

        (new Update($model, $this->configMock(['notice' => '通知公告'])))->handle($request);
    }

    public function testUpdateSuccess(): void
    {
        $request = DataScopeRequest::fromArray([
            'id' => 1,
            'rule_name' => '改名后的规则',
        ]);

        $rule = Mockery::mock(SysDataScopeRuleModel::class)->makePartial();
        $rule->table_name = 'notice';
        $rule->value_source = 'self';
        $rule->value = [];
        $rule->shouldReceive('update')->once()->with(['rule_name' => '改名后的规则'])->andReturn(true);
        $rule->shouldReceive('fresh->toArray')->andReturn(['id' => 1, 'rule_name' => '改名后的规则']);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '数据范围规则')->andReturn($rule);

        $result = (new Update($model, $this->configMock(['notice' => '通知公告'])))->handle($request);

        $this->assertSame('改名后的规则', $result['rule_name']);
    }

    // ==================== 详情与删除 ====================

    public function testGetInfoSuccess(): void
    {
        $rule = Mockery::mock(SysDataScopeRuleModel::class)->makePartial();
        $rule->shouldReceive('toArray')->andReturn(['id' => 1, 'rule_name' => 'x']);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '数据范围规则')->andReturn($rule);

        $result = (new GetInfo($model))->handle(DataScopeRequest::fromArray(['id' => 1]));

        // GetInfo 返回模型，控制器经 BaseResponse::detail 走 toArray 裁剪
        $this->assertSame(1, $result->toArray()['id']);
    }

    public function testGetInfoNotFound(): void
    {
        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '数据范围规则不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);
        (new GetInfo($model))->handle(DataScopeRequest::fromArray(['id' => 999]));
    }

    public function testDeleteSuccess(): void
    {
        $rule = Mockery::mock(SysDataScopeRuleModel::class)->makePartial();
        $rule->shouldReceive('delete')->once()->andReturn(true);

        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '数据范围规则')->andReturn($rule);

        $this->assertTrue((new Delete($model))->handle(DataScopeRequest::fromArray(['id' => 1])));
    }

    public function testDeleteNotFound(): void
    {
        $model = Mockery::mock(SysDataScopeRuleModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '数据范围规则不存在'));

        $this->expectException(BusinessException::class);
        (new Delete($model))->handle(DataScopeRequest::fromArray(['id' => 999]));
    }

    // ==================== 表选项 ====================

    public function testTablesReturnsRegistryWithColumns(): void
    {
        $action = new Tables($this->configMock(['notice' => '通知公告']));

        $result = $action->handle();

        $this->assertCount(1, $result);
        $this->assertSame('notice', $result[0]['table_name']);
        $this->assertSame('通知公告', $result[0]['label']);
        // notice 表真实存在，字段里必须有 create_by
        $this->assertContains('create_by', $result[0]['fields']);
    }

    // ==================== 辅助 ====================

    /**
     * @param array<string, string> $tables
     */
    private function configMock(array $tables): ConfigInterface
    {
        $config = Mockery::mock(ConfigInterface::class);
        $config->shouldReceive('get')->with('data_scope.tables', [])->andReturn($tables);

        return $config;
    }
}
