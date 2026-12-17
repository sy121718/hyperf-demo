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

namespace App\Dto\Email;

use App\Dto\BaseRequestDto;

/**
 * 邮件模块请求参数（发送 + 模板）.
 *
 * 收件人支持两种写法：to 单个，to_list 批量；后者优先。
 */
class EmailRequest extends BaseRequestDto
{
    public readonly ?int $id;

    // ==================== 发送相关 ====================

    public readonly ?string $to;

    /**
     * @var null|array<int, string>
     */
    public readonly ?array $to_list;

    public readonly ?string $subject;

    public readonly ?string $content;

    public readonly ?int $template_id;

    // ==================== 模板相关 ====================

    public readonly ?string $template_name;

    public readonly ?string $template_code;

    public readonly ?string $template_type;

    /**
     * 模板变量：create/update 时为声明（{"name": "用户名"}），
     * send 时为发送时的替换值（{"name": "张三"}），留空的键不替换.
     */
    public readonly ?array $variables;

    public readonly ?int $status;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'send' => [
                'subject' => 'required|string|max:200',
                'content' => 'required|string',
                'to' => 'nullable|email|max:100',
                'to_list' => 'nullable|array|min:1',
                'to_list.*' => 'email|max:100',
                'template_id' => 'nullable|integer|min:1',
                // 发送时的变量替换值；留空的键不替换，由收件人上下文兜底
                'variables' => 'nullable|array',
                'variables.*' => 'nullable|string|max:500',
            ],
            'testSend' => [
                'to' => 'required|email|max:100',
            ],
            'sendRecords', 'mySendRecords' => [
                ...$this->paginationRules(),
                'status' => 'nullable|in:0,1,2,3',
                'template_id' => 'nullable|integer|min:1',
            ],
            'templateList' => [
                ...$this->paginationRules(),
                'template_type' => 'nullable|string|max:20',
                'status' => 'nullable|in:0,1',
            ],
            'templateCreate' => [
                'template_name' => 'required|string|max:100',
                'template_code' => 'required|string|max:50',
                // subject/content 在库里是 NOT NULL 且无默认值，必须先卡住
                'subject' => 'required|string|max:200',
                'content' => 'required|string',
                'template_type' => 'nullable|string|max:20',
                'variables' => 'nullable|array',
                'status' => 'nullable|in:0,1',
            ],
            'templateUpdate' => [
                'id' => 'required|integer|min:1',
                'template_name' => 'nullable|string|max:100',
                'template_code' => 'nullable|string|max:50',
                'subject' => 'nullable|string|max:200',
                'content' => 'nullable|string',
                'template_type' => 'nullable|string|max:20',
                'variables' => 'nullable|array',
                'status' => 'nullable|in:0,1',
            ],
            // 模板删除：主键在路由参数里，由基类 validationData() 并入校验数据
            'templateDelete' => [
                'id' => 'required|integer|min:1',
            ],
            default => [],
        };
    }

    /**
     * 收件人列表：to 单个时包成数组，to_list 优先.
     *
     * @return array<int, string>
     */
    public function recipients(): array
    {
        if (! empty($this->to_list)) {
            return $this->to_list;
        }

        return $this->to === null ? [] : [$this->to];
    }

    protected function virtualFields(): array
    {
        return ['id', 'to', 'to_list'];
    }
}
