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

namespace App\Command\Concerns;

use Hyperf\Command\Concerns\InteractsWithIO;

/**
 * 命令输出 trait:包装 Hyperf 的 InteractsWithIO,附带 PHP 8.5 verbosity 空键规避.
 *
 * 需要输出的命令统一用本 trait,不要在各自命令里复制规避代码。
 */
trait ConsoleOutput
{
    use InteractsWithIO;

    /**
     * 覆盖父 trait 实现:PHP 8.5 弃用 null 作数组下标,
     * 父 trait 的 isset($verbosityMap[$level]) 在 $level 为 null 时触发弃用告警,
     * 会被全局错误处理器升级成异常导致命令中断。
     *
     * @param null|mixed $level
     */
    protected function parseVerbosity($level = null): int
    {
        if (is_int($level)) {
            return $level;
        }

        return is_string($level) && isset($this->verbosityMap[$level])
            ? $this->verbosityMap[$level]
            : $this->verbosity;
    }
}
