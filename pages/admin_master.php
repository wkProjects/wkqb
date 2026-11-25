<?php include __DIR__ . '/_header_login.inc.php';
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
if ($botdata["master"]!=$myID){
	redirect("/admin/start");
}
$error = "";
switch (count($_POST)){
        case 0:
        break;
        default:
		$failed = false;

		if (($_POST['newid'] ?? '') === '1'){
			if (isBotRunning($botdata["id"])){
				$error.='<div class="error note">Der Bot kann keine neue ID bekommen, solange er eingeloggt ist!</div>';
				$failed = true;
			}else{
				$botid=genBID();
				$db->transaction(function ($db) use ($botid, $botdata) {
					$db->run("UPDATE `bots` SET `b_id`=? WHERE `b_id`=?", [$botid, $botdata["id"]]);
					$db->run("UPDATE `user_bots` SET `b_id`=? WHERE `b_id`=?", [$botid, $botdata["id"]]);
					$db->run("UPDATE `system_logs` SET `bot`=? WHERE `bot`=?", [$botid, $botdata["id"]]);
				});
				$botdata["id"] = $botid;
			}
		}
		// managers are identified by their user id; the master can't remove themselves
		foreach ((array) ($_POST['managers'] ?? []) as $managerId){
			$manager = $db->fetch("SELECT ub.`u_id`, COALESCE(u.`u_nick`, ub.`u_name`) AS `nick` FROM `user_bots` ub LEFT JOIN `users` u ON u.`u_id`=ub.`u_id` WHERE ub.`b_id`=? AND ub.`u_id`=?", [$botdata["id"], (int) $managerId]);
			if ($manager === null || (int) $manager['u_id'] === (int) $myID){
				continue;
			}
			$db->run("DELETE FROM `user_bots` WHERE `u_id`=? AND `b_id`=?", [$manager['u_id'], $botdata["id"]]);
			$error.='<div class="success note">Der User '.e($manager['nick']).' ist kein Verwalter mehr!</div>';
		}

		if (!empty($_POST['newmaster'])){
			$d=$db->fetch("SELECT `u_id` FROM `users` WHERE `u_nick`=?", [$_POST['newmaster']]);
			if ($d === null){
				$error.='<div class="error note">Der Nick des neuen Masters ist ungültig!</div>';
				$failed = true;
			}else{
				if (!$db->exists("SELECT `u_id` FROM `user_bots` WHERE `b_id`=? AND `u_id`=?", [$botdata["id"], $d['u_id']])){
					$error.='<div class="error note">Der neue Master ist kein Verwalter des Bots!</div>';
					$failed = true;
				}else{
					$db->run("UPDATE `bots` SET `b_master`=? WHERE `b_id`=?", [$d['u_id'], $botdata["id"]]);
				}
			}
		}
		if (($_POST['delbot'] ?? '') === '1'){
			if (isBotRunning($botdata["id"])){
				$error.='<div class="error note">Der Bot kann nicht gelöscht werden, solange er eingeloggt ist!</div>';
				$failed = true;
			}else{
				$db->transaction(function ($db) use ($botdata) {
					$db->run("DELETE FROM `bots` WHERE `b_id`=?", [$botdata["id"]]);
					$db->run("DELETE FROM `user_bots` WHERE `b_id`=?", [$botdata["id"]]);
				});
				redirect("/admin/start");
			}
		}

		// chat names, one per line (older versions stored them colon-separated)
		$chatNames = static function ($value): string {
			$names = array_filter(array_map('trim', preg_split('/[:\r\n]+/', (string) $value) ?: []), static fn ($name) => $name !== '');
			return implode("\n", array_iunique($names));
		};
		$chatmaster = trim((string) ($_POST['botha'] ?? ''));
		if (mb_strlen($chatmaster) > 20){
			$error.='<div class="error note">Der Name des Bot-Hauptadmins darf höchstens 20 Zeichen lang sein!</div>';
			$failed = true;
		}else{
			$db->run("UPDATE `bots` SET `b_chatmaster`=?,`b_admins`=?,`b_mods`=? WHERE `b_id`=?", [$chatmaster, $chatNames($_POST['admins'] ?? ''), $chatNames($_POST['mods'] ?? ''), $botdata["id"]]);
		}
		if (!$failed){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
		}
	break;
}
$botConfig=$db->fetch('SELECT `b_chatmaster`,`b_admins`,`b_mods` FROM `bots` WHERE `b_id`=?', [$botdata["id"]]);
// the current nick of each manager (user_bots.u_name is the nick at the time of adding)
$users = [];
foreach ($db->fetchAll('SELECT ub.`u_id`, COALESCE(u.`u_nick`, ub.`u_name`) AS `nick`, ub.`type` FROM `user_bots` ub LEFT JOIN `users` u ON u.`u_id`=ub.`u_id` WHERE ub.`b_id`=? AND ub.`u_id`<>? ORDER BY `nick`', [$botdata["id"], $myID]) as $mdata){
	$users[] = array($mdata['nick'], $mdata['type'], (int) $mdata['u_id']);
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
					echo '<li><a href="'.e($linkaddr).'">'.e($linkname).'</a></li>';
				}
				?>
			</ul>
                        <?php include __DIR__ . '/_buttons.inc.php'; ?>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Master-Einstellungen für <?=e($botdata["name"]);?></h3>
		<div class="part">
			<?=$error;?>
			<div class="note">Die Bot-ID ist <?=e($botdata["id"]);?></div>
			<div class="formwrapper">
				<form method="post" action="/admin/master/<?=e($_GET['id']);?>">
                                        <input type="hidden" name="token" value="<?=\Wkqb\Session::csrfToken();?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wer soll der neue Master sein? Nur der Master kann diese Seite sehen!&lt;/p&gt;');">
						<label for="newmaster">Master:</label><span class="formw"><input class="formfield" type="text" name="newmaster" id="newmaster" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wer soll der neue Bot-Hauptadmin sein? Nur dieser kann alle Bot-Befehle nutzen!&lt;/p&gt;');">
						<label for="botha">Bot-Hauptadmin:</label><span class="formw"><input class="formfield" type="text" name="botha" id="botha" value="<?=e($botConfig['b_chatmaster']);?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welche Chatter sollen Bot-Admin sein?&lt;/p&gt;');">
						<label for="admins">Admins:</label><span class="formw"><textarea name="admins" rows="5" cols="30" id="admins" wrap="off"><?=e(str_replace(":", PHP_EOL, (string) $botConfig['b_admins']));?></textarea></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welche Chatter sollen Bot-Mod sein?&lt;/p&gt;');">
						<label for="mods">Mods:</label><span class="formw"><textarea name="mods" rows="5" cols="30" id="mods" wrap="off"><?=e(str_replace(":", PHP_EOL, (string) $botConfig['b_mods']));?></textarea></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Soll der Bot eine neue ID bekommen?&lt;/p&gt;');">
						<label for="newid">Neue ID erzeugen:</label><span class="formw"><input type="checkbox" name="newid" id="newid" value="1" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Hierdurch wird der Bot samt allen Einstellungen aus unserer Datenbank gelöscht! Dies lässt sich nicht rückgängig machen.&lt;/p&gt;');">
						<label for="delbot">Bot löschen:</label><span class="formw"><input type="checkbox" name="delbot" id="delbot" value="1" /></span>
					</div>
					<?php
					if (count($users) > 0){
						echo '<br /><fieldset><legend onmouseover="showInfo(\'&lt;p&gt;Wenn du bei einem Verwalter einen Haken setzt, entfernst du ihn aus der Liste der Verwalter! Der Text in Klammern zeigt, ob der Verwalter diesen Bot über die Bot-ID oder die Bot-Daten zugeordnet hat!&lt;/p&gt;\');">Verwalter</legend>';
						foreach ($users as $manager){
							echo '<div class="row" onmouseover="showInfo(\'&lt;p&gt;Wenn du diesen Haken setzt, entfernst du &quot;'.e(str_replace('\\', '\\\\', e($manager[0]))).'&quot; aus der Liste der Verwalter! Der Text in Klammern zeigt, ob der Verwalter diesen Bot über die Bot-ID oder die Bot-Daten zugeordnet hat!&lt;/p&gt;\');">';
							echo '<label for="manager_'.$manager[2].'">'.e($manager[0]).' ('.(($manager[1]=="id")?"ID":"Bot-Daten").'):</label><span class="formw"><input type="checkbox" name="managers[]" id="manager_'.$manager[2].'" value="'.$manager[2].'" /></span>';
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
<?php include __DIR__ . '/_footer.inc.php'; ?>
