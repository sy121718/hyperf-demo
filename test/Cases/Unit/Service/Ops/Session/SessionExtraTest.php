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

namespace HyperfTest\Cases\Unit\Service\Ops\Session;

use App\Common\CacheKeys;
use App\Dto\Session\SessionRequest;
use App\Exception\BusinessException;
use App\Model\Admin\SysAdminSessionsModel;
use App\Service\Ops\Session\BatchKickout;
use App\Service\Ops\Session\CleanExpired;
use App\Service\Ops\Session\GetInfo;
use App\Service\Ops\Session\Kickout;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Collection as BaseCollection;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use Psr\SimpleCache\CacheInterface;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class SessionExtraTest extends TestCase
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

    public function testGetInfoSuccess(): void
    {
        $session = Mockery::mock(SysAdminSessionsModel::class);
        $session->shouldReceive('toArray')->andReturn(['id' => 1, 'admin_id' => 5]);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(1, '会话', ['admin:id,username,name'])
            ->andReturn($session);

        $result = (new GetInfo($model))->handle(SessionRequest::fromArray(['id' => 1]));

        $this->assertSame(1, $result['id']);
    }

    public function testGetInfoNotFound(): void
    {
        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '会话不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new GetInfo($model))->handle(SessionRequest::fromArray(['id' => 999]));
    }

    public function testGetInfoZeroId(): void
    {
        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '会话ID不能为空'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('会话ID不能为空');

        (new GetInfo($model))->handle(SessionRequest::fromArray(['id' => 0]));
    }

    public function testKickoutSuccess(): void
    {
        $status = 1;
        $session = Mockery::mock(SysAdminSessionsModel::class);
        $session->shouldReceive('getAttribute')->with('status')->andReturnUsing(function () use (&$status) {
            return $status;
        });
        $session->shouldReceive('offsetExists')->with('token_hash')->andReturn(true);
        $session->shouldReceive('getAttribute')->with('token_hash')->andReturn('abc123');
        $session->shouldReceive('offsetGet')->with('token_hash')->andReturn('abc123');
        $session->shouldReceive('setAttribute')->with('status', 0)->andReturnUsing(function () use (&$status) {
            $status = 0;
        });
        $session->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '会话')->andReturn($session);

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('delete')->once();

        $result = (new Kickout($model, $cache))->handle(SessionRequest::fromArray(['id' => 1]));

        $this->assertTrue($result);
        $this->assertSame(0, $status);
    }

    public function testKickoutAlreadyInactive(): void
    {
        $session = Mockery::mock(SysAdminSessionsModel::class);
        $session->shouldReceive('getAttribute')->with('status')->andReturn(0);
        $session->shouldNotReceive('save');

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '会话')->andReturn($session);

        $cache = Mockery::mock(CacheInterface::class);

        $result = (new Kickout($model, $cache))->handle(SessionRequest::fromArray(['id' => 1]));

        $this->assertTrue($result);
    }

    public function testKickoutNotFound(): void
    {
        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '会话不存在'));

        $cache = Mockery::mock(CacheInterface::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new Kickout($model, $cache))->handle(SessionRequest::fromArray(['id' => 999]));
    }

    public function testCleanExpired(): void
    {
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $builder->shouldReceive('update')->with(['status' => 0])->andReturn(5);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('where')->andReturn($builder);

        $count = (new CleanExpired($model))->handle();

        $this->assertSame(5, $count);
    }

    // ==================== BatchKickout ====================

    /**
     * 活跃会话由查询条件直接过滤；一条 UPDATE 批量踢下线，缓存一次性批删.
     */
    public function testBatchKickoutOnlyTouchesActiveSessions(): void
    {
        $active = $this->makeSession(1, 1, 'tok-a');

        $getBuilder = Mockery::mock(Builder::class);
        $getBuilder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $getBuilder->shouldReceive('get')->andReturn(new BaseCollection([$active]));

        $updateBuilder = Mockery::mock(Builder::class);
        $updateBuilder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $updateBuilder->shouldReceive('update')->once()->with(['status' => 0])->andReturn(1);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('whereIn')->with('id', [1, 2])->andReturn($getBuilder);
        $model->shouldReceive('whereIn')->with('id', [1])->andReturn($updateBuilder);

        $cache = Mockery::mock(CacheInterface::class);
        // 活跃会话的会话缓存一次性批删
        $cache->shouldReceive('deleteMultiple')->once()->with([CacheKeys::authSession('tok-a')]);

        $count = (new BatchKickout($model, $cache))->handle(
            SessionRequest::fromArray(['ids' => [1, 2]])
        );

        $this->assertSame(1, $count, '只应统计真正被踢下线的会话');
    }

    public function testBatchKickoutWithoutTokenStillCounts(): void
    {
        $session = $this->makeSession(3, 1, null);

        // 两次 whereIn 同参数：查询与批量更新共用一个 builder mock
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $builder->shouldReceive('get')->andReturn(new BaseCollection([$session]));
        $builder->shouldReceive('update')->once()->with(['status' => 0])->andReturn(1);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('whereIn')->with('id', [3])->andReturn($builder);

        $cache = Mockery::mock(CacheInterface::class);
        // 无 token 的会话不产生缓存 key，不应触发批删
        $cache->shouldNotReceive('deleteMultiple');

        $count = (new BatchKickout($model, $cache))->handle(
            SessionRequest::fromArray(['ids' => [3]])
        );

        $this->assertSame(1, $count);
    }

    public function testBatchKickoutWithEmptyIds(): void
    {
        // 空 ID 直接短路，连查询都不发
        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldNotReceive('whereIn');

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldNotReceive('deleteMultiple');

        $this->assertSame(
            0,
            (new BatchKickout($model, $cache))->handle(SessionRequest::fromArray([]))
        );
    }

    private function makeSession(int $id, int $status, ?string $hash): MockInterface&SysAdminSessionsModel
    {
        /** @var MockInterface|SysAdminSessionsModel $session */
        $session = Mockery::mock(SysAdminSessionsModel::class);
        $session->shouldReceive('getAttribute')->with('status')->andReturn($status);
        // pluck('id') 走 ArrayAccess：先 offsetExists 再 offsetGet
        $session->shouldReceive('getAttribute')->with('id')->andReturn($id);
        $session->shouldReceive('offsetExists')->with('id')->andReturn(true);
        $session->shouldReceive('offsetGet')->with('id')->andReturn($id);
        // empty($session->token_hash) 先走 __isset → offsetExists，命中后才读 getAttribute
        $session->shouldReceive('offsetExists')->with('token_hash')->andReturn($hash !== null);
        $session->shouldReceive('getAttribute')->with('token_hash')->andReturn($hash);
        $session->shouldReceive('offsetGet')->with('token_hash')->andReturn($hash);

        return $session;
    }
}
