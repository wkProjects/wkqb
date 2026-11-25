<?php

$error = "";

switch (count($_POST)){
	case 0:

	break;
	default:
		// one answer whether or not the nick exists and the address matches, so the form doesn't
		// tell which nicks exist or which address belongs to them
		$done='<div class="note success">Falls Nick und E-Mail-Adresse zu einem Account gehören, haben wir dir ein neues Passwort geschickt. Rufe nun deine Mails ab.</div>';
		$username=is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
		$usermail=is_string($_POST['usermail'] ?? null) ? trim($_POST['usermail']) : '';
		$data_pw=$db->fetch("SELECT `u_id`,`u_mail`,`u_nick` FROM `users` WHERE `u_nick`=?", [$username]);
		if ($data_pw === null || $usermail === '' || empty($data_pw['u_mail']) || strtolower($data_pw['u_mail']) !== strtolower($usermail)){
			$error.=$done;
			break;
		}
		$newpass=random_str(20);
		$db->run("UPDATE `users` SET `u_pass`=? WHERE `u_id`=?", [hashPassword($newpass), $data_pw['u_id']]);
		$betreff = "Dein neues Passwort für wkQuoteBot";
		$nachricht = "Du hast für den wkQB-Dienst ein neues Passwort angefordert. Dieses lautet \n\n\"$newpass\".\n\nMit diesem kannst du dich nun einloggen.";
		$headers = "From: passwort@wkqb.de\r\nContent-Type: text/plain; charset=UTF-8;";
		$sent=sendMail($data_pw['u_mail'], $betreff, $nachricht);
		if (!$sent){
			$error.='<div class="note error">Beim Mailversand ist ein Fehler aufgetreten. Wende dich an den Support.</div>';
			break;
		}
		$error.=$done;
	break;
}
require __DIR__ . '/_header_nologin.inc.php';
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Was wollt ihr tun?</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/login">Login</a></li>
				<li><a href="/lostpw">Passwort vergessen</a></li>
				<li><a href="/register">Registrieren</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3>Passwort vergessen</h3>
		<div class="part">
			<?=$error;?>
			<p><strong>Um diese Funktion nutzen zu k&ouml;nnen m&uuml;sst ihr eine E-Mail-Adresse f&uuml;r euren Account hinterlegt haben.</strong></p>
			<div style="width: 360px; padding: 5px;">
				<form method="post" action="/lostpw">
					<div class="row">
						<label for="username">Name:</label><span class="formw"><input type="text" size="25" maxlength="20" name="username" id="username" /></span>
					</div>
					<div class="row">
						<label for="usermail">eMail-Addresse:</label><span class="formw"><input type="text" size="25" name="usermail" id="usermail" /></span>
					</div>
					<div class="row">
						<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Absenden"/></span>
					</div>
					<div class="spacer">
						&nbsp;
					</div>
				</form>
			</div>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php
require __DIR__ . '/_footer.inc.php';
?>
