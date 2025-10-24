<pre>
<?php
$times = [];
$start = hrtime(true);
if (date("H") == "04" && date("i") >= 25 && date("i") < 35){ die(); }
require("../includes/func.php");
require("../includes/CronParser.php");
echo "Getting Bots...\n";
$runningBots = getRunningBots();

echo "Checking Versions...\n";
/* VERSIONSCHECK */
/*
foreach ($runningBots as $id => $bot){
	$r=dbquery("SELECT `b_version`,`b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_chatmaster` FROM `bots` WHERE `b_version`!='".BOTVERSION."' AND `b_id`='".$id."'");
	$d=dbarray($r);
	if (dbrows($r) == 1){
		$a1=doBotLogout($id);
		botLog($id, "INFO", "Versionscheck", "Bot ausgeloggt.");
		$chat=new Webkicks($d['b_cid'],$d['b_server'],$d['b_name'],decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw']), getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])));
		if ($chat->checkUser()!=0){
			$chat->sendeText("wkQB-Systemnachricht: Es ist eine neue Version verf?gbar, starte neu...");
			doBotLogout($id);
			$login=doBotLogin($id);
			if ($login){
				botLog($id, "INFO", "Versionscheck", "Bot gestartet.");
			}
		}
	}
}
*/
$times['versioncheck'] = hrtime(true);

echo "Autostart...\n";
/* AUTOSTART */
$result=dbquery("SELECT `b_id`,`b_cid`,`b_server`,`b_name` FROM `bots` WHERE `b_autostart`=1");
$startedBots = 0;
while($d=dbarray($result)){
	if(!array_key_exists($d['b_id'], $runningBots)) {
		$login = doBotLogin($d['b_id']);
		if ($login === true){
			botLog($d['b_id'], "INFO", "Autostart", "Bot gestartet.");
			$startedBots++;
		}elseif ($login === "wrongdata"){
			botLog($d['b_id'], "ERROR", "Autostart", "Chat-Login fehlgeschlagen.");
			dbquery("UPDATE `bots` SET `b_autostart`=0 WHERE `b_id`='".$d['b_id']."'");
		} else {
			botLog($d['b_id'], "ERROR", "Autostart", "Unbekannter Fehler beim Start.");
		}
	}
	if ($startedBots >= 10) {
		break;
	}
}
$times['autostart'] = hrtime(true);

/* FAIL DETECTION */
echo "Detect failing Bots...\n";
$failingBots = []; //getFailingBots();
foreach ($failingBots as $bot) {
	dbquery("UPDATE `bots` SET `b_autostart`=0 WHERE `b_id`='{$bot}'");
	botLog($bot, "ERROR", "Statusprüfung", "Bot konnte nicht erfolgreich starten.");
	doBotLogout($bot);
}
$times['fail_detection'] = hrtime(true);


echo "Cleaning Logs...\n";
dbquery("DELETE FROM system_logs WHERE timestamp < CURRENT_DATE() - INTERVAL 30 DAY");

$times['total'] = hrtime(true);
foreach($times as $k => $v) {
  echo sprintf("%s: %.2f Sekunden", $k, ($v - $start) / 1e+9) . PHP_EOL;
}
?>
</pre>
