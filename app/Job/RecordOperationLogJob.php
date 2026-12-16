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

namespace App\Job;

use App\Service\Log\RecordOperation;
use Hyperf\AsyncQueue\Job;

/**
 * 操作日志异步写入任务.
 *
 * 消费进程里没有请求 Context（无 auth_user、无 ServerRequest），
 * RecordOperation 原本从 Context 兜底的字段（操作人、api_path、
 * http_method、ip、user_agent）必须由生产端在 payload 里带全。
 *
 * Job 对象会整体序列化进 Redis，构造器只放数组；RecordOperation
 * 等服务依赖在 handle() 里从容器现取，避免被序列化携带。
 */
class RecordOperationLogJob extends Job
{
    public function __construct(public readonly array $payload)
    {
        // 重试上限钉在任务自身（参考 go_wp 的 MaxRetry 2）：
        // DB/Redis 瞬断时重试 2 次，仍失败进 failed 队列等 cron reload
        $this->setMaxAttempts(2);
    }

    public function handle(): void
    {
        container()->get(RecordOperation::class)->handle($this->payload);
    }
}
