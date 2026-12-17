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
use App\Service\Ops\LoginLog\RecordLogin;
use App\Service\Ops\Session\CreateSession;
use DateTimeImmutable;
use DateTimeZone;
use Firebase\JWT\JWT;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpServer\Contract\RequestInterface;
use Throwable;

use function Hyperf\Support\env;

class Login
{
    public function __construct(
        protected SysAdminModel $adminModel,
        protected CreateSession $createSessionAction,
        protected RequestInterface $request,
        protected RecordLogin $recordLogin,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    /**
     * 执行管理员登录.
     *
     * 防爆破分两层：控制器层按 IP 令牌桶限流拦快速尝试，
     * 这里按账号累计失败次数拦慢速尝试——连续失败达到阈值后锁定一段时间，
     * 锁定期满自动解锁并重新计数。
     *
     * 每条失败路径与成功路径都写一条登录日志（sys_login_log），
     * 登录日志页与概览登录趋势读的就是这张表。
     *
     * @return array{token: string, token_type: string, expires_in: int, admin_info: array}
     */
    public function handle(LoginRequest $request): array
    {
        $username = (string) $request->username;
        $password = (string) $request->password;

        empty($username) && paramError('用户名不能为空');
        empty($password) && paramError('密码不能为空');

        // IP 与 UA 在每条路径上都要用，取一次复用；口径与操作日志一致
        $ip = clientIp($this->request);
        $userAgent = $this->request->getHeaderLine('User-Agent');

        $admin = $this->adminModel->where('username', $username)->first();
        if (! $admin) {
            // 账号不存在也记日志：爆破尝试多半打在不存在的用户名上
            $this->loginFailed($username, '账号或密码错误', $ip, $userAgent);
        }

        $lockMessage = $this->assertNotLocked($admin);
        if ($lockMessage !== null) {
            // 锁定是「暂时不可用」而非参数错误，沿用 403
            $this->loginFailed($username, $lockMessage, $ip, $userAgent, (int) $admin->id, 403);
        }

        if ($admin->status !== 1) {
            $this->loginFailed($username, '账号已被禁用', $ip, $userAgent, (int) $admin->id);
        }

        if (! password_verify($password, (string) $admin->password)) {
            $this->registerFailure($admin);
            $this->loginFailed($username, '账号或密码错误', $ip, $userAgent, (int) $admin->id);
        }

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
        $admin->last_login_ip = $ip;
        $admin->login_failure_count = 0;
        $admin->locked_until_time = null;
        $admin->save();

        $sessionId = $this->createSessionAction->handle([
            'admin_id' => $admin->id,
            'token' => $token,
            'user_agent' => $userAgent,
            'ip' => $ip,
        ]);

        $this->recordLoginSafely([
            'user_id' => (int) $admin->id,
            'username' => (string) $admin->username,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'status' => 1,
            'msg' => '登录成功',
            'session_id' => $sessionId,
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
     * 记一条失败登录日志并抛出业务异常.
     *
     * 与直接 paramError 的区别只是多写一条日志，因此失败路径全部改走这里，
     * 避免「抛异常」和「记日志」两处各写一遍而漏掉某条路径。
     */
    private function loginFailed(string $username, string $message, string $ip, string $userAgent, ?int $userId = null, int $code = 400): never
    {
        $this->recordLoginSafely([
            'user_id' => $userId ?? 0,
            'username' => $username,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'status' => 0,
            'msg' => $message,
        ]);

        paramError($message, $code);
    }

    /**
     * 写登录日志，失败只告警不向上抛.
     *
     * 与限流、操作日志入队同一取舍：审计记录可以缺一条，登录不能因为
     * 日志表出问题而整体不可用。
     *
     * @param array<string, mixed> $data
     */
    private function recordLoginSafely(array $data): void
    {
        try {
            $this->recordLogin->handle($data);
        } catch (Throwable $e) {
            $this->logger->warning('登录日志写入失败: ' . $e->getMessage());
        }
    }

    /**
     * 锁定期内拒绝登录；锁定期已满则就地解锁，重新计数.
     *
     * 返回拒绝文案而不是直接抛异常：调用方需要先记登录日志再抛，
     * 抛在这里会让日志逻辑插不进去。
     *
     * @param mixed $admin 管理员模型（不标注类型以兼容单测的 stdClass mock）
     * @return null|string 锁定期内的拒绝文案；已解锁返回 null 继续登录流程
     */
    private function assertNotLocked(mixed $admin): ?string
    {
        $lockedUntil = $admin->locked_until_time;
        if ($lockedUntil === null || $lockedUntil === '') {
            return null;
        }

        $lockedUntilTs = strtotime((string) $lockedUntil);
        if ($lockedUntilTs === false) {
            return null;
        }

        if ($lockedUntilTs > time()) {
            $minutes = (int) ceil(($lockedUntilTs - time()) / 60);

            return "账号已锁定，请 {$minutes} 分钟后再试";
        }

        // 锁定期已满：清掉锁定状态，本次登录按全新计数走
        $admin->locked_until_time = null;
        $admin->login_failure_count = 0;

        return null;
    }

    /**
     * 记录一次密码失败；达到阈值时上锁.
     *
     * 只更新计数与锁定状态，不抛异常：抛出交给调用方的 loginFailed()，
     * 否则会在写登录日志之前中断，密码错误这条记录就丢了。
     *
     * @param mixed $admin 管理员模型（不标注类型以兼容单测的 stdClass mock）
     */
    private function registerFailure(mixed $admin): void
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
    }
}
