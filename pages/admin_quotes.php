<?php include __DIR__ . '/_header_login.inc.php';
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
switch (count($_POST)){
        case 0:
        break;
        default:
                $error = "";
		$interval = \Wkqb\Bot\CronExpression::normalizeField(is_string($_POST['interval'] ?? null) ? $_POST['interval'] : '');
		$hours = \Wkqb\Bot\CronExpression::normalizeField(is_string($_POST['hours'] ?? null) ? $_POST['hours'] : '');
		if ($interval === '' || $hours === ''){
			$error .= '<div class="error note">Du musst ein Intervall angeben!</div>';
		}elseif (!\Wkqb\Bot\CronExpression::isValid("{$interval} {$hours} * * *")){
			$error .= '<div class="error note">Die Zeitangabe ist ungültig! Erlaubt sind Zahlen (Minuten 0-59, Stunden 0-23), Listen wie 0,30, Bereiche wie 8-16 und Schritte wie */5.</div>';
		}
		if (!empty($error)){break;}
		$db->run("UPDATE `bots` SET 
		`b_interval`=?,
		`b_hours`=?,
		`b_quotes`=?,
		`b_prefix`=?,
		`b_suffix`=?
		WHERE `b_id`=?
		", [$interval, $hours, $_POST['quotes'], $_POST['prefix'], $_POST['suffix'], $botdata["id"]]);
		$error.='<div class="success note">Die Einstellungen wurden gespeichert!</div>';
	break;
}
$botConfig=$db->fetch('SELECT `b_interval`,`b_hours`,`b_quotes`,`b_prefix`,`b_suffix` FROM `bots` WHERE `b_id`=?', [$botdata["id"]]);
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Einstellungen</h3>
		<div class="navi">
			<ul id="sidebar">
				<?php
				$navitems = createSubNav($myID,$_GET['id']);
				foreach ($navitems AS $linkname => $linkaddr){
					echo '<li><a href="'.e($linkaddr).'">'.e($linkname).'</a></li>';
				}
				?>
			</ul>
                        <?php include __DIR__ . '/_buttons.inc.php'; ?>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Spruch-Einstellungen für <?=e($botdata["name"]);?></h3>
		<div class="part">
			<?=$error;?>
			<div class="formwrapper">
				<form method="post" action="/admin/quotes/<?=e($_GET['id']);?>">
					<input type="hidden" name="token" value="<?=\Wkqb\Session::csrfToken();?>" />
					<div class="row" onmouseover="showInfo('&lt;p&gt;In welchen Minuten soll der Bot seine Sprüche senden?&lt;/p&gt;&lt;p&gt;Die Syntax entspricht der von crontab, z.B. */5 für jede fünfte Minute.&lt;/p&gt;&lt;p&gt;Hier ein paar Kurzformen:&lt;/p&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,5,10,15,20,25,30,35,40,45,50,55\';return false;&quot;&gt;Alle 5 Minuten&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,10,20,30,40,50\';return false;&quot;&gt;Alle 10 Minuten&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0,30\';return false;&quot;&gt;Jede halbe Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'interval\').value=\'0\';return false;&quot;&gt;Nur um xx:00&lt;/a&gt;&lt;/div&gt;');">
						<label for="interval">Minuten:</label><span class="formw"><input class="formfield" type="text" name="interval" id="interval" value="<?=e($botConfig['b_interval']);?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;In welchen Stunden soll der Bot seine Sprüche senden?&lt;/p&gt;&lt;p&gt;Die Syntax entspricht der von crontab, z.B. */2 für jede zweite Stunde.&lt;/p&gt;&lt;p&gt;Hier ein paar Kurzformen:&lt;/p&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'*\';return false;&quot;&gt;Jede Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'0,2,4,6,8,10,12,14,16,18,20,22\';return false;&quot;&gt;In jeder 2. Stunde&lt;/a&gt;&lt;/div&gt;&lt;div&gt;&lt;a href=&quot;#&quot; onclick=&quot;document.getElementById(\'hours\').value=\'8-16\';return false;&quot;&gt;Zwischen 8:00 und 16:59 Uhr&lt;/a&gt;&lt;/div&gt;');">
						<label for="hours">Stunden:</label><span class="formw"><input class="formfield" type="text" name="hours" id="hours" value="<?=e($botConfig['b_hours']);?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welcher Text soll bei allen Sprüchen vor dem Spruch stehen?&lt;/p&gt;&lt;p&gt;Variablen:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%THIS% - wird durch die Nummer des aktuellen Spruchs ersetzt&lt;/li&gt;&lt;li&gt;%TOTAL% - wird durch die Anzahl der Sprüche ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="prefix">Präfix:</label><span class="formw"><input class="formfield" type="text" name="prefix" id="prefix" value="<?=e($botConfig['b_prefix']);?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Welcher Text soll bei allen Sprüchen nach dem Spruch stehen?&lt;/p&gt;&lt;p&gt;Variablen:&lt;/p&gt;&lt;ul&gt;&lt;li&gt;%THIS% - wird durch die Nummer des aktuellen Spruchs ersetzt&lt;/li&gt;&lt;li&gt;%TOTAL% - wird durch die Anzahl der Sprüche ersetzt&lt;/li&gt;&lt;/ul&gt;');">
						<label for="suffix">Suffix:</label><span class="formw"><input class="formfield" type="text" name="suffix" id="suffix" value="<?=e($botConfig['b_suffix']);?>" /></span>
					</div>
					<div class="row" onmouseover="showInfo('&lt;p&gt;Gib hier die Sprüche ein, wobei jede Zeile einem Spruch entspricht.&lt;/p&gt;');">
						<label for="quotes">Sprüche:</label><span class="formw"><textarea name="quotes" rows="10" cols="70" id="quotes" wrap="off"><?=e($botConfig['b_quotes']);?></textarea></span>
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
<?php include __DIR__ . '/_footer.inc.php'; ?>
