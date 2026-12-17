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

namespace HyperfTest\Cases\Unit\Common;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 全局辅助函数的行为锁.
 * @internal
 */
#[CoversNothing]
#[Internal]
class HelpersTest extends TestCase
{
    /**
     * todayRange 返回北京时间日历日换算成的 UTC 区间.
     *
     * 北京零时恒为 UTC 前一天 16:00，北京次日零时减 1 毫秒恒为
     * UTC 当天 15:59:59.999——这两个时刻特征与具体日期无关，
     * 任何日期下都应成立，借此锁住时区换算不被「顺手简化」破坏。
     */
    public function testTodayRangeIsBeijingDayInUtc(): void
    {
        [$start, $end] = todayRange();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} 16:00:00\.000$/', $start);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} 15:59:59\.999$/', $end);

        $startTs = strtotime($start);
        $endTs = strtotime($end);
        $this->assertNotFalse($startTs);
        $this->assertNotFalse($endTs);
        // strtotime 截断毫秒：86399 秒差 + 上面的 .000/.999 正则共同锁住整日区间
        $this->assertSame(86399, $endTs - $startTs, '区间应恰好覆盖一个北京时间日历日');
    }
}
