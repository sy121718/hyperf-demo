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
use App\Dto\Admin\AdminRequest;
use App\Dto\Auth\AuthResponse;
use App\Dto\Auth\LoginRequest;
use App\Service\Admin\Auth as AuthAction;
use App\Service\Admin\Permission as PermissionAction;
use App\Service\Admin\Profile as ProfileAction;
use Hyperf\Context\ApplicationContext;
use Hyperf\Di\Aop\ProceedingJoinPoint;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\RateLimit\Annotation\RateLimit;

class AuthController extends AbstractController
{
    /**
     * 登录限流：每个客户端 IP 独立令牌桶（容量 5、每秒补充 1 个），
     * 防止同一 IP 跨账号暴力尝试；触发后由异常处理器返回 429。
     */
    #[RateLimit(create: 1, capacity: 5, key: [self::class, 'rateLimitKey'])]
    public function login(LoginRequest $request): array
    {
        $result = container()->get(AuthAction\Login::class)->handle($request);
        return $this->success(AuthResponse::login($result), '登录成功');
    }

    /**
     * 限流键：按客户端 IP 隔离.
     */
    public static function rateLimitKey(ProceedingJoinPoint $joinPoint): string
    {
        $request = ApplicationContext::getContainer()->get(RequestInterface::class);

        return (string) ($request->getServerParams()['remote_addr'] ?? 'unknown');
    }

    public function logout(): array
    {
        container()->get(AuthAction\Logout::class)->handle();
        return $this->success(null, '退出登录成功');
    }

    public function profile(): array
    {
        $result = container()->get(ProfileAction\GetProfile::class)->handle();
        return $this->success(AuthResponse::profile($result), '获取成功');
    }

    /**
     * 当前登录用户的权限码，前端用于按钮显隐与「全部/我的」视图切换。
     */
    public function permissions(): array
    {
        $result = container()->get(PermissionAction\GetMine::class)->handle();
        return $this->success(AuthResponse::permissions($result), '获取成功');
    }

    public function updateProfile(AdminRequest $request): array
    {
        container()->get(ProfileAction\UpdateProfile::class)->handle($request);
        return $this->success(null, '更新成功');
    }

    public function changePassword(AdminRequest $request): array
    {
        container()->get(ProfileAction\ChangePassword::class)->handle($request);
        return $this->success(null, '密码修改成功');
    }
}
