ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `banned` tinyint(1) NOT NULL DEFAULT 0 AFTER `mail`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `mail_key` varchar(100)
  GENERATED ALWAYS AS (NULLIF(`mail`, '')) VIRTUAL
  COMMENT 'mail, NULL without address: unique, but any number of accounts may have none' AFTER `mail`;
CREATE UNIQUE INDEX IF NOT EXISTS `mail` ON `users` (`mail_key`);

-- IF NOT EXISTS also accepts an unrelated index with the same name.
IF NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'mail'
  HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'mail_key'
     AND MAX(NON_UNIQUE) = 0 AND MAX(SUB_PART) IS NULL
) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected mail index. Check the schema before retrying 0006.';
END IF;
