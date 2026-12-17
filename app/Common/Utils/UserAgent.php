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

namespace App\Common\Utils;

/**
 * User-Agent 解析.
 *
 * 会话（sys_admin_session.device_type）与登录日志
 * （sys_login_log.device_type）都要按 UA 判定设备类型，共用这一份判定，
 * 避免两处各写一套、同一设备在两张表里显示成不同类型。
 *
 * 只做粗粒度三分（桌面 / 移动 / 平板）：两张表的设备列都只用于列表展示
 * 与筛选，不需要精确到浏览器或操作系统。判定基于子串匹配，UA 缺失时
 * 归为桌面——与既有会话表的口径保持一致。
 */
final class UserAgent
{
    public const DESKTOP = 'desktop';

    public const MOBILE = 'mobile';

    public const TABLET = 'tablet';

    /**
     * 按 UA 判定设备类型，空 UA 归为桌面.
     */
    public static function deviceType(string $userAgent): string
    {
        $ua = strtolower($userAgent);

        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')) {
            return self::MOBILE;
        }

        if (str_contains($ua, 'tablet') || str_contains($ua, 'ipad')) {
            return self::TABLET;
        }

        return self::DESKTOP;
    }
}
