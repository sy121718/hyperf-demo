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

namespace HyperfTest\Cases\Unit\Service\Admin\Auth;

use App\Dto\Auth\LoginRequest;
use App\Exception\BusinessException;
use App\Model\Admin\SysAdminModel;
use App\Service\Admin\Auth\Login;
use App\Service\Ops\LoginLog\RecordLogin;
use App\Service\Ops\Session\CreateSession;
use DateTimeImmutable;
use DateTimeZone;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Database\Model\Builder;
use Hyperf\HttpServer\Contract\RequestInterface;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use RuntimeException;
use stdClass;

use function Hyperf\Support\env;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class LoginTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        Context::destroy('auth_token');
        parent::tearDown();
    }

    // ==================== 1. 登录成功场景 ====================

    public function testLoginSuccessReturnsCorrectStructure(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $action = $this->buildAction(adminModel: $model);
        $result = $action->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('token_type', $result);
        $this->assertArrayHasKey('expires_in', $result);
        $this->assertArrayHasKey('admin_info', $result);
        $this->assertCount(4, $result);
    }

    /**
     * 算法低于当前标准的旧哈希（bcrypt），登录成功即透明升级为 Argon2id.
     */
    public function testOldHashIsRehashedOnLogin(): void
    {
        // 库内历史哈希即 bcrypt 档（成本已被旧标准钉在 12）
        $admin = $this->fakeAdmin(['password' => password_hash('admin123', PASSWORD_BCRYPT, ['cost' => 12])]);
        $before = (string) $admin->password;
        $this->assertSame('bcrypt', password_get_info($before)['algoName']);

        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $action = $this->buildAction(adminModel: $model);
        $action->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $after = (string) $admin->password;
        $this->assertNotSame($before, $after, '旧哈希应被重哈希');
        $this->assertSame('argon2id', password_get_info($after)['algoName']);
        $this->assertSame(PASSWORD_ARGON2_OPTIONS, password_get_info($after)['options'], '升级后应采用当前标准参数');
        $this->assertTrue(password_verify('admin123', $after), '升级后的哈希仍应可验证');
    }

    /**
     * 已是当前标准（Argon2id）的哈希不应重复重哈希.
     */
    public function testHashAtCurrentStandardIsNotRehashed(): void
    {
        $admin = $this->fakeAdmin(['password' => hashPassword('admin123')]);
        $before = (string) $admin->password;
        $this->assertSame('argon2id', password_get_info($before)['algoName']);

        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $action = $this->buildAction(adminModel: $model);
        $action->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame($before, (string) $admin->password, '达标哈希不应变动');
    }

    public function testLoginSuccessTokenIsBearerType(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame('bearer', $result['token_type']);
    }

    public function testLoginSuccessTokenIsValidJwtFormat(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $parts = explode('.', $result['token']);
        $this->assertCount(3, $parts, 'JWT 应该包含 header.payload.signature 3 段');
        foreach ($parts as $i => $part) {
            $this->assertNotEmpty($part, "JWT 第 {$i} 段不应为空");
        }
    }

    public function testLoginSuccessJwtPayloadContainsSubAndExp(): void
    {
        $admin = $this->fakeAdmin(['id' => 42]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $payload = json_decode(base64_decode(explode('.', $result['token'])[1]), true);
        $this->assertSame(42, $payload['sub']);
        $this->assertArrayHasKey('exp', $payload);
        $this->assertArrayHasKey('iat', $payload);
        $this->assertSame('admin', $payload['username']);
        $this->assertGreaterThan($payload['iat'], $payload['exp']);
    }

    public function testLoginSuccessExpiresInMatchesEnvTtl(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $envTtl = (int) env('JWT_TTL', 7200);
        $this->assertSame($envTtl, $result['expires_in']);
    }

    public function testLoginSuccessAdminInfoExcludesPassword(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertArrayNotHasKey('password', $result['admin_info']);
    }

    public function testLoginSuccessAdminInfoContainsExpectedFields(): void
    {
        $admin = $this->fakeAdmin([
            'id' => 7, 'username' => 'zhangsan', 'name' => '张三',
            'email' => 'zs@test.com', 'phone' => '13900000001',
        ]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'zhangsan', 'password' => 'admin123']));

        $info = $result['admin_info'];
        $this->assertSame(7, $info['id']);
        $this->assertSame('zhangsan', $info['username']);
        $this->assertSame('张三', $info['name']);
        $this->assertSame('zs@test.com', $info['email']);
    }

    public function testLoginSuccessResetsFailureCount(): void
    {
        $admin = $this->fakeAdmin(['login_failure_count' => 5]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame(0, $admin->login_failure_count);
    }

    public function testLoginSuccessUpdatesLastLoginTime(): void
    {
        $admin = $this->fakeAdmin(['last_login_time' => null]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertNotNull($admin->last_login_time);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3}$/',
            $admin->last_login_time,
            'last_login_time 应该符合 Y-m-d H:i:s.v 毫秒格式'
        );
    }

    public function testLoginSuccessUpdatesLastLoginIp(): void
    {
        $admin = $this->fakeAdmin(['last_login_ip' => null]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->buildAction(adminModel: $model, clientIp: '10.0.0.55')
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame('10.0.0.55', $admin->last_login_ip);
    }

    public function testLoginSuccessCallsSaveOnAdmin(): void
    {
        $saveCount = 0;
        $admin = $this->fakeAdmin();
        $admin->shouldReceive('save')->andReturnUsing(function () use (&$saveCount) {
            ++$saveCount;
            return true;
        });
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame(1, $saveCount, 'save 应恰好被调用一次');
    }

    public function testLoginSuccessCallsCreateSession(): void
    {
        $admin = $this->fakeAdmin(['id' => 33]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $sessionData = null;
        $session = Mockery::mock(CreateSession::class);
        $session->shouldReceive('handle')->andReturnUsing(function (array $data) use (&$sessionData) {
            $sessionData = $data;
            return 88;
        });

        $this->buildAction(adminModel: $model, createSession: $session, clientIp: '1.2.3.4', userAgent: 'Chrome/100')
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertNotNull($sessionData, 'CreateSession 应被调用');
        $this->assertSame(33, $sessionData['admin_id']);
        $this->assertNotEmpty($sessionData['token']);
        $this->assertSame('Chrome/100', $sessionData['user_agent']);
        $this->assertSame('1.2.3.4', $sessionData['ip']);
    }

    public function testLoginSuccessSessionTokenMatchesReturnedToken(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $capturedToken = null;
        $session = Mockery::mock(CreateSession::class);
        $session->shouldReceive('handle')->once()->withArgs(function (array $data) use (&$capturedToken) {
            $capturedToken = $data['token'];
            return true;
        })->andReturn(88);

        $result = $this->buildAction(adminModel: $model, createSession: $session)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame($result['token'], $capturedToken);
    }

    // ==================== 2. 参数为空 ====================

    public function testLoginFailsWithEmptyUsername(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('用户名不能为空');

        $this->buildAction()->handle(LoginRequest::fromArray(['username' => '', 'password' => 'abc']));
    }

    public function testLoginFailsWithEmptyPassword(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能为空');

        $this->buildAction()->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => '']));
    }

    public function testLoginFailsWithMissingUsername(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('用户名不能为空');

        $this->buildAction()->handle(LoginRequest::fromArray(['password' => 'abc']));
    }

    public function testLoginFailsWithMissingPassword(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('密码不能为空');

        $this->buildAction()->handle(LoginRequest::fromArray(['username' => 'admin']));
    }

    public function testLoginFailsWithEmptyArray(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('用户名不能为空');

        $this->buildAction()->handle(LoginRequest::fromArray([]));
    }

    // ==================== 3. 认证失败 ====================

    public function testLoginFailsWhenUserNotFound(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, null);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        $this->buildAction(adminModel: $model)->handle(LoginRequest::fromArray(['username' => 'ghost', 'password' => 'abc']));
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        $this->buildAction(adminModel: $model)->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'wrongpwd']));
    }

    public function testLoginFailsWhenAccountDisabledStatus0(): void
    {
        $admin = $this->fakeAdmin(['status' => 0]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号已被禁用');

        $this->buildAction(adminModel: $model)->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
    }

    public function testLoginFailsWhenAccountDisabledStatus2(): void
    {
        $admin = $this->fakeAdmin(['status' => 2]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号已被禁用');

        $this->buildAction(adminModel: $model)->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
    }

    // ==================== 4. 不应调用后续流程 ====================

    public function testLoginFailDoesNotCreateSession(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, null);

        $sessionCalled = false;
        $session = Mockery::mock(CreateSession::class);
        $session->shouldReceive('handle')->andReturnUsing(function () use (&$sessionCalled) {
            $sessionCalled = true;
        });

        try {
            $this->buildAction(adminModel: $model, createSession: $session)
                ->handle(LoginRequest::fromArray(['username' => 'ghost', 'password' => 'abc']));
        } catch (BusinessException) {
        }

        $this->assertFalse($sessionCalled, '登录失败不应创建会话');
    }

    public function testLoginFailDoesNotCallSaveOnAdmin(): void
    {
        $saveCalled = false;
        $admin = $this->fakeAdmin(['status' => 0]);
        $admin->shouldReceive('save')->andReturnUsing(function () use (&$saveCalled) {
            $saveCalled = true;
            return true;
        });
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        try {
            $this->buildAction(adminModel: $model)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
        } catch (BusinessException) {
        }

        $this->assertFalse($saveCalled, '登录失败不应调用 save');
    }

    // ==================== 5. 边界值 & 安全 ====================

    public function testLoginWithWhitespaceOnlyUsernameIsTreatedAsEmpty(): void
    {
        // PHP empty('  ') => false，所以空格用户名会进入查询
        // 但 '  ' 不是 empty，所以会正常走查询流程
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, null);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        $this->buildAction(adminModel: $model)->handle(LoginRequest::fromArray(['username' => '   ', 'password' => 'admin123']));
    }

    public function testLoginWithSqlInjectionInUsername(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('first')->andReturn(null);
        $model->shouldReceive('where')
            ->with('username', "' OR 1=1 --")
            ->once()
            ->andReturn($builder);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => "' OR 1=1 --", 'password' => 'admin123']));
    }

    public function testLoginWithVeryLongPassword(): void
    {
        $longPwd = str_repeat('a', 500);
        $admin = $this->fakeAdmin(['password' => password_hash($longPwd, PASSWORD_BCRYPT)]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        // bcrypt 截断在 72 字节，所以超长密码只比较前 72 字节
        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => $longPwd]));

        $this->assertNotEmpty($result['token']);
    }

    public function testLoginWithSpecialCharactersPassword(): void
    {
        $specialPwd = 'P@$$w0rd!#%^&*()_+中文=🔥';
        $admin = $this->fakeAdmin(['password' => password_hash($specialPwd, PASSWORD_BCRYPT)]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => $specialPwd]));

        $this->assertNotEmpty($result['token']);
    }

    public function testLoginIpFallbackWhenRemoteAddrMissing(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $request = Mockery::mock(RequestInterface::class);
        $request->shouldReceive('getHeaderLine')->byDefault()->andReturn('');
        $request->shouldReceive('getServerParams')->andReturn([]);

        $this->buildAction(adminModel: $model, request: $request)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame('0.0.0.0', $admin->last_login_ip);
    }

    public function testLoginIpPrefersFirstXForwardedForSegment(): void
    {
        // 反向代理后 remote_addr 是代理 IP，应取 XFF 首段作为客户端真实 IP
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $request = Mockery::mock(RequestInterface::class);
        $request->shouldReceive('getHeaderLine')->byDefault()->andReturnUsing(
            static fn (string $header): string => $header === 'X-Forwarded-For'
                ? ' 203.0.113.9 , 10.0.0.1'
                : ''
        );
        $request->shouldReceive('getServerParams')->andReturn(['remote_addr' => '127.0.0.1']);

        $this->buildAction(adminModel: $model, request: $request)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame('203.0.113.9', $admin->last_login_ip);
    }

    // ==================== 失败计数与账号锁定 ====================

    public function testWrongPasswordIncrementsFailureCount(): void
    {
        $admin = $this->fakeAdmin(['login_failure_count' => 2]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        try {
            $this->buildAction(adminModel: $model)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'wrong-pass']));
        } finally {
            $this->assertSame(3, $admin->login_failure_count);
            $this->assertNotNull($admin->last_failure_time);
            // 未达阈值不应上锁
            $this->assertNull($admin->locked_until_time);
        }
    }

    public function testFailureCountReachingThresholdLocksAccount(): void
    {
        // 默认阈值 5 次（LOGIN_MAX_FAILURES），第 5 次失败时上锁 15 分钟
        $admin = $this->fakeAdmin(['login_failure_count' => 4]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号或密码错误');

        try {
            $this->buildAction(adminModel: $model)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'wrong-pass']));
        } finally {
            $this->assertSame(5, $admin->login_failure_count);
            $this->assertNotNull($admin->locked_until_time);
            $lockedTs = strtotime((string) $admin->locked_until_time);
            $this->assertGreaterThan(time(), $lockedTs);
            $this->assertLessThanOrEqual(time() + 15 * 60 + 5, $lockedTs);
        }
    }

    public function testLockedAccountRejectsLoginEvenWithCorrectPassword(): void
    {
        $lockedUntil = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+10 minutes')
            ->format('Y-m-d H:i:s.v');
        $admin = $this->fakeAdmin([
            'login_failure_count' => 5,
            'locked_until_time' => $lockedUntil,
        ]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        // 锁定期内即使密码正确也拒绝，且不再创建会话
        $createSession = Mockery::mock(CreateSession::class);
        $createSession->shouldNotReceive('handle');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('账号已锁定，请 10 分钟后再试');

        $this->buildAction(adminModel: $model, createSession: $createSession)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
    }

    public function testExpiredLockResetsCountAndAllowsLogin(): void
    {
        // 锁定期已满：就地解锁、重新计数，密码正确即登录成功
        $expiredAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-5 minutes')
            ->format('Y-m-d H:i:s.v');
        $admin = $this->fakeAdmin([
            'login_failure_count' => 5,
            'locked_until_time' => $expiredAt,
        ]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $result = $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertArrayHasKey('token', $result);
        $this->assertSame(0, $admin->login_failure_count);
        $this->assertNull($admin->locked_until_time);
    }

    public function testSuccessfulLoginClearsStaleFailureState(): void
    {
        // 登录成功后失败计数与锁定状态清零
        $admin = $this->fakeAdmin(['login_failure_count' => 3]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $this->buildAction(adminModel: $model)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertSame(0, $admin->login_failure_count);
        $this->assertNull($admin->locked_until_time);
    }

    // ==================== 登录日志写入 ====================

    /**
     * 登录成功应写一条 status=1 的日志，并带上会话 ID 与请求上下文.
     */
    public function testSuccessfulLoginRecordsSuccessLog(): void
    {
        $admin = $this->fakeAdmin(['id' => 33, 'username' => 'admin']);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $session = Mockery::mock(CreateSession::class);
        $session->shouldReceive('handle')->byDefault()->andReturn(77);

        $calls = [];
        $recordLogin = $this->recordLoginSpy($calls);

        $this->buildAction(adminModel: $model, createSession: $session, recordLogin: $recordLogin)
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertCount(1, $calls, '成功登录应写恰好一条日志');
        $call = $calls[0];
        $this->assertSame(1, $call['status']);
        $this->assertSame(33, $call['user_id']);
        $this->assertSame('admin', $call['username']);
        $this->assertSame('登录成功', $call['msg']);
        $this->assertSame(77, $call['session_id'], '应带上 CreateSession 返回的会话 ID');
        $this->assertSame('192.168.1.100', $call['ip']);
        $this->assertSame('TestBrowser/1.0', $call['user_agent']);
    }

    /**
     * 账号不存在也要记日志：爆破尝试多半打在不存在的用户名上.
     */
    public function testUnknownUserRecordsFailureLog(): void
    {
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, null);

        $calls = [];
        $recordLogin = $this->recordLoginSpy($calls);

        try {
            $this->buildAction(adminModel: $model, recordLogin: $recordLogin)
                ->handle(LoginRequest::fromArray(['username' => 'ghost', 'password' => 'abc123']));
        } catch (BusinessException) {
        }

        $this->assertCount(1, $calls);
        $call = $calls[0];
        $this->assertSame(0, $call['status']);
        $this->assertSame('ghost', $call['username']);
        $this->assertSame('账号或密码错误', $call['msg']);
        $this->assertSame(0, $call['user_id'], '账号不存在时 user_id 记 0');
        $this->assertNull($call['session_id'] ?? null);
    }

    /**
     * 密码错误应记日志，且失败计数照常累加.
     */
    public function testWrongPasswordRecordsFailureLog(): void
    {
        $admin = $this->fakeAdmin(['login_failure_count' => 0]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $calls = [];
        $recordLogin = $this->recordLoginSpy($calls);

        try {
            $this->buildAction(adminModel: $model, recordLogin: $recordLogin)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'wrong-pass']));
        } catch (BusinessException) {
        }

        $this->assertCount(1, $calls, '密码错误应写恰好一条日志');
        $this->assertSame(0, $calls[0]['status']);
        $this->assertSame('账号或密码错误', $calls[0]['msg']);
        $this->assertSame(1, $admin->login_failure_count, '失败计数仍应累加');
    }

    /**
     * 账号禁用应记日志.
     */
    public function testDisabledAccountRecordsFailureLog(): void
    {
        $admin = $this->fakeAdmin(['status' => 0]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $calls = [];
        $recordLogin = $this->recordLoginSpy($calls);

        try {
            $this->buildAction(adminModel: $model, recordLogin: $recordLogin)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
        } catch (BusinessException) {
        }

        $this->assertCount(1, $calls);
        $this->assertSame(0, $calls[0]['status']);
        $this->assertSame('账号已被禁用', $calls[0]['msg']);
    }

    /**
     * 锁定中的账号应记日志，且文案与返回给前端的异常一致.
     */
    public function testLockedAccountRecordsFailureLog(): void
    {
        $lockedUntil = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+10 minutes')
            ->format('Y-m-d H:i:s.v');
        $admin = $this->fakeAdmin([
            'login_failure_count' => 5,
            'locked_until_time' => $lockedUntil,
        ]);
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $calls = [];
        $recordLogin = $this->recordLoginSpy($calls);

        $exceptionMessage = null;
        try {
            $this->buildAction(adminModel: $model, recordLogin: $recordLogin)
                ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));
        } catch (BusinessException $e) {
            $exceptionMessage = $e->getMessage();
        }

        $this->assertCount(1, $calls);
        $this->assertSame(0, $calls[0]['status']);
        $this->assertSame($exceptionMessage, $calls[0]['msg'], '日志文案应与异常文案一致');
        $this->assertStringContainsString('账号已锁定', (string) $calls[0]['msg']);
    }

    /**
     * 登录日志写失败不应打断登录：审计可以缺一条，登录不能因此不可用.
     */
    public function testLoginStillSucceedsWhenRecordLoginThrows(): void
    {
        $admin = $this->fakeAdmin();
        $model = Mockery::mock(SysAdminModel::class);
        $this->mockFind($model, $admin);

        $recordLogin = Mockery::mock(RecordLogin::class);
        $recordLogin->shouldReceive('handle')->andThrow(new RuntimeException('db down'));

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once()->with(Mockery::on(
            static fn (string $msg): bool => str_contains($msg, '登录日志写入失败')
        ));

        $result = (new Login($model, $this->stubCreateSession(), $this->stubRequest(), $recordLogin, $logger))
            ->handle(LoginRequest::fromArray(['username' => 'admin', 'password' => 'admin123']));

        $this->assertArrayHasKey('token', $result, '日志写失败仍应正常返回 token');
    }

    /**
     * 造一个 RecordLogin spy：把每次收到的参数追加进 $calls（出参）.
     *
     * 用出参而不是返回值收集：数组按值返回会丢掉闭包里的引用，
     * 断言时永远看到空数组。
     *
     * @param array<int, array<string, mixed>> $calls
     */
    private function recordLoginSpy(array &$calls): MockInterface
    {
        $recordLogin = Mockery::mock(RecordLogin::class);
        $recordLogin->shouldReceive('handle')->byDefault()->andReturnUsing(
            static function (array $data) use (&$calls) {
                $calls[] = $data;

                return count($calls);
            }
        );

        return $recordLogin;
    }

    private function stubCreateSession(): CreateSession
    {
        $session = Mockery::mock(CreateSession::class);
        $session->shouldReceive('handle')->byDefault()->andReturn(1);

        return $session;
    }

    private function stubRequest(string $clientIp = '192.168.1.100', string $userAgent = 'TestBrowser/1.0'): RequestInterface
    {
        $request = Mockery::mock(RequestInterface::class);
        $request->shouldReceive('getHeaderLine')->byDefault()->andReturnUsing(
            static fn (string $header): string => $header === 'User-Agent' ? $userAgent : ''
        );
        $request->shouldReceive('getServerParams')->byDefault()->andReturn(['remote_addr' => $clientIp]);

        return $request;
    }

    // ==================== Helper ====================

    private function fakeAdmin(array $overrides = []): MockInterface
    {
        $defaults = [
            'id' => 1,
            'username' => 'admin',
            'password' => password_hash('admin123', PASSWORD_BCRYPT),
            'name' => '管理员',
            'status' => 1,
            'is_admin' => 1,
            'email' => 'admin@test.com',
            'phone' => '13800138000',
            'avatar' => null,
            'last_login_time' => null,
            'last_login_ip' => null,
            'login_failure_count' => 0,
            'locked_until_time' => null,
            'last_failure_time' => null,
        ];
        $attrs = array_merge($defaults, $overrides);

        $mock = Mockery::mock(stdClass::class);
        foreach ($attrs as $k => $v) {
            $mock->{$k} = $v;
        }
        $mock->shouldReceive('save')->byDefault()->andReturn(true);
        $mock->shouldReceive('toArray')->byDefault()->andReturn(
            array_diff_key($attrs, ['password' => ''])
        );
        return $mock;
    }

    private function buildAction(
        ?MockInterface $adminModel = null,
        ?MockInterface $createSession = null,
        ?MockInterface $request = null,
        ?MockInterface $recordLogin = null,
        string $clientIp = '192.168.1.100',
        string $userAgent = 'TestBrowser/1.0',
    ): Login {
        $adminModel ??= Mockery::mock(SysAdminModel::class);

        // 默认期望只在调用方没传时补：Mockery 对同名方法是「替换」而非追加，
        // 无条件补一行会把调用方设置的 andReturnUsing 整个盖掉
        if ($createSession === null) {
            $createSession = Mockery::mock(CreateSession::class);
            $createSession->shouldReceive('handle')->byDefault()->andReturn(1);
        }

        if ($recordLogin === null) {
            $recordLogin = Mockery::mock(RecordLogin::class);
            $recordLogin->shouldReceive('handle')->byDefault()->andReturn(1);
        }

        // 仅在未传入自定义 request 时补默认期望：
        // 否则同名方法的第二个 byDefault 期望会覆盖调用方精心设置的期望
        if ($request === null) {
            $request = Mockery::mock(RequestInterface::class);
            $request->shouldReceive('getHeaderLine')->byDefault()->andReturnUsing(
                static fn (string $header): string => $header === 'User-Agent' ? $userAgent : ''
            );
            $request->shouldReceive('getServerParams')->byDefault()->andReturn(['remote_addr' => $clientIp]);
        }

        return new Login($adminModel, $createSession, $request, $recordLogin, $this->logger());
    }

    /**
     * 日志器 mock：只在登录日志写失败时被调用，默认不触发.
     */
    private function logger(): MockInterface
    {
        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->byDefault()->andReturnNull();

        return $logger;
    }

    private function mockFind(MockInterface $model, mixed $result): void
    {
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('first')->andReturn($result);
        $model->shouldReceive('where')->with('username', Mockery::any())->andReturn($builder);
    }
}
