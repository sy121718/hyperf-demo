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

namespace App\Service\Admin\Auth;

use App\Dto\Auth\LoginRequest;
use App\Model\Admin\SysAdminModel;
use App\Service\Ops\Session\CreateSession;
use DateTimeImmutable;
use DateTimeZone;
use Firebase\JWT\JWT;
use Hyperf\HttpServer\Contract\RequestInterface;

use function Hyperf\Support\env;

class Login
{
    public function __construct(
        protected SysAdminModel $adminModel,
        protected CreateSession $createSessionAction,
        protected RequestInterface $request,
    ) {
    }

    /**
     * 执行管理员登录.
     *
     * 防爆破分两层：控制器层按 IP 令牌桶限流拦快速尝试，
     * 这里按账号累计失败次数拦慢速尝试——连续失败达到阈值后锁定一段时间，
     * 锁定期满自动解锁并重新计数。
     *
     * @return array{token: string, token_type: string, expires_in: int, admin_info: array}
     */
    public function handle(LoginRequest $request): array
    {
        $username = (string) $request->username;
        $password = (string) $request->password;

        empty($username) && paramError('用户名不能为空');
        empty($password) && paramError('密码不能为空');

        $admin = $this->adminModel->where('username', $username)->first();
        ! $admin && paramError('账号或密码错误');

        $this->assertNotLocked($admin);
        $admin->status !== 1 && paramError('账号已被禁用');
        ! password_verify($password, $admin->password) && $this->registerFailure($admin);

        // 旧哈希透明升级：算法或参数低于当前标准时（库内历史
        // bcrypt 哈希即属此类），登录成功即重哈希为 Argon2id，
        // 由下方 save() 一并落库，无需人工批量迁移
        if (password_needs_rehash((string) $admin->password, PASSWORD_ARGON2ID, PASSWORD_ARGON2_OPTIONS)) {
            $admin->password = hashPassword($password);
        }

        $ttl = (int) env('JWT_TTL', 7200);
        $now = time();
        $payload = [
            'sub' => $admin->id,
            'iat' => $now,
            'exp' => $now + $ttl,
            'username' => $admin->username,
            // jti 随机标识本次签发：没有它，同一秒内同 payload 的两次登录
            // 会得到字节相同的 token，会话行无法区分（存量重复哈希即由此
            // 而来），也是 token_hash 唯一索引的前提
            'jti' => bin2hex(random_bytes(16)),
        ];
        $secret = (string) env('JWT_SECRET', '');
        $algo = (string) env('JWT_ALGO', 'HS256');
        $token = JWT::encode($payload, $secret, $algo);

        $admin->last_login_time = millisecond();
        $admin->last_login_ip = clientIp($this->request);
        $admin->login_failure_count = 0;
        $admin->locked_until_time = null;
        $admin->save();

        $this->createSessionAction->handle([
            'admin_id' => $admin->id,
            'token' => $token,
            'user_agent' => $this->request->getHeaderLine('User-Agent'),
            'ip' => clientIp($this->request),
        ]);

        $adminInfo = $admin->toArray();
        unset($adminInfo['password']);

        return [
            'token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $ttl,
            'admin_info' => $adminInfo,
        ];
    }

    /**
     * 锁定期内拒绝登录；锁定期已满则就地解锁，重新计数.
     *
     * @param mixed $admin 管理员模型（不标注类型以兼容单测的 stdClass mock）
     */
    private function assertNotLocked(mixed $admin): void
    {
        $lockedUntil = $admin->locked_until_time;
        if ($lockedUntil === null || $lockedUntil === '') {
            return;
        }

        $lockedUntilTs = strtotime((string) $lockedUntil);
        if ($lockedUntilTs === false) {
            return;
        }

        if ($lockedUntilTs > time()) {
            $minutes = (int) ceil(($lockedUntilTs - time()) / 60);
            paramError("账号已锁定，请 {$minutes} 分钟后再试", 403);
        }

        // 锁定期已满：清掉锁定状态，本次登录按全新计数走
        $admin->locked_until_time = null;
        $admin->login_failure_count = 0;
    }

    /**
     * 记录一次密码失败；达到阈值时上锁.
     *
     * @param mixed $admin 管理员模型（不标注类型以兼容单测的 stdClass mock）
     */
    private function registerFailure(mixed $admin): never
    {
        $maxFailures = (int) env('LOGIN_MAX_FAILURES', 5);
        $lockMinutes = (int) env('LOGIN_LOCK_MINUTES', 15);

        $admin->login_failure_count = (int) $admin->login_failure_count + 1;
        $admin->last_failure_time = millisecond();

        if ($admin->login_failure_count >= $maxFailures) {
            $admin->locked_until_time = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify("+{$lockMinutes} minutes")
                ->format('Y-m-d H:i:s.v');
        }

        $admin->save();

        paramError('账号或密码错误');
    }
}
