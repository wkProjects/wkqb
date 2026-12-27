-- When each bot last read anything from its chat stream, as it reports about once a minute (/api/stats.php). Webkicks
-- sends a keep-alive every minute, so a running bot whose time stands still has lost its chat; /metrics counts the
-- running bots that still receive (wkqb_bots_receiving, Wkqb\Bot\BotController::countByState()).
ALTER TABLE `bots` ADD COLUMN IF NOT EXISTS `b_received` timestamp NULL DEFAULT NULL COMMENT 'Wann der Bot zuletzt etwas aus seinem Chat gelesen hat, auch ein Keep-Alive (meldet er selbst)';
