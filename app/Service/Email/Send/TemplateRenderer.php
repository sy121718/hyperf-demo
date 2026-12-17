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

use App\Model\Admin\SysAdminModel;
use Hyperf\Collection\Collection;
use Hyperf\Contract\ConfigInterface;

/**
 * 邮件模板变量渲染.
 *
 * 模板正文/主题里的 {{key}} 占位符在发送时替换（SendPending 装配每封邮件前调用）。
 * 内置变量只有四个——收件人姓名、登录名、邮箱、站点名：
 *   name      收件人姓名（recipients.name 优先，其次同邮箱管理员姓名，再次邮箱前缀）
 *   username  同邮箱管理员登录名（无则邮箱前缀）
 *   email     收件人邮箱
 *   site_name 应用名（config app_name）
 * 其余键不在上下文里，原样保留：模板声明了取不到值的变量时，
 * 邮件里留下 {{xxx}} 比静默替换成空串更容易发现问题。
 */
class TemplateRenderer
{
    public function __construct(
        protected ConfigInterface $config,
        protected SysAdminModel $adminModel,
    ) {
    }

    /**
     * 批量构造收件人变量上下文.
     *
     * 一次 whereIn 取回全部候选管理员：逐收件人单查会随批量发送放大成 N+1。
     *
     * @return array<string, array<string, string>> 以收件人邮箱为键
     */
    public function contextMap(Collection $recipients): array
    {
        $emails = [];
        foreach ($recipients as $recipient) {
            $emails[] = (string) $recipient->email;
        }

        $adminByEmail = [];
        foreach ($this->adminModel->whereIn('email', $emails)->get() as $admin) {
            $adminByEmail[(string) $admin->email] = $admin;
        }

        $map = [];
        foreach ($recipients as $recipient) {
            $email = (string) $recipient->email;
            $admin = $adminByEmail[$email] ?? null;
            // 收件人不在管理员表里时用邮箱前缀兜底，保证占位符不会落空
            $localPart = str_contains($email, '@') ? strstr($email, '@', true) : $email;

            $map[$email] = [
                'name' => (string) ($recipient->name ?: $admin?->name ?: $localPart),
                'username' => (string) ($admin?->username ?: $localPart),
                'email' => $email,
                'site_name' => (string) $this->config->get('app_name', ''),
            ];
        }

        return $map;
    }

    /**
     * 替换 {{key}} 占位符；值做 HTML 转义，未知键原样保留.
     */
    public function render(string $text, array $context): string
    {
        return (string) preg_replace_callback(
            '/\{\{(\w+)\}\}/',
            static fn (array $matches): string => isset($context[$matches[1]])
                ? htmlspecialchars($context[$matches[1]], ENT_QUOTES)
                : $matches[0],
            $text,
        );
    }
}
