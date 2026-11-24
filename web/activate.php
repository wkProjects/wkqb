<?php
require("includes/func.php");
if (!$db->exists("SELECT `u_id` FROM `users` WHERE MD5(CONCAT_WS('%',`u_nick`,`u_mail`))=?", [$_GET['code']])){
	$content='<div class="error note">Der Code ist ungültig.</div>';
}else{
	$db->run("UPDATE `users` SET `u_active`=1 WHERE (MD5(CONCAT_WS('%',`u_nick`,`u_mail`))=?)", [$_GET['code']]);
	$content='<div class="success note">Deine Freischaltung war erfolgreich!</div>';
}
include("_header_nologin.inc.php");
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Was wollt ihr tun?</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/login">Login</a></li>
				<li><a href="/lostpw">Passwort vergessen</a></li>
				<li><a href="/register">Registrieren</a></li>
			</ul>        
		</div>
	</div>
	<div id="right-content">
		<h3>Freischaltung</h3>
		<div class="part">
			<?=$content;?>
		</div>          
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
