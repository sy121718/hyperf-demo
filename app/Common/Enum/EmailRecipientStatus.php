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
 * 邮件收件人发送状态.
 *
 * 与 email_send_recipient.status 列一一对应，模型侧通过 cast 自动转换。
 */
enum EmailRecipientStatus: int
{
    /** 待发送 */
    case PENDING = 0;

    /** 发送成功 */
    case SUCCESS = 1;

    /** 发送失败 */
    case FAILED = 2;
}
