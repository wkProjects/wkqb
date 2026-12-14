-- Legacy schema only. Keep the results private. Resolve every group before 0004.
SELECT u.u_id, u.u_nick, CONCAT('[', u.u_mail, ']') AS mail, u.u_last_login
FROM users u
JOIN (SELECT u_mail FROM users WHERE u_mail <> '' GROUP BY u_mail HAVING COUNT(*) > 1) d ON d.u_mail = u.u_mail
ORDER BY u.u_mail, u.u_id;
