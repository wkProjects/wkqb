-- Accept only an intact queue, including a retry after the rename committed.
IF (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reset_requests')
    NOT IN ('r_id,r_login,r_time', 'id,login,requested_at') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected reset_requests columns. Check the schema before retrying 0005.';
END IF;

ALTER TABLE `reset_requests` WAIT 2
  RENAME COLUMN IF EXISTS `r_id` TO `id`,
  RENAME COLUMN IF EXISTS `r_login` TO `login`,
  RENAME COLUMN IF EXISTS `r_time` TO `requested_at`,
  ALGORITHM=INSTANT, LOCK=NONE;
