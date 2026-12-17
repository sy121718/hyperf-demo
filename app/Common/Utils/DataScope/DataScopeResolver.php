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

namespace App\Common\Utils\DataScope;

use App\Common\CacheKeys;
use App\Middleware\PermissionMiddleware;
use App\Model\Admin\SysAdminModel;
use App\Model\System\SysDataScopeRuleModel;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * 行级数据范围求值器.
 *
 * 按「当前协程的用户上下文」把启用的规则编译成 where 条件组：
 *   [field, operator, values], ...
 * 多条命中规则之间是 AND 关系（逐条收窄），in 与 not_in 叠加即
 * 「先圈范围再挖洞」。
 *
 * 规则命中 = 角色维度命中 且 管理员维度命中 且 接口维度命中：
 * - role_ids / admin_ids 为空 = 该维度不限；
 * - api_pattern 为空 = 全部接口生效，非空时仅路径匹配（支持 * 通配）时生效。
 *
 * 不加条件的三种情况（返回空数组）：
 * - 表不在 data_scope 配置注册表里；
 * - 无用户上下文（CLI / 队列消费者 / 定时任务，系统视角不设限）；
 * - 超级管理员（is_admin = 1）。
 */
class DataScopeResolver
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
        protected SysAdminModel $adminModel,
        protected CacheInterface $cache,
        protected ConfigInterface $config,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    /**
     * 计算指定表在当前请求上下文下应附加的条件组.
     *
     * @return array<int, array{0: string, 1: string, 2: array<int, mixed>}> [字段, 操作符, 值列表]
     */
    public function conditionsFor(string $table): array
    {
        $registry = $this->config->get('data_scope.tables', []);
        if (! is_array($registry) || ! array_key_exists($table, $registry)) {
            return [];
        }

        $user = Context::get('auth_user');
        if (! is_array($user) || (int) ($user['is_admin'] ?? 0) === 1) {
            return [];
        }

        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            return [];
        }

        try {
            $rules = $this->activeRules();
        } catch (Throwable $e) {
            // fail-open：规则加载失败时不拦查询，只告警。
            // 与限流中间件同一取舍：可用性优先，隔离性缺口靠日志暴露。
            $this->logger->warning('数据范围规则加载失败，本次查询跳过过滤: ' . $e->getMessage());

            return [];
        }

        $path = $this->currentPath();

        // 用户角色 ID 只在出现 role_ids 规则时才查库，且一次请求内只查一次
        $roleIds = null;
        $loadRoleIds = function () use (&$roleIds, $userId): array {
            return $roleIds ??= $this->roleIdsOf($userId);
        };

        $conditions = [];
        foreach ($rules as $rule) {
            if (($rule['table_name'] ?? '') !== $table) {
                continue;
            }

            $ruleRoleIds = $this->intList($rule['role_ids'] ?? []);
            if ($ruleRoleIds !== [] && array_intersect($ruleRoleIds, $loadRoleIds()) === []) {
                continue;
            }

            $ruleAdminIds = $this->intList($rule['admin_ids'] ?? []);
            if ($ruleAdminIds !== [] && ! in_array($userId, $ruleAdminIds, true)) {
                continue;
            }

            $pattern = $rule['api_pattern'] ?? null;
            if (is_string($pattern) && $pattern !== '') {
                // 无请求上下文（CLI 等）时带接口限定的规则不生效，属预期行为
                if ($path === null || ! fnmatch($pattern, $path)) {
                    continue;
                }
            }

            $conditions[] = [
                (string) $rule['field'],
                (string) $rule['operator'],
                $this->resolveValues($rule, $userId, $loadRoleIds),
            ];
        }

        return $conditions;
    }

    /**
     * 启用中的规则全集，整表缓存.
     *
     * 规则量小（每表个位数），整表一个 key 比按表分 key 省 SCAN 与失效心智；
     * 规则 CRUD 后由 Action 调 CacheKeys::flush 失效，TTL 只是兜底。
     *
     * @return array<int, array<string, mixed>>
     */
    private function activeRules(): array
    {
        $cached = $this->cache->get(CacheKeys::DATA_SCOPE_RULES);
        if (is_array($cached)) {
            return $cached;
        }

        // value / role_ids / admin_ids 已在模型里 cast 成数组，直接取属性
        $rules = $this->ruleModel
            ->where('status', 1)
            ->get()
            ->map(static fn ($rule): array => [
                'table_name' => (string) $rule->table_name,
                'field' => (string) $rule->field,
                'operator' => (string) $rule->operator,
                'value_source' => (string) $rule->value_source,
                'value' => $rule->value ?? [],
                'role_ids' => $rule->role_ids ?? [],
                'admin_ids' => $rule->admin_ids ?? [],
                'api_pattern' => $rule->api_pattern,
            ])
            ->all();

        $this->cache->set(CacheKeys::DATA_SCOPE_RULES, $rules, CacheKeys::TTL_LONG);

        return $rules;
    }

    /**
     * 当前请求的路由 pattern（已剥正则约束）.
     *
     * 复用 PermissionMiddleware::resolveApiPath，保证规则里的 api_pattern
     * 与权限字典的 api_path 写法完全一致（带参路由用 {id} 占位）。
     */
    private function currentPath(): ?string
    {
        $request = RequestContext::getOrNull();
        if ($request === null) {
            return null;
        }

        return PermissionMiddleware::resolveApiPath($request);
    }

    /**
     * 按取值来源解析规则的值列表.
     *
     * @param callable(): array<int, int> $loadRoleIds
     * @param array<string, mixed> $rule
     * @return array<int, mixed>
     */
    private function resolveValues(array $rule, int $userId, callable $loadRoleIds): array
    {
        return match ($rule['value_source'] ?? 'static') {
            'self' => [$userId],
            'role_ids' => $loadRoleIds(),
            default => $this->resolveStaticValues($rule),
        };
    }

    /**
     * 静态值：like 统一按「包含」语义，管理员只填关键字，通配符由引擎补.
     *
     * @param array<string, mixed> $rule
     * @return array<int, mixed>
     */
    private function resolveStaticValues(array $rule): array
    {
        $values = $this->scalarList($rule['value'] ?? []);

        if (($rule['operator'] ?? '') === 'like') {
            $values = array_map(static fn ($value) => "%{$value}%", $values);
        }

        return $values;
    }

    /**
     * 过滤出标量并去掉 null.
     *
     * @return array<int, mixed>
     */
    private function scalarList(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        return array_values(array_filter(
            $input,
            static fn ($value) => $value !== null && is_scalar($value)
        ));
    }

    /**
     * @return array<int, int>
     */
    private function intList(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $ints = array_map('intval', array_filter($input, static fn ($v) => is_scalar($v)));

        return array_values(array_filter($ints, static fn (int $v) => $v > 0));
    }

    /**
     * 用户启用中的角色 ID 列表，与 permissionCodes() 同口径（只算 status=1 的角色）.
     *
     * @return array<int, int>
     */
    private function roleIdsOf(int $adminId): array
    {
        $admin = $this->adminModel->newQuery()->where('id', $adminId)->first();
        if ($admin === null) {
            return [];
        }

        // sys_role 与 sys_admin_role 都有 id / status 列，联表查询必须带表前缀，
        // 否则 MySQL 报 Column 'id' in field list is ambiguous
        return $admin->roles()->where('sys_role.status', 1)->pluck('sys_role.id')->all();
    }
}
