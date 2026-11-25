<?php

/*
 * Password reset in two steps (as in wkstats):
 *  1. /passwort          – request a link by nickname or e-mail address. The request only goes into the
 *                          `reset_requests` queue; cron/password_resets.php looks up the account and sends
 *                          the mail. So the page does the same work whether an account exists or not.
 *  2. /passwort/{token}  – set a new password via the link from the mail.
 * Only the SHA-256 hash of the token is stored; the link is valid for one hour and works once.
 * A successful POST redirects (303) to /passwort?gesendet or ?gespeichert, so reloading doesn't resubmit.
 */

use Wkqb\Password;

/** @return array{u_id: int, u_nick: string}|null account for a valid, unexpired token */
$account = static function (string $token) use ($db): ?array {
	if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
		return null;
	}
	return $db->fetch(
		"SELECT `u_id`,`u_nick` FROM `users` WHERE `u_reset_hash`=? AND `u_reset_expires`>=? LIMIT 1",
		[hash('sha256', $token), time()],
	);
};
$seeOther = static function (string $location): never {
	header('Location: ' . $location, true, 303);
	exit;
};

$form = null;     // 'request' or 'reset'
$done = null;     // 'sent', 'saved' or 'invalid'
$error = null;
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : null;
$nick = '';

if ($token === null) {
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		$input = trim(is_string($_POST['login'] ?? null) ? $_POST['login'] : '');
		if ($input === '') {
			$form = 'request';
			$error = 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.';
			http_response_code(422);
		} else {
			// Always exactly one INSERT, whether an account exists or not (no timing differences).
			// The answer is the same in every case, so nobody can find out which nicknames or addresses exist.
			$db->run("INSERT INTO `reset_requests` (`r_login`,`r_time`) VALUES (?,?)", [mb_substr($input, 0, 100), time()]);
			$seeOther('/passwort?gesendet');
		}
	} else {
		$done = match (true) {
			isset($_GET['gesendet']) => 'sent',
			isset($_GET['gespeichert']) => 'saved',
			default => null,
		};
		$form = $done === null ? 'request' : null;
	}
} else {
	$user = $account($token);
	if ($user === null) {
		$done = 'invalid';
		http_response_code(404);
	} else {
		$form = 'reset';
		$nick = $user['u_nick'];
		if ($_SERVER['REQUEST_METHOD'] === 'POST') {
			$pass1 = is_string($_POST['passwort1'] ?? null) ? $_POST['passwort1'] : '';
			$pass2 = is_string($_POST['passwort2'] ?? null) ? $_POST['passwort2'] : '';
			$error = Password::problem($pass1, $pass2);
			if ($error !== null) {
				http_response_code(422);
			} else {
				// The token condition makes sure the link can only be used once, even with two parallel submits
				$updated = $db->run(
					"UPDATE `users` SET `u_pass`=?, `u_reset_hash`=NULL, `u_reset_expires`=NULL WHERE `u_id`=? AND `u_reset_hash`=?",
					[Password::hash($pass1), $user['u_id'], hash('sha256', $token)],
				);
				if ($updated->rowCount() === 1) {
					$seeOther('/passwort?gespeichert');
				}
				$form = null;
				$done = 'invalid';
				http_response_code(404);
			}
		}
	}
}

$metatags = ['robots' => 'noindex'];
require __DIR__ . '/_header_nologin.inc.php';
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Was wollt ihr tun?</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/login">Login</a></li>
				<li><a href="/passwort">Passwort vergessen</a></li>
				<li><a href="/register">Registrieren</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3>Passwort vergessen</h3>
		<div class="part">
			<?php if ($error !== null): ?>
				<div class="note error"><?=e($error);?></div>
			<?php endif; ?>

			<?php if ($done === 'sent'): ?>
				<div class="note success">Falls ein Account mit hinterlegter E-Mail-Adresse existiert, schicken wir dir in den nächsten Minuten einen Link zum Festlegen eines neuen Passworts. Er ist eine Stunde gültig.</div>
			<?php elseif ($done === 'saved'): ?>
				<div class="note success">Dein neues Passwort ist gespeichert. Du kannst dich jetzt damit <a href="/login">einloggen</a>.</div>
			<?php elseif ($done === 'invalid'): ?>
				<div class="note error">Dieser Link ist ungültig oder abgelaufen. Bitte <a href="/passwort">fordere einen neuen an</a>.</div>
			<?php endif; ?>

			<?php if ($form === 'request'): ?>
				<p>Wenn du dein Passwort vergessen hast, schicken wir dir einen Link, mit dem du ein neues festlegen kannst. Gib dazu deinen Nickname <em>oder</em> deine E-Mail-Adresse ein.</p>
				<p><strong>Um diese Funktion nutzen zu können, müsst ihr eine E-Mail-Adresse für euren Account hinterlegt haben.</strong></p>
				<div style="width: 360px; padding: 5px;">
					<form method="post" action="/passwort">
						<div class="row">
							<label for="login">Nickname oder E-Mail:</label><span class="formw"><input type="text" size="25" maxlength="100" name="login" id="login" required="required" /></span>
						</div>
						<div class="row">
							<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Link zusenden"/></span>
						</div>
						<div class="spacer">&nbsp;</div>
					</form>
				</div>
			<?php elseif ($form === 'reset'): ?>
				<p>Hallo <?=e($nick);?>, lege hier dein neues Passwort fest.</p>
				<div style="width: 360px; padding: 5px;">
					<form method="post" action="/passwort/<?=e($token);?>">
						<div class="row">
							<label for="passwort1">Neues Passwort:</label><span class="formw"><input type="password" size="25" name="passwort1" id="passwort1" minlength="<?=Password::MIN_LENGTH;?>" autocomplete="new-password" required="required" /></span>
						</div>
						<div class="row">
							<label for="passwort2">Wiederholen:</label><span class="formw"><input type="password" size="25" name="passwort2" id="passwort2" minlength="<?=Password::MIN_LENGTH;?>" autocomplete="new-password" required="required" /></span>
						</div>
						<div class="row">
							<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Passwort speichern"/></span>
						</div>
						<div class="spacer">&nbsp;</div>
					</form>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php
require __DIR__ . '/_footer.inc.php';
?>
