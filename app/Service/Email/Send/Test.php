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

use App\Dto\Email\EmailRequest;
use Hyperf\Contract\ConfigInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * 测试发送：向指定收件人发一封测试邮件，用于验证 SMTP 配置是否可用.
 *
 * 不落库、不计入发送记录；发送失败由 Mailer 抛出，交全局异常处理器返回。
 */
class Test
{
    public function __construct(
        protected MailerFactory $mailerFactory,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(EmailRequest $request): void
    {
        // to 必填由 DTO 的 required|email 规则拦截，这里只取单个收件人
        $to = (string) $request->to;

        $email = (new Email())
            ->to(new Address($to))
            ->subject('测试邮件')
            ->html('<p>这是一封测试邮件，收到即表示 SMTP 配置正常。</p>');

        $fromAddress = (string) $this->config->get('email.from_address', '');
        if ($fromAddress !== '') {
            $email->from(new Address($fromAddress, (string) $this->config->get('email.from_name', '')));
        }

        $this->mailerFactory->create()->send($email);
    }
}
