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

namespace App\Dto\Attachment;

use App\Dto\BaseResponse;

/**
 * 文件分类模块响应字段白名单.
 */
class FileCategoryResponse extends BaseResponse
{
    protected static function listFields(): array
    {
        return [
            'id', 'category_name', 'category_code', 'parent_id',
            'sort_order', 'icon', 'status', 'create_time',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'category_name', 'category_code', 'parent_id',
            'sort_order', 'icon', 'status',
            'create_by', 'update_by', 'create_time', 'update_time',
        ];
    }

    protected static function savedFields(): array
    {
        return ['id', 'category_code'];
    }
}
