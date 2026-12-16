-- 引导数据:异步队列兜底恢复定时任务
-- hyperf/async-queue 的失败消息进 failed 队列、超时消息进 timeout 队列后
-- 都不会自动回 waiting:前者是重试耗尽的任务(基础设施抖动期间入队的日志
-- 会滞留),后者是超过 handle_timeout 仍未 ack 的任务(消费进程崩溃等)。
-- 每 5 分钟各 reload 一次,基础设施恢复后任务自动续命;持续失败的任务
-- 会在 failed 队列有界往返,用 queue:info 可查、queue:flush 可清。
-- 幂等:command 已存在时不重复插入。
SET NAMES utf8mb4;

INSERT INTO `sys_cron_job` (`job_name`, `job_category`, `description`, `cron_expression`, `command`, `status`, `create_time`, `update_time`)
SELECT '队列失败恢复', 'ops', '把 failed 队列的消息 reload 回 waiting,基础设施恢复后任务续命', '*/5 * * * *', 'php bin/hyperf.php queue:reload', 1, NOW(3), NOW(3)
WHERE NOT EXISTS (
    SELECT 1 FROM `sys_cron_job` WHERE `command` = 'php bin/hyperf.php queue:reload'
);

INSERT INTO `sys_cron_job` (`job_name`, `job_category`, `description`, `cron_expression`, `command`, `status`, `create_time`, `update_time`)
SELECT '队列超时恢复', 'ops', '把 timeout 队列的消息 reload 回 waiting,回收崩溃进程遗留的任务', '*/5 * * * *', 'php bin/hyperf.php queue:reload -Q timeout', 1, NOW(3), NOW(3)
WHERE NOT EXISTS (
    SELECT 1 FROM `sys_cron_job` WHERE `command` = 'php bin/hyperf.php queue:reload -Q timeout'
);