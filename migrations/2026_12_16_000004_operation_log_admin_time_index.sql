-- 操作日志「我的日志」复合索引
--
-- GetMyList 的查询形态是 admin_id = ? [AND result = ?] ORDER BY create_time DESC，
-- 现有 idx_admin_id / idx_create_time 都是单列索引：MySQL 最多用其一，
-- 排序只能 filesort。表随写请求持续增长，复合索引把过滤与排序一次走完。
--
-- 幂等：MySQL 8 没有 CREATE INDEX IF NOT EXISTS，先查 information_schema
-- 再按条件执行，重复执行安全。

SET NAMES utf8mb4;

SET @idx_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sys_operation_logs'
      AND INDEX_NAME = 'idx_admin_create_time'
);

SET @ddl = IF(@idx_exists = 0,
    'ALTER TABLE `sys_operation_logs` ADD INDEX `idx_admin_create_time` (`admin_id`, `create_time`)',
    'DO 0');

PREPARE idx_stmt FROM @ddl;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;