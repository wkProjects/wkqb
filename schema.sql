/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
DROP TABLE IF EXISTS `bots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bots` (
  `b_id` varchar(10) NOT NULL,
  `b_public_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'in the URLs of the bot pages, as b_id is secret',
  `b_server` enum('1','2','3','4') NOT NULL,
  `b_cid` varchar(20) DEFAULT NULL,
  `b_name` varchar(20) NOT NULL,
  `b_sodium_pw` text NOT NULL,
  `b_sodium_nonce` text NOT NULL,
  `b_master` int(11) NOT NULL DEFAULT 0,
  `b_hitext` varchar(600) NOT NULL DEFAULT 'Hallo %USER%!',
  `b_wbtext` varchar(600) NOT NULL DEFAULT 'wb %USER%!',
  `b_prefix` varchar(100) NOT NULL DEFAULT '',
  `b_suffix` varchar(100) NOT NULL DEFAULT '[%THIS%/%TOTAL%]',
  `b_jointext` varchar(800) NOT NULL DEFAULT 'Hallo Leute, hier bin ich!',
  `b_canstartgames` tinyint(4) NOT NULL DEFAULT 0,
  `b_quotes` longtext DEFAULT NULL,
  `b_interval` varchar(100) NOT NULL DEFAULT '0,10,20,30,40,50',
  `b_hours` varchar(100) NOT NULL DEFAULT '*',
  `b_cmdsign` varchar(5) NOT NULL DEFAULT '!',
  `b_greetname` text DEFAULT NULL,
  `b_greethello` text DEFAULT NULL,
  `b_greetwb` text DEFAULT NULL,
  `b_owncmds` text DEFAULT NULL,
  `b_cmdout` text DEFAULT NULL,
  `b_cmdfluest` text DEFAULT NULL,
  `b_cmdlevel` text DEFAULT NULL,
  `b_kireg` text DEFAULT NULL,
  `b_kiout` text DEFAULT NULL,
  `b_kimode` text DEFAULT NULL,
  `b_kibname` text DEFAULT NULL,
  `b_kigmode` text DEFAULT NULL,
  `b_kifluest` tinyint(1) NOT NULL DEFAULT 1,
  `b_hmwords` mediumtext DEFAULT NULL,
  `b_hmshow` tinyint(1) NOT NULL DEFAULT 0,
  `b_hmout` varchar(30) NOT NULL DEFAULT 'text',
  `b_quiztitles` longtext DEFAULT NULL,
  `b_quizquestions` longtext DEFAULT NULL,
  `b_quizanswers` longtext DEFAULT NULL,
  `b_quizshow` tinyint(1) NOT NULL DEFAULT 0,
  `b_wmwords` mediumtext DEFAULT NULL,
  `b_wmshow` tinyint(1) NOT NULL DEFAULT 0,
  `b_wmhint` tinyint(1) NOT NULL DEFAULT 0,
  `b_pointsactive` tinyint(1) NOT NULL DEFAULT 1,
  `b_tactiontimes` text DEFAULT NULL,
  `b_tactiontexts` text DEFAULT NULL,
  `b_chatmaster` varchar(20) DEFAULT '',
  `b_admins` text DEFAULT NULL,
  `b_mods` text DEFAULT NULL,
  `b_ignored` text DEFAULT NULL,
  `b_guestmode` tinyint(1) NOT NULL DEFAULT 1,
  `b_autostart` tinyint(1) NOT NULL DEFAULT 0,
  `b_running` tinyint(1) NOT NULL DEFAULT 0,
  `b_debug` tinyint(1) NOT NULL DEFAULT 0,
  `b_branch` varchar(32) DEFAULT '',
  `b_received` timestamp NULL DEFAULT NULL COMMENT 'Wann der Bot zuletzt etwas aus seinem Chat gelesen hat, auch ein Keep-Alive (meldet er selbst)',
  PRIMARY KEY (`b_id`),
  UNIQUE KEY `b_public_id` (`b_public_id`),
  KEY `b_autostart` (`b_autostart`),
  KEY `b_cid` (`b_cid`),
  KEY `b_server` (`b_server`),
  KEY `b_name` (`b_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `captcha_used`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `captcha_used` (
  `signature` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires` int(11) NOT NULL,
  PRIMARY KEY (`signature`),
  KEY `expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cron_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cron_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `command` varchar(64) NOT NULL,
  `message` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message_counts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `message_counts` (
  `kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `total` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Gelesene und gesendete Chat-Zeilen aller Bots nach Art (Wkqb\\Bot\\MessageCounts)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message_counts_daily`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `message_counts_daily` (
  `day` date NOT NULL COMMENT 'Tag in Europe/Berlin, an dem die Meldung ankam',
  `kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `count` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`day`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Gelesene und gesendete Chat-Zeilen aller Bots nach Tag und Art (Wkqb\\Bot\\MessageCounts)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `points` (
  `b_id` varchar(10) NOT NULL,
  `p_key` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `p_name` varchar(50) NOT NULL,
  `p_points` int(11) NOT NULL,
  PRIMARY KEY (`b_id`,`p_key`),
  KEY `toplist` (`b_id`,`p_points`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reset_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reset_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `login` varchar(100) NOT NULL,
  `requested_at` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `name` varchar(100) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `sess_id` varbinary(128) NOT NULL,
  `sess_data` blob NOT NULL,
  `sess_lifetime` int(10) unsigned NOT NULL COMMENT 'expires at (Unix time)',
  `sess_time` int(10) unsigned NOT NULL COMMENT 'last written (Unix time)',
  PRIMARY KEY (`sess_id`),
  KEY `sess_lifetime_idx` (`sess_lifetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Login-Sitzungen (WkProjects\\WebCore\\Session)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `system_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `bot` varchar(10) NOT NULL,
  `level` enum('DEBUG','INFO','WARN','ERROR') NOT NULL,
  `logger` varchar(64) NOT NULL,
  `message` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `bot` (`bot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_bots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_bots` (
  `u_id` int(11) NOT NULL,
  `b_id` varchar(10) NOT NULL,
  `type` enum('id','data') NOT NULL DEFAULT 'id',
  PRIMARY KEY (`u_id`,`b_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nick` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `password_version` int(10) unsigned NOT NULL DEFAULT 0,
  `mail` varchar(100) NOT NULL,
  `mail_key` varchar(100) GENERATED ALWAYS AS (nullif(`mail`,'')) VIRTUAL COMMENT 'mail, NULL without address: unique, but any number of accounts may have none',
  `banned` tinyint(1) NOT NULL DEFAULT 0,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL,
  `reset_hash` char(64) DEFAULT NULL,
  `reset_expires` int(11) DEFAULT NULL,
  `login_failures` int(11) NOT NULL DEFAULT 0,
  `login_locked_until` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nick` (`nick`),
  UNIQUE KEY `mail` (`mail_key`),
  KEY `idx_reset_hash` (`reset_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
INSERT INTO `schema_migrations` (`name`) VALUES
('0001-create-sessions.sql'),
('0002-drop-unused-bot-columns.sql'),
('0003-password-version.sql'),
('0004-rename-user-columns.sql'),
('0005-rename-reset-request-columns.sql'),
('0006-add-user-banned-and-mail-key.sql'),
('0007-add-bot-public-id.sql'),
('0008-name-lists-one-per-line.sql'),
('0009-drop-user-bots-name-copies.sql'),
('0010-sessions-table-comment.sql'),
('0011-create-message-counts.sql'),
('0012-message-counts-table-comment.sql'),
('0013-create-message-counts-daily.sql'),
('0014-add-bot-received.sql');
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

