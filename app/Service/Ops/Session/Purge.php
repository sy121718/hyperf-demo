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

namespace App\Service\Ops\Session;

use App\Model\Admin\SysAdminSessionsModel;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;

/**
 * 会话表物理清除.
 *
 * 会话过期后 CleanExpired 只把 status 置 0，行本身永远留在表里；
 * 每次登录新增一行，长期运行持续膨胀。本 Action 物理删除过期超过
 * 清除窗口的行，窗口与批大小见 config/autoload/session.php。
 *
 * 分批删除：HyperF 的 compileDelete 不带 LIMIT（与 Laravel 不同），
 * `->limit(n)->delete()` 会静默丢掉 limit，因此先按主键取一批 id
 * 再按 id 删除。单条 DELETE 行数受批大小约束，避免长时间锁表。
 */
class Purge
{
    public function __construct(
        protected SysAdminSessionsModel $sessionModel,
        protected ConfigInterface $config,
    ) {
    }

    /**
     * 物理清除过期超过窗口的会话，返回删除行数.
     */
    public function handle(): int
    {
        $purgeAfterDays = max(1, (int) $this->config->get('session.purge_after_days', 30));
        $batchSize = max(1, (int) $this->config->get('session.batch_size', 5000));
        $cutoff = date('Y-m-d H:i:s.v', time() - $purgeAfterDays * 86400);

        $query = $this->sessionModel->getQuery();
        $total = 0;

        do {
            // 先取一批主键再删：compileDelete 不支持 LIMIT，
            // 直接 limit+delete 会退化成全表条件删除
            $ids = (clone $query)
                ->where('expires_time', '<', $cutoff)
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
