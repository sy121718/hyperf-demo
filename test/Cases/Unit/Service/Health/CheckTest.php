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

namespace HyperfTest\Cases\Unit\Service\Health;

use App\Dto\Health\HealthRequest;
use App\Service\Health\Check;
use Hyperf\Database\ConnectionInterface;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Redis\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * 健康检查：浅检查零依赖，深检查逐项探测并聚合状态.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class CheckTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testShallowCheckTouchesNoDependency(): void
    {
        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldNotReceive('connection');

        $redis = Mockery::mock(Redis::class);
        $redis->shouldNotReceive('ping');

        $result = (new Check($resolver, $redis))->handle(HealthRequest::fromArray([]));

        $this->assertSame('ok', $result['status']);
        $this->assertArrayNotHasKey('checks', $result);
        $this->assertArrayHasKey('app', $result);
        $this->assertArrayHasKey('env', $result);
        $this->assertArrayHasKey('time', $result);
    }

    public function testDeepCheckAllHealthy(): void
    {
        $connection = Mockery::mock(ConnectionInterface::class);
        $connection->shouldReceive('select')->once()->with('SELECT 1')->andReturn([['1' => 1]]);

        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldReceive('connection')->once()->andReturn($connection);

        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('ping')->once()->andReturn(true);

        $result = (new Check($resolver, $redis))->handle(HealthRequest::fromArray(['deep' => true]));

        $this->assertSame('ok', $result['status']);
        $this->assertSame(['database' => 'ok', 'redis' => 'ok'], $result['checks']);
    }

    public function testDeepCheckDatabaseFailureDegradesStatus(): void
    {
        $connection = Mockery::mock(ConnectionInterface::class);
        $connection->shouldReceive('select')->andThrow(new RuntimeException('gone'));

        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldReceive('connection')->andReturn($connection);

        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('ping')->andReturn(true);

        $result = (new Check($resolver, $redis))->handle(HealthRequest::fromArray(['deep' => true]));

        $this->assertSame('degraded', $result['status']);
        $this->assertSame('fail', $result['checks']['database']);
        $this->assertSame('ok', $result['checks']['redis']);
    }

    public function testDeepCheckRedisFailureDegradesStatus(): void
    {
        $connection = Mockery::mock(ConnectionInterface::class);
        $connection->shouldReceive('select')->andReturn([['1' => 1]]);

        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldReceive('connection')->andReturn($connection);

        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('ping')->andThrow(new RuntimeException('redis down'));

        $result = (new Check($resolver, $redis))->handle(HealthRequest::fromArray(['deep' => true]));

        $this->assertSame('degraded', $result['status']);
        $this->assertSame('ok', $result['checks']['database']);
        $this->assertSame('fail', $result['checks']['redis']);
    }

    public function testDeepCheckConnectionResolverFailureDegradesStatus(): void
    {
        // 连接池都拿不到（配置错误等）：与查询失败同等对待
        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldReceive('connection')->andThrow(new RuntimeException('no pool'));

        $redis = Mockery::mock(Redis::class);
        $redis->shouldReceive('ping')->andReturn(true);

        $result = (new Check($resolver, $redis))->handle(HealthRequest::fromArray(['deep' => true]));

        $this->assertSame('degraded', $result['status']);
        $this->assertSame('fail', $result['checks']['database']);
    }
}
