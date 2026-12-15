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
use Symfony\Component\Process\Process;
use Throwable;

use function Hyperf\Support\now;

class Run
{
    public function __construct(
        protected SysCronJobModel $cronJobModel,
    ) {
    }

    public function handle(CronJobRequest $request): array
    {
        $id = (int) $request->id;
        $job = $this->cronJobModel->findOrNotFound($id, '定时任务');

        if ($job->status != 1) {
            paramError('任务未启用，无法执行');
        }

        try {
            // 按空格切分且保留引号内参数（如 send "a b" 应为一个参数）；
            // escape 必须显式传入，否则 PHP 8.5 起触发弃用告警
            $commandArgs = array_values(array_filter(
                str_getcsv((string) $job->command, ' ', '"', '\\'),
                static fn (string $arg): bool => $arg !== ''
            ));

            $process = new Process($commandArgs);
            $process->setTimeout(120);
            $process->run();

            // 记录本次执行时间，界面上的「上次执行时间」即此字段
            $job->update(['last_sync_time' => now()->format('Y-m-d H:i:s.v')]);

            return [
                'job_id' => $job->id,
                'job_name' => $job->job_name,
                'exit_code' => $process->getExitCode(),
                'output' => $process->getOutput(),
                'error_output' => $process->getErrorOutput(),
                'success' => $process->isSuccessful(),
            ];
        } catch (Throwable $e) {
            paramError('执行任务失败: ' . $e->getMessage());
        }
    }
}
