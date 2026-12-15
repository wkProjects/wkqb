-- The {id} of a bot in the URLs of the administration (/admin/<page>/{id}). It was the position in the user's bot list
-- before: starting at 1000 keeps forms and bookmarks from then from matching the id of another bot.
ALTER TABLE `bots`
  ADD COLUMN IF NOT EXISTS `b_public_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'in the URLs of the bot pages, as b_id is secret' AFTER `b_id`,
  ADD UNIQUE KEY IF NOT EXISTS `b_public_id` (`b_public_id`),
  AUTO_INCREMENT=1000;
