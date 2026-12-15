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
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use Hyperf\Contract\ConfigInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

use function Hyperf\Support\now;

/**
 * 发送待处理的邮件记录.
 *
 * 由 email:send-pending 命令驱动（sys_cron_job 定时触发）：取 PENDING
 * 记录经 SMTP 逐个发送，回写收件人与记录状态。部分收件人失败时记录
 * 记为 FAILED，成功/失败数量见 success_count / failed_count。
 *
 * 调用方须先确认 email.host 已配置；未配置时 createMailer 会拼出无效
 * DSN 并由 Transport 抛错。
 */
class SendPending
{
    public function __construct(
        protected EmailSendRecordModel $recordModel,
        protected EmailSendRecipientModel $recipientModel,
        protected ConfigInterface $config,
        protected MailerFactory $mailerFactory,
    ) {
    }

    /**
     * 处理本批待发送记录.
     *
     * 流程：先回收超时残留在 SENDING 的记录（进程崩溃等），重置为 PENDING；
     * 再取 PENDING 记录逐条原子认领（UPDATE ... WHERE status=PENDING 按影响
     * 行数判断归属），抢不到说明已被其他执行者认领，直接跳过。
     *
     * @return array{records: int, success: int, failed: int} 本批发送摘要
     */
    public function handle(): array
    {
        $limit = max(1, (int) $this->config->get('email.batch_limit', 20));
        $recoverSeconds = max(60, (int) $this->config->get('email.recover_seconds', 600));

        // 回收超时残留在 SENDING 的记录：置为 PENDING 等待下轮重试。
        // 阈值须明显大于单批最长发送耗时，避免误伤正在发送的记录
        $this->recordModel
            ->where('status', EmailRecordStatus::SENDING)
            ->where('update_time', '<', now()->subSeconds($recoverSeconds)->format('Y-m-d H:i:s.v'))
            ->update(['status' => EmailRecordStatus::PENDING]);

        $records = $this->recordModel
            ->where('status', EmailRecordStatus::PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $summary = ['records' => 0, 'success' => 0, 'failed' => 0];
        foreach ($records as $record) {
            // 原子认领：仅当记录仍为 PENDING 时置为 SENDING，
            // 影响行数为 0 说明已被并发执行者抢走，跳过
            $claimed = $this->recordModel
                ->where('id', $record->id)
                ->where('status', EmailRecordStatus::PENDING)
                ->update(['status' => EmailRecordStatus::SENDING]);
            if ($claimed === 0) {
                continue;
            }

            $result = $this->sendRecord($record);
            ++$summary['records'];
            $summary['success'] += $result['success'];
            $summary['failed'] += $result['failed'];
        }

        return $summary;
    }

    /**
     * 发送单条记录并回写状态.
     *
     * @return array{success: int, failed: int}
     */
    protected function sendRecord(EmailSendRecordModel $record): array
    {
        // 状态已由 handle() 原子认领置为 SENDING，这里只处理收件人
        $recipients = $this->recipientModel
            ->where('record_id', $record->id)
            ->where('status', EmailRecipientStatus::PENDING)
            ->get();

        $success = 0;
        $failed = 0;
        $errors = [];

        if ($recipients->isNotEmpty()) {
            $mailer = $this->createMailer();
            foreach ($recipients as $recipient) {
                try {
                    $mailer->send($this->buildEmail($record, $recipient));
                    $recipient->update([
                        'status' => EmailRecipientStatus::SUCCESS,
                        'sent_time' => now()->format('Y-m-d H:i:s.v'),
                        'error_message' => null,
                    ]);
                    ++$success;
                } catch (Throwable $e) {
                    $recipient->update([
                        'status' => EmailRecipientStatus::FAILED,
                        'error_message' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                    $errors[] = sprintf('%s: %s', $recipient->email, $e->getMessage());
                    ++$failed;
                }
            }
        }

        // 计数在已有基础上累加：SENDING 超时回收后的重试只补发剩余
        // PENDING 收件人，覆盖写入会丢掉前一轮已成功的数量
        $record->update([
            'status' => $failed > 0 ? EmailRecordStatus::FAILED : EmailRecordStatus::SUCCESS,
            'success_count' => (int) $record->success_count + $success,
            'failed_count' => (int) $record->failed_count + $failed,
            'error_message' => $errors === [] ? null : mb_substr(implode('; ', $errors), 0, 500),
            'sent_time' => now()->format('Y-m-d H:i:s.v'),
        ]);

        return ['success' => $success, 'failed' => $failed];
    }

    /**
     * 按配置构造 Mailer；单元测试可覆盖本方法注入假实现.
     */
    protected function createMailer(): Mailer
    {
        return $this->mailerFactory->create();
    }

    /**
     * 组装单封邮件；主题与正文取自发送记录.
     */
    protected function buildEmail(EmailSendRecordModel $record, EmailSendRecipientModel $recipient): Email
    {
        // Address 的 $name 参数为非空 string（默认 ''），收件人没有姓名时传空串
        $email = (new Email())
            ->to(new Address($recipient->email, (string) $recipient->name))
            ->subject((string) $record->subject)
            ->html((string) $record->content);

        $fromAddress = (string) $this->config->get('email.from_address', '');
        if ($fromAddress !== '') {
            $email->from(new Address($fromAddress, (string) $this->config->get('email.from_name', '')));
        }

        return $email;
    }
}
