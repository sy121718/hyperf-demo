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

use App\Model\Admin\SysLoginLogModel;
use App\Model\Admin\SysOperationLogModel;
use App\Service\Ops\Log\Cleanup;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;

/**
 * 日志清理必须只删过期行、保留新行，且分批循环能删干净.
 *
 * 所有用例都在事务里执行并回滚，不污染真实数据。
 * @internal
 */
#[Internal]
#[CoversNothing]
class CleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::beginTransaction();

        // 缩小批大小，用少量行就能触发多轮分批循环
        container()->get(ConfigInterface::class)->set('log.batch_size', 2);
    }

    protected function tearDown(): void
    {
        Db::rollBack();
        parent::tearDown();
    }

    public function testDeletesOnlyExpiredRowsAndCountsThem(): void
    {
        // 操作日志：2 条过期、2 条新；登录日志：1 条过期、1 条新
        $oldOperation = $this->insertOperationLog($this->daysAgo(120));
        $oldOperation2 = $this->insertOperationLog($this->daysAgo(100));
        $freshOperation = $this->insertOperationLog($this->daysAgo(1));
        $freshOperation2 = $this->insertOperationLog($this->daysAgo(0));

        $oldLogin = $this->insertLoginLog($this->daysAgo(120));
        $freshLogin = $this->insertLoginLog($this->daysAgo(2));

        $result = $this->cleanup()->handle();

        self::assertSame(2, $result['operation_logs'], '应删除 2 条过期操作日志');
        self::assertSame(1, $result['login_logs'], '应删除 1 条过期登录日志');

        $remainingOperations = Db::table('sys_operation_logs')
            ->whereIn('id', [$oldOperation, $oldOperation2, $freshOperation, $freshOperation2])
            ->pluck('id')
            ->all();
        self::assertSame(
            [$freshOperation, $freshOperation2],
            $remainingOperations,
            '未过期操作日志应保留',
        );

        $remainingLogins = Db::table('sys_login_log')->whereIn('id', [$oldLogin, $freshLogin])->pluck('id')->all();
        self::assertSame([$freshLogin], $remainingLogins, '未过期登录日志应保留');
    }

    public function testBatchLoopRemovesAllExpiredRows(): void
    {
        // 5 条过期行 + 批大小 2：需要 3 轮循环才能删完（2+2+1）
        $ids = [];
        for ($i = 0; $i < 5; ++$i) {
            $ids[] = $this->insertOperationLog($this->daysAgo(200 - $i));
        }
        $this->insertOperationLog($this->daysAgo(3));

        $result = $this->cleanup()->handle();

        self::assertSame(5, $result['operation_logs'], '分批循环应删完全部 5 条过期行');

        $remaining = Db::table('sys_operation_logs')->whereIn('id', $ids)->count();
        self::assertSame(0, $remaining, '过期行应全部删除');
    }

    private function cleanup(): Cleanup
    {
        return new Cleanup(
            new SysOperationLogModel(),
            new SysLoginLogModel(),
            container()->get(ConfigInterface::class),
        );
    }

    private function daysAgo(int $days): string
    {
        return date('Y-m-d H:i:s.v', time() - $days * 86400);
    }

    private function insertOperationLog(string $createTime): int
    {
        return (int) Db::table('sys_operation_logs')->insertGetId([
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

    private function insertLoginLog(string $loginTime): int
    {
        return (int) Db::table('sys_login_log')->insertGetId([
            'user_id' => 1,
            'username' => 'cleanup-probe',
            'status' => 1,
            'login_time' => $loginTime,
        ]);
    }
}
