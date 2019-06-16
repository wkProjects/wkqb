<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$tokenName="quotes";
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
		if ($_POST['interval'] == "" || $_POST['hours'] == ""){
			$error .= '<div class="error note">Du musst ein Intervall angeben!</div>';
		}
		if (!empty($error)){break;}
		$setsettings=dbquery("UPDATE `bots` SET 
		`b_interval`='".dbescape($_POST['interval'])."',
		`b_hours`='".dbescape($_POST['hours'])."',
		`b_quotes`='".dbescape($_POST['quotes'])."',
		`b_prefix`='".dbescape($_POST['prefix'])."',
		`b_suffix`='".dbescape($_POST['suffix'])."'
		WHERE `b_id`='".$botdata["id"]."'
		");
		if (!$setsettings){
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
		}else{
			$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
		}
	break;
}
$result = dbquery('SELECT `b_interval`,`b_hours`,`b_quotes`,`b_prefix`,`b_suffix` FROM `bots` WHERE `b_id`="'.$botdata["id"].'"');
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
		<h3>Spruch-Einstellungen für <?=$botdata["name"];?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/quotes/<?=$_GET['id'];?>">
					<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;In welchen Minuten soll der Bot seine Sprüche senden?&lt;/p&gt;&lt;p&gt;Die Syntax entspricht der von crontab (bis auf */5 o.ä.), bitte evtl. googlen.&lt;/p&gt;&lt;p&gt;Hier ein paar Kurzformen:&lt;/p&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,5,10,15,20,25,30,35,40,45,50,55\';return false;&quot;&gt;Alle 5 Minuten&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,10,20,30,40,50\';return false;&quot;&gt;Alle 10 Minuten&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,30\';return false;&quot;&gt;Jede halbe Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0\';return false;&quot;&gt;Nur um xx:00&lt;/a&gt;&lt;/div&gt;');">
						<label for="interval">Minuten:</label><span class="formw"><input class="formfield" type="text" name="interval" id="interval" value="<?=$botConfig['b_interval'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;In welchen Stunden soll der Bot seine Sprüche senden?&lt;/p&gt;&lt;p&gt;Die Syntax entspricht der von crontab (bis auf */5 o.ä.), bitte evtl. googlen.&lt;/p&gt;&lt;p&gt;Hier ein paar Kurzformen:&lt;/p&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'*\';return false;&quot;&gt;Jede Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'0,2,4,6,8,10,12,14,16,18,20,22\';return false;&quot;&gt;In jeder 2. Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'8-16\';return false;&quot;&gt;Zwischen 8:00 und 16:59 Uhr&lt;/a&gt;&lt;/div&gt;');">
						<label for="hours">Stunden:</label><span class="formw"><input class="formfield" type="text" name="hours" id="hours" value="<?=$botConfig['b_hours'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welcher Text soll bei allen Sprüchen vor dem Spruch stehen?&lt;/p&gt;&lt;p&gt;Variablen:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%THIS% - wird durch die Nummer des aktuellen Spruchs ersetzt&lt;/li&gt;&lt;li&gt;%TOTAL% - wird durch die Anzahl der Sprüche ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="prefix">Präfix:</label><span class="formw"><input class="formfield" type="text" name="prefix" id="prefix" value="<?=$botConfig['b_prefix'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welcher Text soll bei allen Sprüchen nach dem Spruch stehen?&lt;/p&gt;&lt;p&gt;Variablen:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%THIS% - wird durch die Nummer des aktuellen Spruchs ersetzt&lt;/li&gt;&lt;li&gt;%TOTAL% - wird durch die Anzahl der Sprüche ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="suffix">Suffix:</label><span class="formw"><input class="formfield" type="text" name="suffix" id="suffix" value="<?=$botConfig['b_suffix'];?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Gib hier die Sprüche ein, wobei jede Zeile einem Spruch entspricht.&lt;/p&gt;');">
						<label for="quotes">Sprüche:</label><span class="formw"><textarea name="quotes" rows="10" cols="70" id="quotes" wrap="off"><?=$botConfig['b_quotes'];?></textarea></span>
					</div>
					<hr />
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
