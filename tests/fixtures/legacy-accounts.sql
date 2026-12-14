-- Restore the two tables as of 0003 in an empty scratch copy of schema.sql.
DROP TABLE users, reset_requests;

CREATE TABLE `reset_requests` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `r_login` varchar(100) NOT NULL,
  `r_time` int(11) NOT NULL,
  PRIMARY KEY (`r_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `users` (
  `u_id` int(11) NOT NULL AUTO_INCREMENT,
  `u_nick` varchar(20) NOT NULL,
  `u_pass` varchar(255) NOT NULL,
  `u_password_version` int(10) unsigned NOT NULL DEFAULT 0,
  `u_mail` varchar(100) NOT NULL,
  `u_reg` timestamp NOT NULL DEFAULT current_timestamp(),
  `u_last_login` timestamp NULL DEFAULT NULL,
  `u_reset_hash` char(64) DEFAULT NULL,
  `u_reset_expires` int(11) DEFAULT NULL,
  `u_login_failures` int(11) NOT NULL DEFAULT 0,
  `u_login_locked_until` int(11) DEFAULT NULL,
  PRIMARY KEY (`u_id`),
  UNIQUE KEY `u_nick` (`u_nick`),
  KEY `idx_reset_hash` (`u_reset_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO users (u_id, u_nick, u_pass, u_password_version, u_mail, u_reg, u_last_login,
                   u_reset_hash, u_reset_expires, u_login_failures, u_login_locked_until)
VALUES
  (5, 'Müller', 'legacy-hash', 7, 'Master@example.org', '2022-05-01 09:00:00', '2025-03-30 01:59:59',
   SHA2(REPEAT('a', 64), 256), UNIX_TIMESTAMP() + 3600, 5, UNIX_TIMESTAMP() + 900),
  (9, 'Manager', 'other-hash', 1, '', '2023-10-29 01:30:00', NULL, NULL, NULL, 2, NULL),
  (12, 'Other', 'another-hash', 0, '', '2024-01-15 12:00:00', NULL, NULL, NULL, 0, NULL);
INSERT INTO reset_requests (r_id, r_login, r_time)
VALUES (8, 'Müller', 1700000000), (15, 'Master@example.org', 1700000001);

-- Preserve gaps left by deleted rows.
ALTER TABLE users AUTO_INCREMENT = 50;
ALTER TABLE reset_requests AUTO_INCREMENT = 75;

INSERT INTO bots (b_id, b_server, b_cid, b_name, b_sodium_pw, b_sodium_nonce, b_master)
VALUES ('abcdef1234', '1', 'chat', 'Bot', '', '', 5);
INSERT INTO user_bots (u_id, u_name, b_id, b_name, type)
VALUES (5, 'Müller', 'abcdef1234', 'Bot', 'data'), (9, 'Manager', 'abcdef1234', 'Bot', 'id');
