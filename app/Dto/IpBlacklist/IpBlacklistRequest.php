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

use App\Dto\BaseRequestDto;

/**
 * IP 黑名单模块请求参数.
 */
class IpBlacklistRequest extends BaseRequestDto
{
    public readonly ?int $id;

    public readonly ?string $ip_address;

    public readonly ?string $error_type;

    public readonly ?string $ban_reason;

    public readonly ?int $ban_duration;

    public readonly ?string $remark;

    public readonly ?int $status;

    /**
     * 列表页按拉黑时间区间筛选.
     */
    public readonly ?string $start_date;

    public readonly ?string $end_date;

    public function rules(): array
    {
        return match ($this->getRouteAction()) {
            'ban' => [
                'ip_address' => 'required|ip',
                'error_type' => 'nullable|string|max:50',
                'ban_reason' => 'nullable|string|max:500',
                'ban_duration' => 'nullable|integer|min:1|max:525600',
                'remark' => 'nullable|string|max:500',
            ],
            'unban' => [
                'id' => 'required|integer|min:1',
            ],
            'check' => [
                'ip_address' => 'required|ip',
            ],
            'list' => [
                ...$this->paginationRules(),
                'ip_address' => 'nullable|string|max:45',
                'error_type' => 'nullable|string|max:50',
                'status' => 'nullable|in:0,1,2',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
            ],
            default => [],
        };
    }

    protected function virtualFields(): array
    {
        return ['id', 'start_date', 'end_date'];
    }
}
