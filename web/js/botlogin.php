<?php

session_start();

require("../includes/func.php");
$myBots = getOwnBots($_SESSION['u_id']);

if (!isset($myBots[$_GET['id']])){
	die("false");
}

$botdata = $myBots[$_GET['id']];

$login = doBotLogin($botdata["id"]);

if ($login === true){
	echo 'true';
	botLog($botdata["id"], "INFO", "Admin-Panel", "Bot gestartet.");
}elseif ($login == "wrongdata"){
	echo 'wrongdata';
	botLog($botdata["id"], "ERROR", "Admin-Panel", "Chat-Login fehlgeschlagen.");
}elseif ($login == "isloggedin"){
	echo 'isloggedin';
}else{
	echo 'false';
	botLog($botdata["id"], "ERROR", "Admin-Panel", "Unbekannter Fehler beim Start.");
}
