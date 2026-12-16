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

namespace HyperfTest\Cases\Unit\Job;

use App\Job\RecordOperationLogJob;
use App\Job\SendPendingEmailJob;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 队列任务的重试上限与 payload 承载.
 *
 * 重试上限必须钉在任务自身：默认 0 表示首次异常直接进 failed 队列，
 * 基础设施瞬断（DB/Redis 抖动几秒）没有重试机会。
 * @internal
 */
#[CoversNothing]
#[Internal]
class JobTest extends TestCase
{
    public function testRecordOperationLogJobRetryCap(): void
    {
        $job = new RecordOperationLogJob(['operation' => 'role:create']);

        $this->assertSame(2, $job->getMaxAttempts());
    }

    public function testRecordOperationLogJobCarriesPayload(): void
    {
        // 消费进程无请求 Context，payload 是日志字段的唯一载体
        $payload = ['operation' => 'role:create', 'admin_id' => 5];
        $job = new RecordOperationLogJob($payload);

        $this->assertSame($payload, $job->payload);
    }

    public function testSendPendingEmailJobRetryCap(): void
    {
        $job = new SendPendingEmailJob();

        $this->assertSame(2, $job->getMaxAttempts());
    }

    public function testJobsUseDefaultPool(): void
    {
        // 两个任务都推 default 池；改池名必须同步 async_queue 配置
        $this->assertSame('default', (new RecordOperationLogJob([]))->getPoolName());
        $this->assertSame('default', (new SendPendingEmailJob())->getPoolName());
    }
}
