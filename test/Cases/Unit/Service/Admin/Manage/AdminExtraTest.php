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

namespace HyperfTest\Cases\Unit\Service\Admin\Manage;

use App\Common\CacheKeys;
use App\Dto\Admin\AdminRequest;
use App\Exception\BusinessException;
use App\Model\Admin\SysAdminModel;
use App\Model\Admin\SysAdminSessionsModel;
use App\Service\Admin\Manage\BanAdmin;
use App\Service\Admin\Manage\ForceLogout;
use App\Service\Admin\Manage\GetAllAdmins;
use App\Service\Admin\Manage\KickUser;
use App\Service\Admin\Manage\ResetFailureCount;
use App\Service\Admin\Manage\UnbanAdmin;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Collection;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use Psr\SimpleCache\CacheInterface;
use stdClass;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class AdminExtraTest extends TestCase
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

    // ==================== BanAdmin ====================

    public function testBanAdminSuccess(): void
    {
        $admin = $this->fakeAdmin(['is_admin' => 0]);
        $admin->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        // 封禁应失效该用户活跃会话的缓存快照，否则中间件 300 秒内仍按旧状态放行
        $cache = $this->cacheMock();
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-1'));
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-2'));

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, ['tok-1', 'tok-2']), $cache))
            ->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertSame(0, $admin->status);
    }

    public function testBanAdminWithoutSessions(): void
    {
        $admin = $this->fakeAdmin(['is_admin' => 0]);
        $admin->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldNotReceive('delete');

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, []), $cache))
            ->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertSame(0, $admin->status);
    }

    public function testBanAdminNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '管理员')
            ->andThrow(new BusinessException(404, '管理员不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, []), $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['id' => 999]));
    }

    public function testBanAdminZeroId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '管理员ID不能为空'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('管理员ID不能为空');

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, []), $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['id' => 0]));
    }

    public function testBanSuperAdminFails(): void
    {
        $admin = $this->fakeAdmin(['is_admin' => 1]);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '管理员')->andReturn($admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('超级管理员不能封禁');

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, []), $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['id' => 1]));
    }

    public function testBanAdminMissingId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '管理员ID不能为空'));

        $this->expectException(BusinessException::class);

        (new BanAdmin($model, $this->pluckTokenSessionsModel(5, []), $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['id' => 0]));
    }

    // ==================== UnbanAdmin ====================

    public function testUnbanAdminSuccess(): void
    {
        $admin = $this->fakeAdmin();
        $admin->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        (new UnbanAdmin($model))->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertSame(1, $admin->status);
        $this->assertSame(0, $admin->login_failure_count);
    }

    public function testUnbanAdminNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '管理员')
            ->andThrow(new BusinessException(404, '管理员不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new UnbanAdmin($model))->handle(AdminRequest::fromArray(['id' => 999]));
    }

    public function testUnbanAdminZeroId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '管理员ID不能为空'));

        $this->expectException(BusinessException::class);

        (new UnbanAdmin($model))->handle(AdminRequest::fromArray(['id' => 0]));
    }

    // ==================== ForceLogout ====================

    public function testForceLogoutAllSessions(): void
    {
        $admin = $this->fakeAdmin();

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        $cache = $this->cacheMock();
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-a'));
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-b'));

        $sessModel = $this->sessionRowsModel(5, [
            ['id' => 1, 'token_hash' => 'tok-a'],
            ['id' => 2, 'token_hash' => 'tok-b'],
        ]);

        (new ForceLogout($model, $sessModel, $cache))->handle(AdminRequest::fromArray(['admin_id' => 5]));

        $this->assertTrue(true);
    }

    public function testForceLogoutSpecificSession(): void
    {
        $admin = $this->fakeAdmin();

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        $cache = $this->cacheMock();
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-a'));

        $sessModel = $this->sessionRowsModel(5, [['id' => 10, 'token_hash' => 'tok-a']], 10);

        (new ForceLogout($model, $sessModel, $cache))->handle(AdminRequest::fromArray(['admin_id' => 5, 'session_id' => 10]));

        $this->assertTrue(true);
    }

    public function testForceLogoutNoSessions(): void
    {
        $admin = $this->fakeAdmin();

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        $cache = $this->cacheMock();
        $cache->shouldNotReceive('delete');

        $sessModel = $this->sessionRowsModel(5, []);

        (new ForceLogout($model, $sessModel, $cache))->handle(AdminRequest::fromArray(['admin_id' => 5]));

        $this->assertTrue(true);
    }

    public function testForceLogoutAdminNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '管理员')
            ->andThrow(new BusinessException(404, '管理员不存在'));
        $sessModel = Mockery::mock(SysAdminSessionsModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new ForceLogout($model, $sessModel, $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['admin_id' => 999]));
    }

    public function testForceLogoutZeroAdminId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '管理员ID不能为空'));
        $sessModel = Mockery::mock(SysAdminSessionsModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('管理员ID不能为空');

        (new ForceLogout($model, $sessModel, $this->cacheMock()))
            ->handle(AdminRequest::fromArray(['admin_id' => 0]));
    }

    // ==================== ResetFailureCount ====================

    public function testResetFailureCountSuccess(): void
    {
        $admin = $this->fakeAdmin();
        $admin->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '管理员')->andReturn($admin);

        (new ResetFailureCount($model))->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertSame(0, $admin->login_failure_count);
    }

    public function testResetFailureCountNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '管理员')
            ->andThrow(new BusinessException(404, '管理员不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new ResetFailureCount($model))->handle(AdminRequest::fromArray(['id' => 999]));
    }

    public function testResetFailureCountZeroId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '管理员ID不能为空'));

        $this->expectException(BusinessException::class);

        (new ResetFailureCount($model))->handle(AdminRequest::fromArray(['id' => 0]));
    }

    // ==================== GetAllAdmins ====================

    public function testGetAllAdminsDefault(): void
    {
        $expected = [
            ['id' => 1, 'username' => 'admin', 'name' => '超管'],
            ['id' => 2, 'username' => 'editor', 'name' => '编辑'],
        ];

        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('toArray')->andReturn($expected);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('when')->andReturnSelf();
        $builder->shouldReceive('orderBy')->with('id', 'desc')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($collection);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('select')->andReturn($builder);

        $result = (new GetAllAdmins($model))->handle(AdminRequest::fromArray([]));

        $this->assertCount(2, $result);
    }

    public function testGetAllAdminsWithStatusFilter(): void
    {
        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('toArray')->andReturn([]);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('when')->andReturnUsing(function ($cond, $fn) use ($builder) {
            if ($cond) {
                $fn($builder);
            }
            return $builder;
        });
        $builder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $builder->shouldReceive('orderBy')->with('id', 'desc')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($collection);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('select')->andReturn($builder);

        $result = (new GetAllAdmins($model))->handle(AdminRequest::fromArray(['status' => 1]));

        $this->assertIsArray($result);
    }

    // ==================== KickUser ====================

    public function testKickUserSuccess(): void
    {
        $admin = $this->fakeAdmin();

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $cache = $this->cacheMock();
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-a'));
        $cache->shouldReceive('delete')->once()->with(CacheKeys::authSession('tok-b'));

        $sessModel = $this->sessionRowsModel(5, [
            ['id' => 1, 'token_hash' => 'tok-a'],
            ['id' => 2, 'token_hash' => 'tok-b'],
        ]);

        (new KickUser($model, $sessModel, $cache))->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertTrue(true);
    }

    public function testKickUserNoActiveSessions(): void
    {
        $admin = $this->fakeAdmin();

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $cache = $this->cacheMock();
        $cache->shouldNotReceive('delete');

        $sessModel = $this->sessionRowsModel(5, []);

        (new KickUser($model, $sessModel, $cache))->handle(AdminRequest::fromArray(['id' => 5]));

        $this->assertTrue(true);
    }

    public function testKickUserNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '用户')
            ->andThrow(new BusinessException(404, '用户不存在'));
        $sessModel = Mockery::mock(SysAdminSessionsModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new KickUser($model, $sessModel, $this->cacheMock()))->handle(AdminRequest::fromArray(['id' => 999]));
    }

    public function testKickUserZeroId(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(400, '用户ID不能为空'));
        $sessModel = Mockery::mock(SysAdminSessionsModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('用户ID不能为空');

        (new KickUser($model, $sessModel, $this->cacheMock()))->handle(AdminRequest::fromArray(['id' => 0]));
    }

    private function cacheMock(): MockInterface
    {
        return Mockery::mock(CacheInterface::class);
    }

    /**
     * BanAdmin 用会话查询 mock：where(admin_id)->where(status,1)->pluck('token_hash').
     *
     * @param array<int, string> $hashes
     */
    private function pluckTokenSessionsModel(int $adminId, array $hashes): MockInterface
    {
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $builder->shouldReceive('pluck')->with('token_hash')->andReturn(new Collection(array_values($hashes)));

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('where')->with('admin_id', $adminId)->andReturn($builder);

        return $model;
    }

    /**
     * KickUser / ForceLogout 用会话查询 mock：
     * where(...)->get(['id','token_hash']) 取行，whereIn(...)->update 批量置失效.
     *
     * @param array<int, array{id: int, token_hash: string}> $sessions
     * @param int $sessionId ForceLogout 指定会话时附加的 where('id', ...) 条件
     */
    private function sessionRowsModel(int $adminId, array $sessions, int $sessionId = 0): MockInterface
    {
        $rows = array_map(static fn (array $s): stdClass => (object) $s, $sessions);
        $collection = new Collection($rows);

        $builder = Mockery::mock(Builder::class);
        if ($sessionId > 0) {
            $builder->shouldReceive('where')->with('id', $sessionId)->andReturnSelf();
        }
        // KickUser 的查询链带 status=1 条件；ForceLogout 不带，未调用不报错
        $builder->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $builder->shouldReceive('get')->with(['id', 'token_hash'])->andReturn($collection);

        $model = Mockery::mock(SysAdminSessionsModel::class);
        $model->shouldReceive('where')->with('admin_id', $adminId)->andReturn($builder);

        if (! empty($rows)) {
            $updateBuilder = Mockery::mock(Builder::class);
            $updateBuilder->shouldReceive('update')->with(['status' => 0])->once()->andReturn(count($rows));

            $model->shouldReceive('whereIn')
                ->with('id', $collection->pluck('id')->all())
                ->andReturn($updateBuilder);
        }

        return $model;
    }

    /**
     * 构造 SysAdminModel 的 mock 记录，属性读写经由 setAttribute/getAttribute 落盘。
     */
    private function fakeAdmin(array $overrides = []): SysAdminModel
    {
        $attributes = $overrides;

        $admin = Mockery::mock(SysAdminModel::class);
        $admin->shouldReceive('setAttribute')->andReturnUsing(
            function (string $key, mixed $value) use (&$attributes): void {
                $attributes[$key] = $value;
            }
        );
        $admin->shouldReceive('getAttribute')->andReturnUsing(
            function (string $key) use (&$attributes) {
                return $attributes[$key] ?? null;
            }
        );

        return $admin;
    }
}
