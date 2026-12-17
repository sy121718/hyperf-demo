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

namespace HyperfTest\Cases\Unit\Service\Notice;

use App\Dto\Notice\NoticeRequest;
use App\Exception\BusinessException;
use App\Model\Notify\NoticeModel;
use App\Model\Notify\NoticeReadModel;
use App\Model\Notify\NoticeTargetModel;
use App\Service\Notice\BatchPushToUsers;
use App\Service\Notice\Create;
use App\Service\Notice\GetStatistics;
use App\Service\Notice\GetTargets;
use App\Service\Notice\GetUnreadCount;
use App\Service\Notice\GetUserNotices;
use App\Service\Notice\MarkRead;
use App\Service\Notice\SetTargets;
use App\Service\Notice\Update;
use App\Service\Notice\Withdraw;
use Hyperf\Collection\Collection;
use Hyperf\Context\Context;
use Hyperf\Contract\LengthAwarePaginatorInterface;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class NoticeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('currentUser');
        Context::destroy('auth_user');
    }

    // ==================== Request DTO ====================

    public function testRequestFromArrayFillsTypedFields(): void
    {
        $request = NoticeRequest::fromArray(['id' => 1, 'title' => '测试', 'is_top' => 1]);

        $this->assertSame(1, $request->id);
        $this->assertSame('测试', $request->title);
        $this->assertSame(1, $request->is_top);
        $this->assertNull($request->content);
    }

    public function testRequestToDbArrayDropsVirtualFields(): void
    {
        $request = NoticeRequest::fromArray([
            'id' => 1,
            'title' => '标题',
            'notice_type' => 2,
            'notice_id' => 7,
            'user_id' => 3,
        ]);

        $data = $request->toDbArrayFiltered();

        $this->assertSame('标题', $data['title']);
        $this->assertSame(2, $data['notice_type']);
        $this->assertArrayNotHasKey('id', $data);
        $this->assertArrayNotHasKey('notice_id', $data);
        $this->assertArrayNotHasKey('user_id', $data);
    }

    // ==================== Update ====================

    public function testUpdateDraftAllowsAllFields(): void
    {
        $captured = null;

        $notice = Mockery::mock(NoticeModel::class);
        $notice->shouldReceive('getAttribute')->andReturnUsing(fn ($k) => $k === 'status' ? 0 : null);
        $notice->shouldReceive('update')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn(true);

        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        (new Update($model))->handle(
            NoticeRequest::fromArray(['id' => 1, 'title' => '新标题', 'is_top' => 1])
        );

        $this->assertSame('新标题', $captured['title']);
        $this->assertSame(1, $captured['is_top']);
    }

    public function testUpdatePublishedNoticeOnlyAllowsPresentationFields(): void
    {
        $captured = null;

        $notice = Mockery::mock(NoticeModel::class);
        $notice->shouldReceive('getAttribute')->andReturnUsing(fn ($k) => $k === 'status' ? 1 : null);
        $notice->shouldReceive('update')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn(true);

        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        (new Update($model))->handle(
            NoticeRequest::fromArray(['id' => 1, 'title' => '想改标题', 'is_popup' => 1])
        );

        // 已发布公告不允许改标题，只保留置顶/弹窗/过期时间
        $this->assertArrayNotHasKey('title', $captured);
        $this->assertSame(1, $captured['is_popup']);
    }

    public function testUpdateNotFound(): void
    {
        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '通知不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new Update($model))->handle(NoticeRequest::fromArray(['id' => 999, 'title' => 'x']));
    }

    // ==================== Create ====================

    public function testCreatePublishedNoticeStampsPublishTime(): void
    {
        $captured = null;

        $notice = Mockery::mock(stdClass::class);
        $notice->id = 10;

        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('create')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn($notice);

        (new Create($model))->handle(
            NoticeRequest::fromArray(['title' => '上线公告', 'status' => 1])
        );

        // 新建即发布时必须有发布时间，否则前台倒序会把它排到末尾
        $this->assertArrayHasKey('publish_time', $captured);
        $this->assertNotEmpty($captured['publish_time']);
    }

    public function testCreateDraftNoticeLeavesPublishTimeEmpty(): void
    {
        $captured = null;

        $notice = Mockery::mock(stdClass::class);
        $notice->id = 11;

        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('create')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn($notice);

        (new Create($model))->handle(
            NoticeRequest::fromArray(['title' => '草稿公告', 'status' => 0])
        );

        $this->assertEmpty($captured['publish_time'] ?? null, '草稿不应有发布时间');
    }

    public function testCreateKeepsExplicitPublishTime(): void
    {
        $captured = null;

        $notice = Mockery::mock(stdClass::class);
        $notice->id = 12;

        $model = Mockery::mock(NoticeModel::class);
        $model->shouldReceive('create')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn($notice);

        (new Create($model))->handle(
            NoticeRequest::fromArray(['title' => '定时公告', 'status' => 1, 'publish_time' => '2026-12-01 09:00:00'])
        );

        $this->assertSame('2026-12-01 09:00:00', $captured['publish_time'], '显式指定的发布时间不应被覆盖');
    }

    // ==================== MarkRead ====================

    public function testMarkReadFirstTime(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('where->increment')->once();

        $readModel = Mockery::mock(NoticeReadModel::class);
        // 首次已读：唯一键未冲突，影响行数为 1
        $readModel->shouldReceive('insertOrIgnore')->once()->with(Mockery::on(
            static fn (array $row) => $row['user_id'] === 1 && $row['notice_id'] === 1
        ))->andReturn(1);

        // userId 由 Action 内部从登录态取，测试通过协程上下文提供
        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0]);

        $action = new MarkRead($noticeModel, $readModel);
        $this->assertTrue($action->handle(NoticeRequest::fromArray(['notice_id' => 1])));
    }

    public function testMarkReadAlreadyRead(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        // 已读过：唯一键冲突被忽略，影响行数为 0，不应再 increment
        $noticeModel->shouldNotReceive('where');

        $readModel = Mockery::mock(NoticeReadModel::class);
        $readModel->shouldReceive('insertOrIgnore')->once()->andReturn(0);

        // userId 由 Action 内部从登录态取，测试通过协程上下文提供
        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0]);

        $action = new MarkRead($noticeModel, $readModel);
        $this->assertTrue($action->handle(NoticeRequest::fromArray(['notice_id' => 1])));
    }

    public function testMarkReadZeroUserId(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $readModel = Mockery::mock(NoticeReadModel::class);

        // 登录态缺失（id=0）时由 requireId 抛异常
        Context::set('auth_user', ['id' => 0, 'username' => 'tester', 'is_admin' => 0]);

        $action = new MarkRead($noticeModel, $readModel);

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['notice_id' => 1]));
    }

    /**
     * 请求体里伪造的 user_id 不能改变已读记录归属，必须以登录态用户为准.
     */
    public function testMarkReadIgnoresUserIdInRequestBody(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('where->increment')->once();

        $readModel = Mockery::mock(NoticeReadModel::class);
        $readModel->shouldReceive('insertOrIgnore')->once()->with(Mockery::on(
            static fn (array $row) => $row['user_id'] === 7
        ))->andReturn(1);

        // 请求体 user_id=999 被忽略，以登录态 id=7 为准
        Context::set('auth_user', ['id' => 7, 'username' => 'tester', 'is_admin' => 0]);

        $action = new MarkRead($noticeModel, $readModel);
        $request = NoticeRequest::fromArray(['notice_id' => 1, 'user_id' => 999]);

        $this->assertTrue($action->handle($request));
    }

    // ==================== GetUserNotices ====================

    /**
     * 已读记录按登录用户标注到列表：已读 is_read=1，未读 is_read=0.
     */
    public function testGetUserNoticesMarksReadStatus(): void
    {
        $items = [(object) ['id' => 1], (object) ['id' => 2]];

        $paginator = Mockery::mock(LengthAwarePaginatorInterface::class);
        $paginator->shouldReceive('getCollection')->once()
            ->andReturn(new Collection($items));

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('published')->once()->andReturnSelf();
        $noticeModel->shouldReceive('when')->once()->andReturnSelf();
        $noticeModel->shouldReceive('orderBy')->twice()->andReturnSelf();
        // 默认分页参数：每页 10 条、第 1 页
        $noticeModel->shouldReceive('paginate')->once()->with(10, ['*'], 'page', 1)
            ->andReturn($paginator);

        $readModel = Mockery::mock(NoticeReadModel::class);
        $readModel->shouldReceive('where')->once()->with('user_id', 1)->andReturnSelf();
        // 有界查询：只取当前页通知 id 的已读记录
        $readModel->shouldReceive('whereIn')->once()->with('notice_id', [1, 2])->andReturnSelf();
        $readModel->shouldReceive('pluck')->once()->with('notice_id')
            ->andReturn(new Collection([2]));

        // userId 由 Action 内部从登录态取，测试通过协程上下文提供
        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0]);

        $action = new GetUserNotices($noticeModel, $readModel);
        $result = $action->handle(NoticeRequest::fromArray([]));

        $this->assertSame($paginator, $result);
        $this->assertSame(0, $items[0]->is_read); // id=1 未读
        $this->assertSame(1, $items[1]->is_read); // id=2 已读
    }

    /**
     * 登录态缺失（id<=0）时降级返回原始分页：不查已读记录、不标注 is_read.
     */
    public function testGetUserNoticesZeroUserIdDegrades(): void
    {
        $paginator = Mockery::mock(LengthAwarePaginatorInterface::class);

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('published')->once()->andReturnSelf();
        $noticeModel->shouldReceive('when')->once()->andReturnSelf();
        $noticeModel->shouldReceive('orderBy')->twice()->andReturnSelf();
        $noticeModel->shouldReceive('paginate')->once()->andReturn($paginator);

        // 不设任何期望：降级分支若误查已读记录或取集合，Mockery 会直接报错
        $readModel = Mockery::mock(NoticeReadModel::class);

        Context::set('auth_user', ['id' => 0, 'username' => 'tester', 'is_admin' => 0]);

        $action = new GetUserNotices($noticeModel, $readModel);
        $result = $action->handle(NoticeRequest::fromArray([]));

        $this->assertSame($paginator, $result);
    }

    // ==================== GetStatistics 日期边界 ====================

    /**
     * create_time 为 DATETIME(3)：统计区间上界须补到当天 .999，
     * 否则 '<= 23:59:59' 丢掉毫秒段，漏掉末日 23:59:59.001~.999 的记录.
     */
    public function testGetStatisticsDateRangeCoversMilliseconds(): void
    {
        $recorder = new class {
            /** @var array<int, array{0: string, 1: array{0: string, 1: string}}> */
            public array $betweenArgs = [];

            public function record(string $column, array $values): static
            {
                $this->betweenArgs[] = [$column, $values];
                return $this;
            }

            public function select(mixed ...$columns): static
            {
                return $this;
            }

            public function groupBy(mixed ...$columns): static
            {
                return $this;
            }

            public function get(): Collection
            {
                return new Collection();
            }

            public function sum(string $column): int
            {
                return 0;
            }
        };

        // 在 mock 层记录区间参数：andReturn 只返回对象、不会调用 recorder 同名方法
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('whereBetween')->andReturnUsing(
            fn (string $column, array $values) => $recorder->record($column, $values)
        );

        (new GetStatistics($noticeModel))->handle(NoticeRequest::fromArray([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
        ]));

        // 三个并发查询的区间上界都应收口到 .999
        $this->assertCount(3, $recorder->betweenArgs);
        foreach ($recorder->betweenArgs as [$column, $values]) {
            $this->assertSame('2026-12-01 00:00:00.000', $values[0]);
            $this->assertSame('2026-12-15 23:59:59.999', $values[1]);
        }
    }

    // ==================== GetUnreadCount ====================

    /**
     * 未读数直接数「已发布且该用户没读过」的通知条数.
     */
    public function testGetUnreadCount(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        // 未读数与列表共用 published 口径，不能再各自拼 status/expire_time
        $noticeModel->shouldReceive('published->whereNotExists->count')->andReturn(7);

        $readModel = Mockery::mock(NoticeReadModel::class);
        $readModel->shouldReceive('getTable')->andReturn('notice_read');

        // userId 由 Action 内部从登录态取，测试通过协程上下文提供
        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0]);

        $action = new GetUnreadCount($noticeModel, $readModel);
        $this->assertSame(7, $action->handle());
    }

    public function testGetUnreadCountZeroUser(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $readModel = Mockery::mock(NoticeReadModel::class);

        Context::set('auth_user', ['id' => 0, 'username' => 'tester', 'is_admin' => 0]);

        $action = new GetUnreadCount($noticeModel, $readModel);

        $this->expectException(BusinessException::class);
        $action->handle();
    }

    public function testGetUnreadCountAllRead(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('published->whereNotExists->count')->andReturn(0);

        $readModel = Mockery::mock(NoticeReadModel::class);
        $readModel->shouldReceive('getTable')->andReturn('notice_read');

        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0]);

        $action = new GetUnreadCount($noticeModel, $readModel);
        $this->assertSame(0, $action->handle());
    }

    // ==================== SetTargets ====================

    public function testSetTargetsNoticeNotFound(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '通知不存在'));

        $targetModel = Mockery::mock(NoticeTargetModel::class);

        $action = new SetTargets($noticeModel, $targetModel);

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['id' => 999, 'target_type' => 1]));
    }

    public function testSetTargetsAllUsers(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);
        // 事务内先锁公告行，串行化并发替换
        $noticeModel->shouldReceive('where->lockForUpdate->first')->once()->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('where->delete')->once();
        $targetModel->shouldReceive('insertOrIgnore')->once()->andReturn(1);

        $action = new SetTargets($noticeModel, $targetModel);
        $this->assertTrue($action->handle(NoticeRequest::fromArray(['id' => 1, 'target_type' => 1])));
    }

    public function testSetTargetsSpecificUsers(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);
        $noticeModel->shouldReceive('where->lockForUpdate->first')->once()->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('where->delete')->once();
        $targetModel->shouldReceive('insertOrIgnore')->once()->with(Mockery::on(function ($arg) {
            return count($arg) === 2;
        }))->andReturn(2);

        $action = new SetTargets($noticeModel, $targetModel);
        $this->assertTrue($action->handle(NoticeRequest::fromArray([
            'id' => 1,
            'target_type' => 4,
            'target_ids' => [1, 2],
        ])));
    }

    /**
     * 事务内锁行返回空：公告在存在性校验之后被并发删除，报 404 而非留孤儿行.
     */
    public function testSetTargetsNoticeDeletedDuringTransaction(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn(Mockery::mock(NoticeModel::class)->makePartial());
        $noticeModel->shouldReceive('where->lockForUpdate->first')->once()->andReturnNull();

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldNotReceive('where');

        $action = new SetTargets($noticeModel, $targetModel);

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['id' => 1, 'target_type' => 1]));
    }

    // ==================== GetTargets ====================

    public function testGetTargetsEmptyReturnsUnset(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('where->get')->once()->andReturn(new Collection());

        $result = (new GetTargets($noticeModel, $targetModel))
            ->handle(NoticeRequest::fromArray(['id' => 1]));

        $this->assertSame(0, $result['target_type'], '没有目标行应回 0（未设置），而不是误判全体');
        $this->assertSame([], $result['target_ids']);
    }

    public function testGetTargetsCollapsesAllUsersRow(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('where->get')->once()->andReturn(
            new Collection([['notice_id' => 1, 'target_type' => 1, 'target_id' => 0]])
        );

        $result = (new GetTargets($noticeModel, $targetModel))
            ->handle(NoticeRequest::fromArray(['id' => 1]));

        $this->assertSame(1, $result['target_type']);
        $this->assertSame([], $result['target_ids'], '全体目标的 target_id 恒 0，不应展开进名单');
    }

    public function testGetTargetsListsSpecificUsersDeduped(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('where->get')->once()->andReturn(
            new Collection([
                ['notice_id' => 1, 'target_type' => 4, 'target_id' => 3],
                ['notice_id' => 1, 'target_type' => 4, 'target_id' => 5],
                ['notice_id' => 1, 'target_type' => 4, 'target_id' => 3],
            ])
        );

        $result = (new GetTargets($noticeModel, $targetModel))
            ->handle(NoticeRequest::fromArray(['id' => 1]));

        $this->assertSame(4, $result['target_type']);
        $this->assertSame([3, 5], $result['target_ids'], '重复行应去重');
    }

    // ==================== BatchPushToUsers ====================

    public function testBatchPushEmptyNoticeId(): void
    {
        $action = new BatchPushToUsers(
            Mockery::mock(NoticeModel::class),
            Mockery::mock(NoticeTargetModel::class),
        );

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['notice_id' => 0, 'target_users' => [1]]));
    }

    public function testBatchPushEmptyUsers(): void
    {
        $action = new BatchPushToUsers(
            Mockery::mock(NoticeModel::class),
            Mockery::mock(NoticeTargetModel::class),
        );

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['notice_id' => 1, 'target_users' => []]));
    }

    /**
     * 请求内重复用户先去重再写库；回执以影响行数为准（已存在的行被 IGNORE 跳过）.
     */
    public function testBatchPushSuccessReturnsAffectedRows(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('insertOrIgnore')->once()->with(Mockery::on(function (array $rows): bool {
            // 请求内重复的 2 被去重，只剩 1、2、3 各一行
            $ids = array_column($rows, 'target_id');
            return count($rows) === 3 && $ids === [1, 2, 3];
        }))->andReturn(2); // 模拟 1 行与库中已有行冲突被 IGNORE

        $action = new BatchPushToUsers($noticeModel, $targetModel);
        $result = $action->handle(NoticeRequest::fromArray(['notice_id' => 1, 'target_users' => [1, 2, 2, 3]]));

        $this->assertSame(2, $result);
    }

    /**
     * 全部重复（影响行数 0）时直接报错，不回「成功 0 人」.
     */
    public function testBatchPushAllDuplicatesFails(): void
    {
        $notice = Mockery::mock(NoticeModel::class)->makePartial();
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $targetModel = Mockery::mock(NoticeTargetModel::class);
        $targetModel->shouldReceive('insertOrIgnore')->once()->andReturn(0);

        $action = new BatchPushToUsers($noticeModel, $targetModel);

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['notice_id' => 1, 'target_users' => [1, 2]]));
    }

    /**
     * 公告不存在时报错：目标表无外键，不做存在性校验会留下孤儿行.
     */
    public function testBatchPushNoticeNotFound(): void
    {
        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')
            ->with(999, '通知')
            ->andThrow(new BusinessException(404, '通知不存在'));

        $action = new BatchPushToUsers($noticeModel, Mockery::mock(NoticeTargetModel::class));

        $this->expectException(BusinessException::class);
        $action->handle(NoticeRequest::fromArray(['notice_id' => 999, 'target_users' => [1]]));
    }

    // ==================== Withdraw ====================

    /**
     * 已发布（status=1）的通知可以撤回，撤回后状态变为 2.
     *
     * findOrNotFound 的返回类型是 static，返回值必须是 NoticeModel 的 mock 实例，
     * 用真实模型或 stdClass 都会触发 TypeError。
     */
    public function testWithdrawPublishedNotice(): void
    {
        $notice = Mockery::mock(NoticeModel::class);
        $notice->shouldReceive('getAttribute')->with('status')->andReturn(1);
        $notice->shouldReceive('update')->once()->with(['status' => 2])->andReturn(true);

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $this->assertTrue((new Withdraw($noticeModel))->handle(NoticeRequest::fromArray(['id' => 1])));
    }

    /**
     * 未发布/已撤回的通知不能再撤回，避免状态被反复改写.
     */
    public function testWithdrawRejectsUnpublishedNotice(): void
    {
        $notice = Mockery::mock(NoticeModel::class);
        $notice->shouldReceive('getAttribute')->with('status')->andReturn(0);
        $notice->shouldReceive('update')->never();

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $this->expectException(BusinessException::class);
        (new Withdraw($noticeModel))->handle(NoticeRequest::fromArray(['id' => 1]));
    }

    public function testWithdrawRejectsAlreadyWithdrawnNotice(): void
    {
        $notice = Mockery::mock(NoticeModel::class);
        $notice->shouldReceive('getAttribute')->with('status')->andReturn(2);
        $notice->shouldReceive('update')->never();

        $noticeModel = Mockery::mock(NoticeModel::class);
        $noticeModel->shouldReceive('findOrNotFound')->with(1, '通知')->andReturn($notice);

        $this->expectException(BusinessException::class);
        (new Withdraw($noticeModel))->handle(NoticeRequest::fromArray(['id' => 1]));
    }
}
