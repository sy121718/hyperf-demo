-- 通知公告种子数据:前台站点(Index)与后台公告管理页开箱有内容可看
--
-- 时间一律用 UTC_TIMESTAMP(3):后端按 UTC 写入(published() 作用域、
-- 前端 lib/format.ts 均按 UTC 解析),MySQL 会话时区是 SYSTEM(UTC+8),
-- 用 NOW() 会让发布时间凭空偏 8 小时。
--
-- 覆盖的口径:置顶(is_top)、类型(1 通知 / 2 公告)、过期过滤
-- (id=5 已过期,前台列表应不可见)、草稿(id=6 status=0,前台不可见)。
-- 重复执行安全:固定主键 + ON DUPLICATE KEY 只刷新内容列。

SET NAMES utf8mb4;

INSERT INTO `notice`
    (`id`, `title`, `content`, `notice_type`, `is_top`, `is_popup`, `status`,
     `publish_time`, `expire_time`, `read_count`, `create_by`, `create_time`)
VALUES
    (1, '系统上线公告',
     'RBAC 权限管理系统正式上线。

本系统包含角色权限、菜单管理、通知公告、附件管理、定时任务等模块,管理员可在后台完成日常配置。

前台站点提供通知公告浏览与个人中心,欢迎使用。',
     2, 1, 0, 1,
     DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 7 DAY), NULL, 0, 1, DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 7 DAY)),
    (2, '密码安全策略升级通知',
     '为提升账户安全性,系统已启用密码基线校验,新建或修改密码时需满足:

1. 密码不能与用户名相同;
2. 修改密码时,新密码不能与旧密码相同;
3. 密码不能为纯数字;
4. 密码长度至少 6 位。

请符合条件的用户及时调整密码。',
     1, 0, 0, 1,
     DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 3 DAY), NULL, 0, 1, DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 3 DAY)),
    (3, '附件上传功能上线',
     '附件管理现已支持真实文件上传:

- 支持图片、文档、压缩包等常见类型,扩展名白名单校验;
- 单个文件默认不超过 10MB;
- 相同内容的文件自动去重,不重复占用存储。

上传入口:后台「系统管理 - 附件管理」。',
     1, 0, 0, 1,
     DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 DAY), NULL, 0, 1, DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 DAY)),
    (4, '年底系统维护窗口通知',
     '年底例行维护安排如下:

维护内容:数据库备份策略升级、慢查询治理;
维护窗口:最后一个周六 02:00 - 06:00(UTC+8);
影响范围:维护期间服务短暂不可用,请提前保存工作。',
     2, 0, 0, 1,
     DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 12 HOUR), DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 30 DAY), 0, 1, DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 12 HOUR)),
    (5, '国庆假期安排(已过期的历史通知)',
     '国庆节假期安排示例。本条通知已设置过期时间,仅用于验证前台列表的过期过滤口径,正常用户列表中不可见。',
     1, 0, 0, 1,
     DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 40 DAY), DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 10 DAY), 0, 1, DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 40 DAY)),
    (6, '新功能预告(草稿)',
     '消息推送中心即将上线,支持邮件与站内通知统一编排。本条为草稿,发布前仅后台可见。',
     1, 0, 0, 0,
     NULL, NULL, 0, 1, UTC_TIMESTAMP(3))
ON DUPLICATE KEY UPDATE
    `title` = VALUES(`title`),
    `content` = VALUES(`content`),
    `notice_type` = VALUES(`notice_type`),
    `is_top` = VALUES(`is_top`),
    `status` = VALUES(`status`),
    `publish_time` = VALUES(`publish_time`),
    `expire_time` = VALUES(`expire_time`);