-- 登录日志「我的登录」复合索引
--
-- 与 sys_operation_logs 的 idx_admin_create_time 同一动机：
-- GetMyList 查询形态是 user_id = ? ORDER BY login_time DESC，
-- 原 idx_user_id / idx_login_time 均为单列，排序只能 filesort。
-- 登录日志随每次登录增长，复合索引把过滤与排序一次走完。
--
-- 幂等：MySQL 8 没有 CREATE INDEX IF NOT EXISTS，先查 information_schema
-- 再按条件执行，重复执行安全。

SET NAMES utf8mb4;

SET @idx_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sys_login_log'
      AND INDEX_NAME = 'idx_user_login_time'
);

SET @ddl = IF(@idx_exists = 0,
    'ALTER TABLE `sys_login_log` ADD INDEX `idx_user_login_time` (`user_id`, `login_time`)',
    'DO 0');

PREPARE idx_stmt FROM @ddl;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;