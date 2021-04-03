<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="quiz";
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
		array_map("trim",$_POST);
		foreach ($_POST["quiztitles"] AS $key=>$value){
			if (empty($value)){
				unset($_POST["quiztitles"][$key]);
				unset($_POST["quizquestions"][$key]);
				unset($_POST["quizanswers"][$key]);
			}else{
				$newquestions = str_replace("\n","%SEP%",$_POST["quizquestions"][$key]);
				$newanswers = str_replace("\n","%SEP%",$_POST["quizanswers"][$key]);
				if (count(explode("%SEP%",$newquestions)) != count(explode("%SEP%",$newanswers))){
					$error.='<div class="warning note">Die Anzahl von Fragen und Antworten stimmt im Quiz "'.$_POST["quiztitles"][$key].'" nicht überein!</div>';
				}else{
					$newquiztitles[]=$_POST["quiztitles"][$key];
					$newquizquestions[]=str_replace(array("\r\n", "\r", "\n", "\t"),"%SEP%",$_POST["quizquestions"][$key]);
					$newquizanswers[]=str_replace(array("\r\n", "\r", "\n", "\t"),"%SEP%",$_POST["quizanswers"][$key]);
				}
			}
		}
		$update=dbquery("UPDATE `bots` SET `b_quiztitles`='".dbescape(trim(html_entity_decode(implode("\n",$newquiztitles),ENT_QUOTES)))."',`b_quizquestions`='".dbescape(trim(html_entity_decode(implode("\n",$newquizquestions),ENT_QUOTES)))."',`b_quizanswers`='".dbescape(trim(implode("\n",$newquizanswers)))."',`b_quizshow`='".dbescape($_POST['quizshow'] ?? 0)."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_quiztitles`,`b_quizquestions`,`b_quizanswers`,`b_quizshow`,`b_cmdsign` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$quizarray=array();
if ($botConfig['b_quiztitles'] != ""){
	$quiztitles = explode("\n",trim($botConfig['b_quiztitles']));
	$quizquestions = explode("\n",$botConfig['b_quizquestions']);
	$quizanswers = explode("\n",$botConfig['b_quizanswers']);
	foreach ($quiztitles AS $id => $title){
		$quizarray[]=array($title,$quizquestions[$id],$quizanswers[$id]);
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
			<div class="centertext">Chat: <?=$botdata["cid"];?> auf server<?=$botdata["server"];?></div>
			<div class="centertext"><button type="button" id="loginbutton" onclick="botlogin(<?=$_GET['id'];?>);return false;"><span style="color:#080;font-weight:bold;">Login</span></button> <button type="button" id="reloadbutton" onclick="botreload(<?=$_GET['id'];?>);return false;"><span style="color:#880;font-weight:bold;">Reload</span></button> <button type="button" id="logoutbutton" onclick="botlogout(<?=$_GET['id'];?>);return false;"><span style="color:#800;font-weight:bold;">Logout</span></button></div>
			<div id="actionstatus" style="display:none;"></div>
		</div>
	</div>
	<div id="right-content">
		<h3>Quiz-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/quiz/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row">
						<span class="formw"><input class="formfield top" type="text" name="quiztitles[]" /> <textarea rows="3" cols="35" name="quizquestions[]" wrap="off"></textarea> <textarea rows="3" cols="35" name="quizanswers[]" wrap="off"></textarea></span>
					</div>
					<?php
						$i=0;
						if (count($quizarray)>0){
							foreach ($quizarray as $quiz){
								$quizquestionstr = str_replace("%SEP%","\n",$quiz[1]);
								$quizquestions = explode("\n",$quizquestionstr);
								$quizanswerstr = str_replace("%SEP%","\n",$quiz[2]);
								$quizanswers = explode("\n",$quizanswerstr);
								echo '<div class="row"><span class="formw"><input class="formfield top" type="text" name="quiztitles[]" value="'.htmlentities($quiz[0],ENT_QUOTES).'" /> <textarea rows="3" cols="35" name="quizquestions[]" wrap="off">'.$quizquestionstr.'</textarea> <textarea rows="3" cols="35" name="quizanswers[]" wrap="off">'.$quizanswerstr.'</textarea></span></div>';
								$i++;
							}
						}
					?>
					<hr />
					<label for="quizshow">Lösungsanzeige:</label><span class="formw"><input type="checkbox" value="1" <?=($botConfig['b_quizshow'])?"checked='checked'":""?> name="quizshow" id="quizshow" /></span><br />
					<input type="submit" size="25" name="submit" id="submit" value="Absenden" />
					<div class="spacer">
						&nbsp;
					</div>
				</form>
			</div>
			<p>Anleitung:</p>
			<p>Gebt ins erste Feld den Titel des Quizzes ein, in das zweite, größere, Textfeld gehören die Fragen, wobei jede Frage in eine eigene Zeile gehört. Die Antworten kommen ins dritte Textfeld, auch hier eine Antwort pro Zeile.</p>
			<p>Die Liste aller Quizze bekommt ihr, indem ihr "<?=$botConfig["b_cmdsign"];?>quiz" im Chat absendet.</p>
			<p>Wenn ihr dann ein Quiz startet, stellt der Bot die Fragen in zufälliger Reihenfolge, jedoch maximal 15 Fragen.</p>
			<p>Die Quiz-Antworten könnt ihr einfach so in den Chat senden, es wird KEIN Befehl benötigt!</p>
			<p>Jede richtige Antwort bringt 2 Punkte, derjenige, der die meisten Punkte in einem Quiz gesammelt hat, bekommt obendrein 10 Extrapunkte! Bei Gleichstand bekommt derjenige, der zuletzt eine Frage richtig beantwortet hat, die Extrapunkte.</p>
			<p>Um ein Quiz zu löschen, müsst ihr einfach dessen Titel-Feld leer absenden!</p>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
