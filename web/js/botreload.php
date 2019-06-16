<?php
session_start();
require("../includes/func.php");
$myBots = getOwnBots($_SESSION['u_id']);
if (!isset($myBots[$_GET['id']])){
	die("false");
}
$botdata = $myBots[$_GET['id']];
$reload = doBotReload($botdata["id"]);
if ($reload === true){
	echo 'true';
	doBotSay($botdata["id"],"Die Einstellungen wurden neu geladen!");
}elseif ($reload == "notloggedin"){
	echo 'notloggedin';
}else{
	echo 'false';
}
?>
