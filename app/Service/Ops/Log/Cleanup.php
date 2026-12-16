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

use App\Model\Admin\SysLoginLogModel;
use App\Model\Admin\SysOperationLogModel;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Database\Query\Builder;
use Hyperf\DbConnection\Db;

/**
 * 过期日志物理清理.
 *
 * 操作日志与登录日志只增不减，长期运行会无限膨胀。本 Action 删除
 * 早于保留期的记录，保留天数与批大小见 config/autoload/log.php。
 *
 * 分批删除：HyperF 的 compileDelete 不带 LIMIT（与 Laravel 不同），
 * `->limit(n)->delete()` 会静默丢掉 limit，因此先按主键取一批 id
 * 再按 id 删除。单条 DELETE 行数受批大小约束，避免长时间锁表。
 */
class Cleanup
{
    public function __construct(
        protected SysOperationLogModel $operationLogModel,
        protected SysLoginLogModel $loginLogModel,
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
        $batchSize = max(1, (int) $this->config->get('log.batch_size', 5000));
        $cutoff = date('Y-m-d H:i:s.v', time() - $retentionDays * 86400);

        return [
            'operation_logs' => $this->deleteBefore(
                $this->operationLogModel->getQuery(),
                'create_time',
                $cutoff,
                $batchSize,
            ),
            'login_logs' => $this->deleteBefore(
                $this->loginLogModel->getQuery(),
                'login_time',
                $cutoff,
                $batchSize,
            ),
        ];
    }

    /**
     * 按时间列分批删除早于 cutoff 的行，返回总删除行数.
     */
    private function deleteBefore(Builder $query, string $timeColumn, string $cutoff, int $batchSize): int
    {
        $total = 0;

        do {
            // 先取一批主键再删：compileDelete 不支持 LIMIT，
            // 直接 limit+delete 会退化成全表条件删除
            $ids = (clone $query)
                ->where($timeColumn, '<', $cutoff)
                ->orderBy('id')
                ->limit($batchSize)
                ->pluck('id');

            $count = $ids->count();
            if ($count === 0) {
                break;
            }

            $total += Db::table($query->from)
                ->whereIn('id', $ids->all())
                ->delete();
        } while ($count >= $batchSize);

        return $total;
    }
}
