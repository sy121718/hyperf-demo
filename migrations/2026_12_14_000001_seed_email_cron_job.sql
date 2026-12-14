-- 引导数据：邮件待发送队列定时任务
-- 每分钟驱动 email:send-pending 命令，消费 email_send_record 中的 PENDING 记录。
-- 幂等：command 已存在时不重复插入。
SET NAMES utf8mb4;

INSERT INTO `sys_cron_job` (`job_name`, `job_category`, `description`, `cron_expression`, `command`, `status`, `create_time`, `update_time`)
SELECT '邮件待发送队列', 'notify', '每分钟扫描 PENDING 邮件记录并发送', '* * * * *', 'php bin/hyperf.php email:send-pending', 1, NOW(3), NOW(3)
WHERE NOT EXISTS (
    SELECT 1 FROM `sys_cron_job` WHERE `command` = 'php bin/hyperf.php email:send-pending'
);