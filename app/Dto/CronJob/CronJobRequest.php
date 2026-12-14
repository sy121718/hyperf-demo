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

namespace App\Dto\CronJob;

use App\Dto\BaseRequestDto;

/**
 * 定时任务模块请求参数.
 */
class CronJobRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $job_name;

    public readonly ?string $job_category;

    public readonly ?string $description;

    public readonly ?string $cron_expression;

    public readonly ?string $command;

    public readonly ?int $status;

    public readonly ?int $sort_order;

    /**
     * 批量更新涉及的任务 ID 集合.
     */
    public readonly ?array $ids;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'job_name' => 'required|string|max:100',
                'cron_expression' => 'required|string|max:100',
                'command' => 'required|string|max:500',
                'job_category' => 'nullable|string|max:50',
                'description' => 'nullable|string',
                'status' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'job_name' => 'nullable|string|max:100',
                'cron_expression' => 'nullable|string|max:100',
                'command' => 'nullable|string|max:500',
                'job_category' => 'nullable|string|max:50',
                'description' => 'nullable|string',
                'status' => 'nullable|in:0,1',
                'sort_order' => 'nullable|integer|min:0',
            ],
            'list' => [
                ...$this->paginationRules(),
                'job_category' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            'batchUpdate' => [
                'ids' => 'required|array|min:1',
                'ids.*' => 'integer|min:1',
                'status' => 'nullable|in:0,1',
                'job_category' => 'nullable|string|max:50',
            ],
            // 单行操作：主键在路由参数里，由基类 validationData() 并入校验数据
            'info', 'delete', 'run' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        return ['id', 'ids'];
    }
}
