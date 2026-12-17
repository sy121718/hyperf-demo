-- 清理前缀冗余索引
--
-- 唯一索引的最左前缀可以单独承担等值查询，再维护一个同列单列索引
-- 只增加写放大与阅读噪音：
--   notice_target.idx_notice_id   是 uk_notice_target 的第一列
--   sys_admin_role.idx_admin_code 是 uk_admin_role 的第一列
-- 两个索引的存在性都按 information_schema 守卫，可安全重跑。

SET NAMES utf8mb4;

SET @has = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE table_schema = DATABASE() AND table_name = 'notice_target' AND index_name = 'idx_notice_id');
SET @ddl = IF(@has = 1, 'ALTER TABLE `notice_target` DROP INDEX `idx_notice_id`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE table_schema = DATABASE() AND table_name = 'sys_admin_role' AND index_name = 'idx_admin_code');
SET @ddl = IF(@has = 1, 'ALTER TABLE `sys_admin_role` DROP INDEX `idx_admin_code`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;