-- 通知目标人群的读取权限点
--
-- set-targets 只有写入没有读取：弹窗要回显当前目标、列表要展示目标人群，
-- 都需要一条 GET 路由。权限口径与写入一致：谁能设目标，谁就能看目标。
-- 重复执行安全：INSERT 走唯一键，UPDATE 合并后去重。

SET NAMES utf8mb4;

INSERT INTO `sys_permission_dict`
    (`perm_name`, `perm_code`, `parent_id`, `api_path`, `http_method`, `is_public`, `status`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('通知目标查看', 'notice:targets', 0, '/api/notice/targets/{id}', 'GET', 0, 1, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE `api_path` = VALUES(`api_path`), `http_method` = VALUES(`http_method`);

UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY('notice:targets')
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"notice:setTargets"');