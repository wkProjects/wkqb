CREATE TABLE IF NOT EXISTS `sessions` (
  `sess_id` varbinary(128) NOT NULL,
  `sess_data` blob NOT NULL,
  `sess_lifetime` int(10) unsigned NOT NULL COMMENT 'expires at (Unix time)',
  `sess_time` int(10) unsigned NOT NULL COMMENT 'last written (Unix time)',
  PRIMARY KEY (`sess_id`),
  KEY `sess_lifetime_idx` (`sess_lifetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Login-Sitzungen (Wkqb\\Session)';
