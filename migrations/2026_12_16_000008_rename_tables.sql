-- 表名统一为单数 + 排序规则升级 + 密码列加宽.
--
-- 背景：历史表名三种风格混用（sys_menus / sys_operation_logs 复数，
-- sys_login_log / sys_admin 单数），借本次正规化统一为单数。
-- 代码侧同步修改了三个模型的 $table 声明。

-- RENAME TABLE 是原子语句（三张表要么全改要么全不改），
-- 守卫 information_schema 使整个文件可安全重试
SET @need_rename = (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE table_schema = DATABASE()
      AND table_name IN ('sys_menus', 'sys_admin_sessions', 'sys_operation_logs')
);
SET @ddl = IF(@need_rename = 3,
    'RENAME TABLE `sys_menus` TO `sys_menu`, `sys_admin_sessions` TO `sys_admin_session`, `sys_operation_logs` TO `sys_operation_log`',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 库级默认：之后新建的表默认继承 0900_ai_ci
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

-- 全表转 utf8mb4_0900_ai_ci（MySQL 8+/9 的默认排序规则，比较性能优于 unicode_ci）。
-- CONVERT 重复执行无害；全表一起转，避免 join 两侧排序规则不一致产生隐式转换
ALTER TABLE `migration` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `email_send_recipient` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `email_send_record` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `email_template` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `ip_blacklist` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `notice` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `notice_read` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `notice_target` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_admin` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_admin_role` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_admin_session` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_attachment` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_cron_job` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_dict` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_dict_item` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_file_category` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_login_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_menu` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_operation_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_permission_dict` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `sys_role` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

-- Argon2id 哈希约 97 字符，VARCHAR(100) 余量过窄（参数调整即溢出），加宽到 255
ALTER TABLE `sys_admin` MODIFY `password` VARCHAR(255) NOT NULL COMMENT '密码哈希';