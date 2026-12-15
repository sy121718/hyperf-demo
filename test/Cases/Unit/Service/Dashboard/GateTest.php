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

use App\Model\Admin\SysAdminModel;
use App\Service\Dashboard\Gate;
use Hyperf\Context\Context;
use HyperfTest\Cases\TestCase;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use Psr\SimpleCache\CacheInterface;

/**
 * Gate 取当前用户权限码，且与权限中间件共用 perm:codes 缓存.
 * @internal
 */
#[Internal]
#[CoversNothing]
class GateTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    /**
     * 命中缓存时直接返回，不回写、不查库（与中间件共用同一份 perm:codes）.
     */
    public function testCurrentPermissionCodesReusesCache(): void
    {
        Context::set('auth_user', ['id' => 1, 'admin_code' => 'gate_probe', 'is_admin' => 0]);

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->once()->with('perm:codes:gate_probe')->andReturn(['admin:list']);
        // 命中即返回：不应触发回写（回写只发生在未命中的查库路径）
        $cache->shouldNotReceive('set');
        $this->instance(CacheInterface::class, $cache);

        $codes = (new Gate(Mockery::mock(SysAdminModel::class)))->currentPermissionCodes();

        $this->assertSame(['admin:list'], $codes);
    }

    /**
     * 超管视为拥有全部权限，返回 null 且不碰缓存.
     */
    public function testSuperAdminGetsNullWithoutCache(): void
    {
        Context::set('auth_user', ['id' => 1, 'admin_code' => 'gate_probe', 'is_admin' => 1]);

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldNotReceive('get');
        $cache->shouldNotReceive('set');
        $this->instance(CacheInterface::class, $cache);

        $this->assertNull((new Gate(Mockery::mock(SysAdminModel::class)))->currentPermissionCodes());
    }

    /**
     * admin_code 为空时返回空数组，不查缓存.
     */
    public function testEmptyAdminCodeGetsEmptyArray(): void
    {
        Context::set('auth_user', ['id' => 1, 'admin_code' => '', 'is_admin' => 0]);

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldNotReceive('get');
        $this->instance(CacheInterface::class, $cache);

        $this->assertSame([], (new Gate(Mockery::mock(SysAdminModel::class)))->currentPermissionCodes());
    }
}
