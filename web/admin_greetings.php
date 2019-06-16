<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="greetings";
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
		foreach ($_POST["greetname"] AS $key=>$value){
			if (empty($value)){
				unset($_POST["greetname"][$key]);
				unset($_POST["greethello"][$key]);
				unset($_POST["greetwb"][$key]);
			}
		}
		foreach ($_POST["greetname"] AS $key => $value){
			$newgreets[]=$_POST["greetname"][$key];
		}
		foreach ($_POST["greethello"] AS $key => $value){
			if (empty($_POST['greethello'][$key])){
				$newhellos[]="EMPTY";
			}else{
				$newhellos[]=$_POST["greethello"][$key];
			}
		}	
		foreach ($_POST["greetwb"] AS $key => $value){
			if (empty($_POST['greetwb'][$key])){
				$newwbs[]="EMPTY";
			}else{
				$newwbs[]=$_POST["greetwb"][$key];
			}
		}
		if (count($newhellos) != count($newwbs) || count($newgreets) != count($newhellos)){
			$error.='<div class="error note">Ein Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
		$update=dbquery("UPDATE `bots` SET `b_greetname`='".dbescape(trim(html_entity_decode(implode("\n",$newgreets),ENT_QUOTES)))."',`b_greethello`='".dbescape(trim(html_entity_decode(implode("\n",$newhellos),ENT_QUOTES)))."',`b_greetwb`='".dbescape(trim(implode("\n",$newwbs)))."',`b_hitext`='".dbescape($_POST['hitext'])."',`b_wbtext`='".dbescape($_POST['wbtext'])."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_hitext`,`b_wbtext`,`b_greetname`,`b_greethello`,`b_greetwb` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$greetarray=array();
if ($botConfig['b_greetname'] != ""){
	$greetnames = explode("\n",trim($botConfig['b_greetname']));
	$greethellos = explode("\n",$botConfig['b_greethello']);
	$greetwbs = explode("\n",$botConfig['b_greetwb']);
	foreach ($greetnames AS $id => $name){
		if ($greethellos[$id]=="EMPTY"){$greethellos[$id]="";}
		if ($greetwbs[$id]=="EMPTY"){$greetwbs[$id]="";}
		$greetarray[]=array($name,$greethellos[$id],$greetwbs[$id]);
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
	<div id="right-content-forms">
		<h3>Begrüßungs-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/greetings/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;Was soll die Standard-Begrüßung sein?&lt;/p&gt;&lt;p&gt;Platzhalter:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%USER% - Wird durch den Usernamen ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="hitext">Standard-Begrüßung:</label><span class="formw"><input class="formfield" type="text" name="hitext" id="hitext" value="<?=$botConfig['b_hitext'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Was soll die Standard-\'Willkommen zurück\'-Nachricht sein?&lt;/p&gt;&lt;p&gt;Platzhalter:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%USER% - Wird durch den Usernamen ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="wbtext">Standard-WB:</label><span class="formw"><input class="formfield" type="text" name="wbtext" id="wbtext" value="<?=$botConfig['b_wbtext'];?>" /></span>
					</div>
					<fieldset>
						<legend onmouseover="showInfo('&lt;p&gt;Ins erste Feld kommt der Name des Users, ins zweite die Nachricht beim ersten Einloggen, ins dritte die Nachricht beim erneuten Einloggen.&lt;/p&gt;');">Besondere Begrüßungen</legend>
						<div class="row" onmouseover="showInfo('&lt;p&gt;Ins erste Feld kommt der Name des Users, ins zweite die Nachricht beim ersten Einloggen, ins dritte die Nachricht beim erneuten Einloggen.&lt;/p&gt;');">
							<span class="formw"><input class="formfield" type="text" name="greetname[]" /> <input class="formfield" type="text" name="greethello[]" /> <input class="formfield" type="text" name="greetwb[]" /></span>
						</div>
						<?php
							$i=0;
							if (count($greetarray)>0){
								foreach ($greetarray as $sgreet){
									echo '<div class="row"><span class="formw"><input class="formfield" type="text" name="greetname[]" value="'.htmlentities($sgreet[0],ENT_QUOTES).'" /> <input class="formfield" type="text" name="greethello[]" value="'.htmlentities($sgreet[1],ENT_QUOTES).'" /> <input class="formfield" type="text" name="greetwb[]" value="'.htmlentities($sgreet[2],ENT_QUOTES).'" /></span></div>';
									$i++;
								}
							}
						?>
					</fieldset>
					<input type="submit" size="25" name="submit" id="submit" value="Absenden" />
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
