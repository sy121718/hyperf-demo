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

namespace HyperfTest\Cases\Unit\Service\Ops\LoginLog;

use App\Model\Admin\SysLoginLogModel;
use App\Service\Ops\LoginLog\RecordLogin;
use Hyperf\Context\Context;
use HyperfTest\Cases\TestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use stdClass;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class RecordLoginTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    // ==================== 1. 字段完整性 ====================

    public function testWritesAllExpectedColumns(): void
    {
        [$model, $holder] = $this->buildAndCapture();

        (new RecordLogin($model))->handle([
            'user_id' => 9,
            'username' => 'admin',
            'ip' => '10.0.0.1',
            'user_agent' => 'Chrome/120',
            'status' => 1,
            'msg' => '登录成功',
            'session_id' => 42,
        ]);

        // sys_login_log 的可写列（location 由外部 IP 库补齐，不由本 Action 写）
        $expected = [
            'user_id', 'username', 'ip_address', 'user_agent', 'device_type',
            'login_time', 'status', 'msg', 'session_id',
        ];
        $data = $holder->data;
        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $data, "缺少必需字段: {$key}");
        }

        $this->assertSame(9, $data['user_id']);
        $this->assertSame('admin', $data['username']);
        $this->assertSame('10.0.0.1', $data['ip_address']);
        $this->assertSame('Chrome/120', $data['user_agent']);
        $this->assertSame(1, $data['status']);
        $this->assertSame('登录成功', $data['msg']);
        $this->assertSame(42, $data['session_id']);
    }

    // ==================== 2. 可选字段缺省 ====================

    public function testMissingOptionalFieldsFallBackToDefaults(): void
    {
        [$model, $holder] = $this->buildAndCapture();

        (new RecordLogin($model))->handle(['username' => 'ghost', 'status' => 0]);

        $data = $holder->data;
        $this->assertSame(0, $data['user_id'], 'user_id 缺省记 0');
        $this->assertSame('', $data['ip_address'], 'ip 缺省为空串');
        $this->assertNull($data['user_agent'], '空 UA 应写 null 而不是空串');
        $this->assertNull($data['msg'], 'msg 缺省为 null');
        $this->assertNull($data['session_id'], 'session_id 缺省为 null');
    }

    public function testStatusIsCastToInt(): void
    {
        [$model, $holder] = $this->buildAndCapture();

        (new RecordLogin($model))->handle(['username' => 'admin', 'status' => '0']);

        $this->assertSame(0, $holder->data['status'], 'status 应转成整型落库');
    }

    // ==================== 3. UA 处理 ====================

    public function testUserAgentIsTruncatedToColumnWidth(): void
    {
        [$model, $holder] = $this->buildAndCapture();

        (new RecordLogin($model))->handle([
            'username' => 'admin',
            'status' => 1,
            'user_agent' => str_repeat('a', 900),
        ]);

        $this->assertSame(500, mb_strlen((string) $holder->data['user_agent']), 'UA 应截断到列宽 500');
    }

    public function testDeviceTypeIsDerivedFromUserAgent(): void
    {
        [$model, $holder] = $this->buildAndCapture();

        (new RecordLogin($model))->handle([
            'username' => 'admin',
            'status' => 1,
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari',
        ]);

        $this->assertSame('mobile', $holder->data['device_type']);
    }

    // ==================== 4. 返回值 ====================

    public function testReturnsNewRecordId(): void
    {
        $model = Mockery::mock(SysLoginLogModel::class);
        $record = Mockery::mock(stdClass::class);
        $record->id = 123;
        $model->shouldReceive('create')->once()->andReturn($record);

        $id = (new RecordLogin($model))->handle(['username' => 'admin', 'status' => 1]);

        $this->assertSame(123, $id, '应返回新记录 ID 供登录日志关联');
    }

    public function testReturnsZeroWhenRecordHasNoId(): void
    {
        $model = Mockery::mock(SysLoginLogModel::class);
        $record = Mockery::mock(stdClass::class);
        $record->id = null;
        $model->shouldReceive('create')->once()->andReturn($record);

        $this->assertSame(0, (new RecordLogin($model))->handle(['username' => 'admin', 'status' => 1]));
    }

    /**
     * @return array{0: MockInterface, 1: stdClass}
     */
    private function buildAndCapture(): array
    {
        $holder = new stdClass();
        $holder->data = null;

        $record = Mockery::mock(stdClass::class);
        $record->id = 1;

        $model = Mockery::mock(SysLoginLogModel::class);
        $model->shouldReceive('create')
            ->once()
            ->withArgs(function (array $data) use ($holder) {
                $holder->data = $data;
                return true;
            })
            ->andReturn($record);

        return [$model, $holder];
    }
}
