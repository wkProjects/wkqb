<?php
require("includes/func.php");

$error = '';

switch (count($_POST)){
	case 0:
	break;
	default:
		$username=dbescape(trim($_POST['username']));
		$passwort=$_POST['password'];
		$result_user=dbquery("SELECT `u_id`,`u_pass`,`u_nick` FROM `users` WHERE `u_nick`='".$username."'");
		$data = dbarray($result_user);
		//Existiert der User?
		if (dbrows($result_user)!=1){
			$error.='<div class="error note">Dieser Username existiert nicht!</div>';
		}else{
			if (!password_verify($passwort, $data['u_pass'])){
				$error.='<div class="error note">Das Passwort ist falsch!</div>';
			}
		}
		if (empty($error)){
			session_set_cookie_params(0, "/", "wkqb.de", true, true);
			session_start();
			$_SESSION['u_id']=$data['u_id'];
			$_SESSION['u_nick']=$data['u_nick'];
			$_SESSION['login']=true;
			header("Location: /admin/start");
			if (password_needs_rehash($data['u_pass'], PASSWORD_ARGON2ID, ARGON_PARAMS)){
				dbquery("UPDATE `users` SET `u_pass` = '".dbescape(hashPassword($passwort))."' WHERE `u_id` = '".$data['u_id']."'");
			}
			die();
	}
	break;
}
require("_header_nologin.inc.php");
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
require("_footer.inc.php");
?>
