-- The single ALTER may have committed without a ledger entry. Reject missing or mixed names
-- before IF EXISTS can silently skip a column. Ignore the additions in 0006 on a replay.
SET @user_columns = (
  SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME NOT IN ('mail_key', 'banned')
);
IF @user_columns = 'u_id,u_nick,u_pass,u_password_version,u_mail,u_reg,u_last_login,u_reset_hash,u_reset_expires,u_login_failures,u_login_locked_until' THEN
  IF EXISTS (SELECT 1 FROM users WHERE u_mail <> '' GROUP BY u_mail HAVING COUNT(*) > 1) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate email addresses. Run tools/account-migration/duplicate-mails.sql before migrating.';
  END IF;
ELSEIF @user_columns IS NULL OR @user_columns <> 'id,nick,password,password_version,mail,registered_at,last_login,reset_hash,reset_expires,login_failures,login_locked_until' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected users columns. Check the schema before retrying 0004.';
END IF;

-- A skipped RENAME INDEX must never leave registrations without a unique nickname.
IF NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME IN ('u_nick', 'nick')
  HAVING COUNT(*) = 1 AND MAX(INDEX_NAME) = MAX(COLUMN_NAME)
     AND MAX(NON_UNIQUE) = 0 AND MAX(SUB_PART) IS NULL
) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected nickname index. Check the schema before retrying 0004.';
END IF;

ALTER TABLE `users` WAIT 2
  RENAME COLUMN IF EXISTS `u_id` TO `id`,
  RENAME COLUMN IF EXISTS `u_nick` TO `nick`,
  RENAME COLUMN IF EXISTS `u_pass` TO `password`,
  RENAME COLUMN IF EXISTS `u_password_version` TO `password_version`,
  RENAME COLUMN IF EXISTS `u_mail` TO `mail`,
  RENAME COLUMN IF EXISTS `u_reg` TO `registered_at`,
  RENAME COLUMN IF EXISTS `u_last_login` TO `last_login`,
  RENAME COLUMN IF EXISTS `u_reset_hash` TO `reset_hash`,
  RENAME COLUMN IF EXISTS `u_reset_expires` TO `reset_expires`,
  RENAME COLUMN IF EXISTS `u_login_failures` TO `login_failures`,
  RENAME COLUMN IF EXISTS `u_login_locked_until` TO `login_locked_until`,
  RENAME INDEX IF EXISTS `u_nick` TO `nick`,
  ALGORITHM=INSTANT, LOCK=NONE;
