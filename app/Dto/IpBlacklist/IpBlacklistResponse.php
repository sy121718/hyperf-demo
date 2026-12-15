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

namespace App\Dto\IpBlacklist;

use App\Dto\BaseResponse;

/**
 * IP 黑名单模块响应字段白名单.
 */
class IpBlacklistResponse extends BaseResponse
{
    /**
     * IP 检测回执：{ is_banned, ban_info }.
     *
     * ban_info 未命中时为 null（键保留，前端据此区分「未拉黑」与「字段缺失」）。
     */
    public static function check(mixed $record): array
    {
        return [
            'is_banned' => $record !== null,
            'ban_info' => $record !== null ? static::detail($record) : null,
        ];
    }

    protected static function listFields(): array
    {
        return [
            'id', 'ip_address', 'error_type', 'ban_reason', 'ban_duration',
            'banned_time', 'banned_until_time', 'ban_count', 'status', 'create_time',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'ip_address', 'error_type', 'ban_reason', 'ban_duration',
            'banned_time', 'banned_until_time', 'ban_count', 'operator_id',
            'remark', 'status', 'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'ip_address', 'status'];
    }
}
