<?php
$times = [];
$start = hrtime(true);
if (date("H") == "04" && date("i") >= 25 && date("i") < 35){ die(); }
require("../includes/func.php");
require("../includes/CronParser.php");
echo "Getting Bots...\n";
$runningBots = getRunningBots();

echo "Calendar...\n";
$runningBots = getRunningBots();
foreach ($runningBots as $id => $bot){
	var_dump($id);
	if ($id != "e80cc694a5") {
		continue;
	}
	$newlasts = [];
	$result=dbquery("SELECT `b_cid`,`b_server`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_tactiontexts`,`b_tactiontimes`,`b_tactionlasts` FROM `bots` WHERE `b_id`='".dbescape($id)."'");
	$botConfig=dbarray($result);
	$tactionarray=array();
	if ($botConfig['b_tactiontexts'] != ""){
		$texts = explode("\n",trim($botConfig['b_tactiontexts']));
		$ctimes = explode("\n",trim($botConfig['b_tactiontimes']));
		$lasts = explode("\n",trim($botConfig['b_tactionlasts']));
		if (!(count($texts) == count($ctimes) && count($ctimes) == count($lasts))){
			continue;
		}
		foreach ($texts AS $tid => $text){
			$tactionarray[]=array($texts[$tid],$ctimes[$tid],$lasts[$tid]);
		}
		var_dump($tactionarray);
		$chat=new Webkicks($botConfig['b_cid'],$botConfig['b_server'],$botConfig['b_name'],decryptSodiumPw($botConfig['b_sodium_nonce'],$botConfig['b_sodium_pw']), getSid($botConfig['b_server'], $botConfig['b_cid'], $botConfig['b_name'], decryptSodiumPw($botConfig['b_sodium_nonce'],$botConfig['b_sodium_pw']))); #Chat-Objekt initialisieren
	}
	if (count($tactionarray)>0){
		foreach ($tactionarray as $taction){
			$timeparts = explode(" ",$taction[1]);
			$cron = new CronParser();
			$cron->calcLastRan($timeparts[0]." ".$timeparts[1]." ".$timeparts[2]." ".$timeparts[3]." ".$timeparts[4]);
			$lastdue=$cron->getLastRanUnix();	#Wann hätte der Cron das letzte Mal laufen müssen (Timestamp)
			if ($lastdue <= time() && $lastdue >= intval($taction[2]) && (date("Y") == $timeparts[5] || $timeparts[5] == "*")){
				$message = preg_replace("/%time%/i",strftime("%H:%M"),$taction[0]);
				//$chat->sendeText($message);
				$newlasts[]=time();
			}else{
				$newlasts[]=(!empty($taction[2]))?$taction[2]:0;
			}
		}
		var_dump($newlasts);
		var_dump(dbescape(trim(implode("\n",$newlasts))));
		var_dump("UPDATE `bots` SET `b_tactionlasts`='".dbescape(trim(implode("\n",$newlasts)))."' WHERE `b_id`='".dbescape($id)."'");
		//dbquery("UPDATE `bots` SET `b_tactionlasts`='".dbescape(trim(implode("\n",$newlasts)))."' WHERE `b_id`='".dbescape($id)."'");
	}
}
$times['calendar'] = hrtime(true);


$times['total'] = hrtime(true);
foreach($times as $k => $v) {
  echo sprintf("%s: %.2f Sekunden", $k, ($v - $start) / 1e+9) . PHP_EOL;
}
