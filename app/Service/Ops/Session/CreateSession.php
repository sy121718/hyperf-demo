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

namespace App\Service\Ops\Session;

use App\Common\Utils\UserAgent;
use App\Model\Admin\SysAdminSessionsModel;
use DateTimeImmutable;
use DateTimeZone;

use function Hyperf\Support\env;

class CreateSession
{
    public function __construct(
        protected SysAdminSessionsModel $sessionModel,
    ) {
    }

    /**
     * 创建管理员登录会话，返回新会话 ID.
     *
     * 返回 ID 供调用方关联（登录日志的 session_id 列指向这里），
     * 与项目里其它写操作 Action 返回 id 的口径一致。
     *
     * @param array $data 包含 admin_id, token, user_agent, ip
     */
    public function handle(array $data): int
    {
        $adminId = (int) ($data['admin_id'] ?? 0);
        $token = $data['token'] ?? '';
        $userAgent = $data['user_agent'] ?? '';
        $ip = $data['ip'] ?? '';

        $ttl = (int) env('JWT_TTL', 7200);
        $now = millisecond();

        $session = $this->sessionModel->create([
            'admin_id' => $adminId,
            'device_type' => UserAgent::deviceType($userAgent),
            'device_info' => mb_substr($userAgent, 0, 200),
            'token_hash' => tokenHash($token),
            'login_ip' => $ip,
            'login_time' => $now,
            'last_active_time' => $now,
            'expires_time' => (new DateTimeImmutable("+{$ttl} seconds", new DateTimeZone('UTC')))
                ->format('Y-m-d H:i:s.v'),
            'status' => 1,
            'create_by' => $adminId,
        ]);

        return (int) $session->id;
    }
}
