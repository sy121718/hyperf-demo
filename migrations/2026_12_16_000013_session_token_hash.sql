-- 会话 token 改存 SHA-256 哈希,不再存明文.
--
-- 动机:jwt_token 是随每个请求携带的凭据,明文落库意味着库泄露
-- 等于凭据泄露;varchar(1024) 做等值查询也偏浪费。换成 char(64)
-- 哈希 + 唯一索引后,查询走等值索引,库泄露也还原不出 token。
--
-- 前置:JWT payload 已加 jti(登录与滑动刷新两处签发点),同一秒
-- 签发的 token 不再字节相同——存量重复哈希(老数据无 jti 所致)
-- 在下面第 3 步去重,每个哈希保留最新一行。
--
-- 每一步都按真实状态守卫,可安全重试:中途任何一步失败,重跑时
-- 只补缺失的部分,已完成的步骤自动跳过。

SET @has_hash_col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE table_schema = DATABASE() AND table_name = 'sys_admin_session' AND column_name = 'token_hash');
SET @has_plain_col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE table_schema = DATABASE() AND table_name = 'sys_admin_session' AND column_name = 'jwt_token');
SET @has_unique = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'sys_admin_session' AND index_name = 'uk_token_hash');

-- 1. 加新列(可空;回填完成后收紧为 NOT NULL)
SET @ddl = IF(@has_hash_col = 0, 'ALTER TABLE `sys_admin_session` ADD COLUMN `token_hash` CHAR(64) NULL COMMENT ''JWT 的 SHA-256 哈希'' AFTER `jwt_token`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. 回填存量(幂等:只处理哈希为空的行;明文列已被删时跳过)
SET @ddl = IF(@has_plain_col = 1, 'UPDATE `sys_admin_session` SET `token_hash` = SHA2(`jwt_token`, 256) WHERE `token_hash` IS NULL', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. 按哈希去重,同哈希保留最新一行(唯一索引的前置;重跑无重复时为空操作)
DELETE a FROM `sys_admin_session` a
JOIN `sys_admin_session` b ON a.`token_hash` = b.`token_hash` AND a.`id` < b.`id`;

-- 4. 删除明文列(idx_jwt_token 索引随列消失)
SET @ddl = IF(@has_plain_col = 1, 'ALTER TABLE `sys_admin_session` DROP COLUMN `jwt_token`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. 收紧为 NOT NULL(新会话必写哈希)。
--    守卫必须在第 1 步加列之后计算:首次运行时列还不存在,
--    若在最顶部统一计算会得 0,导致本步被跳过、列留在可空状态
SET @hash_nullable = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE table_schema = DATABASE() AND table_name = 'sys_admin_session' AND column_name = 'token_hash' AND is_nullable = 'YES');
SET @ddl = IF(@hash_nullable = 1, 'ALTER TABLE `sys_admin_session` MODIFY COLUMN `token_hash` CHAR(64) NOT NULL COMMENT ''JWT 的 SHA-256 哈希''', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 6. 唯一索引:一个 token 对应一个会话
SET @ddl = IF(@has_unique = 0, 'ALTER TABLE `sys_admin_session` ADD UNIQUE INDEX `uk_token_hash` (`token_hash`)', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;