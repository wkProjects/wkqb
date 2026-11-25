<?php

$error = '';

// hash of a random password with the parameters of ARGON_PARAMS, checked for unknown nicks
const DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=16384,t=6,p=4$TzguTUkzaTBaNTg1R25kTg$nmvmVH87ogx6oeyY0pDZ+aQpJlXN8VTsZ4sbt7Dt1Nc';

switch (count($_POST)){
	case 0:
	break;
	default:
		$username=trim(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
		$passwort=is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
		$data = $db->fetch("SELECT `u_id`,`u_pass`,`u_nick` FROM `users` WHERE `u_nick`=?", [$username]);
		// the same answer (and about the same time) for unknown users and wrong passwords,
		// so the form doesn't tell which nicks exist
		$valid = password_verify($passwort, $data['u_pass'] ?? DUMMY_PASSWORD_HASH);
		if ($data === null || !$valid){
			$error.='<div class="error note">Nickname oder Passwort ist falsch!</div>';
		}
		if (empty($error)){
			\Wkqb\Session::login(URL, (int) $data['u_id'], $data['u_nick']);
			header("Location: /admin/start");
			if (password_needs_rehash($data['u_pass'], PASSWORD_ARGON2ID, ARGON_PARAMS)){
				$db->run("UPDATE `users` SET `u_pass` = ? WHERE `u_id` = ?", [hashPassword($passwort), $data['u_id']]);
			}
			die();
	}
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
				<li><a href="/passwort">Passwort vergessen</a></li>
				<li><a href="/register">Registrieren</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3>Login</h3>
		<div class="part">
            <div class="warning note">Achtung! Sollte dein Passwort Umlaute enthalten, musst du es einmal zurücksetzen.</div>
			<?=$error;?>
			<div style="width: 360px; padding: 5px;">
				<form method="post" action="/login">
					<div class="row">
						<label for="username">Name:</label><span class="formw"><input type="text" size="25" name="username" id="username" /></span>
					</div>
					<div class="row">
						<label for="password">Passwort:</label><span class="formw"><input type="password" size="25" name="password" id="password"/></span>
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
