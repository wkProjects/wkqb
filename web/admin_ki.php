<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="ki";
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
		foreach ($_POST["kireg"] AS $key=>$value){
			if (empty($_POST['kireg'][$key]) || empty($_POST['kiout'][$key])){
				unset($_POST["kireg"][$key]);
				unset($_POST["kiout"][$key]);
				unset($_POST["kimode"][$key]);
				unset($_POST["kibname"][$key]);
				unset($_POST["kigmode"][$key]);
			}else{
				$newkireg[]=$_POST['kireg'][$key];
				$newkiout[]=$_POST['kiout'][$key];
				$newkimode[]=$_POST['kimode'][$key];
				$newkibname[]=$_POST['kibname'][$key];
				$newkigmode[]=$_POST['kigmode'][$key];
			}
		}
		if (count($newkireg) != count($newkiout)){
			$error.="<div class='error note'>Ein Fehler ist aufgetreten, bitte wende dich an den Support!</div>";
			break;
		}
		$update=dbquery("UPDATE `bots` SET `b_kireg`='".dbescape(trim(html_entity_decode(implode("\n",$newkireg),ENT_QUOTES,"ISO-8859-1")))."',`b_kiout`='".dbescape(trim(html_entity_decode(implode("\n",$newkiout),ENT_QUOTES,"ISO-8859-1")))."',`b_kimode`='".dbescape(trim(html_entity_decode(implode("\n",$newkimode),ENT_QUOTES)))."',`b_kibname`='".dbescape(trim(html_entity_decode(implode("\n",$newkibname),ENT_QUOTES)))."',`b_kigmode`='".dbescape(trim(html_entity_decode(implode("\n",$newkigmode),ENT_QUOTES)))."',`b_kifluest`='".dbescape($_POST['kifluest'])."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_kireg`,`b_kiout`,`b_kimode`,`b_kibname`,`b_kigmode`,`b_kifluest` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$greetarray=array();
if ($botConfig['b_kireg'] != ""){
	$kiregs = explode("\n",trim($botConfig['b_kireg']));
	$kiouts = explode("\n",trim($botConfig['b_kiout']));
	$kimodes = explode("\n",trim($botConfig['b_kimode']));
	$kibnames = explode("\n",trim($botConfig['b_kibname']));
	$kigmodes = explode("\n",trim($botConfig['b_kigmode']));
	foreach ($kiregs AS $id => $name){
		$kiarray[]=array($kiregs[$id],$kiouts[$id],$kimodes[$id],$kibnames[$id],$kigmodes[$id]);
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
		<h3>KI-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/ki/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
                    <div class="row" onmouseover="showInfo('&lt;p&gt;Soll der Bot auch auf geflüsterte KI reagieren?&lt;/p&gt;');">
                        <label for="kifluest">Flüster-Reaktion:</label><span class="formw"><input type="checkbox" value="1" <?=($botConfig['b_kifluest'])?'checked="checked" ':""?> name="kifluest" id="kifluest" /></span>
                    </div>
                    <fieldset>
                        <legend>KI-Einträge</legend>
                        <div class="row">
                            <span class="formw"><input class="formfield" type="text" name="kireg[]" /> <input class="formfield" type="text" name="kiout[]" /> <select name='kimode[]'><option value="0">Normal</option><option value="1">RegExp</option></select> <select name='kibname[]'><option value="0">Der Botname muss nicht vorkommen</option><option value="1">Der Botname muss vorkommen</option></select> <select name='kigmode[]'><option value="0">Keine Reaktion bei Gästen</option><option value="1">Reaktion bei Gästen</option></select></span>
                        </div>
                        <?php
                            $i=0;
                            if (count($kiarray)>0){
                                foreach ($kiarray as $kientry){
                                    $selected1 = ($kientry[2]==0)?'selected="selected"':'';
                                    $selected2 = ($kientry[2]==1)?'selected="selected"':'';
                                    $selected3 = ($kientry[3]==0)?'selected="selected"':'';
                                    $selected4 = ($kientry[3]==1)?'selected="selected"':'';
                                    $selected5 = ($kientry[4]==0)?'selected="selected"':'';
                                    $selected6 = ($kientry[4]==1)?'selected="selected"':'';
                                    echo '<div class="row"><span class="formw"><input class="formfield" type="text" name="kireg[]" value="'.htmlentities($kientry[0],ENT_COMPAT | ENT_HTML401,"ISO-8859-1").'" /> <input class="formfield" type="text" name="kiout[]" value="'.htmlentities($kientry[1],ENT_COMPAT | ENT_HTML401,"ISO-8859-1").'" /> <select name="kimode[]"><option value="0" '.$selected1.'>Normal</option><option value="1" '.$selected2.'>RegExp</option></select> <select name="kibname[]"><option value="0" '.$selected3.'>Der Botname muss nicht vorkommen</option><option value="1" '.$selected4.'>Der Botname muss vorkommen</option></select> <select name="kigmode[]"><option value="0" '.$selected5.'>Keine Reaktion bei Gästen</option><option value="1" '.$selected6.'>Reaktion bei Gästen</option></select></span></div>';
                                    $i++;
                                }
                            }
                        ?>
                        <input type="submit" size="25" name="submit" id="submit" value="Absenden" />
                        <div class="spacer">
                            &nbsp;
                        </div>
                    </fieldset>
				</form>
			</div>
			<p>Anleitung:</p>
			<p>Gebt ins erste Feld den Suchtext ein. Ins zweite Feld kommt die Reaktion des Bots! Das dritte Feld bestimmt, wie der Suchtext verarbeitet wird. <u>Der Modus RegExp ist für Einsteiger <b>NICHT</b> empfohlen!</u> Sollte im vierten Feld ein "Ja" ausgewählt werden, muss der Botname in dem Satz vorkommen, in dem der jeweilige Suchtext ebenfalls vorkommt.</p>
			<p>Im fünften Feld legt ihr fest, ob dieser KI-Eintrag auch für Gäste gelten soll (unabhängig von der Allgemeinen Einstellung "Gastmodus").</p>
			<p>Ein Beispiel hierzu: Wer im ersten Feld "hi" hineinschreibt, im zweiten "Hallo %USER%!", beim Modus "Normal" auswählt und angibt, dass der Botname im Suchtext vorkommen muss, wird folgendes feststellen: Bei einem simplen "hi" geschieht nichts, ein "hi BOTNAME" oder "BOTNAME hi" löst die Reaktion aus, nicht jedoch ein "hiBOTNAME" ohne Leerzeichen! Satzzeichen hinter oder vor dem Botnamen werden ignoriert, "BOTNAME, hi" funktioniert also, "BOT,NAME hi" nicht.</p>
			<p>Im normalen Modus muss der Suchtext EXAKT vorkommen! Beim Suchtext "Bot" wird also nicht auf "Botschafter" reagiert.</p>
			<p>Im Modus RegExp können reguläre Ausdrücke benutzt werden! Die gematchten Gruppen können rechts mit $1, $2 etc. ausgegeben werden! So lässt sich beispielsweise bei einem moderierten Chat eine Linkerkennung einbauen, die den entsprechenden Satz ausblendet ;-)</p>
			<p>Zudem können folgende Platzhalter benutzt werden:</p>
			<ul><li>%USER% (Der Nutzer, der den Befehl gesendet hat)</li>
			<li>%TIME% (Der Zeitstempel, zu dem der Befehl gesendet wurde (z.B. 15:24)</li>
			<li>%RANDOM% (Eine Zufallszahl zwischen 0 und 1)</li>
			<li>%SATZ% (die komplette Chat-Nachricht)</li>
			<li>%NEW% (Jedes %NEW% entspricht einer neuen Chatzeile! Bei Bli%NEW%Bla%NEW%Blubb sendet der Bot also 3 Texte ab, einmal Bli, einmal Bla und einmal Blubb)</li>
			</ul>
			<p>Außerdem sind zufällige Reaktionen möglich! Dazu werden die Texte, zwischen denen der Bot wählen soll, in einen Block geschrieben und mit der Variable %OR% getrennt:<br />
			<code><span style="color:#F00;">R{</span>Text1<span style="color:#F00;">%OR%</span>Text2<span style="color:#F00;">}/R</span></code>
		</div>          
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
