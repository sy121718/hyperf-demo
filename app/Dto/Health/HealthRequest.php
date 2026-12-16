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

namespace App\Dto\Health;

use App\Dto\BaseRequestDto;

/**
 * 健康检查请求参数.
 *
 * 公开路由，无业务字段，只有深检查开关：
 * GET /health          浅检查（进程存活）
 * GET /health?deep=1   深检查（追加 MySQL/Redis 连通性）
 */
class HealthRequest extends BaseRequestDto
{
    public readonly ?bool $deep;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'check' => [
                'deep' => 'nullable|boolean',
            ],
            default => [],
        };
    }
}
