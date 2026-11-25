<?php
// Processes the password reset requests queued by /passwort (pages/password.php): looks up the account,
// creates a one-time token (only its SHA-256 hash is stored) and mails the link.
// Run it every minute.
ignore_user_abort(true);
header('Content-Type: text/plain; charset=utf-8');

const RESET_VALIDITY = 60 * 60;      // link valid for 1 hour
const RESET_RESEND_AFTER = 10 * 60;  // no new mail while a link is younger than 10 minutes
const BATCH_SIZE = 100;              // requests per run, so a flood can't make one run endless

$requests = $db->fetchAll("SELECT `r_id`,`r_login` FROM `reset_requests` ORDER BY `r_id` LIMIT " . BATCH_SIZE);
$done = [];
$sent = 0;
foreach ($requests as $request) {
	// Remove first: a request that fails is not retried forever (the user can simply ask again)
	$db->run("DELETE FROM `reset_requests` WHERE `r_id`=?", [$request['r_id']]);

	$login = trim($request['r_login']);
	$key = mb_strtolower($login);
	if ($login === '' || isset($done[$key])) {
		continue;   // same nickname/address requested several times in this batch
	}
	$done[$key] = true;

	$column = str_contains($login, '@') ? 'u_mail' : 'u_nick';
	$accounts = $db->fetchAll("SELECT `u_id`,`u_nick`,`u_mail`,`u_reset_expires` FROM `users` WHERE `$column`=? AND `u_mail`!=''", [$login]);
	foreach ($accounts as $account) {
		// A link was sent less than RESET_RESEND_AFTER ago: don't send another one
		if ($account['u_reset_expires'] !== null && $account['u_reset_expires'] - RESET_VALIDITY + RESET_RESEND_AFTER > time()) {
			continue;
		}
		$token = bin2hex(random_bytes(32));
		$db->run("UPDATE `users` SET `u_reset_hash`=?, `u_reset_expires`=? WHERE `u_id`=?", [hash('sha256', $token), time() + RESET_VALIDITY, $account['u_id']]);
		$text = "Hallo {$account['u_nick']},\n\n"
			. "für deinen Account auf " . URL . "/ wurde ein neues Passwort angefordert.\n"
			. "Über diesen Link kannst du innerhalb der nächsten Stunde ein neues Passwort festlegen:\n\n"
			. URL . "/passwort/" . $token . "\n\n"
			. "Der Link funktioniert nur einmal. Wenn du kein neues Passwort angefordert hast, kannst du diese Mail ignorieren – dein bisheriges Passwort bleibt gültig.";
		if (sendMail($account['u_mail'], "Neues Passwort für wkqb.de", $text)) {
			$sent++;
		} else {
			error_log("password_resets: mail for u_id {$account['u_id']} failed");
		}
	}
}
echo count($requests), " requests, ", $sent, " mails sent\n";
