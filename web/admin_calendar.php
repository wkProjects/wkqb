<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="calendar";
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
		foreach ($_POST["tactiontext"] AS $key=>$value){
			if (empty($value)){
				unset($_POST["tactiontext"][$key]);
				unset($_POST["tactionminute"][$key]);
				unset($_POST["tactionhour"][$key]);
				unset($_POST["tactionday"][$key]);
				unset($_POST["tactionmonth"][$key]);
				unset($_POST["tactionyear"][$key]);
				unset($_POST["tactionwday"][$key]);
			}else{
				$newtexts[]=trim($_POST["tactiontext"][$key]);
				$newtimes[]=trim(preg_replace("/[^0-9\*\,\-]/i","",$_POST["tactionminute"][$key]))." ".trim(preg_replace("/[^0-9\*\,\-]/i","",$_POST["tactionhour"][$key]))." ".trim(preg_replace("/[^0-9\*\,\-]/i","",$_POST["tactionday"][$key]))." ".trim(preg_replace("/[^0-9\*\,\-]/i","",$_POST["tactionmonth"][$key]))." ".trim(preg_replace("/[^0-9\*\,\-]/i","",$_POST["tactionwday"][$key]))." ".trim(preg_replace("/[^0-9\*]/i","",$_POST["tactionyear"][$key]));
				$newlasts[]=time();
			}
		}
		$update=dbquery("UPDATE `bots` SET `b_tactiontexts`='".dbescape(trim(implode("\n",$newtexts)))."',`b_tactiontimes`='".dbescape(trim(implode("\n",$newtimes)))."',`b_tactionlasts`='".dbescape(trim(implode("\n",$newlasts)))."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_tactiontexts`,`b_tactiontimes` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$tactionarray=array();
if ($botConfig['b_tactiontexts'] != ""){
	$texts = explode("\n",trim($botConfig['b_tactiontexts']));
	$times = explode("\n",trim($botConfig['b_tactiontimes']));
	foreach ($texts AS $id => $text){
		$tactionarray[]=array($texts[$id],$times[$id]);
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
			<div id="actionstatus"></div>
		</div>
	</div>
	<div id="right-content">
		<h3>Kalender für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/calendar/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row">
						<span class="formw"><input name="tactionminute[]" class="sformfield" /> <input name="tactionhour[]" class="sformfield" /> <input name="tactionday[]" class="sformfield" /> <input name="tactionmonth[]" class="sformfield" /> <input name="tactionwday[]" class="sformfield" /> <input name="tactionyear[]" class="sformfield" /> <input name="tactiontext[]" class="formfield" /></span>
					</div>
					<?php
						if (count($tactionarray)>0){
							foreach ($tactionarray as $taction){
								$timeparts = explode(" ",$taction[1]);
								echo '<div class="row"><span class="formw"><input name="tactionminute[]" class="sformfield" value="'.$timeparts[0].'" /> <input name="tactionhour[]" class="sformfield" value="'.$timeparts[1].'" /> <input name="tactionday[]" class="sformfield" value="'.$timeparts[2].'" /> <input name="tactionmonth[]" class="sformfield" value="'.$timeparts[3].'" /> <input name="tactionwday[]" class="sformfield" value="'.$timeparts[4].'" /> <input name="tactionyear[]" class="sformfield" value="'.$timeparts[5].'" /> <input name="tactiontext[]" class="formfield" value="'.htmlspecialchars($taction[0]).'" /></span></div>';
							}
						}
					?>
					<input type="submit" size="25" name="submit" id="submit" value="Absenden" />
					<div class="spacer">
						&nbsp;
					</div>
				</form>
			</div>
			<p>Anleitung:</p>
			<p>Dieses Feature folgt der crontab-Syntax, was euch maximale Flexibilität bei gleichzeitig sehr einfacher Konfiguration ermöglicht!</p>
			<p>Im folgenden bekommt ihr eine Liste, was in welches Feld gehört:</p>
			<ol>
				<li>Die Minuten. Zu welchen Minuten soll die Aktion erfolgen? Möglich sind: * (jede Minute), eine Zahl zwischen 0 und 59, Komma-getrennte Listen wie 0,15,30,45 (das kennt ihr ja von den Zitaten) oder Bereiche wie 0-10,30-40. Ungültige Zeichen werden automatisch entfernt!</li>
				<li>Die Stunden. In welchen Stunden soll die Aktion erfolgen? Möglich sind: * (jede Stunde), eine Zahl zwischen 0 und 23, Komma-getrennte Listen wie 0,10,14 (das kennt ihr ja von den Zitaten) oder Bereiche wie 8-10,12-18. Ungültige Zeichen werden automatisch entfernt!</li>
				<li>Der Tag. An welchen Tagen soll die Aktion erfolgen? Mögliche Werte: * (Jeden Tag), eine Zahl zwischen 1 und 31, Komma-getrennte Listen wie 0,10,14 oder Bereiche wie 8-10,12-18. Ungültige Zeichen werden automatisch entfernt!</li>
				<li>Der Monat. In welchen Monaten soll die Aktion erfolgen? Hier sind folgende Werte möglich: * (Jeden Monat), eine Zahl zwischen 1 und 12, Komma-getrennte Listen wie 2,4,6,8,10,12 oder Bereiche wie 1-3,4-6,12. Ungültige Zeichen werden automatisch entfernt!</li>
				<li>Der Wochentag. Mögliche Werte sind auch hier wieder der * (Jeder Wochentag), eine Zahl zwischen 0 und 7 (0 und 7 bezeichnen den Sonntag, sind also beliebig austauschbar!), Komma-getrennte Listen wie 0,6 o. 6,7 (beides betrifft das Wochenende) oder Bereiche wie 1-5 (Montags bis Freitags). Ungültige Zeichen werden automatisch entfernt!</li>
				<li>Das Jahr. Hier ist meistens ein * die richtige Einstellung, ansonsten sind hier nur vierstellige Jahreszahlen möglich!</li>
				<li>Die Nachricht. Gebt hier ein, was der Bot senden soll!</li>
			</ol>
			<p>Als Platzhalter kann %TIME% benutzt werden, was durch die aktuelle Chat-Uhrzeit ersetzt wird.</p>
			<p>Und nun ein paar Beispiele:</p>
			<p>Ein Chatter hat am 03.09. Geburtstag, was der Bot an diesem Datum zu jeder vollen Stunde verkünden soll. In die Felder gehört dann (ein Feld ist durch [] umschlossen): <code>[0][*][3][9][*][*][Alles Gute zum Geburtstag, USERNAME]</code></p>
			<p>Jeden Sonntag um 15 Uhr soll der Bot zum Kaffee rufen. In die Felder gehört dann (ein Feld ist durch [] umschlossen): <code>[0][15][*][*][7][*][Zeit für Kaffee, liebe Leute :-)]</code></p>
			<p>Eine Stunde vor dem Finale der Fußball-Weltmeisterschaft der Frauen soll der Bot nochmal alle Chatter anheizen: <code>[19][45][17][7][*][2011][Olééééé in einer Stunde beginnt das Finale!]</code></p>
		</div>          
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
