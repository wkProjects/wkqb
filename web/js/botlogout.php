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
	botlog($botdata["id"],"<span class='ok'>Bot ausgeloggt <small>(Admin-Panel)</small></span>");
}elseif ($logout == "notloggedin"){
	echo 'notloggedin';
}else{
	echo 'false';
	botlog($botdata["id"],"<span class='error'>Bot nicht ausgeloggt (Unbek. Fehler) <small>(Admin-Panel)</small></span>");
}
?>
