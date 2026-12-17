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

namespace App\Service\Ops\LoginLog;

use App\Common\Utils\UserAgent;
use App\Model\Admin\SysLoginLogModel;

/**
 * 记录一次登录尝试（成功与失败都写）.
 *
 * 此前 sys_login_log 只有表、模型和查询入口（登录日志页、概览登录趋势），
 * 全项目没有任何写入方，页面永远是空的。这里补上写入端：登录成功记一条
 * status=1，密码错误、账号锁定、账号禁用等失败路径各记一条 status=0，
 * msg 写明原因。失败记录才是登录日志的主要价值——爆破尝试、锁定事件
 * 都靠它留痕。
 *
 * 同步写库而操作日志走队列：登录频次远低于写操作，一次 INSERT 不值得
 * 排队；调用方（Login）负责把本 Action 的异常兜住，日志失败不拖垮登录。
 */
class RecordLogin
{
    public function __construct(
        protected SysLoginLogModel $logModel,
    ) {
    }

    /**
     * 写入一条登录日志，返回新记录 ID.
     *
     * @param array{
     *     user_id?: int,
     *     username: string,
     *     ip?: string,
     *     user_agent?: string,
     *     status: int,
     *     msg?: null|string,
     *     session_id?: null|int
     * } $data
     */
    public function handle(array $data): int
    {
        $userAgent = (string) ($data['user_agent'] ?? '');

        $log = $this->logModel->create([
            'user_id' => (int) ($data['user_id'] ?? 0),
            'username' => (string) $data['username'],
            'ip_address' => (string) ($data['ip'] ?? ''),
            // 列宽 VARCHAR(500)，超长截断避免插入报错（与附件文件名同款处理）
            'user_agent' => $userAgent !== '' ? mb_substr($userAgent, 0, 500) : null,
            'device_type' => UserAgent::deviceType($userAgent),
            'login_time' => millisecond(),
            'status' => (int) $data['status'],
            'msg' => $data['msg'] ?? null,
            'session_id' => isset($data['session_id']) ? (int) $data['session_id'] : null,
        ]);

        return (int) $log->id;
    }
}
