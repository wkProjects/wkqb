<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="polls";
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
		$r=dbquery("SELECT `b_polltitles`,`b_polloptions`,`b_pollvotes` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
		$botConfig=dbarray($r);
		$pollarray=array();
		if ($botConfig['b_polltitles'] != ""){
			$polltitles = explode("\n",trim($botConfig['b_polltitles']));
			$polloptions = explode("\n",trim($botConfig['b_polloptions']));
			$pollvotes = explode("\n",trim($botConfig['b_pollvotes']));
			$pollarray=array($polltitles,$polloptions,$pollvotes);
		}
		unset($_POST['idontcare']);
		unset($_POST['ireallydontcare']);
		$newpolltitle=$_POST['newpolltitle'];
		for ($i = 0; $i < count($_POST['poll']);$i++){
			if (trim($_POST['poll'][$i])==trim($pollarray[0][$i])){
				$newpolldata[]=array($pollarray[0][$i],$pollarray[1][$i],$pollarray[2][$i]);
			}
		}
		if (!empty($newpolltitle) && !empty($_POST['newpolloptions'])){
			$newpollstr = $newpolltitle."\n";
			$newoptionstr = trim(str_replace(array("\r\n", "\r", "\n", "\t"),"%SEP%",$_POST['newpolloptions']))."\n";
			$newvotestr = "NONE\n";
		}	
		foreach (array_reverse($newpolldata) AS $newpoll){
			$newpollstr .= $newpoll[0]."\n";
			$newoptionstr .=  trim(str_replace(array("\r\n", "\r", "\n", "\t"),"%SEP%",$newpoll[1]))."\n";
			$newvotestr .= $newpoll[2]."\n";
		}
		$update=dbquery("UPDATE `bots` SET `b_polltitles`='".dbescape(trim($newpollstr))."',`b_polloptions`='".dbescape(trim($newoptionstr))."',`b_pollvotes`='".dbescape(trim($newvotestr))."' WHERE `b_id`='".$botdata["id"]."'");
		if ($update){
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
			break;
		}else{	
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}
	break;
}
$r=dbquery("SELECT `b_polltitles`,`b_polloptions`,`b_pollvotes`,`b_cmdsign` FROM `bots` WHERE `b_id`='".$botdata["id"]."'");
$botConfig=dbarray($r);
$pollarray=array();
if ($botConfig['b_polltitles'] != ""){
	$polltitles = explode("\n",trim($botConfig['b_polltitles']));
	$polloptions = explode("\n",trim($botConfig['b_polloptions']));
	$pollvotes = explode("\n",trim($botConfig['b_pollvotes']));
	foreach ($polltitles AS $id => $name){
		$pollarray[]=array(trim($polltitles[$id]),trim($polloptions[$id]),trim($pollvotes[$id]));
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
		<h3>Umfragen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/polls/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row">
						<span class="formw"><input class="formfield top" type="text" name="newpolltitle" /> <textarea rows="3" cols="35" name="newpolloptions"></textarea></span>
					</div>
					<?php 
						$i=0;
						if (count($pollarray)>0){
							foreach ($pollarray as $pollentry){
								$votestr="";
								$totalvotes = array();
								$pollvotes = explode("|",$pollentry[2]);
								$polloptionstr = str_replace("%SEP%","\n",$pollentry[1]);
								$polloptions = explode("\n",$polloptionstr);
								foreach ($pollvotes as $pollvote){
									list($voter,$option) = explode(":",$pollvote);
									$totalvotes[$option - 1] += 1;
								}
								foreach ($polloptions as $key=>$option){
									$littlehelper = (empty($totalvotes[$key]))?0:$totalvotes[$key];
									$percent = (count($pollvotes)==0)?0:($littlehelper / count($pollvotes))*100;
									$votestr .= '"'.trim($polloptions[$key]).'" => '.$littlehelper.' Stimmen ('.round($percent,2).'%)';
									$votestr .= "\n";
								}
								$votestr = trim($votestr);
								if ($totalvotes[-1]){
									$votestr = 'Keine Stimmen bisher!';
								}
								echo '<div class="row"><span class="formw"><input class="formfield top" type="text" name="poll[]" value="'.$pollentry[0].'" /> <textarea rows="3" cols="35" name="idontcare[]" readonly="readonly" wrap="off">'.$polloptionstr.'</textarea> <textarea rows="3" cols="35" name="ireallydontcare[]" readonly="readonly" wrap="off">'.$votestr.'</textarea></span></div>';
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
			<p>In das erste Textfeld gebt ihr den Titel der Umfrage ein, in das zweite, größere, Textfeld kommen die Antwortmöglichkeiten, wobei pro Zeile eine Antwortmöglichkeit eingegeben werden muss.</p>
			<p style="font-weight:bold;color:#F00;">Achtung: Ändert ihr den Titel einer vorhandenen Umfrage, wird diese Umfrage GELÖSCHT! Dies dient einfach der Verhinderung der Manipulation von Ergebnissen.</p>
			<p>Bei den vorhanden Umfragen stehen im 3. Textfeld die Ergebnisse.</p>
			<p>Im Chat müsst ihr den Befehl "<?=$botConfig["b_cmdsign"];?>umfrage" benutzen, alles weitere erklärt euch dann der Bot ;-)</p>
		</div>          
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
