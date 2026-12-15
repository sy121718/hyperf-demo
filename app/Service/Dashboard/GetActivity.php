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

namespace App\Service\Dashboard;

use App\Model\Admin\SysLoginLogModel;
use App\Model\Admin\SysOperationLogModel;
use DateTimeImmutable;
use DateTimeZone;

use function Hyperf\Coroutine\parallel;

/**
 * 概览页活跃度数据.
 *
 * 与指标卡片同一口径：每个数据块绑定一个权限码，调用方传入当前用户
 * 实际拥有的权限码（null 表示超管）。没有权限的数据块既不查询，也不
 * 出现在返回结果里，避免普通管理员打开首页触发必然 403 的数据访问。
 *
 * 统计窗口统一按 UTC 自然日切分，与日志写入时的时间口径一致。
 */
class GetActivity
{
    /** 登录趋势所需权限码 */
    private const LOGIN_PERMISSION = 'log:loginLog';

    /** 操作排行所需权限码 */
    private const OPERATION_PERMISSION = 'log:operationLog';

    /** 趋势窗口天数（含今天） */
    private const TREND_DAYS = 7;

    /** 操作排行条数 */
    private const RANKING_LIMIT = 5;

    public function __construct(
        protected SysLoginLogModel $loginLogModel,
        protected SysOperationLogModel $operationLogModel,
    ) {
    }

    /**
     * @param null|array<int, string> $permissionCodes 当前用户持有的权限码；null 表示超管
     * @param null|DateTimeImmutable $now 当前时间，仅用于测试固定时间窗口，生产传 null
     * @return array<string, mixed> 只包含当前用户有权查看的数据块
     */
    public function handle(?array $permissionCodes, ?DateTimeImmutable $now = null): array
    {
        $today = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setTime(0, 0, 0);

        // 半开区间不适合 DATETIME(3) 的毫秒格式，沿用项目现有的闭区间写法
        $start = $today->modify('-6 days')->format('Y-m-d 00:00:00.000');
        $end = $today->format('Y-m-d 23:59:59.999');

        // 按权限构造任务：没权限的块连查询都不产生
        $tasks = [];
        if ($this->allowed($permissionCodes, self::LOGIN_PERMISSION)) {
            $tasks['login_trend'] = fn () => $this->loginTrend($today, $start, $end);
        }
        if ($this->allowed($permissionCodes, self::OPERATION_PERMISSION)) {
            $tasks['operation_ranking'] = fn () => $this->operationRanking($start, $end);
        }

        if ($tasks === []) {
            return [];
        }

        // 两个独立聚合查询并发执行；parallel 按加入时的键序返回，
        // 输出顺序仍是 login_trend、operation_ranking
        return parallel($tasks);
    }

    /**
     * 权限判定：null 为超管，全部放行.
     *
     * @param null|array<int, string> $permissionCodes
     */
    private function allowed(?array $permissionCodes, string $permission): bool
    {
        return $permissionCodes === null || in_array($permission, $permissionCodes, true);
    }

    /**
     * 近 7 个 UTC 自然日的登录尝试次数，按日升序、缺失日期补 0.
     *
     * 直接按日期分组聚合，只取日期和计数两列，不读取登录明细。
     *
     * @return array<int, array{date: string, count: int}>
     */
    private function loginTrend(DateTimeImmutable $today, string $start, string $end): array
    {
        $rows = $this->loginLogModel->query()
            // DATETIME(3) 按 UTC 存储，DATE() 截出的就是 UTC 自然日
            ->selectRaw('DATE(login_time) as stat_date, COUNT(*) as aggregate')
            ->where('login_time', '>=', $start)
            ->where('login_time', '<=', $end)
            ->groupBy('stat_date')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row->stat_date] = (int) $row->aggregate;
        }

        $trend = [];
        for ($i = self::TREND_DAYS - 1; $i >= 0; --$i) {
            $date = $today->modify("-{$i} days")->format('Y-m-d');
            $trend[] = [
                'date' => $date,
                'count' => $counts[$date] ?? 0,
            ];
        }

        return $trend;
    }

    /**
     * 窗口内非空操作名的操作次数排行，次数降序、名称升序破同分，取前 5.
     *
     * 在库内完成分组、排序和截断，只回传聚合结果。
     *
     * @return array<int, array{operation: string, count: int}>
     */
    private function operationRanking(string $start, string $end): array
    {
        $rows = $this->operationLogModel->query()
            ->selectRaw('operation, COUNT(*) as aggregate')
            ->where('create_time', '>=', $start)
            ->where('create_time', '<=', $end)
            ->whereNotNull('operation')
            ->where('operation', '<>', '')
            ->groupBy('operation')
            ->orderByDesc('aggregate')
            ->orderBy('operation')
            ->limit(self::RANKING_LIMIT)
            ->get();

        $ranking = [];
        foreach ($rows as $row) {
            $ranking[] = [
                'operation' => (string) $row->operation,
                'count' => (int) $row->aggregate,
            ];
        }

        return $ranking;
    }
}
