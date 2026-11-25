<pre>
<?php
$times = [];
$start = hrtime(true);
if (date("H") == "04" && date("i") >= 25 && date("i") < 35){ die(); }
echo "Supervising Bots...\n";
/* start, restart after crashes and evictions, migrate Deployments; see Wkqb\Bot\BotController::supervise() */
foreach ($botController->supervise(new DateTimeImmutable()) as $line) {
	echo $line, "\n";
}
$times['supervise'] = hrtime(true);

echo "Cleaning Logs...\n";
$db->run("DELETE FROM system_logs WHERE timestamp < CURRENT_DATE() - INTERVAL 30 DAY");

$times['total'] = hrtime(true);
foreach($times as $k => $v) {
  echo sprintf("%s: %.2f Sekunden", $k, ($v - $start) / 1e+9) . PHP_EOL;
}
?>
</pre>
