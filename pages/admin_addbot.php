<?php include __DIR__ . '/_header_login.inc.php';
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\ChatNotFoundException;
use Wkqb\Webkicks\ChatFactory;

$error = "";
switch (count($_POST)){
        case 0:
        break;
        default:
		$field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
		if($field('botid') !== ''){
			$d=$db->fetch("SELECT `b_id`,`b_name` FROM `bots` WHERE `b_id`=?", [strtolower($field('botid'))]);
			if ($d === null){
				$error.='<div class="note error">Es gibt keinen Bot mit dieser ID.</div>';
				break;
			}
			if ($db->exists("SELECT `b_id` FROM `user_bots` WHERE `u_id`=? AND `b_id`=?", [$myID, $d['b_id']])){
				$error.='<div class="note error">Dieser Bot ist dir bereits zugeordnet.</div>';
				break;
			}
			$db->run("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES (?,?,?,?,'id')", [$d['b_id'], $myID, $myNick, $d['b_name']]);
			$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
			break;
		}

		$server = $field('chatserver');
		$cid = strtolower(str_replace("/", "", $field('chatname')));
		$botname = $field('botname');
		$password = is_string($_POST['passwort'] ?? null) ? $_POST['passwort'] : '';
		if($server === '' || $cid === '' || $password === '' || $botname === ''){
			$error.="<div class='note error'>Es wurden nicht alle Felder ausgefüllt!</div>";
			break;
		}
		if (!ChatFactory::isValidServer($server) || preg_match('/^[a-z0-9_.-]{1,20}$/', $cid) !== 1 || mb_strlen($botname) > 20){
			$error.="<div class='note error'>Der Chat konnte nicht gefunden werden! Bitte prüfe Server und Chatname.</div>";
			break;
		}
		try {
			$sid = $chatFactory->chat($server, $cid, $botname, $password)->getApiSid();
		} catch (ChatNotFoundException $e) {
			$error.="<div class='note error'>Der Chat konnte nicht gefunden werden!</div>";
			break;
		} catch (ApiException $e) {
			logWebkicksError($e);
			$error.="<div class='note error'>Webkicks ist gerade nicht erreichbar. Bitte versuche es später noch einmal.</div>";
			break;
		}
		if ($sid === null) {
			$error.="<div class='note error'>Diese Bot-Daten stimmen nicht! Der Bot muss bereits im Chat registriert sein.</div>";
			break;
		}
		$d=$db->fetch("SELECT `b_id`,`b_name` FROM `bots` WHERE `b_name`=? AND `b_server`=? AND `b_cid`=?", [$botname, $server, $cid]);
		if ($d !== null){
			if ($db->exists("SELECT `b_id` FROM `user_bots` WHERE `u_id`=? AND `b_id`=?", [$myID, $d['b_id']])){
				$error.='<div class="note error">Dieser Bot ist dir bereits zugeordnet.</div>';
				break;
			}
			$db->run("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES (?,?,?,?,'data')", [$d['b_id'], $myID, $myNick, $d['b_name']]);
			$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
			break;
		}
		$botid=genBID();
		$cryptedPass = encryptSodiumPw($password);
		$cryptedSid = encryptSodiumPw($sid);
		$db->transaction(function ($db) use ($botid, $server, $cid, $botname, $cryptedPass, $cryptedSid, $myID, $myNick) {
			$db->run("INSERT INTO `bots` (`b_id`,`b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_sid`,`b_sid_nonce`,`b_master`) VALUES (?,?,?,?,?,?,?,?,?)", [$botid, $server, $cid, $botname, $cryptedPass["password"], $cryptedPass["nonce"], $cryptedSid["password"], $cryptedSid["nonce"], $myID]);
			$db->run("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES (?,?,?,?,'data')", [$botid, $myID, $myNick, $botname]);
		});
		$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
	break;
}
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
	<div id="right-content-forms">
		<h3>Bot hinzufügen</h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/addbot">
					<input type="hidden" name="token" value="<?=\Wkqb\Session::csrfToken();?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wenn du die ID des Bots hast, gibst du sie einfach hier ein. Die anderen Angaben sind dann überflüssig!&lt;/p&gt;&lt;p&gt;Solltest keine ID bekannt sein, füllst du einfach nur die anderen Felder aus!&lt;/p&gt;');">
						<label for="botid">Bot-ID:</label><span class="formw"><input class="formfield" type="text" name="botid" id="botid" value="" /></span>
					</div>
					<hr />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wie ist die Chat-URL?&lt;/p&gt;');">
						<label for="chatserver">Chat-URL:</label><span class="formw"><select id="chatserver" name="chatserver"><option value="1">server1</option><option value="2">server2</option><option value="3">server3</option><option value="4">server4</option></select>.webkicks.de/<input class="sformfield" type="text" name="chatname" id="chatname" value="" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wie heißt der Bot?&lt;/p&gt;');">
						<label for="botname">Bot-Name:</label><span class="formw"><input class="formfield" type="text" name="botname" id="botname" value="" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welches Passwort hat der Bot im Chat?&lt;/p&gt;');">
						<label for="passwort">Passwort:</label><span class="formw"><input class="formfield" type="password" name="passwort" id="passwort" value="" /></span>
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
<?php include __DIR__ . '/_footer.inc.php'; ?>
