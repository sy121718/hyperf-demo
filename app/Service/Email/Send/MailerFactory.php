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

use Hyperf\Contract\ConfigInterface;
use RuntimeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * 按 email 配置构造 Mailer.
 *
 * SendPending 与 Test 共用：DSN 拼装、加密方式映射、连接超时设置
 * 集中在一处，避免重复实现导致行为漂移。
 */
class MailerFactory
{
    public function __construct(
        protected ConfigInterface $config,
    ) {
    }

    public function create(): Mailer
    {
        $host = (string) $this->config->get('email.host', '');
        if ($host === '') {
            // 空 host 拼出的 DSN 由 Transport 抛英文 "mailer DSN is invalid"，
            // 直接报配置项名，管理员能立刻定位要改 .env 的哪一行
            throw new RuntimeException('未配置 EMAIL_HOST，无法组装 SMTP 地址');
        }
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

        $transport = Transport::fromDsn(sprintf('%s://%s:%d%s', $scheme, $authority, $port, $query));

        // 显式设置 SMTP 连接/读写超时：默认跟随 default_socket_timeout，
        // 单个连接卡死时不应拖住整批发送
        $timeout = (float) $this->config->get('email.timeout', 30);
        if ($transport instanceof SmtpTransport) {
            $stream = $transport->getStream();
            if ($stream instanceof SocketStream) {
                $stream->setTimeout($timeout);
            }
        }

        return new Mailer($transport);
    }
}
