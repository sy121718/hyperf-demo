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

namespace App\Service\Ops\Log;

use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;

/**
 * 过期日志物理清理（分区级）.
 *
 * 两张日志表已按月 RANGE 分区（migrations/2026_12_16_000012），
 * 清理不再分批 DELETE，而是直接 DROP PARTITION：秒级完成、
 * 空间立即回收、无碎片。保留天数见 config/autoload/log.php。
 *
 * 每张表做两件事：
 * 1. 保障未来分区：从 pmax 逐月拆出，使已物化分区至少覆盖
 *    「当月 + 后两个月」，pmax 只做兜底，避免未来的行都落进兜底分区
 * 2. 删除过期分区：上界早于保留截止线的分区整个 DROP。
 *    注意与行级清理的语义差异：保留分区内「已过期但分区未到期」的
 *    行会多保留最多约一个月，日志场景可接受
 */
class Cleanup
{
    private const MAXVALUE = 'MAXVALUE';

    public function __construct(
        protected ConfigInterface $config,
    ) {
    }

    /**
     * 清理两张日志表.
     *
     * @return array{operation_logs: int, login_logs: int} 各表删除行数
     */
    public function handle(): array
    {
        $retentionDays = max(1, (int) $this->config->get('log.retention_days', 90));
        $cutoff = date('Y-m-d H:i:s', time() - $retentionDays * 86400);

        return [
            'operation_logs' => $this->purgeTable('sys_operation_log', $cutoff),
            'login_logs' => $this->purgeTable('sys_login_log', $cutoff),
        ];
    }

    /**
     * 保障未来分区并删除过期分区，返回删除的行数.
     */
    private function purgeTable(string $table, string $cutoff): int
    {
        $partitions = $this->listPartitions($table);
        if ($partitions === []) {
            return 0;
        }

        $this->ensureFuturePartitions($table, $partitions);

        $dropped = 0;
        foreach ($this->listPartitions($table) as $name => $boundary) {
            if ($boundary === self::MAXVALUE || $boundary > $cutoff) {
                continue;
            }
            $dropped += $this->dropPartition($table, $name);
        }

        return $dropped;
    }

    /**
     * 列出表的分区：[分区名 => 上界]，pmax 的上界记为 MAXVALUE.
     *
     * 上界统一补齐为「Y-m-d H:i:s」，与 cutoff 同格式做字符串比较。
     *
     * @return array<string, string>
     */
    private function listPartitions(string $table): array
    {
        // information_schema 列名是大写（PARTITION_NAME 等），别名转小写
        // 保证 stdClass 属性访问口径统一
        $rows = Db::select(
            'SELECT partition_name AS partition_name, partition_description AS partition_description
             FROM information_schema.PARTITIONS
             WHERE table_schema = DATABASE() AND table_name = ? AND partition_name IS NOT NULL
             ORDER BY partition_ordinal_position',
            [$table]
        );

        $result = [];
        foreach ($rows as $row) {
            $description = trim((string) $row->partition_description);
            $result[(string) $row->partition_name] = strtoupper($description) === 'MAXVALUE'
                ? self::MAXVALUE
                : $this->normalizeBoundary($description);
        }

        return $result;
    }

    /**
     * RANGE COLUMNS 的日期上界在 information_schema 里是带引号的日期串
     * （如 '2026-02-01'），先脱引号再补齐为「Y-m-d H:i:s」，
     * 保证与 cutoff 同格式做字符串比较.
     */
    private function normalizeBoundary(string $description): string
    {
        $description = trim($description, "'\" ");

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $description) === 1
            ? $description . ' 00:00:00'
            : $description;
    }

    /**
     * 从 pmax 逐月拆出新分区，直到已物化上界覆盖「当月 + 后两个月」.
     *
     * @param array<string, string> $partitions
     */
    private function ensureFuturePartitions(string $table, array $partitions): void
    {
        $maxBoundary = '';
        foreach ($partitions as $boundary) {
            if ($boundary !== self::MAXVALUE && $boundary > $maxBoundary) {
                $maxBoundary = $boundary;
            }
        }

        if ($maxBoundary === '') {
            // 只有 pmax 兜底分区（理论上迁移后不会），无从拆分
            return;
        }

        $required = date('Y-m-d H:i:s', strtotime('+3 months', strtotime(date('Y-m-01 00:00:00'))));
        while ($maxBoundary < $required) {
            $month = date('Ym', strtotime($maxBoundary));
            $next = date('Y-m-d H:i:s', strtotime('+1 month', strtotime($maxBoundary)));

            Db::statement(sprintf(
                "ALTER TABLE `%s` REORGANIZE PARTITION `pmax` INTO (PARTITION `p%s` VALUES LESS THAN ('%s'), PARTITION `pmax` VALUES LESS THAN (MAXVALUE))",
                $table,
                $month,
                $next,
            ));

            $maxBoundary = $next;
        }
    }

    /**
     * 先数行再删分区：计数用于清理摘要；DROP PARTITION 是 DDL，隐式提交.
     */
    private function dropPartition(string $table, string $name): int
    {
        $count = (int) Db::scalar(
            sprintf('SELECT COUNT(*) FROM `%s` PARTITION (`%s`)', $table, $name)
        );

        Db::statement(
            sprintf('ALTER TABLE `%s` DROP PARTITION `%s`', $table, $name)
        );

        return $count;
    }
}
