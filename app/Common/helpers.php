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
use App\Exception\BusinessException;
use Hyperf\Context\ApplicationContext;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Contract\ConfigInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 全局业务异常抛出函数.
 *
 * @param int $code HTTP 状态码：400 参数错误 / 401 未认证 / 403 权限不足 / 404 不存在
 * @throws BusinessException
 */
function paramError(string $message, int $code = 400): never
{
    $allowedCodes = [400, 401, 403, 404, 409, 422, 500, 502, 503];
    if (! in_array($code, $allowedCodes, true)) {
        $code = 400;
    }
    throw new BusinessException($code, $message);
}

/**
 * 资源不存在的统一入口.
 *
 * 集中此处是为了保证同一语义永远返回同一个状态码与文案，
 * 避免各处 paramError 漏传 404 导致前端无法区分“不存在”和“参数错误”。
 *
 * @param string $entity 资源名称，如「管理员」「角色」
 * @throws BusinessException
 */
function notFound(string $entity): never
{
    paramError("{$entity}不存在", 404);
}

/**
 * 主键必须为正整数的统一校验.
 *
 * @param string $entity 资源名称，如「管理员」「角色」
 * @throws BusinessException
 */
function requireId(mixed $id, string $entity): void
{
    (int) $id > 0 || paramError("{$entity}ID不能为空");
}

/**
 * 获取当前 JWT 认证用户信息.
 *
 * @param null|string $field 指定字段名，不传返回全部
 */
function currentUser(?string $field = null): mixed
{
    $userInfo = Context::get('auth_user');

    if (! $userInfo) {
        paramError('用户未登录或会话已过期', 401);
    }

    if ($field !== null) {
        if (! array_key_exists($field, $userInfo)) {
            paramError("用户字段 '{$field}' 不存在", 400);
        }
        return $userInfo[$field];
    }

    return $userInfo;
}

/**
 * 获取 DI 容器（简写）.
 */
function container(): ContainerInterface
{
    return ApplicationContext::getContainer();
}

/**
 * 获取当前时间（UTC）.
 */
function millisecond(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
}

/**
 * 「今日」的起止时间（北京时间日历日，换算成 UTC 字符串）.
 *
 * 库内时间一律 UTC（millisecond() 口径），但「今日」是面向用户的
 * 日历概念：后台用户在北京时间 0-8 点操作时，若按 PHP 默认的 UTC
 * 日界统计，当天上午的记录会被算进「昨天」。这里按 Asia/Shanghai
 * 取日界再换算回 UTC，供仪表盘「今日」类统计使用。
 *
 * @return array{0: string, 1: string} [今日零时, 今日 23:59:59.999]，均为 UTC 字符串
 */
function todayRange(): array
{
    $tz = new DateTimeZone('Asia/Shanghai');
    $utc = new DateTimeZone('UTC');

    $start = (new DateTimeImmutable('today', $tz))->setTimezone($utc);
    // 注意：'-0.001 second' 会被 DateTime 解析成 +1 秒，必须用 '-1 millisecond'
    $end = (new DateTimeImmutable('today', $tz))->modify('+1 day')->modify('-1 millisecond')->setTimezone($utc);

    return [$start->format('Y-m-d H:i:s.v'), $end->format('Y-m-d H:i:s.v')];
}

/**
 * JWT token 的 SHA-256 哈希（64 位小写十六进制）.
 *
 * 会话表只存哈希不存明文：明文 token 随每个请求携带，库泄露等于
 * 凭据泄露；哈希后库泄露也还原不出 token。会话快照缓存 key 同样
 * 由哈希派生（CacheKeys::authSession），认证中间件与各踢出路径
 * 必须走同一口径，否则缓存对不上。
 */
function tokenHash(string $token): string
{
    return hash('sha256', $token);
}

/**
 * 获取客户端真实 IP.
 *
 * 反向代理后 remote_addr 是代理 IP，但 XFF 是否可信取决于直连方
 * 是否为受信任代理（config/autoload/trusted_proxy.php）：不设信任
 * 门时客户端可伪造 XFF 绕过 IP 黑名单与限流。remote_addr 命中
 * 信任列表才取 XFF 首段，否则直接采信 remote_addr。
 *
 * @param null|ServerRequestInterface $request 显式指定请求（如异步上下文），缺省取当前协程
 */
function clientIp(?ServerRequestInterface $request = null): string
{
    $request ??= RequestContext::getOrNull();
    if ($request === null) {
        return '0.0.0.0';
    }

    $remoteAddr = (string) ($request->getServerParams()['remote_addr'] ?? '0.0.0.0');

    $trusted = (array) container()->get(ConfigInterface::class)->get('trusted_proxy.trusted', []);
    $xff = $request->getHeaderLine('X-Forwarded-For');
    if ($xff !== '' && in_array($remoteAddr, $trusted, true)) {
        return trim(explode(',', $xff)[0]);
    }

    return $remoteAddr;
}

/**
 * Argon2id 参数：新密码哈希与登录透明升级共用同一标准.
 *
 * 库内历史哈希为 bcrypt；PHP 各版本默认参数不同，显式钉住保证
 * 跨版本一致。算法或参数低于该标准的旧哈希在下次登录时由
 * password_needs_rehash 透明升级，无需人工批量迁移。
 *
 * threads 取 1：当前 libsodium 构建只支持单线程（显式传其它值
 * 抛 ValueError），且单机场景下多线程收益有限。
 */
const PASSWORD_ARGON2_MEMORY_COST = 65536;
const PASSWORD_ARGON2_TIME_COST = 4;

const PASSWORD_ARGON2_OPTIONS = [
    'memory_cost' => PASSWORD_ARGON2_MEMORY_COST,
    'time_cost' => PASSWORD_ARGON2_TIME_COST,
    'threads' => 1,
];

/**
 * 按当前标准生成密码哈希（Argon2id）.
 *
 * 所有写密码的路径必须走本函数，避免各调用点各自传参数导致分叉。
 */
function hashPassword(string $plain): string
{
    return password_hash($plain, PASSWORD_ARGON2ID, PASSWORD_ARGON2_OPTIONS);
}
