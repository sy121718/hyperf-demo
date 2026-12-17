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

namespace App\Controller\System;

use App\Controller\AbstractController;
use App\Dto\Attachment\AttachmentRequest;
use App\Dto\Attachment\AttachmentResponse;
use App\Dto\Attachment\FileCategoryRequest;
use App\Dto\Attachment\FileCategoryResponse;
use App\Service\Attachment as AttachmentAction;

class AttachmentController extends AbstractController
{
    public function list(AttachmentRequest $request): array
    {
        $result = container()->get(AttachmentAction\GetList::class)->handle($request);
        return $this->success(AttachmentResponse::page($result), '获取成功');
    }

    public function myList(AttachmentRequest $request): array
    {
        $result = container()->get(AttachmentAction\GetMyList::class)->handle($request);
        return $this->success(AttachmentResponse::page($result), '获取成功');
    }

    public function upload(AttachmentRequest $request): array
    {
        $result = container()->get(AttachmentAction\Upload::class)->handle($request);
        return $this->success(AttachmentResponse::saved($result), '上传成功');
    }

    /**
     * 真实文件上传（multipart，字段名 file），文件落盘并登记.
     */
    public function uploadFile(AttachmentRequest $request): array
    {
        $result = container()->get(AttachmentAction\UploadFile::class)->handle($request);
        return $this->success(AttachmentResponse::saved($result), '上传成功');
    }

    public function update(AttachmentRequest $request): array
    {
        $result = container()->get(AttachmentAction\Update::class)->handle($request);
        return $this->success(AttachmentResponse::saved($result), '更新成功');
    }

    public function delete(AttachmentRequest $request): array
    {
        container()->get(AttachmentAction\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }

    public function categoryList(FileCategoryRequest $request): array
    {
        $result = container()->get(AttachmentAction\Category\GetList::class)->handle($request);
        return $this->success(FileCategoryResponse::page($result), '获取成功');
    }

    public function categoryCreate(FileCategoryRequest $request): array
    {
        $result = container()->get(AttachmentAction\Category\Create::class)->handle($request);
        return $this->success(FileCategoryResponse::saved($result), '创建成功');
    }

    public function categoryUpdate(FileCategoryRequest $request): array
    {
        $result = container()->get(AttachmentAction\Category\Update::class)->handle($request);
        return $this->success(FileCategoryResponse::saved($result), '更新成功');
    }

    public function categoryDelete(FileCategoryRequest $request): array
    {
        container()->get(AttachmentAction\Category\Delete::class)->handle($request);
        return $this->success(null, '删除成功');
    }
}
