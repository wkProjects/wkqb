<?php

require_once 'includes/func.php';

function add_quotes($str) {
  return "'" . dbescape($str) . "'";
}
$bots = getRunningBots();

$r = dbquery("SELECT b_server,count(1) AS count FROM `bots` WHERE `b_id` IN (" . implode(",", array_map("add_quotes", $bots)) . ") GROUP BY `b_server`");

$servers = [];
while ($d = mysqli_fetch_array($r, MYSQLI_ASSOC)) {
  $servers[$d['b_server']] = $d["count"];
}

print_r($servers);
