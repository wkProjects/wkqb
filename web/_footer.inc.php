<?php $r = dbquery("SELECT count(`b_id`) as anzahl FROM `bots`"); $d=dbarray($r); ?>
<?php $bots = getRunningBotsPerServer(); $outs = []; foreach ($bots as $server => $count) { $outs[] = "Server $server: $count"; } ?>
<div id="footer">
	&copy; 2011-<?=date("Y");?> by wkqb.de - <a href="/impressum">Impressum</a> - <a href="/datenschutz">Datenschutz & Cookies</a> - <a href="/nutzungsbedingungen">Nutzungsbedingungen</a>
	<div style="text-align:center;">Von den <?=$d['anzahl'];?> registrierten Bots laufen im Moment <span title="<?=implode(PHP_EOL, $outs);?>"><?=count(getRunningBots());?></span>!</div>
	<br />
	</div>
</div>
</div>
</body>
</html>
