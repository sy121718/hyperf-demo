-- 引导数据:会话清理定时任务
-- 每天凌晨 3:30 执行 session:cleanup(错开 3:00 的日志清理):
-- 先把过期会话置为停用,再物理清除过期超过保留窗口的行
-- (每次登录新增一行,过期后只有手动端点置灰,表会持续膨胀)。
-- 幂等:command 已存在时不重复插入。
SET NAMES utf8mb4;

INSERT INTO `sys_cron_job` (`job_name`, `job_category`, `description`, `cron_expression`, `command`, `status`, `create_time`, `update_time`)
SELECT '会话清理', 'ops', '每天置灰过期会话并物理清除超保留期的会话', '30 3 * * *', 'php bin/hyperf.php session:cleanup', 1, NOW(3), NOW(3)
WHERE NOT EXISTS (
    SELECT 1 FROM `sys_cron_job` WHERE `command` = 'php bin/hyperf.php session:cleanup'
);