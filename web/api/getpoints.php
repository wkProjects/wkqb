<?php
include("../includes/func.php");
if (strlen($_GET['b_id']) != 10 || preg_match("/[^a-f0-9]/",$_GET['b_id'])){
    die();
}
$result = dbquery("SELECT `b_points` FROM `bots` WHERE `b_id` = '".dbescape($_GET['b_id'])."'");
$data = dbarray($result);
echo $data['b_points'];
?>
