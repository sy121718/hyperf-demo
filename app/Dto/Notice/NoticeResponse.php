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

namespace App\Dto\Notice;

use App\Dto\BaseResponse;

/**
 * 通知公告模块响应字段白名单.
 */
class NoticeResponse extends BaseResponse
{
    /**
     * 创建回执：{ id }。Create Action 只返回主键，不是行记录.
     */
    public static function created(int $id): array
    {
        return ['id' => $id];
    }

    /**
     * 计数回执：{ count }.
     */
    public static function count(int $count): array
    {
        return ['count' => $count];
    }

    /**
     * 统计回执：{ type_stats, status_stats, total_read_count, date_range }.
     */
    public static function statistics(array $result): array
    {
        return static::pick($result, ['type_stats', 'status_stats', 'total_read_count', 'date_range']);
    }

    /**
     * 目标人群回执：{ notice_id, target_type, target_ids }，弹窗回显用.
     */
    public static function targets(array $result): array
    {
        return static::pick($result, ['notice_id', 'target_type', 'target_ids']);
    }

    protected static function listFields(): array
    {
        return [
            'id', 'title', 'notice_type', 'is_top', 'is_popup', 'status',
            'publish_time', 'expire_time', 'read_count', 'is_read', 'create_time',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'title', 'content', 'notice_type', 'is_top', 'is_popup',
            'status', 'publish_time', 'expire_time', 'read_count',
            'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'title'];
    }
}
