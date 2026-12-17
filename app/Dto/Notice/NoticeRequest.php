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

use App\Dto\BaseRequestDto;

/**
 * 通知公告模块请求参数.
 *
 * 单条 CRUD 与发布/定向/已读等动作共用这一个类，按路由动作切换规则。
 */
class NoticeRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $title;

    public readonly ?string $content;

    public readonly ?int $notice_type;

    public readonly ?int $is_top;

    public readonly ?int $is_popup;

    public readonly ?string $publish_time;

    /**
     * 过期时间，可能传时间戳或日期字符串，保留原始类型。
     */
    public readonly mixed $expire_time;

    public readonly ?int $status;

    public readonly ?int $notice_id;

    public readonly ?int $target_type;

    public readonly ?array $target_ids;

    public readonly ?array $target_users;

    public readonly ?string $start_date;

    public readonly ?string $end_date;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'create' => [
                'title' => 'required|string|max:200',
                'content' => 'nullable|string',
                'notice_type' => 'nullable|integer|min:0',
                'is_top' => 'nullable|in:0,1',
                'is_popup' => 'nullable|in:0,1',
                'publish_time' => 'nullable|string|max:30',
                'expire_time' => 'nullable',
                'status' => 'nullable|in:0,1,2',
            ],
            'update' => [
                'id' => 'required|integer|min:1',
                'title' => 'nullable|string|max:200',
                'content' => 'nullable|string',
                'notice_type' => 'nullable|integer|min:0',
                'is_top' => 'nullable|in:0,1',
                'is_popup' => 'nullable|in:0,1',
                'publish_time' => 'nullable|string|max:30',
                'expire_time' => 'nullable',
                'status' => 'nullable|in:0,1,2',
            ],
            'publish', 'withdraw' => [
                'id' => 'required|integer|min:1',
                'publish_time' => 'nullable|string|max:30',
            ],
            'setTargets' => [
                'id' => 'required|integer|min:1',
                'target_type' => 'required|integer|min:1',
                'target_ids' => 'nullable|array',
                'target_ids.*' => 'integer|min:1',
            ],
            // 已读记录归属登录用户，不校验也不接受请求体里的 user_id
            'markRead' => [
                'notice_id' => 'required|integer|min:1',
            ],
            'batchPush' => [
                'notice_id' => 'required|integer|min:1',
                'target_users' => 'required|array|min:1',
                'target_users.*' => 'integer|min:1',
            ],
            // 详情/删除/目标人群只需主键：路由参数由基类 validationData() 并入校验数据
            'info', 'delete', 'getTargets' => [
                'id' => 'required|integer|min:1',
            ],
            'statistics' => [
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
            ],
            'userNotices' => [
                ...$this->paginationRules(),
                'notice_type' => 'nullable|integer|min:0',
            ],
            // 管理端列表：多返回 status / is_top / is_popup 三类筛选
            'list', 'myList' => [
                ...$this->paginationRules(),
                'notice_type' => 'nullable|integer|min:0',
                'is_top' => 'nullable|in:0,1',
                'is_popup' => 'nullable|in:0,1',
                'status' => 'nullable|in:0,1,2',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        return [
            'id', 'notice_id', 'target_type', 'target_ids',
            'target_users', 'start_date', 'end_date',
        ];
    }
}
