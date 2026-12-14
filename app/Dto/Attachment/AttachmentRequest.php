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

use App\Dto\BaseRequestDto;

/**
 * 附件模块请求参数.
 */
class AttachmentRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $file_name;

    public readonly ?string $file_path;

    public readonly ?int $file_size;

    public readonly ?string $file_type;

    public readonly ?string $mime_type;

    public readonly ?string $storage_type;

    public readonly ?string $storage_path;

    public readonly ?string $url;

    public readonly ?string $md5;

    public readonly ?string $sha256;

    public readonly ?int $width;

    public readonly ?int $height;

    public readonly ?int $category_id;

    public readonly ?int $status;

    public readonly ?array $extra_info;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'upload' => [
                'file_name' => 'required|string|max:255',
                'file_path' => 'required|string|max:500',
                'file_size' => 'required|integer|min:0',
                'file_type' => 'required|string|max:50',
                'mime_type' => 'nullable|string|max:100',
                'storage_type' => 'nullable|string|max:50',
                'storage_path' => 'nullable|string|max:500',
                'url' => 'nullable|string|max:500',
                'md5' => 'nullable|string|max:32',
                'category_id' => 'nullable|integer|min:1',
                'extra_info' => 'nullable|array',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'file_name' => 'nullable|string|max:255',
                'file_type' => 'nullable|string|max:50',
                'storage_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
                'category_id' => 'nullable|integer|min:1',
                'mime_type' => 'nullable|string|max:100',
                'storage_path' => 'nullable|string|max:500',
                'url' => 'nullable|string|max:500',
                'extra_info' => 'nullable|array',
            ],
            'list', 'myList' => [
                ...$this->paginationRules(),
                'category_id' => 'nullable|integer|min:1',
                'file_type' => 'nullable|string|max:50',
                'storage_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1',
            ],
            // 单行操作：主键在路由参数里，由基类 validationData() 并入校验数据
            'delete' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        return ['id'];
    }
}
