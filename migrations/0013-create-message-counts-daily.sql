-- The message counts per day (Wkqb\Bot\MessageCounts), beside the running totals in message_counts. Those have no
-- dates, so a year or a month couldn't be told apart later.
CREATE TABLE IF NOT EXISTS `message_counts_daily` (
  `day` date NOT NULL COMMENT 'Tag in Europe/Berlin, an dem die Meldung ankam',
  `kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `count` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`day`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Gelesene und gesendete Chat-Zeilen aller Bots nach Tag und Art (Wkqb\\Bot\\MessageCounts)';

-- What was counted before this table existed (since 2026-12-27) goes to the day this migration runs, so the days
-- add up to the totals. The day is the one in Berlin, which is UTC+1 in winter. IGNORE: a second run after an error
-- leaves the kinds alone that are there.
INSERT IGNORE INTO `message_counts_daily` (`day`, `kind`, `count`)
SELECT DATE(UTC_TIMESTAMP() + INTERVAL 1 HOUR), `kind`, `total` FROM `message_counts` WHERE `total` > 0;
