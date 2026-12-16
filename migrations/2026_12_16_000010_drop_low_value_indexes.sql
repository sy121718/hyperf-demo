-- 清理低价值索引.
--
-- 保留原则：等值过滤且有一定基数、或作为复合索引前缀的保留；
-- 基数极低的单列索引（0/1、几个枚举值）与复合索引的前缀冗余删除。
-- 每条守卫 information_schema，可安全重试。

-- sys_operation_log：result(0/1)、http_method(几个枚举值) 基数太低，
-- 优化器基本不会选；admin_id 单列是 (admin_id, create_time) 的前缀冗余
SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_operation_log' AND index_name = 'idx_result');
SET @ddl = IF(@exists > 0, 'ALTER TABLE `sys_operation_log` DROP INDEX `idx_result`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_operation_log' AND index_name = 'idx_http_method');
SET @ddl = IF(@exists > 0, 'ALTER TABLE `sys_operation_log` DROP INDEX `idx_http_method`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_operation_log' AND index_name = 'idx_admin_id');
SET @ddl = IF(@exists > 0, 'ALTER TABLE `sys_operation_log` DROP INDEX `idx_admin_id`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- sys_login_log：status(0/1) 基数太低；user_id 单列是 (user_id, login_time) 的前缀冗余
SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_login_log' AND index_name = 'idx_status');
SET @ddl = IF(@exists > 0, 'ALTER TABLE `sys_login_log` DROP INDEX `idx_status`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_login_log' AND index_name = 'idx_user_id');
SET @ddl = IF(@exists > 0, 'ALTER TABLE `sys_login_log` DROP INDEX `idx_user_id`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;