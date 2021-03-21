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
foreach ($runningBots as $bot){
	$r=dbquery("SELECT `b_version`,`b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_chatmaster` FROM `bots` WHERE `b_version`!='".BOTVERSION."' AND `b_id`='".$bot."'");
	$d=dbarray($r);
	if (dbrows($r) == 1){
		$a1=doBotLogout($bot,true);
		botlog($bot,"<span class='ok'>Bot ausgeloggt <small>(Neue Version)</small></span>");
		$chat=new Webkicks($d['b_cid'],$d['b_server'],$d['b_name'],decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw']), getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])));
		if ($chat->checkUser()!=0){
			$chat->sendeText("wkQB-Systemnachricht: Es ist eine neue Version verfügbar, starte neu...");
			$chat->sendeText("/exit");
			$login=doBotLogin($bot);
			if ($login){
				botlog($bot,"<span class='ok'>Prozess gestartet... <small>(Neue Version)</small></span>");
			}
		}
	}
}
$times['versioncheck'] = hrtime(true);

echo "Autostart...\n";
/* AUTOSTART */
$result=dbquery("SELECT `b_id`,`b_cid`,`b_server`,`b_name` FROM `bots` WHERE `b_autostart`=1");
while($d=dbarray($result)){
	if(!in_array($d['b_id'], $runningBots)) {
		$times['pre_login:' . $d['b_id']] = hrtime(true);
		$login = doBotLogin($d['b_id']);
		$times['post_login:' . $d['b_id']] = hrtime(true);
		if ($login === true){
			botlog($d['b_id'],"<span class='ok'>Prozess gestartet... <small>(Autostart)</small></span>");
		}elseif ($login == "wrongdata"){
			botlog($d['b_id'],"<span class='error'>Prozess wurde nicht gestartet! (Bot gekickt o.&auml;.) <small>(Autostart)</small></span>");
			dbquery("UPDATE `bots` SET `b_autostart`=0 WHERE `b_id`='".$d['b_id']."'");
		}
	}
}
$times['autostart'] = hrtime(true);

echo "Botstatus...\n";
/* CHECKER */
$fh=fopen("../../log/checker.log","a");
$ids=array();
$tempdouble=array();
$runningBots = getRunningBots();
foreach ($runningBots as $bot){
	$r=dbquery("SELECT `b_lastinput` FROM `bots` WHERE `b_id`='{$bot}' AND `b_restarting`=0");
	$d=dbarray($r);
	if ($d['b_lastinput'] < (time() - 240) && dbrows($r) == 1){
		$ids[]=$bot;
		botlog($bot,"<span class='error'>Bot ausgeloggt <small>(Stream gestoppt)</small></span>");
	}
	$tempdouble[]=$bot;
}
$times['status.stopped'] = hrtime(true);
$doubles = arrayDuplicate($tempdouble);
foreach ($doubles AS $double){
	botlog($double,"<span class='error'>Bot ausgeloggt <small>(Bot l&auml;uft doppelt)</small></span>");
	$ids[]=$double;
}
$times['status.multiple'] = hrtime(true);
$subjects=array_unique($ids);
foreach ($subjects as $id){
	$dbbots=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`='".$id."'");
	$d=dbarray($dbbots);
	fwrite($fh,strftime("[%a %b %d %H:%M:%S %Y]").' ID: '.$id.'; Server: server'.$d['b_server'].'; CID: '.$d['b_cid'].'; Bot: '.$d['b_name']."\n");
	$a1=doBotLogout($id,true);
	if (dbrows($dbbots)==1){
		$chat=new Webkicks($d['b_cid'],$d['b_server'],$d['b_name'],decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw']), getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])));
		if ($chat->checkUser()!=0){
			$a2=$chat->sendeText("wkQB-Systemnachricht: Laufzeitfehler, starte neu...");
			$a3=$chat->sendeText("/exit");
			$a4=doBotLogin($id);
			if ($a4){
				botlog($id,"<span class='ok'>Prozess gestartet... <small>(Checker)</small></span>");
			}
		}
	}
}
fclose($fh);
$times['status'] = hrtime(true);

echo "Quotes...\n";
/* SPRÜCHE & TO-KILL */
$runningBots = getRunningBots();
$time=time();
foreach ($runningBots as $bot){
	$result=dbquery("SELECT `b_cid`,`b_server`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_interval`,`b_hours`,`b_lastran`,`b_quotes`,`b_prefix`,`b_suffix`, `b_debug` FROM `bots` WHERE `b_id`='{$bot}'");
	$d=dbarray($result);
	$chat=new Webkicks($d['b_cid'],$d['b_server'],$d['b_name'],decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw']), getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])));
	if (date("i") == 0 || date("i") % 10 == 0){
		@file_get_contents("http://server{$d['b_server']}.webkicks.de/".strtolower($d['b_cid'])."/tok/".strtolower($d['b_name'])."/".$chat->sid."/");
                touch("../_to.txt");
	}
	$cron = new CronParser();
	$cron->calcLastRan($d['b_interval']." ".$d['b_hours']." * * *");
	$lastdue=$cron->getLastRanUnix();	/* Wann hätte der Cron das letzte Mal laufen müssen (Timestamp) */
	if ($lastdue <= $time && $lastdue >= $d['b_lastran'] && !empty($d['b_quotes'])){
		/* SPRUCH WÄHLEN */
		$quotes=explode("\n",$d['b_quotes']);
		$total=count($quotes);
		$num=mt_rand(0,count($quotes)-1);
		$spruch=($total==0)?"Ich habe doch noch keine Zitate :(":$quotes[$num];
		/*SPRUCH IST GEWÄHLT */

		/* REPLACER PARSEN */
		$prefix=preg_replace('/%this%/i','%1$d',$d['b_prefix']);
		$prefix=preg_replace('/%total%/i','%2$d',$prefix);
		$pre=sprintf($prefix,$num+1,$total);
		$suffix=preg_replace('/%this%/i','%1$d',$d['b_suffix']);
		$suffix=preg_replace('/%total%/i','%2$d',$suffix);
		$suf=sprintf($suffix,$num+1,$total);
		/* REPLACER PARSEN ENDE */
		//dbquery("INSERT INTO `quotelogs` (`bot`, `quote`) VALUES ('{$bot}', '".dbescape(str_replace("\\","",$pre." ".$spruch." ".$suf))."')");
		/* SPRUCH SENDEN */
		$chat->sendeText(trim(str_replace("\\","",$pre." ".$spruch." ".$suf)));
		/* SPRUCH IST GESENDET */

		dbquery("UPDATE `bots` SET `b_lastran`=$time,`b_lastquote`='".dbescape(str_replace("\\","",$pre." ".$spruch." ".$suf))."' WHERE `b_id`='{$bot}'"); #Eintragen, wann er zuletzt gesendet hat
	}
}
$times['quotes'] = hrtime(true);

echo "Calendar...\n";
/* Zeitgesteuerte Aktionen */
$runningBots = getRunningBots();
foreach ($runningBots as $bot){
	$newlasts = array();
	$result=dbquery("SELECT `b_cid`,`b_server`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_tactiontexts`,`b_tactiontimes`,`b_tactionlasts` FROM `bots` WHERE `b_id`='{$bot}'");
	$botConfig=dbarray($result);
	$tactionarray=array();
	if ($botConfig['b_tactiontexts'] != ""){
		$texts = explode("\n",trim($botConfig['b_tactiontexts']));
		$ctimes = explode("\n",trim($botConfig['b_tactiontimes']));
		$lasts = explode("\n",trim($botConfig['b_tactionlasts']));
		if (!(count($texts) == count($ctimes) && count($lasts) == count($lasts))){
			continue;
		}
		foreach ($texts AS $id => $text){
			$tactionarray[]=array($texts[$id],$ctimes[$id],$lasts[$id]);
		}
		$chat=new Webkicks($botConfig['b_cid'],$botConfig['b_server'],$botConfig['b_name'],decryptSodiumPw($botConfig['b_sodium_nonce'],$botConfig['b_sodium_pw']), getSid($botConfig['b_server'], $botConfig['b_cid'], $botConfig['b_name'], decryptSodiumPw($botConfig['b_sodium_nonce'],$botConfig['b_sodium_pw']))); #Chat-Objekt initialisieren
	}
	if (count($tactionarray)>0){
		foreach ($tactionarray as $taction){
			$timeparts = explode(" ",$taction[1]);
			$cron = new CronParser();
			$cron->calcLastRan($timeparts[0]." ".$timeparts[1]." ".$timeparts[2]." ".$timeparts[3]." ".$timeparts[4]);
			$lastdue=$cron->getLastRanUnix();	#Wann hätte der Cron das letzte Mal laufen müssen (Timestamp)
			if (count($timeparts) < 6) { echo $bot.PHP_EOL;}
			if ($lastdue <= time() && $lastdue >= intval($taction[2]) && (date("Y") == $timeparts[5] || $timeparts[5] == "*")){
				$message = preg_replace("/%time%/i",strftime("%H:%M"),$taction[0]);
				$chat->sendeText($message);
				$newlasts[]=time();
			}else{
				$newlasts[]=(!empty($taction[2]))?$taction[2]:0;
			}
			dbquery("UPDATE `bots` SET `b_tactionlasts`='".dbescape(trim(implode("\n",$newlasts)))."' WHERE `b_id`='{$bot}'");
		}
	}
}
$times['calendar'] = hrtime(true);



$times['total'] = hrtime(true);
foreach($times as $k => $v) {
  echo sprintf("%s: %.2f Sekunden", $k, ($v - $start) / 1e+9) . PHP_EOL;
}
