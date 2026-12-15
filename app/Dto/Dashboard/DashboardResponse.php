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

namespace App\Dto\Dashboard;

use App\Dto\BaseResponse;

/**
 * 概览页响应字段白名单.
 *
 * 跨模块聚合，没有单一模块的 Response 可挂靠，单独成类。
 */
class DashboardResponse extends BaseResponse
{
    /**
     * 概览信封：{ cards, activity }.
     *
     * cards 按卡片白名单裁剪；activity 是 trend/ranking 两个子集合，
     * 字段由各自 Action 决定，这里整体放行。
     *
     * @param array<int, array<string, mixed>> $cards
     * @param array<string, mixed> $activity
     */
    public static function overview(array $cards, array $activity): array
    {
        return [
            'cards' => array_map(
                static fn (array $card) => static::pick($card, ['key', 'title', 'value', 'path']),
                $cards
            ),
            'activity' => $activity,
        ];
    }
}
