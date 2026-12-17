-- 文件分类（sys_file_category）的权限点、菜单与角色发放
--
-- 分类表此前只有 Model 没有路由与页面：后台建的分类附件用不上，
-- 附件的 category_id 只能进库手工改。本次补：
-- 1. 四个路由的权限码（列表/新增/编辑/删除）；
-- 2. 「系统管理 > 附件分类」菜单（type=1，挂 attachment:categoryList）；
-- 3. 按既有附件权限补发：能看附件列表/上传的拿 categoryList
--    （上传弹窗要按分类归档），能改附件的拿增删改。
-- 重复执行安全：INSERT 走唯一键，UPDATE 合并后去重。

SET NAMES utf8mb4;

INSERT INTO `sys_permission_dict`
    (`perm_name`, `perm_code`, `parent_id`, `api_path`, `http_method`, `is_public`, `status`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('附件分类列表', 'attachment:categoryList', 0, '/api/attachment/category/list', 'GET', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('附件分类新增', 'attachment:categoryCreate', 0, '/api/attachment/category/create', 'POST', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('附件分类编辑', 'attachment:categoryUpdate', 0, '/api/attachment/category/update/{id}', 'PUT', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('附件分类删除', 'attachment:categoryDelete', 0, '/api/attachment/category/delete/{id}', 'DELETE', 0, 1, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE `api_path` = VALUES(`api_path`), `http_method` = VALUES(`http_method`);

INSERT INTO `sys_menu`
    (`menu_code`, `menu_name`, `parent_id`, `type`, `title`, `path`, `component`, `icon`, `status`, `is_hidden`, `is_public`, `permission_code`, `sort_order`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('file_category_list', '附件分类', 58, 1, '附件分类', '/system/file-category', 'system/file-category/index', 'folder-tree', 1, 0, 0, 'attachment:categoryList', 81, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE
    `menu_name` = VALUES(`menu_name`), `path` = VALUES(`path`),
    `component` = VALUES(`component`), `permission_code` = VALUES(`permission_code`);

-- 能看附件列表或上传附件的角色，补发 categoryList（上传弹窗按分类归档需要它）
UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY('attachment:categoryList')
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"attachment:list"')
   OR JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"attachment:upload"');

-- 能改附件的角色，补发分类的增删改（谁能改附件，谁就能维护附件的归属）
UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY('attachment:categoryCreate', 'attachment:categoryUpdate', 'attachment:categoryDelete')
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"attachment:update"');