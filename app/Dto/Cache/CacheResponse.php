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

namespace App\Dto\Cache;

use App\Dto\BaseResponse;

/**
 * 缓存管理模块响应字段白名单.
 */
class CacheResponse extends BaseResponse
{
    /**
     * 可清除模块列表：[{ value, label }].
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public static function modules(array $rows): array
    {
        return array_map(
            static fn (array $row) => static::pick($row, ['value', 'label']),
            $rows
        );
    }

    /**
     * 清除回执：{ cleared, total_deleted, is_full_clear }.
     */
    public static function clear(array $result): array
    {
        return static::pick($result, ['cleared', 'total_deleted', 'is_full_clear']);
    }
}
