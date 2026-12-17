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

namespace App\Service\Email\Send;

use App\Common\Enum\EmailRecipientStatus;
use App\Common\Enum\EmailRecordStatus;
use App\Dto\Email\EmailRequest;
use App\Job\SendPendingEmailJob;
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use Hyperf\AsyncQueue\Driver\DriverFactory;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\DbConnection\Db;
use Throwable;

class Send
{
    /** 幂等去重窗口（秒）：窗口内同内容 PENDING 记录视为重复提交 */
    private const DEDUP_WINDOW_SECONDS = 60;

    public function __construct(
        protected EmailSendRecordModel $recordModel,
        protected EmailSendRecipientModel $recipientModel,
        protected DriverFactory $driverFactory,
        protected StdoutLoggerInterface $logger,
        protected TemplateRenderer $renderer,
    ) {
    }

    public function handle(EmailRequest $request): array
    {
        $toList = $request->recipients();
        empty($toList) && paramError('收件人不能为空');

        // 发送方提供的变量值先替换进主题与正文：与收件人上下文无关的
        // 全局变量（通知标题、重置时间等）在这里落地；留空的键不替换，
        // 收件人级变量（name/username 等）仍由 SendPending 按人替换
        $subject = $this->renderer->render((string) $request->subject, $request->variables ?? []);
        $content = $this->renderer->render((string) $request->content, $request->variables ?? []);

        // 幂等防重：按钮 pending 禁用前双击竞态、或响应慢时重复提交，
        // 会创建两条记录、收件人收到两封。窗口内已有同主题同正文同收件人
        // 数的 PENDING 记录时直接复用；已发出（非 PENDING）的不动，
        // 保证「再发一次相同内容」仍然有效。毫秒级并发竞态不在本窗口覆盖范围
        $existing = $this->recordModel
            ->where('status', EmailRecordStatus::PENDING)
            ->where('subject', $subject)
            ->where('content', $content)
            ->where('total_recipients', count($toList))
            ->where('create_time', '>=', date('Y-m-d H:i:s.v', time() - self::DEDUP_WINDOW_SECONDS))
            ->first();

        if ($existing !== null) {
            return [
                'record_id' => (int) $existing->id,
                'recipient_count' => count($toList),
            ];
        }

        Db::beginTransaction();
        try {
            $dbData = $request->toDbArrayFiltered();
            // 变量值只用于渲染，记录表没有这一列；落库的是渲染后的主题与正文
            unset($dbData['variables']);
            $dbData['subject'] = $subject;
            $dbData['content'] = $content;
            $dbData['status'] = EmailRecordStatus::PENDING;
            $dbData['total_recipients'] = count($toList);
            $dbData['success_count'] = 0;
            $dbData['failed_count'] = 0;

            $record = $this->recordModel->create($dbData);

            // insert 不触发模型事件，时间戳需显式给出
            $now = date('Y-m-d H:i:s.v');
            $recipients = array_map(static fn (string $email) => [
                'record_id' => $record->id,
                'email' => $email,
                'status' => EmailRecipientStatus::PENDING,
                'create_time' => $now,
                'update_time' => $now,
            ], $toList);

            $this->recipientModel->insert($recipients);

            Db::commit();

            // 提交后立即入队触发发送，不必等下一个 cron 周期。
            // 入队失败只告警：email:send-pending 定时任务兜底，且 SendPending
            // 按原子认领取记录，队列与 cron 并发也不会重复发送
            try {
                $this->driverFactory->get('default')->push(new SendPendingEmailJob());
            } catch (Throwable $pushError) {
                $this->logger->warning('邮件发送入队失败，等待 cron 兜底: ' . $pushError->getMessage());
            }

            return [
                'record_id' => $record->id,
                'recipient_count' => count($toList),
            ];
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }
}
