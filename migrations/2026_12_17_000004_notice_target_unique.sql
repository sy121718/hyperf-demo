-- 通知目标唯一约束
--
-- 为什么放数据库层：
--   批量推送是追加语义，代码层已按 (notice_id, target_type, target_id) 去重，
--   但去重是「先查后插」，两个并发请求同时推同一用户仍会各插一行。
--   唯一索引是最后一道强约束，冲突行由 INSERT IGNORE 跳过。
--
-- 重复执行安全：去重 DELETE 重跑为空操作，索引存在时跳过 CREATE。

SET NAMES utf8mb4;

-- 1. 存量去重：同一 (notice_id, target_type, target_id) 保留最小 id 的行
DELETE t FROM `notice_target` t
JOIN `notice_target` k
    ON t.`notice_id` = k.`notice_id`
    AND t.`target_type` = k.`target_type`
    AND t.`target_id` = k.`target_id`
    AND t.`id` > k.`id`;

-- 2. 唯一索引：一行目标只允许存在一次
SET @has_unique = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE table_schema = DATABASE() AND table_name = 'notice_target' AND index_name = 'uk_notice_target');
SET @ddl = IF(@has_unique = 0,
    'ALTER TABLE `notice_target` ADD UNIQUE INDEX `uk_notice_target` (`notice_id`, `target_type`, `target_id`)',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;