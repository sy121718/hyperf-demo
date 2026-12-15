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
 * 邮件发送记录状态.
 *
 * 与 email_send_record.status 列一一对应，模型侧通过 cast 自动转换。
 * 部分收件人成功、部分失败时记录记为 FAILED，成功与失败数量见
 * success_count / failed_count 字段。
 */
enum EmailRecordStatus: int
{
    /** 待发送 */
    case PENDING = 0;

    /** 发送中 */
    case SENDING = 1;

    /** 全部发送成功 */
    case SUCCESS = 2;

    /** 存在失败 */
    case FAILED = 3;
}
