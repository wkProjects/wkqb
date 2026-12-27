-- What the bots read and sent in their chats, as running totals by kind for /metrics (Wkqb\Bot\MessageCounts). Not
-- kept per bot: the bots only report numbers, and the totals never go down.
CREATE TABLE IF NOT EXISTS `message_counts` (
  `kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `total` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Gelesene und gesendete Chat-Zeilen aller Bots nach Art (Wkqb\\Bot\\MessageCounts)';
