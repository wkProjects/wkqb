-- Older versions stored the chat names in b_admins, b_mods and b_ignored colon-separated. The master page and
-- /api/ignored.php save them one per line, so this converts the bots nobody has saved since, as the master page
-- would: a colon or line break and the blanks around it become one line break, and blanks at either end go. The
-- master page also drops duplicate names; this keeps them, so the bots get the same lists as before.
-- Converted rows have no colon left, so this can run again.
UPDATE `bots`
  SET `b_admins` = REGEXP_REPLACE(REGEXP_REPLACE(`b_admins`, '^[[:space:]:]+|[[:space:]:]+$', ''), '[[:space:]:]*[:\r\n][[:space:]:]*', '\n')
  WHERE `b_admins` LIKE '%:%';
UPDATE `bots`
  SET `b_mods` = REGEXP_REPLACE(REGEXP_REPLACE(`b_mods`, '^[[:space:]:]+|[[:space:]:]+$', ''), '[[:space:]:]*[:\r\n][[:space:]:]*', '\n')
  WHERE `b_mods` LIKE '%:%';
UPDATE `bots`
  SET `b_ignored` = REGEXP_REPLACE(REGEXP_REPLACE(`b_ignored`, '^[[:space:]:]+|[[:space:]:]+$', ''), '[[:space:]:]*[:\r\n][[:space:]:]*', '\n')
  WHERE `b_ignored` LIKE '%:%';
