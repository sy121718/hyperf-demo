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
use App\Model\Admin\SysAdminModel;
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use App\Service\Email\Send\MailerFactory;
use App\Service\Email\Send\SendPending;
use App\Service\Email\Send\TemplateRenderer;
use Hyperf\Collection\Collection;
use Hyperf\Config\Config;
use Hyperf\Database\Model\Builder;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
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

    /**
     * 模板变量按收件人上下文替换：内置键取管理员姓名/登录名与站点名，未知键原样保留.
     */
    public function testSendPendingRendersTemplateVariables(): void
    {
        $recordUpdates = [];
        $recipientUpdates = [];
        [$recordModel, $recipientModel] = $this->makeRecordWithRecipients(
            1,
            $recordUpdates,
            $recipientUpdates,
            subject: '你的 {{site_name}} 账号已开通',
            content: '<p>你好 {{name}}（{{username}}），未知 {{foo}}</p>',
        );

        $admin = Mockery::mock(SysAdminModel::class);
        $admin->shouldReceive('getAttribute')->with('email')->andReturn('user1@example.com');
        $admin->shouldReceive('getAttribute')->with('name')->andReturn('林晓岚');
        $admin->shouldReceive('getAttribute')->with('username')->andReturn('linxiaolan');

        $sent = null;
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andReturnUsing(
            static function (Email $email) use (&$sent): void {
                $sent = $email;
            }
        );

        $this->makeAction($recordModel, $recipientModel, $transport, admins: new Collection([$admin]))->handle();

        $this->assertSame('你的 RBAC 演示平台 账号已开通', $sent->getSubject());
        $this->assertStringContainsString('你好 林晓岚（linxiaolan）', (string) $sent->getHtmlBody());
        $this->assertStringContainsString('{{foo}}', (string) $sent->getHtmlBody(), '取不到值的变量保留占位符');
    }

    /**
     * EMAIL_HOST 未配置：handle 直接返回零摘要，一条记录都不认领.
     *
     * 队列任务路径没有命令那道前置检查，守卫必须在 handle 内部，
     * 否则记录被认领后装配 DSN 失败，卡在 SENDING 无限循环。
     */
    public function testSendPendingSkipsWhenHostNotConfigured(): void
    {
        // 回收仍会执行（卡在 SENDING 的记录要回到 PENDING），之后守卫拦截认领
        $recoverBuilder = Mockery::mock(Builder::class);
        $recoverBuilder->shouldReceive('where')->andReturnSelf();
        $recoverBuilder->shouldReceive('update')->andReturn(0);

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->with('status', EmailRecordStatus::SENDING)->andReturn($recoverBuilder);

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldNotReceive('where');

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldNotReceive('send');

        $summary = $this->makeAction($recordModel, $recipientModel, $transport, host: '')->handle();

        $this->assertSame(['records' => 0, 'success' => 0, 'failed' => 0], $summary);
    }

    /**
     * 装配 Mailer 抛错：全部收件人按同一错误记失败，记录不卡在 SENDING.
     */
    public function testSendPendingMarksAllFailedWhenMailerCreationFails(): void
    {
        $recordUpdates = [];
        $recipientUpdates = [];
        [$recordModel, $recipientModel] = $this->makeRecordWithRecipients(2, $recordUpdates, $recipientUpdates);

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldNotReceive('send');

        $summary = $this->makeAction(
            $recordModel,
            $recipientModel,
            $transport,
            createMailerError: new RuntimeException('未配置 EMAIL_HOST，无法组装 SMTP 地址'),
        )->handle();

        $this->assertSame(['records' => 1, 'success' => 0, 'failed' => 2], $summary);

        $final = end($recordUpdates);
        $this->assertSame(EmailRecordStatus::FAILED, $final['status']);
        $this->assertSame(0, $final['success_count']);
        $this->assertSame(2, $final['failed_count']);
        $this->assertStringContainsString('EMAIL_HOST', $final['error_message']);

        $statuses = array_column($recipientUpdates, 'status');
        $this->assertSame([EmailRecipientStatus::FAILED, EmailRecipientStatus::FAILED], $statuses);
    }

    public function testSendPendingSkipsWhenNoPendingRecords(): void
    {
        $recordBuilder = Mockery::mock(Builder::class);
        $recordBuilder->shouldReceive('orderBy')->andReturnSelf();
        $recordBuilder->shouldReceive('limit')->andReturnSelf();
        $recordBuilder->shouldReceive('get')->andReturn(new Collection());

        // 回收分支：默认无残留 SENDING
        $recoverBuilder = Mockery::mock(Builder::class);
        $recoverBuilder->shouldReceive('where')->andReturnSelf();
        $recoverBuilder->shouldReceive('update')->andReturn(0);

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->andReturnUsing(
            fn (string $field, mixed $value = null): Builder => $field === 'status'
                && $value === EmailRecordStatus::SENDING
                ? $recoverBuilder
                : $recordBuilder
        );

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->never();

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 0, 'success' => 0, 'failed' => 0], $summary);
    }

    public function testSendPendingSkipsRecordClaimedByConcurrentRunner(): void
    {
        // 认领时影响行数为 0：记录已被并发执行者置为 SENDING，本轮跳过
        $recordUpdates = [];
        $recipientUpdates = [];
        [$recordModel, $recipientModel] = $this->makeRecordWithRecipients(
            2,
            $recordUpdates,
            $recipientUpdates,
            claimResult: 0,
        );

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->never();

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 0, 'success' => 0, 'failed' => 0], $summary);
        // 认领失败即跳过：不查收件人、不回写记录
        $this->assertSame([], $recordUpdates);
        $this->assertSame([], $recipientUpdates);
    }

    public function testSendPendingRecoversStaleSendingRecords(): void
    {
        // SENDING 回收：update 被调用且状态重置为 PENDING，正常流程继续
        $recoverUpdates = [];
        $recordUpdates = [];
        $recipientUpdates = [];

        $record = Mockery::mock(EmailSendRecordModel::class);
        $record->shouldReceive('getAttribute')->with('id')->andReturn(7);
        $record->shouldReceive('getAttribute')->with('subject')->andReturn('测试主题');
        $record->shouldReceive('getAttribute')->with('content')->andReturn('<p>测试正文</p>');
        $record->shouldReceive('getAttribute')->with('success_count')->andReturn(0);
        $record->shouldReceive('getAttribute')->with('failed_count')->andReturn(0);
        $record->shouldReceive('update')->andReturnUsing(function (array $data) use (&$recordUpdates) {
            $recordUpdates[] = $data;
            return true;
        });

        $recipient = Mockery::mock(EmailSendRecipientModel::class);
        $recipient->shouldReceive('getAttribute')->with('email')->andReturn('user1@example.com');
        $recipient->shouldReceive('getAttribute')->with('name')->andReturn(null);
        $recipient->shouldReceive('update')->andReturnUsing(function (array $data) use (&$recipientUpdates) {
            $recipientUpdates[] = $data;
            return true;
        });

        $recipientBuilder = Mockery::mock(Builder::class);
        $recipientBuilder->shouldReceive('where')->andReturnSelf();
        $recipientBuilder->shouldReceive('get')->andReturn(new Collection([$recipient]));

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldReceive('where')->andReturn($recipientBuilder);

        // 回收分支：where(status, SENDING)->where(update_time, <)->update 返回 1
        $recoverBuilder = Mockery::mock(Builder::class);
        $recoverBuilder->shouldReceive('where')->andReturnSelf();
        $recoverBuilder->shouldReceive('update')->once()->andReturnUsing(function (array $data) use (&$recoverUpdates) {
            $recoverUpdates[] = $data;
            return 1;
        });

        // 待发送分支
        $pendingBuilder = Mockery::mock(Builder::class);
        $pendingBuilder->shouldReceive('orderBy')->andReturnSelf();
        $pendingBuilder->shouldReceive('limit')->andReturnSelf();
        $pendingBuilder->shouldReceive('get')->andReturn(new Collection([$record]));

        // 认领分支：成功认领返回 1
        $claimBuilder = Mockery::mock(Builder::class);
        $claimBuilder->shouldReceive('where')->andReturnSelf();
        $claimBuilder->shouldReceive('update')->once()->andReturn(1);

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->andReturnUsing(
            function (string $field, mixed $value = null) use ($recoverBuilder, $pendingBuilder, $claimBuilder): Builder {
                return match (true) {
                    $field === 'id' => $claimBuilder,
                    $field === 'status' && $value === EmailRecordStatus::SENDING => $recoverBuilder,
                    default => $pendingBuilder,
                };
            }
        );

        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once();

        $summary = $this->makeAction($recordModel, $recipientModel, $transport)->handle();

        $this->assertSame(['records' => 1, 'success' => 1, 'failed' => 0], $summary);
        // 回收把残留 SENDING 重置为 PENDING
        $this->assertSame([['status' => EmailRecordStatus::PENDING]], $recoverUpdates);
    }

    /**
     * 构造一条带 N 个待发送收件人的记录及其模型 mock.
     *
     * 回写数据通过引用参数收集到调用方变量：数组字面量里的 & 引用
     * 经解构赋值后绑定会丢失，收集到的数组永远是空的。
     *
     * @param int $claimResult 原子认领的影响行数：1 = 认领成功，0 = 被并发抢走
     *
     * @return array{0: EmailSendRecordModel, 1: EmailSendRecipientModel}
     */
    private function makeRecordWithRecipients(
        int $count,
        array &$recordUpdates,
        array &$recipientUpdates,
        int $claimResult = 1,
        string $subject = '测试主题',
        string $content = '<p>测试正文</p>',
    ): array {
        $record = Mockery::mock(EmailSendRecordModel::class);
        $record->shouldReceive('getAttribute')->with('id')->andReturn(7);
        $record->shouldReceive('getAttribute')->with('subject')->andReturn($subject);
        $record->shouldReceive('getAttribute')->with('content')->andReturn($content);
        // 计数累加读取已有值：首轮均为 0
        $record->shouldReceive('getAttribute')->with('success_count')->andReturn(0);
        $record->shouldReceive('getAttribute')->with('failed_count')->andReturn(0);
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

        // 回收分支：SENDING 超时记录重置为 PENDING，本用例默认无残留
        $recoverBuilder = Mockery::mock(Builder::class);
        $recoverBuilder->shouldReceive('where')->andReturnSelf();
        $recoverBuilder->shouldReceive('update')->andReturn(0);

        // 待发送列表分支
        $recordBuilder = Mockery::mock(Builder::class);
        $recordBuilder->shouldReceive('orderBy')->andReturnSelf();
        $recordBuilder->shouldReceive('limit')->andReturnSelf();
        $recordBuilder->shouldReceive('get')->andReturn(new Collection([$record]));

        // 原子认领分支：影响行数由 $claimResult 决定
        $claimBuilder = Mockery::mock(Builder::class);
        $claimBuilder->shouldReceive('where')->andReturnSelf();
        $claimBuilder->shouldReceive('update')->andReturn($claimResult);

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->andReturnUsing(
            function (string $field, mixed $value = null) use ($recoverBuilder, $recordBuilder, $claimBuilder): Builder {
                return match (true) {
                    $field === 'id' => $claimBuilder,
                    $field === 'status' && $value === EmailRecordStatus::SENDING => $recoverBuilder,
                    default => $recordBuilder,
                };
            }
        );

        return [$recordModel, $recipientModel];
    }

    private function makeAction(
        EmailSendRecordModel $recordModel,
        EmailSendRecipientModel $recipientModel,
        TransportInterface $transport,
        ?Throwable $createMailerError = null,
        string $host = 'smtp.example.com',
        ?Collection $admins = null,
    ): SendPending {
        $config = new Config([
            'app_name' => 'RBAC 演示平台',
            'email' => [
                'host' => $host,
                'port' => 587,
                'username' => '',
                'password' => '',
                'encryption' => 'tls',
                'from_address' => 'noreply@example.com',
                'from_name' => '测试',
                'batch_limit' => 20,
            ],
        ]);

        // createMailer 被覆盖为假 transport，工厂仅为满足父类构造签名
        $mailerFactory = new MailerFactory($config);

        // 变量渲染的管理员查找：默认查不到人，收件人回退邮箱前缀
        $adminModel = Mockery::mock(SysAdminModel::class);
        $adminBuilder = Mockery::mock(Builder::class);
        $adminBuilder->shouldReceive('get')->andReturn(new Collection($admins ?? []));
        $adminModel->shouldReceive('whereIn')->andReturn($adminBuilder);

        $renderer = new TemplateRenderer($config, $adminModel);

        return new class($recordModel, $recipientModel, $config, $mailerFactory, $renderer, $transport, $createMailerError) extends SendPending {
            public function __construct(
                EmailSendRecordModel $recordModel,
                EmailSendRecipientModel $recipientModel,
                Config $config,
                MailerFactory $mailerFactory,
                TemplateRenderer $renderer,
                private readonly TransportInterface $transport,
                private readonly ?Throwable $createMailerError,
            ) {
                parent::__construct($recordModel, $recipientModel, $config, $mailerFactory, $renderer);
            }

            protected function createMailer(): Mailer
            {
                if ($this->createMailerError !== null) {
                    throw $this->createMailerError;
                }
                return new Mailer($this->transport);
            }
        };
    }
}
