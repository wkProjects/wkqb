<?php



die();



$times = [];
$start = hrtime(true);
if (date("H") == "04" && date("i") >= 25 && date("i") < 35){ die(); }
require("../includes/func.php");
require("../includes/CronParser.php");
echo "Getting Bots...\n";
$runningBots = getRunningBots();

foreach ($runningBots as $id => $bot){
	$r=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`='".dbescape($id)."'");
	$d=dbarray($r);
	if (dbrows($r) == 1){
		$url = 'https://server' . $d['b_server'] . '.webkicks.de/' . $d['b_cid'] . '/tok/' . strtolower($d['b_name']) . '/' . getSid($d['b_server'], $d['b_cid'], $d['b_name'], decryptSodiumPw($d['b_sodium_nonce'],$d['b_sodium_pw'])) . '/' . (time() * 1000);
		@file_get_contents($url);
	}
}
