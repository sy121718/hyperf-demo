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

namespace HyperfTest\Cases\Unit\Service\Dashboard;

use App\Model\Admin\SysLoginLogModel;
use App\Model\Admin\SysOperationLogModel;
use App\Service\Dashboard\GetActivity;
use DateTimeImmutable;
use DateTimeZone;
use Hyperf\Database\Model\Builder;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 概览活跃度按权限决定返回哪些数据块.
 *
 * 核心约束：
 * - 没权限的块既不返回，也不产生查询；
 * - 登录趋势固定 7 个 UTC 自然日，缺失日期补 0；
 * - 统计窗口以 UTC 为准，用闭区间覆盖到毫秒。
 * @internal
 */
#[Internal]
#[CoversNothing]
class GetActivityTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 超管（权限码 null）拿到两个数据块.
     */
    public function testSuperAdminGetsBothBlocks(): void
    {
        $activity = (new GetActivity(
            $this->makeLoginModel(),
            $this->makeOperationModel(),
        ))->handle(null, $this->fixedNow());

        $this->assertSame(['login_trend', 'operation_ranking'], array_keys($activity));
    }

    /**
     * 只有登录日志权限时，只返回趋势，且完全不查询操作日志.
     */
    public function testLoginPermissionOnlyReturnsTrendWithoutQueryingOperations(): void
    {
        /** @var MockInterface&SysOperationLogModel $operationModel */
        $operationModel = Mockery::mock(SysOperationLogModel::class);
        $operationModel->shouldNotReceive('query');

        $activity = (new GetActivity($this->makeLoginModel(), $operationModel))
            ->handle(['log:loginLog'], $this->fixedNow());

        $this->assertSame(['login_trend'], array_keys($activity));
    }

    /**
     * 只有操作日志权限时，只返回排行，且完全不查询登录日志.
     */
    public function testOperationPermissionOnlyReturnsRankingWithoutQueryingLogins(): void
    {
        /** @var MockInterface&SysLoginLogModel $loginModel */
        $loginModel = Mockery::mock(SysLoginLogModel::class);
        $loginModel->shouldNotReceive('query');

        $activity = (new GetActivity($loginModel, $this->makeOperationModel()))
            ->handle(['log:operationLog'], $this->fixedNow());

        $this->assertSame(['operation_ranking'], array_keys($activity));
    }

    /**
     * 没有任何权限时返回空数组，两张日志表都不查询.
     */
    public function testNoPermissionReturnsEmptyWithoutQueries(): void
    {
        /** @var MockInterface&SysLoginLogModel $loginModel */
        $loginModel = Mockery::mock(SysLoginLogModel::class);
        $loginModel->shouldNotReceive('query');

        /** @var MockInterface&SysOperationLogModel $operationModel */
        $operationModel = Mockery::mock(SysOperationLogModel::class);
        $operationModel->shouldNotReceive('query');

        $activity = (new GetActivity($loginModel, $operationModel))->handle([]);

        $this->assertSame([], $activity);
    }

    /**
     * 趋势固定 7 天、按日升序、没有数据的日期补 0.
     */
    public function testLoginTrendFillsMissingDaysAndSortsAscending(): void
    {
        /** @var MockInterface&SysOperationLogModel $operationModel */
        $operationModel = Mockery::mock(SysOperationLogModel::class);

        $activity = (new GetActivity(
            $this->makeLoginModel([
                (object) ['stat_date' => '2026-11-18', 'aggregate' => '4'],
                (object) ['stat_date' => '2026-11-16', 'aggregate' => '2'],
            ]),
            $operationModel,
        ))->handle(['log:loginLog'], $this->fixedNow());

        $this->assertSame([
            ['date' => '2026-11-12', 'count' => 0],
            ['date' => '2026-11-13', 'count' => 0],
            ['date' => '2026-11-14', 'count' => 0],
            ['date' => '2026-11-15', 'count' => 0],
            ['date' => '2026-11-16', 'count' => 2],
            ['date' => '2026-11-17', 'count' => 0],
            ['date' => '2026-11-18', 'count' => 4],
        ], $activity['login_trend']);
    }

    /**
     * 查询窗口必须恰好是「今天与之前 6 天」的 UTC 自然日闭区间.
     */
    public function testQueriesUseUtcSevenDayWindow(): void
    {
        $activity = (new GetActivity(
            $this->makeLoginModel([], '2026-11-12 00:00:00.000', '2026-11-18 23:59:59.999'),
            $this->makeOperationModel('2026-11-12 00:00:00.000', '2026-11-18 23:59:59.999'),
        ))->handle(null, $this->fixedNow());

        // 断言由 helper 内部完成，这里只需确认两个块都已经生成
        $this->assertArrayHasKey('login_trend', $activity);
        $this->assertArrayHasKey('operation_ranking', $activity);
    }

    /**
     * 传入带时区偏移的当前时间时，窗口仍按 UTC 日期切分.
     *
     * 2026-11-18 01:00 +08:00 对应 UTC 2026-11-17 17:00，
     * 因此最后一天应是 11-17 而不是 11-18。
     */
    public function testWindowUsesUtcDateRegardlessOfInputTimezone(): void
    {
        $now = new DateTimeImmutable('2026-11-18 01:00:00', new DateTimeZone('+08:00'));

        /** @var MockInterface&SysOperationLogModel $operationModel */
        $operationModel = Mockery::mock(SysOperationLogModel::class);

        $activity = (new GetActivity(
            $this->makeLoginModel([], '2026-11-11 00:00:00.000', '2026-11-17 23:59:59.999'),
            $operationModel,
        ))->handle(['log:loginLog'], $now);

        $trend = $activity['login_trend'];
        $this->assertCount(7, $trend);
        $this->assertSame('2026-11-11', $trend[0]['date']);
        $this->assertSame('2026-11-17', $trend[6]['date']);
    }

    /**
     * 排行按库内聚合结果输出，并限制条数为 5、按次数降序、名称升序破同分.
     */
    public function testOperationRankingMapsRowsAndKeepsStableOrder(): void
    {
        /** @var MockInterface&SysLoginLogModel $loginModel */
        $loginModel = Mockery::mock(SysLoginLogModel::class);

        $activity = (new GetActivity(
            $loginModel,
            $this->makeOperationModel(null, null, [
                (object) ['operation' => '创建管理员', 'aggregate' => '9'],
                (object) ['operation' => '删除角色', 'aggregate' => '5'],
                (object) ['operation' => '更新菜单', 'aggregate' => '5'],
                (object) ['operation' => '导出日志', 'aggregate' => '3'],
                (object) ['operation' => '登录', 'aggregate' => '2'],
            ]),
        ))->handle(['log:operationLog'], $this->fixedNow());

        $this->assertSame([
            ['operation' => '创建管理员', 'count' => 9],
            ['operation' => '删除角色', 'count' => 5],
            ['operation' => '更新菜单', 'count' => 5],
            ['operation' => '导出日志', 'count' => 3],
            ['operation' => '登录', 'count' => 2],
        ], $activity['operation_ranking']);
    }

    /**
     * 没有操作数据时排行返回空数组.
     */
    public function testOperationRankingEmptyWhenNoRows(): void
    {
        /** @var MockInterface&SysLoginLogModel $loginModel */
        $loginModel = Mockery::mock(SysLoginLogModel::class);

        $activity = (new GetActivity(
            $loginModel,
            $this->makeOperationModel(null, null, []),
        ))->handle(['log:operationLog'], $this->fixedNow());

        $this->assertSame([], $activity['operation_ranking']);
    }

    private function fixedNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-11-18 10:00:00', new DateTimeZone('UTC'));
    }

    /**
     * 登录日志查询构建器：断言时间窗口与分组聚合写法.
     *
     * @param array<int, object> $rows
     */
    private function makeLoginModel(
        array $rows = [],
        ?string $expectedStart = null,
        ?string $expectedEnd = null,
    ): MockInterface&SysLoginLogModel {
        $expectedStart ??= '2026-11-12 00:00:00.000';
        $expectedEnd ??= '2026-11-18 23:59:59.999';

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('selectRaw')
            ->once()
            ->with('DATE(login_time) as stat_date, COUNT(*) as aggregate')
            ->andReturnSelf();
        $builder->shouldReceive('where')
            ->once()
            ->with('login_time', '>=', $expectedStart)
            ->andReturnSelf();
        $builder->shouldReceive('where')
            ->once()
            ->with('login_time', '<=', $expectedEnd)
            ->andReturnSelf();
        $builder->shouldReceive('groupBy')->once()->with('stat_date')->andReturnSelf();
        $builder->shouldReceive('get')->once()->andReturn($rows);

        /** @var MockInterface&SysLoginLogModel $model */
        $model = Mockery::mock(SysLoginLogModel::class);
        $model->shouldReceive('query')->once()->andReturn($builder);

        return $model;
    }

    /**
     * 操作日志查询构建器：断言时间窗口、非空过滤、排行排序与截断.
     *
     * @param null|array<int, object> $rows
     */
    private function makeOperationModel(
        ?string $expectedStart = null,
        ?string $expectedEnd = null,
        ?array $rows = null,
    ): MockInterface&SysOperationLogModel {
        $expectedStart ??= '2026-11-12 00:00:00.000';
        $expectedEnd ??= '2026-11-18 23:59:59.999';
        $rows ??= [];

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('selectRaw')
            ->once()
            ->with('operation, COUNT(*) as aggregate')
            ->andReturnSelf();
        $builder->shouldReceive('where')
            ->once()
            ->with('create_time', '>=', $expectedStart)
            ->andReturnSelf();
        $builder->shouldReceive('where')
            ->once()
            ->with('create_time', '<=', $expectedEnd)
            ->andReturnSelf();
        $builder->shouldReceive('whereNotNull')->once()->with('operation')->andReturnSelf();
        $builder->shouldReceive('where')->once()->with('operation', '<>', '')->andReturnSelf();
        $builder->shouldReceive('groupBy')->once()->with('operation')->andReturnSelf();
        $builder->shouldReceive('orderByDesc')->once()->with('aggregate')->andReturnSelf();
        $builder->shouldReceive('orderBy')->once()->with('operation')->andReturnSelf();
        $builder->shouldReceive('limit')->once()->with(5)->andReturnSelf();
        $builder->shouldReceive('get')->once()->andReturn($rows);

        /** @var MockInterface&SysOperationLogModel $model */
        $model = Mockery::mock(SysOperationLogModel::class);
        $model->shouldReceive('query')->once()->andReturn($builder);

        return $model;
    }
}
