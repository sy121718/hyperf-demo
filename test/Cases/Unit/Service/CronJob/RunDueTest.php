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
use App\Model\CronJob\SysCronJobModel;
use App\Service\CronJob\Run;
use App\Service\CronJob\RunDue;
use Hyperf\Collection\Collection;
use Hyperf\Crontab\Parser;
use Hyperf\Database\Model\Builder;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 * @coversNothing
 */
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

        $action = new RunDue($model, new Parser(), $run);

        $this->assertSame([['job_id' => 1, 'job_name' => '每分钟任务']], $action->handle());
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

        $action = new RunDue($model, new Parser(), $run);

        $this->assertSame([], $action->handle());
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
