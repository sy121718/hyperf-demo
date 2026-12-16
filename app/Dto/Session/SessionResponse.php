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

namespace App\Dto\Session;

use App\Dto\BaseResponse;

/**
 * 在线会话模块响应字段白名单.
 *
 * token_hash 是凭据派生值，一律不对外输出。
 */
class SessionResponse extends BaseResponse
{
    /**
     * 操作计数回执：{ count }.
     */
    public static function count(int $count): array
    {
        return ['count' => $count];
    }

    protected static function listFields(): array
    {
        return [
            'id', 'admin_id', 'device_type', 'login_ip', 'location', 'isp',
            'user_agent', 'login_time', 'last_active_time', 'status',
            // 预加载的 admin 关联，输出成 admin_name / admin_username
            'admin_name' => 'admin.name',
            'admin_username' => 'admin.username',
        ];
    }

    protected static function detailFields(): array
    {
        return [
            'id', 'admin_id', 'device_type', 'device_info', 'login_ip', 'location',
            'isp', 'user_agent', 'login_time', 'last_active_time', 'expires_time', 'status',
        ];
    }
}
