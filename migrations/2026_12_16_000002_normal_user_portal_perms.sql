-- 前台站点(Index)用户侧权限:给 normal_user 角色发放前台所需权限码
--
-- 前台页面(/notice、/notice/:id、/profile)调用的接口全部登记在权限字典,
-- 而 normal_user 此前权限码为空、tester 账号未绑定角色,普通用户登录后
-- 一律 403,前台无从取数。
--
-- 发放口径与 my_scope_permissions 迁移一致:按角色发码,不动 is_public。
-- 重复执行安全:JSON_MERGE_PRESERVE 合并后去重,不产生重复项。

SET NAMES utf8mb4;

UPDATE `sys_role`
SET `permission_codes` = (
    SELECT JSON_ARRAYAGG(`code`)
    FROM (
        SELECT DISTINCT `code`
        FROM JSON_TABLE(
            JSON_MERGE_PRESERVE(
                COALESCE(`permission_codes`, JSON_ARRAY()),
                JSON_ARRAY(
                    'notice:userNotices', 'notice:info', 'notice:markRead', 'notice:unreadCount',
                    'auth:profile', 'auth:changePassword', 'auth:logout'
                )
            ),
            '$[*]' COLUMNS (`code` VARCHAR(100) PATH '$')
        ) AS codes
    ) AS deduped
)
WHERE `role_code` = 'normal_user';

-- 测试账号 tester:新库没有其它迁移会创建它,但下面的绑定引用了它,
-- 缺这一行外键(fk_admin_role_admin)会判孤儿;存量库已手工建过则跳过
INSERT INTO `sys_admin` (`admin_code`, `username`, `password`, `name`, `create_by`, `create_time`)
SELECT 'tester', 'tester', '$argon2id$v=19$m=65536,t=4,p=1$MFNmpFU69ACw5j3kqz61ng$Ca+CSUqyOc5shka5Yy7bJZNDuxR1Fi3e1eqLFIm15sA', '测试账号', 1, UTC_TIMESTAMP(3)
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `sys_admin` WHERE `admin_code` = 'tester');

-- 测试账号 tester 绑定 normal_user(幂等:唯一键 uk_admin_role)
INSERT INTO `sys_admin_role` (`admin_code`, `role_code`, `create_by`, `create_time`)
VALUES ('tester', 'normal_user', 1, UTC_TIMESTAMP(3))
ON DUPLICATE KEY UPDATE `update_time` = UTC_TIMESTAMP(3);