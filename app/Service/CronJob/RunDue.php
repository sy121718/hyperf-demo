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

namespace App\Service\CronJob;

use App\Dto\CronJob\CronJobRequest;
use App\Model\CronJob\SysCronJobModel;
use Hyperf\Crontab\Parser;
use Hyperf\Logger\LoggerFactory;
use Throwable;

/**
 * 数据库定时任务调度入口.
 *
 * 由 config/autoload/crontab.php 注册的每分钟任务触发：扫描启用中的
 * sys_cron_job，用 Hyperf 的 Cron 解析器判断当前分钟是否到期，到期即
 * 交给 Run 执行（Run 负责跑命令并回写 last_sync_time）。
 *
 * 注意：到期判断按分钟粒度，六段式秒级表达式会落到所属分钟执行一次。
 */
class RunDue
{
    public function __construct(
        protected SysCronJobModel $cronJobModel,
        protected Parser $parser,
        protected Run $run,
        protected LoggerFactory $loggerFactory,
    ) {
    }

    /**
     * 扫描并执行当前分钟到期的任务.
     *
     * 单个任务失败不阻断本轮其余到期任务：失败记日志后继续。
     *
     * @return array<int, array{job_id: int, job_name: string}> 本轮执行的任务
     */
    public function handle(): array
    {
        $minute = (int) (time() / 60) * 60;

        $executed = [];
        foreach ($this->cronJobModel->where('status', 1)->get() as $job) {
            $rule = (string) $job->cron_expression;
            // 表达式非法的任务跳过，表单校验是第一道防线，这里是兜底
            if (! $this->parser->isValid($rule)) {
                continue;
            }

            if ($this->parser->parse($rule, $minute) === []) {
                continue;
            }

            try {
                // 调度器没有 HTTP 上下文，用 fromArray 脱离请求构造 DTO
                $this->run->handle(CronJobRequest::fromArray(['id' => (int) $job->id]));
                $executed[] = ['job_id' => (int) $job->id, 'job_name' => (string) $job->job_name];
            } catch (Throwable $e) {
                // 任务可能在扫描后被停用或删除、命令本身异常等，
                // 记日志跳过，不让单个坏任务打断整分钟的调度
                $this->loggerFactory->get('cron-job')->error('定时任务执行失败', [
                    'job_id' => (int) $job->id,
                    'job_name' => (string) $job->job_name,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $executed;
    }
}
