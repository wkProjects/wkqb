<?php
session_start();
require("../includes/func.php");
$myBots = getOwnBots($_SESSION['u_id']);
if (!isset($myBots[$_GET['id']])){
	die("false");
}
$botdata = $myBots[$_GET['id']];
$logout = doBotLogout($botdata["id"]);
if ($logout === true){
	echo 'true';
	botLog($botdata["id"], "INFO", "Admin-Panel", "Bot ausgeloggt.");
}elseif ($logout == "notloggedin"){
	echo 'notloggedin';
}else{
	echo 'false';
	botLog($botdata["id"], "ERROR", "Admin-Panel", "Unbekannter Fehler beim Ausloggen");
}
?>
