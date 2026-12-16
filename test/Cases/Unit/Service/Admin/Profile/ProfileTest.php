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

namespace HyperfTest\Cases\Unit\Service\Admin\Profile;

use App\Dto\Admin\AdminRequest;
use App\Exception\BusinessException;
use App\Model\Admin\SysAdminModel;
use App\Service\Admin\Profile\ChangePassword;
use App\Service\Admin\Profile\GetProfile;
use App\Service\Admin\Profile\UpdateProfile;
use Hyperf\Context\Context;
use HyperfTest\Cases\TestCase;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class ProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Context::set('auth_user', ['id' => 5, 'username' => 'testuser', 'is_admin' => 0]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    public function testGetProfileSuccess(): void
    {
        $admin = $this->fakeAdmin();
        $admin->shouldReceive('toArray')->andReturn([
            'id' => 5, 'username' => 'testuser', 'password' => 'hashed', 'roles' => [],
        ]);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(5, '用户', ['roles:sys_role.id,sys_role.role_name,sys_role.role_code'])
            ->andReturn($admin);

        $result = (new GetProfile($model))->handle();

        $this->assertSame(5, $result['id']);
        $this->assertArrayNotHasKey('password', $result);
    }

    public function testGetProfileNotLoggedIn(): void
    {
        Context::set('auth_user', ['id' => 0]);

        $model = Mockery::mock(SysAdminModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);

        (new GetProfile($model))->handle();
    }

    public function testUpdateProfileSuccess(): void
    {
        $admin = $this->fakeAdmin(['email' => 'old@test.com', 'phone' => '111']);
        $admin->shouldReceive('update')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $result = (new UpdateProfile($model))->handle(AdminRequest::fromArray(['name' => 'New Name']));

        $this->assertTrue($result);
    }

    public function testUpdateProfileEmailTaken(): void
    {
        $admin = $this->fakeAdmin(['email' => 'old@test.com', 'phone' => '111']);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);
        $model->shouldReceive('where->where->exists')->andReturn(true);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('邮箱已被占用');

        (new UpdateProfile($model))->handle(AdminRequest::fromArray(['email' => 'taken@test.com']));
    }

    public function testChangePasswordSuccess(): void
    {
        $hashed = password_hash('old123', PASSWORD_DEFAULT);

        $admin = $this->fakeAdmin(['password' => $hashed]);
        $admin->shouldReceive('save')->once()->andReturn(true);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $result = (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'old123', 'new_password' => 'new456']));

        $this->assertTrue($result);
    }

    public function testChangePasswordWrongOld(): void
    {
        $hashed = password_hash('correct', PASSWORD_DEFAULT);

        $admin = $this->fakeAdmin(['password' => $hashed]);

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('旧密码错误');

        (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'wrong', 'new_password' => 'new456']));
    }

    public function testChangePasswordSameAsOldRejected(): void
    {
        $admin = $this->fakeAdmin(['password' => password_hash('old123', PASSWORD_DEFAULT)]);
        // 基线检查在旧密码验证之后：旧密码对了，但新密码等于旧密码
        $admin->shouldNotReceive('save');

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('新密码不能与旧密码相同');

        (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'old123', 'new_password' => 'old123']));
    }

    public function testChangePasswordSameAsUsernameRejected(): void
    {
        $admin = $this->fakeAdmin([
            'password' => password_hash('old123', PASSWORD_DEFAULT),
            'username' => 'testuser',
        ]);
        $admin->shouldNotReceive('save');

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能与用户名相同');

        (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'old123', 'new_password' => 'testuser']));
    }

    public function testChangePasswordAllDigitsRejected(): void
    {
        $admin = $this->fakeAdmin([
            'password' => password_hash('old123', PASSWORD_DEFAULT),
            'username' => 'testuser',
        ]);
        $admin->shouldNotReceive('save');

        $model = Mockery::mock(SysAdminModel::class);
        $model->shouldReceive('findOrNotFound')->with(5, '用户')->andReturn($admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能为纯数字');

        (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'old123', 'new_password' => '888888']));
    }

    public function testChangePasswordNotLoggedIn(): void
    {
        Context::set('auth_user', ['id' => 0]);

        $model = Mockery::mock(SysAdminModel::class);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);

        (new ChangePassword($model))->handle(AdminRequest::fromArray(['old_password' => 'old', 'new_password' => 'new']));
    }

    /**
     * 构造 SysAdminModel 的 mock 记录，属性读写经由 setAttribute/getAttribute 落盘。
     */
    private function fakeAdmin(array $attributes = []): SysAdminModel
    {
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
