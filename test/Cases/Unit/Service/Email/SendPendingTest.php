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

namespace HyperfTest\Cases\Unit\Service\Email;

use App\Common\Enum\EmailRecipientStatus;
use App\Common\Enum\EmailRecordStatus;
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use App\Service\Email\Send\SendPending;
use Hyperf\Collection\Collection;
use Hyperf\Config\Config;
use Hyperf\Database\Model\Builder;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * @internal
 * @coversNothing
 */
class SendPendingTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testSendPendingAllSuccess(): void
    {
        $recordUpdates = [];
        $recipientUpdates = [];
        [$recordModel, $recipientModel] = $this->makeRecordWithRecipients(2, $recordUpdates, $recipientUpdates);

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->times(2);

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 1, 'success' => 2, 'failed' => 0], $summary);

        // 记录最终回写：成功、计数正确
        $final = end($recordUpdates);
        $this->assertSame(EmailRecordStatus::SUCCESS, $final['status']);
        $this->assertSame(2, $final['success_count']);
        $this->assertSame(0, $final['failed_count']);
        $this->assertNull($final['error_message']);

        // 两个收件人都标记成功
        $this->assertCount(2, $recipientUpdates);
        foreach ($recipientUpdates as $update) {
            $this->assertSame(EmailRecipientStatus::SUCCESS, $update['status']);
        }
    }

    public function testSendPendingPartialFailure(): void
    {
        $recordUpdates = [];
        $recipientUpdates = [];
        [$recordModel, $recipientModel] = $this->makeRecordWithRecipients(2, $recordUpdates, $recipientUpdates);

        $count = 0;
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->andReturnUsing(function () use (&$count) {
            if (++$count === 2) {
                throw new TransportException('SMTP connection refused');
            }
        });

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 1, 'success' => 1, 'failed' => 1], $summary);

        $final = end($recordUpdates);
        // 存在失败即记为 FAILED，数量字段如实反映
        $this->assertSame(EmailRecordStatus::FAILED, $final['status']);
        $this->assertSame(1, $final['success_count']);
        $this->assertSame(1, $final['failed_count']);
        $this->assertStringContainsString('SMTP connection refused', $final['error_message']);

        $statuses = array_column($recipientUpdates, 'status');
        $this->assertSame([EmailRecipientStatus::SUCCESS, EmailRecipientStatus::FAILED], $statuses);
    }

    public function testSendPendingSkipsWhenNoPendingRecords(): void
    {
        $recordBuilder = Mockery::mock(Builder::class);
        $recordBuilder->shouldReceive('orderBy')->andReturnSelf();
        $recordBuilder->shouldReceive('limit')->andReturnSelf();
        $recordBuilder->shouldReceive('get')->andReturn(new Collection());

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->with('status', EmailRecordStatus::PENDING)->andReturn($recordBuilder);

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->never();

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 0, 'success' => 0, 'failed' => 0], $summary);
    }

    /**
     * 构造一条带 N 个待发送收件人的记录及其模型 mock.
     *
     * 回写数据通过引用参数收集到调用方变量：数组字面量里的 & 引用
     * 经解构赋值后绑定会丢失，收集到的数组永远是空的。
     *
     * @return array{0: EmailSendRecordModel, 1: EmailSendRecipientModel}
     */
    private function makeRecordWithRecipients(int $count, array &$recordUpdates, array &$recipientUpdates): array
    {
        $record = Mockery::mock(EmailSendRecordModel::class);
        $record->shouldReceive('getAttribute')->with('id')->andReturn(7);
        $record->shouldReceive('getAttribute')->with('subject')->andReturn('测试主题');
        $record->shouldReceive('getAttribute')->with('content')->andReturn('<p>测试正文</p>');
        $record->shouldReceive('update')->andReturnUsing(function (array $data) use (&$recordUpdates) {
            $recordUpdates[] = $data;
            return true;
        });

        $recipients = [];
        for ($i = 1; $i <= $count; ++$i) {
            $recipient = Mockery::mock(EmailSendRecipientModel::class);
            $recipient->shouldReceive('getAttribute')->with('email')->andReturn("user{$i}@example.com");
            $recipient->shouldReceive('getAttribute')->with('name')->andReturn(null);
            $recipient->shouldReceive('update')->andReturnUsing(function (array $data) use (&$recipientUpdates) {
                $recipientUpdates[] = $data;
                return true;
            });
            $recipients[] = $recipient;
        }

        $recipientBuilder = Mockery::mock(Builder::class);
        $recipientBuilder->shouldReceive('where')->with('record_id', 7)->andReturnSelf();
        $recipientBuilder->shouldReceive('where')->with('status', EmailRecipientStatus::PENDING)->andReturnSelf();
        $recipientBuilder->shouldReceive('get')->andReturn(new Collection($recipients));

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldReceive('where')->andReturnUsing(function () use ($recipientBuilder) {
            return $recipientBuilder;
        });

        $recordBuilder = Mockery::mock(Builder::class);
        $recordBuilder->shouldReceive('orderBy')->andReturnSelf();
        $recordBuilder->shouldReceive('limit')->andReturnSelf();
        $recordBuilder->shouldReceive('get')->andReturn(new Collection([$record]));

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->with('status', EmailRecordStatus::PENDING)->andReturn($recordBuilder);

        return [$recordModel, $recipientModel];
    }

    private function makeAction(
        EmailSendRecordModel $recordModel,
        EmailSendRecipientModel $recipientModel,
        TransportInterface $transport,
    ): SendPending {
        $config = new Config([
            'email' => [
                'host' => 'smtp.example.com',
                'port' => 587,
                'username' => '',
                'password' => '',
                'encryption' => 'tls',
                'from_address' => 'noreply@example.com',
                'from_name' => '测试',
                'batch_limit' => 20,
            ],
        ]);

        return new class($recordModel, $recipientModel, $config, $transport) extends SendPending {
            public function __construct(
                EmailSendRecordModel $recordModel,
                EmailSendRecipientModel $recipientModel,
                Config $config,
                private readonly TransportInterface $transport,
            ) {
                parent::__construct($recordModel, $recipientModel, $config);
            }

            protected function createMailer(): Mailer
            {
                return new Mailer($this->transport);
            }
        };
    }
}
