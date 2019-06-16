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
	botlog($botdata["id"],"<span class='ok'>Prozess gestartet... <small>(Admin-Panel)</small></span>");
}elseif ($login == "wrongdatazz"){
	echo 'wrongdata';
	botlog($botdata["id"],"<span class='error'>Prozess wurde nicht gestartet! (Bot gekickt o.&auml;.) <small>(Admin-Panel)</small></span>");
}elseif ($login == "isloggedin"){
	echo 'isloggedin';
}else{
	echo 'false';
	botlog($botdata["id"],"<span class='error'>Prozess wurde nicht gestartet! (Unbek. Fehler) <small>(Admin-Panel)</small></span>");
}

?>
