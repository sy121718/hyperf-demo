-- 附件真实文件上传的权限点
--
-- 新接口 POST /api/attachment/upload-file 登记独立权限码 attachment:uploadFile：
-- sys_permission_dict.perm_code 有唯一键，一个码只能绑一条 api_path，
-- 无法与旧的元数据登记接口 attachment:upload 共用。
-- 已持有 attachment:upload 的角色自动补发新权限码，保持上传能力不回退。

SET NAMES utf8mb4;

INSERT INTO `sys_permission_dict`
    (`perm_name`, `perm_code`, `parent_id`, `api_path`, `http_method`, `is_public`, `status`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('附件文件上传', 'attachment:uploadFile', 0, '/api/attachment/upload-file', 'POST', 0, 1, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE `api_path` = VALUES(`api_path`), `http_method` = VALUES(`http_method`);

-- 给所有已拥有 attachment:upload 的角色补发 attachment:uploadFile
UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY('attachment:uploadFile')
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"attachment:upload"');