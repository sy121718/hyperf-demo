-- 时间列补默认值：create_time / update_time 从「可空无默认」改为
-- NOT NULL + CURRENT_TIMESTAMP(3)，update_time 加 ON UPDATE 自动维护.
--
-- 背景：反推建表时时间列全部可空且无默认值，写入方忘传就是 NULL，
-- 排序与清理逻辑都得防御空值。先回填存量 NULL，再收紧列定义。
-- 重复执行无害：回填是空操作，MODIFY 结果相同。

UPDATE `email_send_recipient` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `email_send_recipient` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `email_send_recipient`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `email_send_record` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `email_send_record` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `email_send_record`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `email_template` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `email_template` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `email_template`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `ip_blacklist` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `ip_blacklist` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `ip_blacklist`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `notice` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `notice` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `notice`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_admin` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_admin` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_admin`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_admin_role` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_admin_role` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_admin_role`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_admin_session` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_admin_session` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_admin_session`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_attachment` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_attachment` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_attachment`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_config` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_config` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_config`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_cron_job` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_cron_job` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_cron_job`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_dict` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_dict` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_dict`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_dict_item` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_dict_item` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_dict_item`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_file_category` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_file_category` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_file_category`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_menu` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_menu` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_menu`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_operation_log` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_operation_log` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_operation_log`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_permission_dict` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_permission_dict` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_permission_dict`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

UPDATE `sys_role` SET create_time = NOW(3) WHERE create_time IS NULL;
UPDATE `sys_role` SET update_time = NOW(3) WHERE update_time IS NULL;
ALTER TABLE `sys_role`
    MODIFY `create_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '创建时间',
    MODIFY `update_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) COMMENT '更新时间';

-- 两张日志表的业务时间列同理（它们没有 create_time/update_time）
UPDATE `sys_login_log` SET login_time = NOW(3) WHERE login_time IS NULL;
ALTER TABLE `sys_login_log` MODIFY `login_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '登录时间';

UPDATE `sys_admin_session` SET login_time = NOW(3) WHERE login_time IS NULL;
ALTER TABLE `sys_admin_session` MODIFY `login_time` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT '登录时间';
