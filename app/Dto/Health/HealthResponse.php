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

use App\Dto\BaseResponse;

/**
 * 健康检查响应字段白名单.
 *
 * checks 仅在深检查且探测过时存在，pick() 对缺失键自动省略，
 * 浅检查响应天然不带该字段。
 */
class HealthResponse extends BaseResponse
{
    protected static function detailFields(): array
    {
        return ['status', 'app', 'env', 'time', 'checks'];
    }
}
