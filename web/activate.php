<?php
require("includes/func.php");
$result_user=dbquery("SELECT `u_id` FROM `users` WHERE MD5(CONCAT_WS('%',`u_nick`,`u_mail`))='".dbescape($_GET['code'])."'");
if (dbrows($result_user)!=1){
	$content='<div class="error note">Der Code ist ungültig.</div>';
}else{
	$active=dbquery("UPDATE `users` SET `u_active`=1 WHERE (MD5(CONCAT_WS('%',`u_nick`,`u_mail`))='".$_GET['code']."')");
	if ($active){
		$content='<div class="success note">Deine Freischaltung war erfolgreich!</div>';
	}else{
		$content='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
	}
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
