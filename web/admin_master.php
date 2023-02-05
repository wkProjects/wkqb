<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
if ($botdata["master"]!=$myID){
	redirect("/admin/start");
}
$tokenName="master";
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


		if ($_POST['newid']==1){
			if (isBotRunning($botdata["id"])){
				$error.='<div class="error note">Der Bot kann keine neue ID bekommen, solange er eingeloggt ist!</div>';
			}else{
				$botid=genBID();
				$update1=dbquery("UPDATE `bots` SET `b_id`='$botid' WHERE `b_id`='".$botdata["id"]."'");
				$update2=dbquery("UPDATE `user_bots` SET `b_id`='$botid' WHERE `b_id`='".$botdata["id"]."'");
				if (is_file("log/bot_".$botdata["id"].".log")){
					$update3=rename("log/bot_".$botdata["id"].".log","log/bot_".$botid.".log");
				}
				if (!$update1 || !$update2){
					$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
				}else{
					$botdata["id"] = $botid;
				}
			}
		}
		if (isset($_POST['managers']) && count($_POST['managers'] > 0)){
			foreach ($_POST['managers'] as $manager){
				dbquery("DELETE FROM `user_bots` WHERE `u_name`='".dbescape($manager)."' AND `b_id`='".$botdata["id"]."'");
				$error.='<div class="success note">Der User '.$manager.' ist kein Verwalter mehr!</div>';
			}
		}

		if (!empty($_POST['newmaster'])){
			$user=dbquery("SELECT `u_id` FROM `users` WHERE `u_nick`='".dbescape($_POST['newmaster'])."'");
			if (dbrows($user)!=1){
				$error.='<div class="error note">Der Nick des neuen Masters ist ungültig!</div>';
			}else{
				$d=dbarray($user);
				$manager=dbquery("SELECT `u_id` FROM `user_bots` WHERE `b_id`='".$botdata["id"]."' AND `u_id`='{$d['u_id']}'");
				if (dbrows($manager)!=1){
					$error.='<div class="error note">Der neue Master ist kein Verwalter des Bots!</div>';
				}else{
					$newmaster=dbquery("UPDATE `bots` SET `b_master`='{$d['u_id']}' WHERE `b_id`='".$botdata["id"]."'");
					if (!$newmaster){
						$error.="<div class='error note'>Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>";
					}
				}
			}
		}
		if ($_POST['delbot']==1){
			if (isBotRunning($botdata["id"])){
				$error.='<div class="error note">Der Bot kann nicht gelöscht werden, solange er eingeloggt ist!</div>';
			}else{
				$delete1=dbquery("DELETE FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
				$delete2=dbquery("DELETE FROM `user_bots` WHERE `b_id`='".$botdata["id"]."'");
				if (!$delete1 || !$delete2){
					$error.="<div class='error note'>Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>";
				}
				redirect("/admin/start");
			}
		}
		$update=dbquery("UPDATE `bots` SET `b_chatmaster`='".dbescape($_POST['botha'])."',`b_admins`='',`b_mods`='' WHERE `b_id`='".$botdata["id"]."'");
		if (strlen($error) > 0){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}
	break;
}
$result = dbquery('SELECT `b_chatmaster`,`b_admins`,`b_mods` FROM `bots` WHERE `b_id`="'.$botdata["id"].'"');
$botConfig=dbarray($result);
$managers = dbquery('SELECT `u_name`,`type` FROM `user_bots` WHERE `b_id`="'.$botdata["id"].'" ORDER BY `u_name`');
while ($mdata = dbarray($managers)){
	if ($mdata['u_name'] != $myNick){
		$users[] = array($mdata['u_name'],$mdata['type']);
	}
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
                        <?php include('_buttons.inc.php'); ?>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Master-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="note">Die Bot-ID ist <?=$botdata["id"];?></div>
			<div class="formwrapper">
				<form method="post" action="/admin/master/<?=$_GET['id'];?>">
                                        <input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wer soll der neue Master sein? Nur der Master kann diese Seite sehen!&lt;/p&gt;');">
						<label for="newmaster">Master:</label><span class="formw"><input class="formfield" type="text" name="newmaster" id="newmaster" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wer soll der neue Bot-Hauptadmin sein? Nur dieser kann alle Bot-Befehle nutzen!&lt;/p&gt;');">
						<label for="botha">Bot-Hauptadmin:</label><span class="formw"><input class="formfield" type="text" name="botha" id="botha" value="<?=$botConfig['b_chatmaster'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welche Chatter sollen Bot-Admin sein?&lt;/p&gt;');">
						<label for="admins">Admins:</label><span class="formw"><textarea name="admins" rows="5" cols="30" id="admins" wrap="off"><?=str_replace(":", PHP_EOL, $botConfig['b_admins']);?></textarea></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welche Chatter sollen Bot-Mod sein?&lt;/p&gt;');">
						<label for="mods">Mods:</label><span class="formw"><textarea name="mods" rows="5" cols="30" id="mods" wrap="off"><?=str_replace(":", PHP_EOL, $botConfig['b_mods']);?></textarea></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Soll der Bot eine neue ID bekommen?&lt;/p&gt;');">
						<label for="newid">Neue ID erzeugen:</label><span class="formw"><input type="checkbox" name="newid" id="newid" value="1" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Hierdurch wird der Bot samt allen Einstellungen aus unserer Datenbank gelöscht! Dies lässt sich nicht rückgängig machen.&lt;/p&gt;');">
						<label for="delbot">Bot löschen:</label><span class="formw"><input type="checkbox" name="delbot" id="delbot" value="1" /></span>
					</div>
					<?php
					if (isset($users) && count($users) > 0){
						echo '<br /><fieldset><legend onmouseover="showInfo(\'&lt;p&gt;Wenn du bei einem Verwalter einen Haken setzt, entfernst du ihn aus der Liste der Verwalter! Der Text in Klammern zeigt, ob der Verwalter diesen Bot über die Bot-ID oder die Bot-Daten zugeordnet hat!&lt;/p&gt;\');">Verwalter</legend>';
						foreach ($users as $manager){
							echo '<div class="row" onmouseover="showInfo(\'&lt;p&gt;Wenn du diesen Haken setzt, entfernst du &quot;'.$manager[0].'&quot; aus der Liste der Verwalter! Der Text in Klammern zeigt, ob der Verwalter diesen Bot über die Bot-ID oder die Bot-Daten zugeordnet hat!&lt;/p&gt;\');">';
							echo '<label for="manager_'.$manager[0].'">'.$manager[0].' ('.(($manager[1]=="id")?"ID":"Bot-Daten").'):</label><span class="formw"><input type="checkbox" name="managers[]" id="manager_'.$manager[0].'" value="'.$manager[0].'" /></span>';
							echo '</div>';
						}
						echo '</fieldset>';
					}
					?>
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
	<div class="clear">&nbsp;</div>
	<div id="right-sidebar">
		<h3 class="headline">Info</h3>
		<div class="part" id="infobox">
			<p>Fahre mit der Maus über die Felder, um dir Informationen zu ihnen anzeigen zu lassen!</p>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
