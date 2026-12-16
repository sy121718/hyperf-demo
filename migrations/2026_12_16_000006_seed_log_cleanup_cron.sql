-- 引导数据:日志清理定时任务
-- 每天凌晨 3 点执行 log:cleanup,物理清理超过保留期的操作日志与登录日志
-- (两张日志表只增不减,长期运行会无限膨胀;保留天数见 config/autoload/log.php)。
-- 幂等:command 已存在时不重复插入。
SET NAMES utf8mb4;

INSERT INTO `sys_cron_job` (`job_name`, `job_category`, `description`, `cron_expression`, `command`, `status`, `create_time`, `update_time`)
SELECT '日志清理', 'ops', '每天清理超过保留期的操作日志与登录日志', '0 3 * * *', 'php bin/hyperf.php log:cleanup', 1, NOW(3), NOW(3)
WHERE NOT EXISTS (
    SELECT 1 FROM `sys_cron_job` WHERE `command` = 'php bin/hyperf.php log:cleanup'
);