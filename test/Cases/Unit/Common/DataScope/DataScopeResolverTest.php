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

namespace HyperfTest\Cases\Unit\Common\DataScope;

use App\Common\CacheKeys;
use App\Common\Utils\DataScope\DataScopeResolver;
use App\Model\Admin\SysAdminModel;
use App\Model\System\SysDataScopeRuleModel;
use Hyperf\Collection\Collection;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Database\Model\Builder;
use Hyperf\HttpMessage\Server\Request as PsrRequest;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;
use stdClass;

/**
 * 行级数据范围求值器：规则命中判定与取值来源解析.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class DataScopeResolverTest extends TestCase
{
    private ?object $adminModelMock = null;

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        Context::destroy(ServerRequestInterface::class);
        parent::tearDown();
    }

    // ==================== 不加条件的三种情况 ====================

    public function testUnregisteredTableReturnsEmpty(): void
    {
        $this->loginAs(3);

        $resolver = $this->resolver(cachedRules: []);

        // sys_config 不在 data_scope 注册表里，即使有用户上下文也不过滤
        $this->assertSame([], $resolver->conditionsFor('sys_config'));
    }

    public function testNoUserContextReturnsEmpty(): void
    {
        // 不写 auth_user：模拟 CLI / 队列消费者 / 定时任务的系统视角
        $resolver = $this->resolver(cachedRules: [$this->rule()]);

        $this->assertSame([], $resolver->conditionsFor('notice'));
    }

    public function testSuperAdminReturnsEmpty(): void
    {
        Context::set('auth_user', ['id' => 1, 'is_admin' => 1]);

        $resolver = $this->resolver(cachedRules: [$this->rule()]);

        $this->assertSame([], $resolver->conditionsFor('notice'));
    }

    // ==================== 规则命中判定 ====================

    public function testUnrestrictedRuleAppliesToEveryone(): void
    {
        $this->loginAs(7);

        $resolver = $this->resolver(cachedRules: [$this->rule([
            'operator' => 'in',
            'value' => [3, 5],
        ])]);

        $this->assertSame([['create_by', 'in', [3, 5]]], $resolver->conditionsFor('notice'));
    }

    public function testAdminScopedRuleMatchesOnlyListedAdmins(): void
    {
        $rules = [$this->rule(['admin_ids' => [3]])];

        $this->loginAs(3);
        $this->assertSame(
            [['create_by', 'in', [3]]],
            $this->resolver(cachedRules: $rules)->conditionsFor('notice')
        );

        $this->loginAs(4);
        $this->assertSame([], $this->resolver(cachedRules: $rules)->conditionsFor('notice'));
    }

    public function testRoleScopedRuleMatchesUserRoles(): void
    {
        // value_source=role_ids：条件值直接取用户角色 ID，便于断言角色命中
        $rules = [$this->rule(['role_ids' => [2], 'value_source' => 'role_ids', 'value' => null])];

        $this->loginAs(3);
        $this->mockUserRoles([2, 9]);
        $this->assertSame(
            [['create_by', 'in', [2, 9]]],
            $this->resolver(cachedRules: $rules, withAdminModel: true)->conditionsFor('notice')
        );

        // 用户角色与规则无交集 → 不命中
        $this->loginAs(3);
        $this->mockUserRoles([5]);
        $this->assertSame([], $this->resolver(cachedRules: $rules, withAdminModel: true)->conditionsFor('notice'));
    }

    public function testApiPatternRestrictsToMatchingPath(): void
    {
        $rules = [$this->rule(['api_pattern' => '/api/notice/*'])];

        $this->loginAs(3);
        $this->setRequestPath('/api/notice/list');
        $this->assertSame(
            [['create_by', 'in', [3]]],
            $this->resolver(cachedRules: $rules)->conditionsFor('notice')
        );

        $this->setRequestPath('/api/admin/list');
        $this->assertSame([], $this->resolver(cachedRules: $rules)->conditionsFor('notice'));
    }

    public function testApiPatternRuleSkippedWithoutRequestContext(): void
    {
        // 带接口限定的规则在无请求上下文（CLI 等）时不生效，属预期行为
        $this->loginAs(3);

        $rules = [$this->rule(['api_pattern' => '/api/notice/*'])];

        $this->assertSame([], $this->resolver(cachedRules: $rules)->conditionsFor('notice'));
    }

    public function testMultipleRulesAreAnded(): void
    {
        $this->loginAs(3);

        $resolver = $this->resolver(cachedRules: [
            $this->rule(['field' => 'create_by', 'operator' => 'in', 'value' => [1]]),
            $this->rule(['field' => 'status', 'operator' => 'not_in', 'value' => [0]]),
        ]);

        $this->assertSame([
            ['create_by', 'in', [1]],
            ['status', 'not_in', [0]],
        ], $resolver->conditionsFor('notice'));
    }

    public function testRulesOfOtherTablesAreIgnored(): void
    {
        $this->loginAs(3);

        $resolver = $this->resolver(cachedRules: [
            $this->rule(['table_name' => 'sys_operation_log']),
        ]);

        $this->assertSame([], $resolver->conditionsFor('notice'));
    }

    // ==================== 取值来源 ====================

    public function testSelfValueSourceUsesCurrentUserId(): void
    {
        $this->loginAs(3);

        $rules = [$this->rule(['value_source' => 'self', 'value' => null])];

        $this->assertSame(
            [['create_by', 'in', [3]]],
            $this->resolver(cachedRules: $rules)->conditionsFor('notice')
        );
    }

    public function testLikeOperatorWrapsPercent(): void
    {
        $this->loginAs(3);

        $rules = [$this->rule(['operator' => 'like', 'value' => ['公告']])];

        $this->assertSame(
            [['create_by', 'like', ['%公告%']]],
            $this->resolver(cachedRules: $rules)->conditionsFor('notice')
        );
    }

    // ==================== 缓存与容错 ====================

    public function testCacheMissLoadsRulesFromModelAndCaches(): void
    {
        $this->loginAs(3);

        $ruleModel = Mockery::mock(SysDataScopeRuleModel::class);
        $ruleModel->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $ruleModel->shouldReceive('get')->once()->andReturn(new Collection([
            (object) [
                'table_name' => 'notice',
                'field' => 'create_by',
                'operator' => 'in',
                'value_source' => 'static',
                'value' => [3],
                'role_ids' => [],
                'admin_ids' => [],
                'api_pattern' => null,
            ],
        ]));

        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->with(CacheKeys::DATA_SCOPE_RULES)->andReturn(null);
        $cache->shouldReceive('set')
            ->once()
            ->withArgs(fn (string $key, array $rules, int $ttl) => $key === CacheKeys::DATA_SCOPE_RULES
                && count($rules) === 1
                && $ttl === CacheKeys::TTL_LONG)
            ->andReturn(true);

        $resolver = new DataScopeResolver(
            $ruleModel,
            Mockery::mock(SysAdminModel::class),
            $cache,
            $this->configMock(['notice' => '通知公告']),
            $this->loggerMock(),
        );

        $this->assertSame([['create_by', 'in', [3]]], $resolver->conditionsFor('notice'));
    }

    public function testFailOpenOnRuleLoadError(): void
    {
        $this->loginAs(3);

        $ruleModel = Mockery::mock(SysDataScopeRuleModel::class);
        $ruleModel->shouldReceive('where')->with('status', 1)->andReturnSelf();
        $ruleModel->shouldReceive('get')->andThrow(new RuntimeException('connection lost'));

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once();

        $resolver = new DataScopeResolver(
            $ruleModel,
            Mockery::mock(SysAdminModel::class),
            $this->cacheMock(null),
            $this->configMock(['notice' => '通知公告']),
            $logger,
        );

        // fail-open：规则加载失败不拦查询，返回空条件 + 告警
        $this->assertSame([], $resolver->conditionsFor('notice'));
    }

    // ==================== 辅助 ====================

    private function loginAs(int $id): void
    {
        Context::set('auth_user', ['id' => $id, 'admin_code' => "a{$id}", 'is_admin' => 0, 'status' => 1]);
    }

    private function setRequestPath(string $path): void
    {
        RequestContext::set(new PsrRequest('GET', $path));
    }

    /**
     * 伪造当前用户的角色 ID 列表（resolver 经 adminModel 关联查询取角色）.
     *
     * @param array<int, int> $roleIds
     */
    private function mockUserRoles(array $roleIds): void
    {
        // sys_role 与 sys_admin_role 同名列（id / status）联表会歧义，
        // 查询必须带 sys_role. 前缀，这里按限定列名断言
        $relation = Mockery::mock();
        $relation->shouldReceive('where')->with('sys_role.status', 1)->andReturnSelf();
        $relation->shouldReceive('pluck')->with('sys_role.id')->andReturn(new Collection($roleIds));

        $admin = Mockery::mock(stdClass::class);
        $admin->shouldReceive('roles')->andReturn($relation);

        $query = Mockery::mock(Builder::class);
        $query->shouldReceive('where')->with('id', 3)->andReturnSelf();
        $query->shouldReceive('first')->andReturn($admin);

        $this->adminModelMock = Mockery::mock(SysAdminModel::class);
        $this->adminModelMock->shouldReceive('newQuery')->andReturn($query);
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: array<int, mixed>}> $cachedRules
     */
    private function resolver(array $cachedRules, bool $withAdminModel = false): DataScopeResolver
    {
        return new DataScopeResolver(
            Mockery::mock(SysDataScopeRuleModel::class),
            $withAdminModel ? $this->adminModelMock : Mockery::mock(SysAdminModel::class),
            $this->cacheMock($cachedRules),
            $this->configMock(['notice' => '通知公告']),
            $this->loggerMock(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return array_merge([
            'table_name' => 'notice',
            'field' => 'create_by',
            'operator' => 'in',
            'value_source' => 'static',
            'value' => [3],
            'role_ids' => [],
            'admin_ids' => [],
            'api_pattern' => null,
        ], $overrides);
    }

    /**
     * @param null|array<int, array<string, mixed>> $cached
     */
    private function cacheMock(?array $cached): CacheInterface
    {
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->with(CacheKeys::DATA_SCOPE_RULES)->andReturn($cached);
        // 命中缓存时不应回写
        $cache->shouldNotReceive('set');

        return $cache;
    }

    /**
     * @param array<string, string> $tables
     */
    private function configMock(array $tables): ConfigInterface
    {
        $config = Mockery::mock(ConfigInterface::class);
        $config->shouldReceive('get')->with('data_scope.tables', [])->andReturn($tables);

        return $config;
    }

    private function loggerMock(): StdoutLoggerInterface
    {
        return Mockery::mock(StdoutLoggerInterface::class);
    }
}
