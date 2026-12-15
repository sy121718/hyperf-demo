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
use App\Service\CronJob\RunDue;
use Hyperf\Collection\Collection;
use Hyperf\Crontab\Parser;
use Hyperf\Database\Model\Builder;
use Hyperf\Logger\LoggerFactory;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class RunDueTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testRunsDueJobAndSkipsOthers(): void
    {
        // 每分钟到期；小时 99 永不匹配；非法表达式兜底跳过
        $jobs = new Collection([
            $this->job(1, '每分钟任务', '* * * * *'),
            $this->job(2, '永不到期', '0 99 * * *'),
            $this->job(3, '非法表达式', 'not-a-cron'),
        ]);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('get')->andReturn($jobs);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('where')->with('status', 1)->andReturn($builder);

        $run = Mockery::mock(Run::class);
        $run->shouldReceive('handle')->with(Mockery::type(CronJobRequest::class))->once();

        $action = new RunDue($model, new Parser(), $run, $this->loggerFactory());

        $this->assertSame([['job_id' => 1, 'job_name' => '每分钟任务']], $action->handle());
    }

    public function testOneFailingJobDoesNotBlockOthers(): void
    {
        // 第一个任务抛异常（如扫描后被删除），不应打断第二个到期任务
        $jobs = new Collection([
            $this->job(1, '坏任务', '* * * * *'),
            $this->job(2, '好任务', '* * * * *'),
        ]);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('get')->andReturn($jobs);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('where')->with('status', 1)->andReturn($builder);

        $run = Mockery::mock(Run::class);
        $run->shouldReceive('handle')
            ->with(Mockery::on(static fn (CronJobRequest $r): bool => $r->id === 1))
            ->andThrow(new BusinessException(404, '定时任务不存在'))
            ->once();
        $run->shouldReceive('handle')
            ->with(Mockery::on(static fn (CronJobRequest $r): bool => $r->id === 2))
            ->andReturn(['job_id' => 2])
            ->once();

        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('定时任务执行失败', Mockery::on(
            static fn (array $ctx): bool => ($ctx['job_id'] ?? null) === 1
        ));

        $loggerFactory = Mockery::mock(LoggerFactory::class);
        $loggerFactory->shouldReceive('get')->with('cron-job')->andReturn($logger);

        $action = new RunDue($model, new Parser(), $run, $loggerFactory);

        $this->assertSame([['job_id' => 2, 'job_name' => '好任务']], $action->handle());
    }

    public function testRunsNothingWhenAllJobsIdle(): void
    {
        $jobs = new Collection([
            $this->job(1, '永不到期', '0 99 * * *'),
            $this->job(2, '非法表达式', '???'),
        ]);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('get')->andReturn($jobs);

        $model = Mockery::mock(SysCronJobModel::class);
        $model->shouldReceive('where')->with('status', 1)->andReturn($builder);

        $run = Mockery::mock(Run::class);
        $run->shouldNotReceive('handle');

        $action = new RunDue($model, new Parser(), $run, $this->loggerFactory());

        $this->assertSame([], $action->handle());
    }

    /**
     * 无失败发生时的空日志工厂.
     */
    private function loggerFactory(): MockInterface
    {
        $loggerFactory = Mockery::mock(LoggerFactory::class);
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');
        $loggerFactory->shouldReceive('get')->with('cron-job')->andReturn($logger);

        return $loggerFactory;
    }

    private function job(int $id, string $name, string $rule): SysCronJobModel
    {
        $job = Mockery::mock(SysCronJobModel::class);
        $job->shouldReceive('getAttribute')->with('id')->andReturn($id);
        $job->shouldReceive('getAttribute')->with('job_name')->andReturn($name);
        $job->shouldReceive('getAttribute')->with('cron_expression')->andReturn($rule);

        return $job;
    }
}
