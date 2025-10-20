<?php
include("_header_login.inc.php");
$tokenName="ucp";
$tokenCorrect = @(strlen($_POST["token"]) > 0 && $_SESSION["token_$tokenName"] != $_POST["token"]);
$_SESSION["token_$tokenName"] = hash('sha256', uniqid());
switch (count($_POST)){
        case 0:
        break;
        default:
                $error = "";
                if ($tokenCorrect){
                        $error .= '<div class="error note">Ein Fehler ist aufgetreten, bitte versuche es erneut</div>';
                        break;
                }
		$userdata=dbquery("SELECT * FROM `users` WHERE `u_id`='$myID'");
		$ud=dbarray($userdata);
		if(empty($_POST['username'])){
			$error.="<div class='note error'>Es wurden nicht alle Felder ausgef&uuml;llt.</div>";
			break;
		}
		if (!empty($_POST['usermail']) && !preg_match("/^[0-9a-zA-Z\-_\.]+@[0-9A-Za-z\-_\.]+\.[a-zA-Z]{2,4}$/i",$_POST['usermail'])){
			$error.="<div class='note error'>Die eMail-Adresse hat kein g&uuml;ltiges Format.</div>";
			break;
		}
		if (strtolower($_POST['username'])!=strtolower($ud['u_nick'])){
			$result1=dbquery("SELECT `u_id` FROM `users` WHERE `u_nick`='".dbescape($_POST['username'])."'");
			if (dbrows($result1)!=0){
				$error.="<div class='note error'>Dieser Username ist leider schon vergeben.</div>";
				break;
			}
			$username_sql = trim($_POST['username']);
		} else {
			$username_sql = $ud['u_nick'];
		}
		if (!empty($_POST['usermail']) && $_POST['usermail']!=$ud['u_mail']){
			$result2=dbquery("SELECT `u_id` FROM `users` WHERE `u_mail`='".dbescape($_POST['usermail'])."'");
			if (dbrows($result2)!=0){
				$error.="<div class='note error'>Diese eMail-Adresse wird bereits benutzt.</div>";
				break;
			}
		}
		$newpass = (!empty($_POST['userpass'])) ? hashPassword($_POST['userpass']) : $ud['u_pass'];
        $_POST['updatenote'] = !empty($_POST['updatenote']) ? $_POST['updatenote'] : 0;
 		$entry1=dbquery("UPDATE `users` SET `u_nick`='".dbescape($username_sql)."',`u_pass`='".$newpass."',`u_mail`='".dbescape($_POST['usermail'])."', `u_updatenote`='".dbescape($_POST['updatenote'])."' WHERE `u_id`='".$myID."'");
		$entry2=dbquery("UPDATE `user_bots` SET `u_name`='".dbescape($_POST['username'])."' WHERE `u_id`='".$myID."'");
		if (!$entry1 || !$entry2){
			$error.="<div class='note error'>Ein Datenbankfehler ist aufgetreten!</div>";
			break;
		}else{
			$error.="<div class='note success'>Die Einstellungen wurden gespeichert!</div>";
			$myNick = $_POST['username'];
		}
	break;
}
$userdata=dbquery("SELECT * FROM `users` WHERE `u_id`='$myID'");
$ud=dbarray($userdata);
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Start</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/admin/addbot">Bot hinzufügen</a></li>
				<li><a href="/changedata">Meine Daten</a></li>
				<li><a href="/logout">Logout</a></li>
				<li class="spacer"></li>
				<li><a href="/delete">Account löschen</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3>Daten ändern</h3>
		<div class="part">
			<?=$error;?>
			<p>Der Punkt "PM bei Update" hat nur einen Effekt, wenn ihr Bot-Hauptadmin eines Bots seid. Ist der Haken gesetzt, bekommt ihr eine PM, wenn der Bot sich aufgrund eines Updates neu startet.</p>
			<div class="formwrapper">
				<form method="post" action="/changedata">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row">
						<label for="username">Name:</label><span class="formw"><input type="text" size="25" maxlength="20" name="username" id="username" value="<?=$ud['u_nick'];?>" /></span>
					</div>
					<div class="row">
						<label for="userpass">Passwort:</label><span class="formw"><input type="password" size="25" name="userpass" id="userpass" /></span>
					</div>
					<div class="row">
						<label for="usermail">eMail-Addresse:</label><span class="formw"><input type="text" size="25" name="usermail" id="usermail" value="<?=$ud['u_mail'];?>"/></span>
					</div>
					<div class="row">
						<label for="updatenote">PM bei Update:</label><span class="formw"><input type="checkbox" name="updatenote" id="updatenote" value="1" <?=($ud['u_updatenote']==1)?'checked="checked" ':""?>/></span>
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
