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
use App\Dto\Email\EmailRequest;
use App\Exception\BusinessException;
use App\Job\SendPendingEmailJob;
use App\Model\Admin\SysAdminModel;
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use App\Model\Notify\EmailTemplateModel;
use App\Service\Email\Send\MailerFactory;
use App\Service\Email\Send\Send;
use App\Service\Email\Send\TemplateRenderer;
use App\Service\Email\Send\Test as TestSend;
use App\Service\Email\Template\Create;
use App\Service\Email\Template\Delete;
use FastRoute\Dispatcher;
use Hyperf\AsyncQueue\Driver\DriverFactory;
use Hyperf\AsyncQueue\Driver\DriverInterface;
use Hyperf\Config\Config;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Context\ResponseContext;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Contract\ValidatorInterface;
use Hyperf\HttpMessage\Server\Request as PsrRequest;
use Hyperf\HttpMessage\Server\Response as PsrResponse;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Hyperf\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class EmailTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testTemplateCreateDuplicateCode(): void
    {
        $model = Mockery::mock(EmailTemplateModel::class);
        $model->shouldReceive('where->exists')->andReturn(true);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('模板编码已存在');

        (new Create($model))->handle(EmailRequest::fromArray([
            'template_name' => '测试模板',
            'template_code' => 'existing_code',
        ]));
    }

    public function testTemplateCreateSuccess(): void
    {
        $template = Mockery::mock(stdClass::class);
        $template->shouldReceive('toArray')->andReturn(['id' => 1, 'template_code' => 'tpl']);

        $model = Mockery::mock(EmailTemplateModel::class);
        $model->shouldReceive('where->exists')->andReturn(false);
        // 未提交的 template_type / status 补默认值
        $model->shouldReceive('create')->once()->with([
            'template_name' => '测试模板',
            'template_code' => 'tpl',
            'subject' => '标题',
            'content' => '<p>正文</p>',
            'template_type' => 'html',
            'status' => 1,
        ])->andReturn($template);

        $result = (new Create($model))->handle(EmailRequest::fromArray([
            'template_name' => '测试模板',
            'template_code' => 'tpl',
            'subject' => '标题',
            'content' => '<p>正文</p>',
        ]));

        $this->assertSame(1, $result['id']);
    }

    public function testTemplateDeleteSuccess(): void
    {
        $template = Mockery::mock(EmailTemplateModel::class)->makePartial();
        $template->shouldReceive('delete')->once()->andReturn(true);

        $model = Mockery::mock(EmailTemplateModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '邮件模板')->andReturn($template);

        $action = new Delete($model);
        $this->assertTrue($action->handle(EmailRequest::fromArray(['id' => 1])));
    }

    public function testTemplateDeleteNotFound(): void
    {
        $model = Mockery::mock(EmailTemplateModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '邮件模板不存在'));

        $action = new Delete($model);

        $this->expectException(BusinessException::class);
        $action->handle(EmailRequest::fromArray(['id' => 999]));
    }

    public function testSendNoRecipient(): void
    {
        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);

        $action = new Send($recordModel, $recipientModel, $this->queueFactory(), $this->logger(), $this->renderer());

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('收件人不能为空');

        $action->handle(EmailRequest::fromArray(['subject' => 'test', 'content' => 'test']));
    }

    public function testRecipientsPrefersToList(): void
    {
        // to_list 存在时忽略 to
        $request = EmailRequest::fromArray([
            'to' => 'single@example.com',
            'to_list' => ['a@example.com', 'b@example.com'],
        ]);

        $this->assertSame(['a@example.com', 'b@example.com'], $request->recipients());
    }

    public function testRecipientsWrapsSingleTo(): void
    {
        $request = EmailRequest::fromArray(['to' => 'single@example.com']);

        $this->assertSame(['single@example.com'], $request->recipients());
    }

    public function testSendWritesIntegerStatus(): void
    {
        // status 是 tinyint，写 'pending' 会直接 500
        $record = new stdClass();
        $record->id = 7;

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        // 幂等去重查询：窗口内无重复记录，first 返回 null 后继续创建
        $recordModel->shouldReceive('where')->times(5)->andReturnSelf();
        $recordModel->shouldReceive('first')->once()->andReturn(null);
        $recordModel->shouldReceive('create')->once()->withArgs(
            static fn (array $data) => $data['status'] === EmailRecordStatus::PENDING
                && $data['total_recipients'] === 1
        )->andReturn($record);

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldReceive('insert')->once()->withArgs(
            static fn (array $rows) => $rows[0]['status'] === EmailRecipientStatus::PENDING
                && $rows[0]['record_id'] === 7
        )->andReturn(true);

        $result = (new Send($recordModel, $recipientModel, $this->queueFactory(true), $this->logger(), $this->renderer()))
            ->handle(EmailRequest::fromArray([
                'subject' => '测试',
                'content' => '内容',
                'to' => 'a@example.com',
            ]));

        $this->assertSame(7, $result['record_id']);
        $this->assertSame(1, $result['recipient_count']);
    }

    public function testSendDeduplicatesPendingDuplicate(): void
    {
        // 双击竞态/重复提交：窗口内已有同内容 PENDING 记录时直接复用，
        // 不再建记录、不再入队（原记录已在队列里）
        $existing = new stdClass();
        $existing->id = 42;

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->times(5)->andReturnSelf();
        $recordModel->shouldReceive('first')->once()->andReturn($existing);
        $recordModel->shouldNotReceive('create');

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldNotReceive('insert');

        $result = (new Send($recordModel, $recipientModel, $this->queueFactory(), $this->logger(), $this->renderer()))
            ->handle(EmailRequest::fromArray([
                'subject' => '测试',
                'content' => '内容',
                'to' => 'a@example.com',
            ]));

        $this->assertSame(42, $result['record_id']);
        $this->assertSame(1, $result['recipient_count']);
    }

    /**
     * 发送方提供的变量值落库前替换进主题与正文；variables 键本身不写记录表.
     */
    public function testSendRendersVariablesIntoRecord(): void
    {
        $record = new stdClass();
        $record->id = 8;

        $recordModel = Mockery::mock(EmailSendRecordModel::class);
        $recordModel->shouldReceive('where')->times(5)->andReturnSelf();
        $recordModel->shouldReceive('first')->once()->andReturn(null);
        $recordModel->shouldReceive('create')->once()->withArgs(
            static fn (array $data): bool => $data['subject'] === '你好 张三'
                && $data['content'] === '维护窗口：周六'
                && ! array_key_exists('variables', $data)
        )->andReturn($record);

        $recipientModel = Mockery::mock(EmailSendRecipientModel::class);
        $recipientModel->shouldReceive('insert')->once()->andReturn(true);

        $result = (new Send($recordModel, $recipientModel, $this->queueFactory(true), $this->logger(), $this->renderer()))
            ->handle(EmailRequest::fromArray([
                'subject' => '你好 {{name}}',
                'content' => '维护窗口：{{time}}',
                'to' => 'a@example.com',
                'variables' => ['name' => '张三', 'time' => '周六'],
            ]));

        $this->assertSame(8, $result['record_id']);
    }

    public function testTestSendSuccess(): void
    {
        // 真发：捕获 Mailer 收到的邮件，断言收件人与发件人正确
        $sent = null;
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andReturnUsing(
            static function (Email $email) use (&$sent): void {
                $sent = $email;
            }
        );

        $mailerFactory = Mockery::mock(MailerFactory::class);
        $mailerFactory->shouldReceive('create')->andReturn(new Mailer($transport));

        $config = new Config([
            'email' => ['from_address' => 'noreply@example.com', 'from_name' => '测试'],
        ]);

        (new TestSend($mailerFactory, $config))->handle(EmailRequest::fromArray(['to' => 'test@example.com']));

        $this->assertInstanceOf(Email::class, $sent);
        $this->assertSame('test@example.com', $sent->getTo()[0]->getAddress());
        $this->assertSame('noreply@example.com', $sent->getFrom()[0]->getAddress());
    }

    public function testTestSendPropagatesTransportFailure(): void
    {
        // 发送失败应向上抛出，由全局异常处理器转成 JSON 错误响应
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->andThrow(new TransportException('SMTP down'));

        $mailerFactory = Mockery::mock(MailerFactory::class);
        $mailerFactory->shouldReceive('create')->andReturn(new Mailer($transport));

        $config = new Config(['email' => ['from_address' => '']]);

        $this->expectException(TransportException::class);
        (new TestSend($mailerFactory, $config))->handle(EmailRequest::fromArray(['to' => 'test@example.com']));
    }

    // ==================== 模板创建必填校验 ====================

    public function testTemplateCreateRequiresSubjectAndContent(): void
    {
        // email_template 里 subject/content 是 NOT NULL 且无默认值，
        // 放过去会直接 500，必须在 DTO 层就拦住
        $request = $this->makeTemplateCreateRequest([
            'template_name' => '测试模板',
            'template_code' => 'tpl',
        ]);

        $this->expectException(ValidationException::class);
        $request->validateResolved();
    }

    public function testTemplateCreatePassesWithSubjectAndContent(): void
    {
        $request = $this->makeTemplateCreateRequest([
            'template_name' => '测试模板',
            'template_code' => 'tpl',
            'subject' => '标题',
            'content' => '<p>正文</p>',
        ]);

        $request->validateResolved();

        $this->assertSame('标题', $request->subject);
        $this->assertSame('<p>正文</p>', $request->content);
    }

    /**
     * 队列依赖 mock；$expectPush 为 true 时断言恰好推送一个邮件任务.
     */
    private function queueFactory(bool $expectPush = false): DriverFactory
    {
        $driver = Mockery::mock(DriverInterface::class);
        if ($expectPush) {
            $driver->shouldReceive('push')->once()
                ->with(Mockery::type(SendPendingEmailJob::class))
                ->andReturn(true);
        }

        $factory = Mockery::mock(DriverFactory::class);
        $factory->shouldReceive('get')->with('default')->andReturn($driver);
        return $factory;
    }

    private function logger(): StdoutLoggerInterface
    {
        return Mockery::mock(StdoutLoggerInterface::class);
    }

    private function renderer(): TemplateRenderer
    {
        // Send 只用 render() 替换发送方变量值，不触发管理员反查，空 mock 即可
        return new TemplateRenderer(new Config([]), Mockery::mock(SysAdminModel::class));
    }

    /**
     * 按 templateCreate 场景构造带路由上下文的 DTO.
     *
     * @param array<string, mixed> $body
     */
    private function makeTemplateCreateRequest(array $body): EmailRequest
    {
        ResponseContext::set(new PsrResponse());

        $action = 'templateCreate';
        $psrRequest = (new PsrRequest('POST', '/api/email/template/create'))->withParsedBody($body);
        $psrRequest = $psrRequest->withAttribute(
            Dispatched::class,
            new Dispatched([
                Dispatcher::FOUND,
                new Handler('App\Controller\Notify\EmailController@' . $action, '/api/email/template/create'),
                [],
            ])
        );
        RequestContext::set($psrRequest);

        /** @var EmailRequest $dto */
        $dto = container()->get(EmailRequest::class);
        // 同一个容器单例会被复用，校验器和已解析入参都要清掉，否则命中上一条用例
        $dto->clearStoredParsedData();
        Context::destroy(spl_object_hash($dto) . ':' . ValidatorInterface::class);

        return $dto;
    }
}
