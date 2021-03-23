<?php include("_header_login.inc.php");
$tokenName="addbot";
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
		if(!empty($_POST['botid'])){
			$result=dbquery("SELECT `b_id`,`b_name` FROM `bots` WHERE `b_id`='".dbescape($_POST['botid'])."'");
			$d=dbarray($result);
			if (dbrows($result)==1){
				$ismine=dbquery("SELECT `b_id` FROM `user_bots` WHERE `u_id`='".$myID."' AND `b_id`='{$d['b_id']}'");
				if (dbrows($ismine)==1){
					$error.='<div class="note error">Dieser Bot ist dir bereits zugeordnet.</div>';
					break;
				}
				$setbot=dbquery("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES ('{$d['b_id']}','".$myID."','".$myNick."','{$d['b_name']}','id')");
				if ($setbot){
					$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
				}else{
					$error.='<div class="note error">Beim Zuordnen ist ein Fehler aufgetreten.</div>';
				}
			}
		}else{
			if(empty($_POST['chatserver']) || empty($_POST['chatname']) || empty($_POST['passwort']) || empty($_POST['botname'])){
				$error.="<div class='note error'>Es wurden nicht alle Felder ausgefüllt!</div>";
				break;
			}
			$lp=file("https://server".$_POST['chatserver'].".webkicks.de/".str_replace("/","",$_POST['chatname']));
			if (!$lp){
				$error.="<div class='note error'>Der Chat konnte nicht gefunden werden!</div>";
				break;
			}
			//$chat=new Webkicks(str_replace("/","",$_POST['chatname']),$_POST['chatserver'],$_POST['botname'],$_POST['passwort']);
			//if ($chat->checkUser()==0){
			if (empty(getSid($_POST['chatserver'],$_POST['chatname'],$_POST['botname'],$_POST['passwort']))) {
				$error.="<div class='note error'>Diese Bot-Daten stimmen nicht! Der Bot muss bereits im Chat registriert sein.</div>";
				break;
			}
			$nonce_query=dbquery("SELECT `b_sodium_nonce` FROM `bots` WHERE `b_name`='".dbescape($_POST['botname'])."' AND `b_server`='".dbescape($_POST['chatserver'])."' AND `b_cid`='".dbescape(str_replace("/","",$_POST['chatname']))."'");
			$thisBot = dbarray($nonce_query);
			$result=dbquery("SELECT `b_id`,`b_name` FROM `bots` WHERE `b_name`='".dbescape($_POST['botname'])."' AND `b_server`='".dbescape($_POST['chatserver'])."' AND `b_cid`='".dbescape(str_replace("/","",$_POST['chatname']))."' AND `b_sodium_pw`='".dbescape(encryptSodiumPw($_POST['passwort'], $thisBot['b_sodium_nonce']))."'");
			$d=dbarray($result);
			if (dbrows($result)!=0){
				$ismine=dbquery("SELECT `b_id` FROM `user_bots` WHERE `u_id`='".$myID."' AND `b_id`='{$d['b_id']}'");
				if (dbrows($ismine)==1){
					$error.='<div class="note error">Dieser Bot ist dir bereits zugeordnet.</div>';
					break;
				}
				$setbot=dbquery("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES ('{$d['b_id']}','".$myID."','".$myNick."','{$d['b_name']}','data')");
				if ($setbot){
					$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
				}else{
					$error.='<div class="note error">Beim Zuordnen ist ein Fehler aufgetreten.</div>';
				}
			}else{
				$botid=genBID();
				$cryptedPass = encryptSodiumPw($_POST['passwort']);
				$entry1=dbquery("INSERT INTO `bots` (`b_id`,`b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_master`) VALUES ('".$botid."',".dbescape($_POST['chatserver']).",'".dbescape(str_replace("/","",$_POST['chatname']))."','".dbescape($_POST['botname'])."','".dbescape($cryptedPass["password"])."','".dbescape($cryptedPass["nonce"])."','".$myID."')");
				$entry2=dbquery("INSERT INTO `user_bots` (`b_id`,`u_id`,`u_name`,`b_name`,`type`) VALUES ('".$botid."','".$myID."','".$myNick."','".dbescape($_POST['botname'])."','data')");
				if (!$entry1 || !$entry2){
					$error.='<div class="note error">Ein Datenbankfehler ist aufgetreten!</div>';
				}else{
					$error.='<div class="note success">Der Bot wurde deinem Account zugeordnet.</div>';
				}
			}
		}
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
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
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
<?php include("_footer.inc.php"); ?>
