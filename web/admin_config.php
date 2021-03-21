<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$result = dbquery('SELECT `b_cid`,`b_server`,`b_name`,`b_jointext`,`b_canstartgames`,`b_cmdsign`,`b_guestmode`,`b_autostart` FROM `bots` WHERE `b_id`="'.dbescape($botdata["id"]).'"');
$botConfig=dbarray($result);

$tokenName="config";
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
		if (empty($_POST['autostart'])){
			$_POST['autostart']=0;
		}
		
		if (empty($_POST['cmdsign']) || preg_match("/^\//",trim($_POST['cmdsign'])) == 1){
			$_POST['cmdsign']="!";
		}
		
		if (!empty($_POST['newpw'])){
			//$chat=new Webkicks($botConfig['b_cid'],$botConfig['b_server'],$botConfig['b_name'],$_POST['newpw']);
                        //if ($chat->checkUser() == 0){
			$sid = getSid($botConfig['b_server'],$botConfig['b_cid'],$botConfig['b_name'],$_POST['newpw']);
                        if (empty($sid)) {
				$error .= '<div class="error note">Das angegebene Bot-Passwort ist nicht korrekt!</div>';
				break;
			}
			$newPass = encryptSodiumPw($_POST['newpw']);
			$newSid = encryptSodiumPw($sid);
			$pwstring="`b_sodium_pw`='".dbescape($newPass["password"])."', `b_sodium_nonce`='".dbescape($newPass["nonce"])."', `b_sid`='".dbescape($newSid['password'])."', `b_sid_nonce`='".dbescape($newSid['nonce'])."', ";
		}
		if (!empty($error)){break;}
		$setsettings=dbquery("UPDATE `bots` SET 
		$pwstring
		`b_jointext`='".dbescape($_POST['jointext'])."',
		`b_canstartgames`='".dbescape($_POST['canstartgames'])."',
		`b_cmdsign`='".dbescape($_POST['cmdsign'])."',
		`b_guestmode`='".dbescape($_POST['guestmode'])."',
		`b_autostart`='".dbescape($_POST['autostart'])."'
		WHERE `b_id`='".$botdata["id"]."'
		");
		if (!$setsettings){
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
		}else{
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
		}
	break;
}
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Einstellungen</h3>
		<div class="navi">
			<ul id="sidebar">
				<?php
				$navitems = createSubNav($myID,$_GET['id']);
				foreach ($navitems AS $linkname => $linkaddr){
					echo '<li><a href="'.$linkaddr.'">'.$linkname.'</a></li>';
				}
				?>
			</ul> 
			<div class="centertext">Chat: <?=$botdata["cid"];?> auf server<?=$botdata["server"];?></div>
			<div class="centertext"><button type="button" id="loginbutton" onclick="botlogin(<?=$_GET['id'];?>);return false;"><span style="color:#080;font-weight:bold;">Login</span></button> <button type="button" id="reloadbutton" onclick="botreload(<?=$_GET['id'];?>);return false;"><span style="color:#880;font-weight:bold;">Reload</span></button> <button type="button" id="logoutbutton" onclick="botlogout(<?=$_GET['id'];?>);return false;"><span style="color:#800;font-weight:bold;">Logout</span></button></div>
			<div id="actionstatus" style="display:none;"></div>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Allgemeine Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/config/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wenn du hier einen Haken setzt, wird der Bot automatisch gestartet, wenn er einmal ausgeloggt ist.&lt;/p&gt;');">
						<label for="autostart">Autostart:</label><span class="formw"><input type="checkbox" name="autostart" id="autostart" value="1" <?=($botConfig['b_autostart'])?'checked="checked" ':""?>/> Aktiv</span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Hier kannst du bestimmen, wie sich der Bot Gästen gegenüber verhalten soll.&lt;/p&gt;');">
						<label for="guestmode">Gastmodus:</label><span class="formw"><select class="formfield" name="guestmode" id="guestmode"><option value="0" <?=($botConfig['b_guestmode'] == 0)?'selected="selected"':"" ?>>Ignorieren</option><option value="1" <?=($botConfig['b_guestmode'] == 1)?'selected="selected"':"" ?>>Nur begr&uuml;&szlig;en</option><option value="2" <?=($botConfig['b_guestmode'] == 2)?'selected="selected"':"" ?>>Wie registrierte</option></select></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Hier kannst du bestimmen, welchen Level ein User haben muss, um Spiele zu starten.&lt;/p&gt;');">
						<label for="canstartgames">Spielstart:</label><span class="formw"><select class="formfield" name="canstartgames" id="canstartgames"><option value="0" <?=($botConfig['b_canstartgames'] == 0)?'selected="selected"':"" ?>>Jeder</option><option value="1" <?=($botConfig['b_canstartgames'] == 1)?'selected="selected"':"" ?>>Registrierte</option><option value="2" <?=($botConfig['b_canstartgames'] == 2)?'selected="selected"':"" ?>>Moderatoren</option><option value="3" <?=($botConfig['b_canstartgames'] == 3)?'selected="selected"':"" ?>>Admins</option><option value="4" <?=($botConfig['b_canstartgames'] == 4)?'selected="selected"':"" ?>>Master</option></select></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Hier kannst du das neue Passwort des Bots eingeben.&lt;/p&gt;');">
						<label for="newpw">Neues Passwort:</label><span class="formw"><input class="formfield" type="password" name="newpw" id="newpw" value="" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Mit welchem Zeichen sollen die Befehle beginnen?&lt;/p&gt;&lt;p&gt;&lt;span style=\'color: #F00; font-weight: bold;\'&gt;!&lt;/span&gt;ping&lt;/p&gt;');">
						<label for="cmdsign">Befehlszeichen:</label><span class="formw"><input class="formfield" type="text" name="cmdsign" id="cmdsign" value="<?=$botConfig['b_cmdsign'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Was soll der Bot sagen, wenn er sich einloggt?&lt;/p&gt;');">
						<label for="jointext">Logintext:</label><span class="formw"><input class="formfield" type="text" name="jointext" id="jointext" value="<?=$botConfig['b_jointext'];?>" /></span>
					</div>
					<div class="row">
						<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Absenden" /></span>
					</div>
					<div class="spacer">
						&nbsp;
					</div>
				</form>
			</div>
		</div>
	</div>
	<div id="right-sidebar">
		<h3 class="headline">Info</h3>
		<div class="part" id="infobox">
			<p>Fahre mit der Maus über die Felder, um dir Informationen zu ihnen anzeigen zu lassen!</p>
		</div> 
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
