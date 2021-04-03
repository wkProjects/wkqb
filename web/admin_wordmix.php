<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="wordmix";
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
		$tmpwords = explode("\n",$_POST['wmwords']);
		$newwords=array();
		$tmpwords = array_map("trim",$tmpwords);
		foreach ($tmpwords AS $key=>$value){
			if (empty($value)){
				unset($tmpwords[$key]);
			}elseif (preg_match("/[^\pL]/i",$value)==1){
				unset($tmpwords[$key]);
				$error.='<div class="warning note">Das Wort "'.$value.'" enthielt ungültige Zeichen und wurde entfernt!</div>';
			}elseif (strlen($value) < 6){
				unset($tmpwords[$key]);
				$error.='<div class="warning note">Das Wort "'.$value.'"ist zu kurz!</div>';
			}else{
				$newwords[]=preg_replace("/\s+/"," ",$value);
			}
		}
		natcasesort($newwords);
		$newwords = array_iunique($newwords);
		$update=dbquery("UPDATE `bots` SET `b_wmwords`='".dbescape(trim(html_entity_decode(implode("\n",$newwords),ENT_QUOTES)))."',`b_wmshow`='".dbescape($_POST['wmshow'] ?? 0)."',`b_wmhint`='".dbescape($_POST['wmhint'] ?? 0)."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$result = dbquery('SELECT `b_wmwords`,`b_wmshow`,`b_wmhint` FROM `bots` WHERE `b_id`="'.$botdata["id"].'"');
$botConfig=dbarray($result);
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
		<h3>Wordmix-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/wordmix/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wenn dieser Haken gesetzt ist, wird nach dem Spielende die richtige Lösung angezeigt.&lt;/p&gt;');">
						<label for="wmshow">Lösungsanzeige:</label><span class="formw"><input type="checkbox" value="1" <?=($botConfig['b_wmshow'])?"checked='checked'":""?> name="wmshow" id="wmshow" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Wenn dieser Haken gesetzt ist, wird nach der Hälfte der Spielzeit ein Tipp angezeigt sowie nach 4 Minuten ein zweiter. Jeder angezeigte Hinweis reduziert die Gesamtpunkte!&lt;/p&gt;');">
						<label for="wmhint">Hinweis:</label><span class="formw"><input type="checkbox" value="1" <?=($botConfig['b_wmhint'])?"checked='checked'":""?> name="wmhint" id="wmhint" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Gib hier die Wordmix-Wörter ein. Pro Zeile ein Begriff, es sind nur die 26 Buchstaben des Alphabets erlaubt!&lt;/p&gt;&lt;p&gt;Die minimale Wortlänge ist 6 Zeichen!&lt;/p&gt;');">
						<label for="wmwords">Wörter:</label><span class="formw"><textarea name="wmwords" rows="10" cols="30" id="wmwords" wrap="off"><?=$botConfig['b_wmwords'];?></textarea></span>
					</div>
					<div class="row">
						<span class="label">&nbsp;</span><span class="formw"><input type="submit" size="25" name="submit" id="submit" value="Absenden" /></span>
					</div>
					<p>&nbsp;</p>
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
