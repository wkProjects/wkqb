<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="cmds";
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
		$r=dbquery("SELECT `b_cmdsign` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
		$d=dbarray($r);
		foreach ($_POST["cmdname"] AS $key=>$value){
			if (empty($_POST['cmdname'][$key]) || empty($_POST['cmdout'][$key])){
				unset($_POST["cmdname"][$key]);
				unset($_POST["cmdout"][$key]);
				unset($_POST["cmdfluest"][$key]);
				unset($_POST["cmdlevel"][$key]);
			}else{
				$newcmds[]=strtolower(str_replace($d['b_cmdsign'],"",$_POST["cmdname"][$key]));
				$newouts[]=$_POST["cmdout"][$key];
				$newfluests[]=$_POST["cmdfluest"][$key];
				$newlevels[]=$_POST["cmdlevel"][$key];
			}
		}
		$update=dbquery("UPDATE `bots` SET `b_owncmds`='".dbescape(trim(implode("\n",$newcmds)))."',`b_cmdout`='".dbescape(trim(implode("\n",$newouts)))."',`b_cmdfluest`='".dbescape(trim(implode("\n",$newfluests)))."',`b_cmdlevel`='".dbescape(trim(implode("\n",$newlevels)))."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_cmdsign`,`b_owncmds`,`b_cmdout`,`b_cmdfluest`,`b_cmdlevel` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$cmdarray=array();
if ($botConfig['b_owncmds'] != ""){
	$owncmds = explode("\n",trim($botConfig['b_owncmds']));
	$cmdouts = explode("\n",$botConfig['b_cmdout']);
	$cmdfluests = explode("\n",$botConfig['b_cmdfluest']);
	$cmdlevels = explode("\n",$botConfig['b_cmdlevel']);
	foreach ($owncmds AS $id => $name){
		$cmdarray[]=array($name,$cmdouts[$id],$cmdfluests[$id],$cmdlevels[$id]);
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
		<h3>Eigene Befehle für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/cmds/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row">
						<span class="formw"><input class="formfield" type="text" name="cmdname[]" /> <input class="formfield" type="text" name="cmdout[]" /> <select name="cmdfluest[]"><option value="0">Keine Aktion beim Fl&uuml;stern</option><option value="1">Kann nur gefl&uuml;stert werden</option><option value="2">Beides m&ouml;glich</option></select> <select name="cmdlevel[]"><option value="0">Gast</option><option value="1">Registriert</option><option value="2">Mod</option><option value="3">Admin</option><option value="4">Master</option></select></span>
					</div>
					<?php
						$i=0;
						if (count($cmdarray)>0){
							foreach ($cmdarray as $scmd){
								$selected1 = ($cmdarray[$i][2] == 0)?'selected="selected"':'';
								$selected2 = ($cmdarray[$i][2] == 1)?'selected="selected"':'';
								$selected3 = ($cmdarray[$i][2] == 2)?'selected="selected"':'';
								$selected4 = ($cmdarray[$i][3] == 0)?'selected="selected"':'';
								$selected5 = ($cmdarray[$i][3] == 1)?'selected="selected"':'';
								$selected6 = ($cmdarray[$i][3] == 2)?'selected="selected"':'';
								$selected7 = ($cmdarray[$i][3] == 3)?'selected="selected"':'';
								$selected8 = ($cmdarray[$i][3] == 4)?'selected="selected"':'';
								echo '<div class="row"><span class="formw"><input class="formfield" type="text" name="cmdname[]" value="'.htmlentities($scmd[0]).'" /> <input class="formfield" type="text" name="cmdout[]" value="'.htmlentities($scmd[1],ENT_COMPAT | ENT_HTML401,"ISO-8859-1").'" /> <select name="cmdfluest[]"><option value="0" '.$selected1.'>Keine Aktion beim Fl&uuml;stern</option><option value="1" '.$selected2.'>Kann nur gefl&uuml;stert werden</option><option value="2" '.$selected3.'>Beides m&ouml;glich</option></select> <select name="cmdlevel[]"><option value="0" '.$selected4.'>Gast</option><option value="1" '.$selected5.'>Registriert</option><option value="2" '.$selected6.'>Mod</option><option value="3" '.$selected7.'>Admin</option><option value="4" '.$selected8.'>Master</option></select></span></div>';
								$i++;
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
			<p>Gebt ins erste Feld den Namen des Befehls ein, z.B. <code>image</code>. Ins zweite Feld muss die Ausgabe, in der folgende Platzhalter benutzt werden k&ouml;nnen:</p>
			<ul>
				<li>%USER% (Der Nutzer, der den Befehl gesendet hat)</li>
				<li>%TIME% (Der Zeitstempel, zu dem der Befehl gesendet wurde (z.B. 15:24)</li>
				<li>%RANDOM% (Eine Zufallszahl zwischen 0 und 1)</li>
				<li>%PARAM% (alles, was nach dem Befehl gesendet wurde, bei !image http://URL w&auml;re es http://URL, bei !test 1 3 4 wäre es 1 3 4)</li>
				<li>%NEW% (Jedes %NEW% entspricht einer neuen Chatzeile! Bei Bli%NEW%Bla%NEW%Blubb sendet der Bot also 3 Texte ab, einmal Bli, einmal Bla und einmal Blubb)</li>
			</ul>
			<p>Die letzten beiden Felder sollten selbsterkl&auml;rend sein!</p>
			<p>Um einen Befehl zu l&ouml;schen, l&ouml;scht einfach dessen Namen oder die Ausgabe ;-)</p>
			<p>HTML ist unbeschr&auml;nkt nutzbar, seid also vorsichtig, wem ihr welche Befehle freigebt!</p>
			<p>Außerdem sind zufällige Reaktionen möglich! Dazu werden die Texte, zwischen denen der Bot wählen soll, in einen Block geschrieben und mit der Variable %OR% getrennt:<br />
			<code><span style="color:#F00;">R{</span>Text1<span style="color:#F00;">%OR%</span>Text2<span style="color:#F00;">}/R</span></code>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
