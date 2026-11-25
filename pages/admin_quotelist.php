<?php include __DIR__ . '/_header_login.inc.php';
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
$botConfig=$db->fetch('SELECT `b_quotes` FROM `bots` WHERE `b_id`=?', [$botdata["id"]]);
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
	<div id="right-content">
		<h3>Spruchliste für <?=e($botdata["name"]);?></h3>
		<div class="part">
			<ol style="height:350px;overflow:scroll;">
				<?php
					$quotes=array_map("stripslashes",explode("\n",$botConfig['b_quotes']));
					foreach ($quotes AS $quote){
						echo '<li>'.e($quote).'</li>';
						echo "\n";
					}
				?>
			</ol>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include __DIR__ . '/_footer.inc.php'; ?>
