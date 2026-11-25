<?php include __DIR__ . '/_header_login.inc.php';
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];

$logs = $db->fetchAll("SELECT `timestamp`, `level`, `logger`, `message` FROM `system_logs` WHERE `bot`=? ORDER BY `timestamp` DESC", [$botdata["id"]]);

?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Einstellungen</h3>
		<div class="navi">
			<ul id="sidebar">
				<?php
				$navitems = createSubNav($myID,$_GET['id']);
				foreach ($navitems AS $linkname => $linkaddr){
					echo '<li><a href="'.e($linkaddr).'">'.e($linkname).'</a></li>';
				}
				?>
			</ul>
			<?php include __DIR__ . '/_buttons.inc.php'; ?>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Log für <?=e($botdata["name"]);?></h3>
		<div class="part">
			<div class="formwrapper">
				<table>
					<tr>
						<th>Uhrzeit</th>
						<th>Level</th>
						<th>Quelle</th>
						<th>Nachricht</th>
					</tr>
					<?php foreach($logs as $log): ?>
					<tr class="logging-<?=e(strtolower($log['level']));?>">
						<td><time><?=e($log['timestamp']);?></time></td>
						<td><?=e($log['level']);?></td>
						<td><?=e($log['logger']);?></td>
						<td><?=e($log['message']);?></td>
					</tr>
				<?php endforeach; ?>
				</table>
			</div>
		</div>
	</div>
	<div id="right-sidebar">
		<h3 class="headline">Info</h3>
		<div class="part" id="infobox">
			<p>Hier kannst du die Systemlogs deines Bots sehen!</p>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include __DIR__ . '/_footer.inc.php'; ?>
