-- Idempotent seed data for local manual testing.
-- Import with: ddev mysql < tests/fixtures/dev-seed.sql
-- Logins: tester / tester123 (bot master), comanager / tester123 (co-manager)

SET NAMES utf8mb4;

DELETE FROM `system_logs` WHERE `bot` = 'abcdef1234';
DELETE FROM `user_bots` WHERE `b_id` = 'abcdef1234' OR `u_id` IN (1, 2);
DELETE FROM `bots` WHERE `b_id` = 'abcdef1234';
DELETE FROM `users` WHERE `u_id` IN (1, 2);

-- Password for both users: tester123 (Argon2id)
INSERT INTO `users` (`u_id`, `u_nick`, `u_pass`, `u_mail`, `u_active`, `u_updatenote`) VALUES
(1, 'tester', '$argon2id$v=19$m=16384,t=6,p=4$cEF4cEI5aXhTS3BsNlFtbA$W5fAKHoOYCXdGsePUYLkm17FzS1Esr3kaO9u0u1pvLQ', 'tester@example.org', 1, 1),
(2, 'comanager', '$argon2id$v=19$m=16384,t=6,p=4$cEF4cEI5aXhTS3BsNlFtbA$W5fAKHoOYCXdGsePUYLkm17FzS1Esr3kaO9u0u1pvLQ', 'comanager@example.org', 1, 1);

INSERT INTO `bots` (
  `b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_sid`, `b_sid_nonce`, `b_master`,
  `b_quotes`,
  `b_owncmds`, `b_cmdout`, `b_cmdfluest`, `b_cmdlevel`,
  `b_greetname`, `b_greethello`, `b_greetwb`,
  `b_kireg`, `b_kiout`, `b_kimode`, `b_kibname`, `b_kigmode`,
  `b_hmwords`, `b_wmwords`,
  `b_quiztitles`, `b_quizquestions`, `b_quizanswers`,
  `b_polltitles`, `b_polloptions`, `b_pollvotes`,
  `b_tactiontexts`, `b_tactiontimes`, `b_tactionlasts`,
  `b_chatmaster`
) VALUES (
  'abcdef1234', '1', 'testchat', 'TestBot', '', '', '', '', 1,
  'Erster Spruch\nZweiter Spruch\nDritter Spruch',
  'hallo', 'Hallo %USER%!', '0', '0',
  'Frank', 'Hallo Frank, schön dich zu sehen!', 'Willkommen zurück, Frank!',
  'guten morgen', 'Guten Morgen, %USER%!', '0', '0', '1',
  'Haus\nBaum\nSonnenschein', 'Schmetterling\nRegenbogen',
  'Hauptstädte', 'Hauptstadt von Deutschland?%SEP%Hauptstadt von Frankreich?', 'Berlin%SEP%Paris',
  'Lieblingsfarbe', 'Rot%SEP%Blau%SEP%Grün', 'NONE',
  'Zeit für Kaffee!', '0 12 * * * *', '0',
  'tester'
);

INSERT INTO `user_bots` (`u_id`, `u_name`, `b_id`, `b_name`, `type`) VALUES
(1, 'tester', 'abcdef1234', 'TestBot', 'data'),
(2, 'comanager', 'abcdef1234', 'TestBot', 'id');

INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES
('2026-01-01 12:00:00', 'abcdef1234', 'INFO', 'Admin-Panel', 'Bot gestartet.'),
('2026-01-01 12:05:00', 'abcdef1234', 'ERROR', 'Autostart', 'Chat-Login fehlgeschlagen.');
