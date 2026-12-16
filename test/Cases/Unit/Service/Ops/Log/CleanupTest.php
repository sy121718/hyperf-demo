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

namespace HyperfTest\Cases\Unit\Service\Ops\Log;

use App\Service\Ops\Log\Cleanup;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 日志清理的分区语义：过期分区整段 DROP、保留分区不受影响、重跑幂等.
 *
 * DROP PARTITION 是 DDL（隐式提交），事务回滚救不回来，
 * 所以不用事务隔离，改为 setUp 里清空两张日志表让夹具自足。
 * 分区一旦被前面跑掉的用例 DROP，后面用例会重建所需分区
 * （ensureMonthPartition），保证同一库上可重复执行。
 * @internal
 */
#[Internal]
#[CoversNothing]
class CleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        container()->get(ConfigInterface::class)->set('log.retention_days', 90);

        // 夹具自足：清掉库内既有日志行，删除计数不受存量数据影响
        Db::table('sys_operation_log')->delete();
        Db::table('sys_login_log')->delete();
    }

    public function testDropsExpiredPartitionsAndKeepsRecent(): void
    {
        // 保留期 90 天：上界早于截止线的分区（含其全部行）被整段删除。
        // 夹具日期刻意落在不同的「会被删除」的月份分区里
        $oldOperationA = $this->insertOperationLog('2026-03-15 10:00:00.000', '202603');
        $oldOperationB = $this->insertOperationLog('2026-08-20 10:00:00.000', '202608');
        $freshOperation = $this->insertOperationLog($this->now(), '202612');

        $oldLogin = $this->insertLoginLog('2026-03-20 10:00:00.000', '202603');
        $freshLogin = $this->insertLoginLog($this->now(), '202612');

        $result = $this->cleanup()->handle();

        self::assertSame(2, $result['operation_logs'], '过期分区的 2 行操作日志应被删除');
        self::assertSame(1, $result['login_logs'], '过期分区的 1 行登录日志应被删除');

        $remainingOperations = Db::table('sys_operation_log')
            ->whereIn('id', [$oldOperationA, $oldOperationB, $freshOperation])
            ->pluck('id')
            ->all();
        self::assertSame(
            [$freshOperation],
            $remainingOperations,
            '未过期分区里的操作日志应保留',
        );

        $remainingLogins = Db::table('sys_login_log')->whereIn('id', [$oldLogin, $freshLogin])->pluck('id')->all();
        self::assertSame([$freshLogin], $remainingLogins, '未过期分区里的登录日志应保留');
    }

    public function testRerunIsIdempotent(): void
    {
        // 第一遍清掉过期分区，第二遍没有可删的分区：计数应为 0 且不报错
        $this->insertOperationLog('2026-04-10 10:00:00.000', '202604');
        $this->insertLoginLog('2026-05-10 10:00:00.000', '202605');

        $first = $this->cleanup()->handle();
        self::assertGreaterThan(0, $first['operation_logs'] + $first['login_logs'], '第一遍应有行被删除');

        $second = $this->cleanup()->handle();
        self::assertSame(0, $second['operation_logs'], '第二遍不应再删到行');
        self::assertSame(0, $second['login_logs'], '第二遍不应再删到行');
    }

    public function testEnsuresFuturePartitionsFromPmax(): void
    {
        // 只留最早的一个月份分区和 pmax 兜底，模拟长期无人维护、
        // 已物化分区覆盖不到未来几个月的状态
        $names = array_map(
            static fn ($row) => (string) $row->partition_name,
            Db::select(
                'SELECT partition_name AS partition_name
                 FROM information_schema.PARTITIONS
                 WHERE table_schema = DATABASE() AND table_name = ? AND partition_name IS NOT NULL
                 ORDER BY partition_ordinal_position',
                ['sys_operation_log']
            )
        );
        foreach ($names as $name) {
            if ($name === 'pmax' || $name === $names[0]) {
                continue;
            }
            Db::statement("ALTER TABLE `sys_operation_log` DROP PARTITION `{$name}`");
        }

        $result = $this->cleanup()->handle();
        self::assertSame(0, $result['operation_logs'], '本用例不插行，删除计数应为 0');

        // ensureFuturePartitions 应从 pmax 逐月拆出，直到覆盖「当月 + 后两个月」：
        // 上界恰好等于所需 horizon 的分区名 = horizon 往前推一个月
        $required = strtotime('+3 months', strtotime(date('Y-m-01 00:00:00')));
        $lastCreated = 'p' . date('Ym', strtotime('-1 month', $required));

        $exists = Db::scalar(
            'SELECT COUNT(*) FROM information_schema.PARTITIONS
             WHERE table_schema = DATABASE() AND table_name = ? AND partition_name = ?',
            ['sys_operation_log', $lastCreated]
        );
        self::assertSame(1, (int) $exists, "pmax 应被拆出覆盖到分区 {$lastCreated}");
    }

    private function cleanup(): Cleanup
    {
        return new Cleanup(
            container()->get(ConfigInterface::class),
        );
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s.v');
    }

    /**
     * 确保夹具日期所在的月份分区存在.
     *
     * 分区被前面的用例 DROP 后不会自动回来，而插入旧日期的行会
     * 落进最早保留的分区（删除语义就测不到了）。这里直接按迁移
     * 同款定义重建整套分区方案——比从现存分区 REORGANIZE 拆出来
     * 更简单可靠：后者在请求月份晚于插入点时，替换列表的上界会
     * 出现降序（1493），还得额外处理 pmax 兜底。
     */
    private function ensureMonthPartition(string $table, string $timeColumn, string $ym): void
    {
        $partition = 'p' . $ym;

        $exists = Db::scalar(
            'SELECT COUNT(*) FROM information_schema.PARTITIONS
             WHERE table_schema = DATABASE() AND table_name = ? AND partition_name = ?',
            [$table, $partition]
        );
        if ((int) $exists > 0) {
            return;
        }

        Db::statement("ALTER TABLE `{$table}` REMOVE PARTITIONING");

        // 与 migrations/2026_12_16_000012 相同的分区定义：
        // 2026-01 起逐月 18 个分区 + pmax 兜底
        $definitions = [];
        for ($i = 0; $i < 18; ++$i) {
            $monthStart = strtotime('2026-01-01 00:00:00 +' . $i . ' months');
            $boundary = "'" . date('Y-m-d', strtotime('+1 month', $monthStart)) . "'";
            $definitions[] = 'PARTITION `p' . date('Ym', $monthStart) . "` VALUES LESS THAN ({$boundary})";
        }
        $definitions[] = 'PARTITION `pmax` VALUES LESS THAN (MAXVALUE)';

        Db::statement(sprintf(
            'ALTER TABLE `%s` PARTITION BY RANGE COLUMNS(`%s`) (%s)',
            $table,
            $timeColumn,
            implode(', ', $definitions),
        ));
    }

    private function insertOperationLog(string $createTime, string $ym): int
    {
        $this->ensureMonthPartition('sys_operation_log', 'create_time', $ym);

        return (int) Db::table('sys_operation_log')->insertGetId([
            'admin_id' => 1,
            'operation' => 'cleanup-probe',
            'api_path' => '/api/probe',
            'http_method' => 'POST',
            'result' => 1,
            'execution_time' => 1,
            'create_time' => $createTime,
            'update_time' => $createTime,
        ]);
    }

    private function insertLoginLog(string $loginTime, string $ym): int
    {
        $this->ensureMonthPartition('sys_login_log', 'login_time', $ym);

        return (int) Db::table('sys_login_log')->insertGetId([
            'user_id' => 1,
            'username' => 'cleanup-probe',
            'status' => 1,
            'login_time' => $loginTime,
        ]);
    }
}
