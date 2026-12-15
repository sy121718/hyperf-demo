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

namespace App\Common\Enum;

/**
 * IP 黑名单状态.
 *
 * 与 ip_blacklist.status 列一一对应，模型侧通过 cast 自动转换。
 */
enum IpBlacklistStatus: int
{
    /** 已过期（到期时间已过，等待清理或再次拉黑） */
    case EXPIRED = 0;

    /** 拉黑生效中 */
    case ACTIVE = 1;

    /** 手动解除 */
    case MANUAL_LIFTED = 2;
}
