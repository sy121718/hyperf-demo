-- 字典项增删改的权限点
--
-- 「字典管理」页此前只能建字典、看字典项，项没有接口可改：
-- DictRequest 的注释写明「字典项当前没有独立的增删改接口」，
-- 于是字典项只能进库手工 INSERT，新建的字典永远是空的。
--
-- 本次补三条路由的权限码，并按「谁能改字典主表，谁就能改它的项」发放：
-- dict:itemCreate 跟随 dict:create，itemUpdate 跟随 dict:update，
-- itemDelete 跟随 dict:delete。只读角色（仅 dict:tree）不受影响。
-- 重复执行安全：INSERT 走唯一键，UPDATE 合并后去重。

SET NAMES utf8mb4;

INSERT INTO `sys_permission_dict`
    (`perm_name`, `perm_code`, `parent_id`, `api_path`, `http_method`, `is_public`, `status`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('字典项新增', 'dict:itemCreate', 0, '/api/dict/item/create', 'POST', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('字典项编辑', 'dict:itemUpdate', 0, '/api/dict/item/update/{id}', 'PUT', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('字典项删除', 'dict:itemDelete', 0, '/api/dict/item/delete/{id}', 'DELETE', 0, 1, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE `api_path` = VALUES(`api_path`), `http_method` = VALUES(`http_method`);

-- 按主表权限补发对应的新权限码（幂等：JSON_MERGE_PRESERVE 合并后去重）
UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY('dict:itemCreate', 'dict:itemUpdate', 'dict:itemDelete')
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"dict:update"')
   OR JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"dict:create"')
   OR JSON_CONTAINS(COALESCE(`permission_codes`, JSON_ARRAY()), '"dict:delete"');