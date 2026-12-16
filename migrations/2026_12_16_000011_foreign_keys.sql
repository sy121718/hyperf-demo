-- 补外键约束：全库此前 0 个外键，关联完整性全靠应用层.
--
-- 删除语义：从属数据随主体消失（CASCADE）；可选引用置空（SET NULL）。
-- 两张日志表（sys_operation_log / sys_login_log）随后要按月分区，
-- 分区表的外键限制多、价值低，不在本文件处理。
-- 每条守卫 information_schema，可安全重试；加前已核实无孤儿数据。

-- 管理员角色绑定：随管理员/角色删除而消失；code 被更新时跟随（ON UPDATE CASCADE）
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_admin_role_admin');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `sys_admin_role` ADD CONSTRAINT `fk_admin_role_admin` FOREIGN KEY (`admin_code`) REFERENCES `sys_admin` (`admin_code`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_admin_role_role');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `sys_admin_role` ADD CONSTRAINT `fk_admin_role_role` FOREIGN KEY (`role_code`) REFERENCES `sys_role` (`role_code`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 会话随管理员删除而消失
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_admin_session_admin');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `sys_admin_session` ADD CONSTRAINT `fk_admin_session_admin` FOREIGN KEY (`admin_id`) REFERENCES `sys_admin` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 字典项随字典删除而消失
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_dict_item_dict');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `sys_dict_item` ADD CONSTRAINT `fk_dict_item_dict` FOREIGN KEY (`dict_id`) REFERENCES `sys_dict` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 公告投放/已读记录随公告删除而消失；已读记录随用户删除而消失
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_notice_target_notice');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `notice_target` ADD CONSTRAINT `fk_notice_target_notice` FOREIGN KEY (`notice_id`) REFERENCES `notice` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_notice_read_notice');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `notice_read` ADD CONSTRAINT `fk_notice_read_notice` FOREIGN KEY (`notice_id`) REFERENCES `notice` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_notice_read_admin');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `notice_read` ADD CONSTRAINT `fk_notice_read_admin` FOREIGN KEY (`user_id`) REFERENCES `sys_admin` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 收件人记录随发送记录删除而消失；发送记录的模板引用置空
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_email_recipient_record');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `email_send_recipient` ADD CONSTRAINT `fk_email_recipient_record` FOREIGN KEY (`record_id`) REFERENCES `email_send_record` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_email_record_template');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `email_send_record` ADD CONSTRAINT `fk_email_record_template` FOREIGN KEY (`template_id`) REFERENCES `email_template` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 附件的可选分类：分类删除后置空，不连带删附件
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE table_schema = DATABASE() AND constraint_name = 'fk_attachment_category');
SET @ddl = IF(@exists = 0, 'ALTER TABLE `sys_attachment` ADD CONSTRAINT `fk_attachment_category` FOREIGN KEY (`category_id`) REFERENCES `sys_file_category` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;