<?php include("_header_login.inc.php");
$tokenName="delete";
$tokenCorrect = @(strlen($_POST["token"]) > 0 && $_SESSION["token_$tokenName"] != $_POST["token"]);
$_SESSION["token_$tokenName"] = hash('sha256', uniqid());
switch (count($_POST)){
	case 0:
        break;
        default:
                $error = "";
                if ($tokenCorrect){
                        $error .= '<div class="error note">Ein Fehler ist aufgetreten, bitte versuche es erneut</div>';
                        break;
                }
		$bmaster = dbquery("SELECT `b_name` FROM `bots` WHERE `b_master`='$myID'");
		if (dbrows($bmaster)>0){
			$error.='<div class="note error">Du bist noch Master von mind. einem Bot! Du musst ihn entweder abgeben oder löschen.</div>';
			break;
		}
		$remuser=dbquery("DELETE FROM `users` WHERE `u_id`='$myID'");
		$rembots=dbquery("DELETE FROM `user_bots` WHERE `u_id`='$myID'");
		if (!$rembots || !$remuser){
			$error.='<div class="note error">Ein Datenbankfehler ist aufgetreten!</div>';
		}else{
			redirect("/logout");
		}
	break;
}
?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Start</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/admin/addbot">Bot hinzufügen</a></li>
				<li><a href="/changedata">Meine Daten</a></li>
				<li><a href="/logout">Logout</a></li>
				<li class="spacer"></li>
				<li><a href="/delete">Account löschen</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3>Account löschen</h3>
		<div class="part">
			<?=$error;?>
			<p>Bitte beachte: Eine Löschung kann nicht rückgängig gemacht werden! Bitte achte auch darauf, dass die von dir kontrollierten Bots NICHT gelöscht werden! Solltest du noch Master eines Bots sein, musst du den Bot entweder abgeben oder löschen.</p>
			<form method="post" action="/delete">
				<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
				<input type="submit" name="submit" value="Ja, ich möchte mich löschen" />
			</form>
		</div>
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
