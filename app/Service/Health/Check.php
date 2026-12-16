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

namespace App\Service\Health;

use App\Dto\Health\HealthRequest;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Redis\Redis;
use Throwable;

use function Hyperf\Support\env;

/**
 * 存活与健康检查.
 *
 * 浅检查（默认）：进程能响应即 ok，供负载均衡/容器探针使用，
 * 不触达任何外部依赖，成本约等于一次路由分发。
 *
 * 深检查（deep=true）：追加 MySQL 与 Redis 连通性探测，
 * 任一失败把 status 降为 degraded 并在 checks 里标明失败项。
 * 深检查用于人工排障与部署后验收，不建议给高频探针用
 * （每次都会真实打一次库和 Redis）。
 */
class Check
{
    public function __construct(
        protected ConnectionResolverInterface $connectionResolver,
        protected Redis $redis,
    ) {
    }

    /**
     * @return array{status: string, app: string, env: string, time: string, checks?: array<string, string>}
     */
    public function handle(HealthRequest $request): array
    {
        $deep = (bool) $request->deep;

        $data = [
            'status' => 'ok',
            'app' => (string) env('APP_NAME', 'hyperf'),
            'env' => (string) env('APP_ENV', 'production'),
            'time' => millisecond(),
        ];

        if (! $deep) {
            return $data;
        }

        $checks = [
            'database' => $this->checkDatabase() ? 'ok' : 'fail',
            'redis' => $this->checkRedis() ? 'ok' : 'fail',
        ];

        $data['checks'] = $checks;
        if (in_array('fail', $checks, true)) {
            $data['status'] = 'degraded';
        }

        return $data;
    }

    private function checkDatabase(): bool
    {
        try {
            $this->connectionResolver->connection()->select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            // phpredis ping 返回 true；连接池不可用时 __call 抛异常
            return (bool) $this->redis->ping();
        } catch (Throwable) {
            return false;
        }
    }
}
