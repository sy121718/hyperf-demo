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

namespace HyperfTest\Cases\Unit\Service\Ops\Session;

use App\Model\Admin\SysAdminSessionsModel;
use App\Service\Ops\Session\Purge;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 会话物理清除必须只删「过期超过窗口」的行,且分批循环能删干净.
 *
 * 所有用例都在事务里执行并回滚,不污染真实数据。
 * @internal
 */
#[Internal]
#[CoversNothing]
class PurgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::beginTransaction();

        // 事务内清空,让本用例的夹具成为唯一数据:
        // 库里存量会话同样满足过期条件,不清空会混进删除计数
        Db::table('sys_admin_session')->delete();

        // 缩小批大小,用少量行就能触发多轮分批循环
        container()->get(ConfigInterface::class)->set('session.batch_size', 2);
        container()->get(ConfigInterface::class)->set('session.purge_after_days', 30);
    }

    protected function tearDown(): void
    {
        Db::rollBack();
        parent::tearDown();
    }

    public function testPurgesOnlySessionsExpiredBeyondWindow(): void
    {
        // 过期超过 30 天:应清除
        $ancient = $this->insertSession($this->daysAgo(45));
        // 过期但在窗口内(过期 10 天):保留,等窗口外再清
        $recentExpired = $this->insertSession($this->daysAgo(10));
        // 未过期:保留
        $live = $this->insertSession($this->daysAgo(-2));

        $purged = $this->purge()->handle();

        self::assertSame(1, $purged, '应只清除 1 行超窗口的会话');

        $remaining = Db::table('sys_admin_session')->whereIn('id', [$ancient, $recentExpired, $live])->pluck('id')->all();
        self::assertSame(
            [$recentExpired, $live],
            $remaining,
            '窗口内过期与未过期的会话应保留',
        );
    }

    public function testBatchLoopRemovesAllExpiredRows(): void
    {
        // 5 行超窗口 + 批大小 2:需要 3 轮循环才能删完(2+2+1)
        $ids = [];
        for ($i = 0; $i < 5; ++$i) {
            $ids[] = $this->insertSession($this->daysAgo(60 + $i));
        }
        $this->insertSession($this->daysAgo(5));

        $purged = $this->purge()->handle();

        self::assertSame(5, $purged, '分批循环应删完全部 5 行超窗口会话');
        self::assertSame(0, Db::table('sys_admin_session')->whereIn('id', $ids)->count(), '超窗口行应全部删除');
    }

    private function purge(): Purge
    {
        return new Purge(
            new SysAdminSessionsModel(),
            container()->get(ConfigInterface::class),
        );
    }

    private function daysAgo(int $days): string
    {
        return date('Y-m-d H:i:s.v', time() - $days * 86400);
    }

    private function insertSession(string $expiresTime): int
    {
        return (int) Db::table('sys_admin_session')->insertGetId([
            'admin_id' => 1,
            'token_hash' => hash('sha256', 'purge-probe-' . bin2hex(random_bytes(8))),
            'login_ip' => '127.0.0.1',
            'user_agent' => 'purge-probe',
            'status' => 1,
            'expires_time' => $expiresTime,
            'last_active_time' => $expiresTime,
            'create_time' => $expiresTime,
        ]);
    }
}
