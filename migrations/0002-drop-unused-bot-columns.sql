ALTER TABLE `bots`
  DROP COLUMN IF EXISTS `b_sid`,
  DROP COLUMN IF EXISTS `b_sid_nonce`,
  DROP COLUMN IF EXISTS `b_tactionlasts`;
