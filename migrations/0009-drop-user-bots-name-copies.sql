-- user_bots kept copies of the manager's nick and the bot's name. Both are read from users and bots now.
ALTER TABLE `user_bots` DROP COLUMN IF EXISTS `u_name`, DROP COLUMN IF EXISTS `b_name`;
