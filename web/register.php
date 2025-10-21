<?php
require("includes/func.php");
switch (count($_POST)){
	case 0:

	break;
	default:
		if(empty($_POST['username']) || empty($_POST['userpass'])){
			$error.='<div class="note error">Es wurden nicht alle Felder ausgef&uuml;llt.</div>';
		}
		if ($_POST['tos'] !== "1"){
			$error.='<div class="note error">Das Einverst&auml;ndnis mit unseren Nutzungsbedingen und den Erl&auml;uterungen zum Datenschutz ist erforderlich.</div>';
		}
		if (!empty($_POST['usermail']) && !preg_match("/^[0-9a-zA-Z\-_\.\+]+@[0-9A-Za-z\-_\.]+\.[a-zA-Z]{2,4}$/i",$_POST['usermail'])){
			$error.='<div class="note error">Die eMail-Adresse hat kein g&uuml;ltiges Format.</div>';
		}
		$result1=dbquery("SELECT `u_id` FROM `users` WHERE `u_nick`='".dbescape($_POST['username'])."'");
		if (dbrows($result1)!=0){
			$error.='<div class="note error">Dieser Username ist leider schon vergeben.</div>';
		}
		$result2=dbquery("SELECT `u_id` FROM `users` WHERE `u_mail`!='' AND `u_mail`='".dbescape($_POST['usermail'])."'");
		if (dbrows($result2)!=0){
			$error.='<div class="note error">Diese eMail-Adresse wird bereits benutzt.</div>';
		}
		if (!empty($error)){
			break;
		}
		$entry=false; //dbquery("INSERT INTO `users` (`u_nick`,`u_pass`,`u_mail`) VALUES ('".dbescape(trim($_POST['username']))."','".dbescape(hashPassword($_POST['userpass']))."','".dbescape($_POST['usermail'])."')");
		if (!$entry){
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}else{
			$error.='<div class="note success">Das hat geklappt, du bist nun registriert!</div>';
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
		<h3>Registrieren</h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/register">
					<div class="row">
						<label for="username">Name:</label><span class="formw"><input type="text" size="25" maxlength="20" name="username" id="username" /></span>
					</div>
					<div class="row">
						<label for="userpass">Passwort:</label><span class="formw"><input type="password" size="25" name="userpass" id="userpass"/></span>
					</div>
					<div class="row">
						<label for="usermail">eMail-Addresse (optional):</label><span class="formw"><input type="text" size="25" name="usermail" id="usermail" /></span>
					</div>

                                        <div class="row"><strong>Solltest du keine E-Mail-Adresse angeben kannst du dein Passwort nicht zur&uuml;cksetzen, falls du es vergisst!</strong></div>
					<p><input type="checkbox" name="tos" id="tos" value="1" /><label for="tos">Ich habe die <a href="/nutzungsbedingungen">Nutzungsbedingungen</a> und die <a href="/datenschutz">Erl&auml;uterungen zum Datenschutz</a> gelesen und akzeptiere diese.</label></p>
					<div class="row">
						<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Jetzt registrieren"/></span>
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
