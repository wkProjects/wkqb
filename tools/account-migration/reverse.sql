-- Only under maintenance, BEFORE any application writes since backup. See migrations/README.md.
-- Verify the restored schema and data before removing any migration records.
DROP INDEX IF EXISTS `mail` ON `users`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `mail_key`, DROP COLUMN IF EXISTS `banned`;
ALTER TABLE `reset_requests` WAIT 2
  RENAME COLUMN IF EXISTS `id` TO `r_id`,
  RENAME COLUMN IF EXISTS `login` TO `r_login`,
  RENAME COLUMN IF EXISTS `requested_at` TO `r_time`,
  ALGORITHM=INSTANT, LOCK=NONE;
ALTER TABLE `users` WAIT 2
  RENAME COLUMN IF EXISTS `id` TO `u_id`,
  RENAME COLUMN IF EXISTS `nick` TO `u_nick`,
  RENAME COLUMN IF EXISTS `password` TO `u_pass`,
  RENAME COLUMN IF EXISTS `password_version` TO `u_password_version`,
  RENAME COLUMN IF EXISTS `mail` TO `u_mail`,
  RENAME COLUMN IF EXISTS `registered_at` TO `u_reg`,
  RENAME COLUMN IF EXISTS `last_login` TO `u_last_login`,
  RENAME COLUMN IF EXISTS `reset_hash` TO `u_reset_hash`,
  RENAME COLUMN IF EXISTS `reset_expires` TO `u_reset_expires`,
  RENAME COLUMN IF EXISTS `login_failures` TO `u_login_failures`,
  RENAME COLUMN IF EXISTS `login_locked_until` TO `u_login_locked_until`,
  RENAME INDEX IF EXISTS `nick` TO `u_nick`,
  ALGORITHM=INSTANT, LOCK=NONE;
