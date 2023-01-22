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
foreach ($runningBots as $id => $bot){
	$r=dbquery("SELECT `b_version`,`b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_chatmaster` FROM `bots` WHERE `b_version`!='".BOTVERSION."' AND `b_id`='".$id."'");
	$d=dbarray($r);
	if (dbrows($r) == 1){
		$a1=doBotLogout($id);
		botlog($id,"<span class='ok'>Bot ausgeloggt <small>(Neue Version)</small></span>");
		$chat=new Webkicks($d['b_cid'],$d['b_server'],$d['b_name'],decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw']), getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])));
		if ($chat->checkUser()!=0){
			$chat->sendeText("wkQB-Systemnachricht: Es ist eine neue Version verfügbar, starte neu...");
			doBotLogout($id);
			$login=doBotLogin($id);
			if ($login){
				botlog($id,"<span class='ok'>Prozess gestartet... <small>(Neue Version)</small></span>");
			}
		}
	}
}
$times['versioncheck'] = hrtime(true);

echo "Autostart...\n";
/* AUTOSTART */
$result=dbquery("SELECT `b_id`,`b_cid`,`b_server`,`b_name` FROM `bots` WHERE `b_autostart`=1");
$startedBots = 0;
while($d=dbarray($result)){
	if(!in_array($d['b_id'], $runningBots)) {
		$times['pre_login:' . $d['b_id']] = hrtime(true);
		$login = doBotLogin($d['b_id']);
		$times['post_login:' . $d['b_id']] = hrtime(true);
		if ($login === true){
			botlog($d['b_id'],"<span class='ok'>Prozess gestartet... <small>(Autostart)</small></span>");
			$startedBots++;
		}elseif ($login == "wrongdata"){
			botlog($d['b_id'],"<span class='error'>Prozess wurde nicht gestartet! (Bot gekickt o.&auml;.) <small>(Autostart)</small></span>");
			dbquery("UPDATE `bots` SET `b_autostart`=0 WHERE `b_id`='".$d['b_id']."'");
		} else {
			botlog($d['b_id'], "<span class='error'>Prozess wurde nicht gestartet! ({$login}) <small>(Autostart)</small></span>");
		}
	}
	if ($startedBots >= 10) {
		break;
	}
}
$times['autostart'] = hrtime(true);

/* FAIL DETECTION */
echo "Detect failing Bots...\n";
$failingBots = getFailingBots();
foreach ($failingBots as $bot) {
	echo "Failing Bot: {$bot}";
	dbquery("UPDATE `bots` SET `b_autostart`=0 WHERE `b_id`='{$bot}'");
	botlog($bot, "<span class='error'>Bot konnte nicht erfolgreich starten! <small>(Fail Detection)</small></span>");
	doBotLogout($bot);
}

$times['fail_detection'] = hrtime(true);
$times['total'] = hrtime(true);
foreach($times as $k => $v) {
  echo sprintf("%s: %.2f Sekunden", $k, ($v - $start) / 1e+9) . PHP_EOL;
}
