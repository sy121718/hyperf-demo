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

namespace HyperfTest\Cases\Unit\Service\CronJob;

use App\Dto\CronJob\CronJobRequest;
use App\Exception\BusinessException;
use App\Model\CronJob\SysCronJobModel;
use App\Service\CronJob\Run;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class RunTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testRunNotFound(): void
    {
        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('findOrNotFound')
            ->with(999, '定时任务')
            ->andThrow(new BusinessException(404, '定时任务不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);

        (new Run($model))->handle(CronJobRequest::fromArray(['id' => 999]));
    }

    public function testRunDisabledJob(): void
    {
        $job = $this->fakeJob(['status' => 0]);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '定时任务')->andReturn($job);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('任务未启用，无法执行');

        (new Run($model))->handle(CronJobRequest::fromArray(['id' => 1]));
    }

    public function testRunExecutesCommandAndRecordsSyncTime(): void
    {
        $job = $this->fakeJob(['status' => 1, 'command' => '/bin/echo hello']);

        $job->shouldReceive('update')->once()->withArgs(
            static function (array $data): bool {
                return isset($data['last_sync_time']);
            }
        )->andReturn(true);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '定时任务')->andReturn($job);

        $result = (new Run($model))->handle(CronJobRequest::fromArray(['id' => 1]));

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['exit_code']);
        $this->assertStringContainsString('hello', $result['output']);
    }

    public function testRunKeepsQuotedArgumentsAsOneArg(): void
    {
        // 引号内的空格不应把参数拆开：php 接收到的 $1 应是完整的 "a b"
        $job = $this->fakeJob([
            'status' => 1,
            'command' => '/bin/sh -c "echo [$1]" _ "a b"',
        ]);
        $job->shouldReceive('update')->byDefault()->andReturn(true);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '定时任务')->andReturn($job);

        $result = (new Run($model))->handle(CronJobRequest::fromArray(['id' => 1]));

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('[a b]', $result['output']);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function fakeJob(array $overrides = []): SysCronJobModel
    {
        $defaults = [
            'id' => 1,
            'job_name' => '测试任务',
            'status' => 1,
            'command' => '/bin/true',
            'cron_expression' => '* * * * *',
        ];
        $attrs = array_merge($defaults, $overrides);

        $job = Mockery::mock(SysCronJobModel::class);
        foreach ($attrs as $key => $value) {
            $job->shouldReceive('getAttribute')->with($key)->andReturn($value);
            $job->shouldReceive('__get')->with($key)->andReturn($value);
        }
        $job->shouldReceive('update')->byDefault()->andReturn(true);

        return $job;
    }
}
