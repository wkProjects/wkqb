<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];

$query = $dblink->prepare("SELECT `timestamp`, `level`, `logger`, `message` FROM `system_logs` WHERE `bot`=? ORDER BY `timestamp` DESC");

$query->bind_param('s', $botdata["id"]);
$query->execute();
$result = $query->get_result();

?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Einstellungen</h3>
		<div class="navi">
			<ul id="sidebar">
				<?php
				$navitems = createSubNav($myID,$_GET['id']);
				foreach ($navitems AS $linkname => $linkaddr){
					echo '<li><a href="'.$linkaddr.'">'.$linkname.'</a></li>';
				}
				?>
			</ul>
			<?php include('_buttons.inc.php'); ?>
		</div>
	</div>
	<div id="right-content-forms">
		<h3>Log für <?=$botdata["name"];?></h3>
		<div class="part">
			<div class="formwrapper">
				<table>
					<tr>
						<th>Uhrzeit</th>
						<th>Level</th>
						<th>Quelle</th>
						<th>Nachricht</th>
					</tr>
					<?php while($log = $result->fetch_assoc()): ?>
					<tr class="logging-<?=strtolower($log['level'])?>">
						<td><time><?=$log['timestamp']?></time></td>
						<td><?=$log['level']?></td>
						<td><?=$log['logger']?></td>
						<td><?=$log['message']?></td>
					</tr>
				<?php endwhile; ?>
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
<?php include("_footer.inc.php"); ?>
