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

use App\Common\Enum\EmailRecordStatus;
use App\Common\Enum\EmailRecipientStatus;
use App\Model\Notify\EmailSendRecipientModel;
use App\Model\Notify\EmailSendRecordModel;
use Hyperf\Contract\ConfigInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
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
    ) {
    }

    /**
     * 处理本批待发送记录.
     *
     * @return array{records: int, success: int, failed: int} 本批发送摘要
     */
    public function handle(): array
    {
        $limit = max(1, (int) $this->config->get('email.batch_limit', 20));

        $records = $this->recordModel
            ->where('status', EmailRecordStatus::PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $summary = ['records' => 0, 'success' => 0, 'failed' => 0];
        foreach ($records as $record) {
            $result = $this->sendRecord($record);
            $summary['records']++;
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
        $record->update(['status' => EmailRecordStatus::SENDING]);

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
                    $success++;
                } catch (Throwable $e) {
                    $recipient->update([
                        'status' => EmailRecipientStatus::FAILED,
                        'error_message' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                    $errors[] = sprintf('%s: %s', $recipient->email, $e->getMessage());
                    $failed++;
                }
            }
        }

        $record->update([
            'status' => $failed > 0 ? EmailRecordStatus::FAILED : EmailRecordStatus::SUCCESS,
            'success_count' => $success,
            'failed_count' => $failed,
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
        $host = (string) $this->config->get('email.host', '');
        $port = (int) $this->config->get('email.port', 587);
        $username = (string) $this->config->get('email.username', '');
        $password = (string) $this->config->get('email.password', '');
        $encryption = (string) $this->config->get('email.encryption', 'tls');

        // ssl 用 smtps（隐式 TLS），其余走 smtp + 可选 STARTTLS
        $scheme = $encryption === 'ssl' ? 'smtps' : 'smtp';
        $authority = $username !== ''
            ? rawurlencode($username) . ':' . rawurlencode($password) . '@' . $host
            : $host;
        $query = $scheme === 'smtp' && $encryption === 'tls' ? '?encryption=tls' : '';

        return new Mailer(Transport::fromDsn(sprintf('%s://%s:%d%s', $scheme, $authority, $port, $query)));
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