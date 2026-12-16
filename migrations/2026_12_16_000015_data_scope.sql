-- 行级数据范围：规则表 + 权限点 + 菜单
--
-- 数据范围是权限体系的第三层：菜单/按钮管「能不能进这个页面、按这个按钮」，
-- 数据范围管「这张表的哪些行能看、能改」。规则由 DataScopeScope 按当前用户
-- 注入 Model 查询，规则表为空时行为与没有本功能完全一致（零行为变更上线）。
--
-- 重复执行安全：建表 IF NOT EXISTS；权限点按 perm_code 唯一键、
-- 菜单按 menu_code 唯一键，均 ON DUPLICATE KEY 幂等。

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `sys_data_scope_rule` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID',
    `rule_name` VARCHAR(50) NOT NULL COMMENT '规则名称',
    `table_name` VARCHAR(60) NOT NULL COMMENT '目标表名（须在 data_scope 配置注册表内）',
    `field` VARCHAR(60) NOT NULL COMMENT '限定字段',
    `operator` VARCHAR(20) NOT NULL COMMENT 'in/not_in/eq/neq/gt/gte/lt/lte/like',
    `value_source` VARCHAR(20) NOT NULL DEFAULT 'static' COMMENT '取值来源：static=静态值 self=当前管理员ID role_ids=当前用户角色ID',
    `value` JSON DEFAULT NULL COMMENT 'value_source=static 时的值列表',
    `role_ids` JSON DEFAULT NULL COMMENT '适用角色ID列表，NULL或空=不限角色',
    `admin_ids` JSON DEFAULT NULL COMMENT '适用管理员ID列表，NULL或空=不限管理员',
    `api_pattern` VARCHAR(100) DEFAULT NULL COMMENT '仅在请求路径匹配时生效（支持 * 通配），NULL=全部接口',
    `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1=启用 0=停用',
    `sort_order` INT NOT NULL DEFAULT 0 COMMENT '排序',
    `remark` VARCHAR(200) DEFAULT NULL COMMENT '备注',
    `create_by` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '创建人',
    `create_time` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    `update_by` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '更新人',
    `update_time` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间',
    `deleted_time` DATETIME(3) DEFAULT NULL COMMENT '软删除时间',
    PRIMARY KEY (`id`),
    KEY `idx_table_status` (`table_name`, `status`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci COMMENT = '行级数据范围规则';

-- 权限点：与 config/routes.php 的 data-scope 路由一一对应，
-- 带参路由的 api_path 用 {id} 占位（与 PermissionMiddleware 的 pattern 口径一致）
INSERT INTO `sys_permission_dict`
    (`perm_name`, `perm_code`, `parent_id`, `api_path`, `http_method`, `is_public`, `status`, `create_by`, `create_time`, `update_by`, `update_time`)
VALUES
    ('数据范围列表', 'data-scope:list', 0, '/api/data-scope/list', 'GET', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('数据范围表选项', 'data-scope:tables', 0, '/api/data-scope/tables', 'GET', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('数据范围详情', 'data-scope:info', 0, '/api/data-scope/info/{id}', 'GET', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('数据范围新增', 'data-scope:create', 0, '/api/data-scope/create', 'POST', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('数据范围编辑', 'data-scope:update', 0, '/api/data-scope/update/{id}', 'PUT', 0, 1, 0, NOW(3), 0, NOW(3)),
    ('数据范围删除', 'data-scope:delete', 0, '/api/data-scope/delete/{id}', 'DELETE', 0, 1, 0, NOW(3), 0, NOW(3))
ON DUPLICATE KEY UPDATE `api_path` = VALUES(`api_path`), `http_method` = VALUES(`http_method`);

-- 菜单：页面 component 与 app/View/Admin/src/pages/system/data-scope/index 对应。
-- 按 2026_11_12_000004 确立的三分组惯例，叶子菜单直接挂 system_group 下，
-- 不再建独立模块目录。分组 id 是自增的（各库不一定相同），用子查询取，
-- 不硬编码。目录/分组不配权限码（后端校验 type=0 不能设），页面挂 data-scope:list。
INSERT INTO `sys_menu`
    (`menu_code`, `menu_name`, `parent_id`, `type`, `title`, `path`, `component`, `icon`, `status`, `is_hidden`, `is_public`, `permission_code`, `sort_order`, `create_by`, `create_time`)
VALUES
    ('data_scope_list', '数据范围', (SELECT `id` FROM (SELECT `id` FROM `sys_menu` WHERE `menu_code` = 'system_group') AS g), 1, '数据范围', '/system/data-scope', 'system/data-scope/index', 'shield-check', 1, 0, 0, 'data-scope:list', 110, 0, NOW(3))
ON DUPLICATE KEY UPDATE `menu_name` = VALUES(`menu_name`);