<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="hangman";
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
		$tmpwords = explode("\n",$_POST['hmwords']);
		$newwords=array();
		$tmpwords = array_map("trim",$tmpwords);
		foreach ($tmpwords AS $key=>$value){
			if (empty($value)){
				unset($tmpwords[$key]);
			}elseif (preg_match("/[^\pL ]/i",$value)==1){
				unset($tmpwords[$key]);
				$error.='<div class="warning note">Das Wort "'.$value.'" enthielt ungültige Zeichen und wurde entfernt!</div>';
			}else{
				$newwords[]=$value;
			}
		}
		natcasesort($newwords);
		$newwords = array_iunique($newwords);
		preg_match_all("/#?([0-9a-f]{6})$/i", $_POST['imgColor'], $m);
		$imgColor1=strtolower($m[1][0]);
		if (!in_array($_POST['imgSet'],array("handgemalt","gerade","strichliste"))){
			$hmdb = ", `b_hmout`='text'";
		}else{
			if (empty($imgColor1)){
				$imgColor1="ff6600";
			}
			//if(!is_dir("hangman/".$_POST['imgSet']."/".$imgColor1)){ 
			//	createImagesFolder("hangman/".$_POST['imgSet']."/", $imgColor1);
			//}
			$hmdb = ", `b_hmout`='".dbescape(strtolower($_POST['imgSet'])).":".dbescape(strtolower($imgColor1))."'";
		}
		$update=dbquery("UPDATE `bots` SET `b_hmwords`='".dbescape(trim(html_entity_decode(implode("\n",$newwords),ENT_QUOTES)))."',`b_hmshow`='".dbescape($_POST['hmshow'] ? 1 : 0)."'".$hmdb." WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$result = dbquery('SELECT `b_hmwords`,`b_hmshow`,`b_hmout` FROM `bots` WHERE `b_id`="'.$botdata["id"].'"');
$botConfig=dbarray($result);
if ($botConfig['b_hmout'] == "text"){
	$val = "text";
}else{
	$parts = explode(":",$botConfig['b_hmout']);
	$val = $parts[0];
	$color = $parts[1];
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
		<h3>Hangman-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/hangman/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wenn dieser Haken gesetzt ist, wird nach dem Spielende die richtige Lösung angezeigt.&lt;/p&gt;');">
						<label for="hmshow">Lösungsanzeige:</label><span class="formw"><input type="checkbox" value="1" <?=($botConfig['b_hmshow'])?"checked='checked'":""?> name="hmshow" id="hmshow" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Gib hier die Hangman-Wörter ein. Pro Zeile ein Begriff, es sind nur die 26 Buchstaben des Alphabets und Leerzeichen IM BEGRIFF erlaubt, am Anfang oder Ende jedoch nicht!&lt;/p&gt;');">
						<label for="hmwords">Wörter:</label><span class="formw"><textarea name="hmwords" rows="10" cols="30" id="hmwords" wrap="off"><?=$botConfig['b_hmwords'];?></textarea></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wie soll die Ausgabe des Hangman-Spiels aussehen?&lt;/p&gt;&lt;p&gt;Damit der Bot Bilder ausgeben kann, muss er Admin sein!&lt;/p&gt;');">
						<label for="imgSet">Ausgabeart:</label><span class="formw"><select class="formfield" id="imgSet" name="imgSet"><option value="text"<?=($val == "text")?" selected='selected'":""?>>Text</option><optgroup label="Bilder"><option value="gerade"<?php if ($val == "gerade"){echo " selected='selected'";}?>>Gerade</option><option value="handgemalt"<?php if ($val == "handgemalt"){echo " selected='selected'";}?>>Handgemalt</option><option value="strichliste"<?php if ($val == "strichliste"){echo " selected='selected'";}?>>Strichliste</option></optgroup></select></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Das hier musst du nur ausfüllen, wenn du bei Ausgabeart nicht \'Text\' gewählt hast! Erlaubt sind 6-stellige Hexadezimalcodes.&lt;/p&gt;');">
						<label for="imgColor">Ausgabefarbe:</label><span class="formw"><input class="formfield" type="text" name="imgColor" id="imgColor" value="<?=$color;?>" /></span>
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
