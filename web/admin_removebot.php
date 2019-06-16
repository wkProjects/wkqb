<?php include("_header_login.inc.php");
$myBots = getOwnBots($myID);
if (!isset($myBots[$_GET['id']])){
	redirect("/admin/start");
}
$botdata = $myBots[$_GET['id']];
if ($botdata["master"]==$myID){
	redirect("/admin/start");
}
$tokenName="removebot";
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
		$rembot=dbquery("DELETE FROM `user_bots` WHERE `b_id`='".$botdata["id"]."' AND `u_id`='$myID'");
		if (!$rembot){
			$error.='<div class="error note">Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!</div>';
			break;
		}else{
			redirect("/admin/start");
		}
	break;
}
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
			<div class="centertext">Chat: <?=$botdata["cid"];?> auf server<?=$botdata["server"];?></div>
			<div class="centertext"><button type="button" id="loginbutton" onclick="botlogin(<?=$_GET['id'];?>);return false;"><span style="color:#080;font-weight:bold;">Login</span></button> <button type="button" id="reloadbutton" onclick="botreload(<?=$_GET['id'];?>);return false;"><span style="color:#880;font-weight:bold;">Reload</span></button> <button type="button" id="logoutbutton" onclick="botlogout(<?=$_GET['id'];?>);return false;"><span style="color:#800;font-weight:bold;">Logout</span></button></div>
			<div id="actionstatus" style="display:none;"></div>
		</div>
	</div>
	<div id="right-content">
		<h3><?=$botdata["name"];?> abgeben</h3>
		<div class="part">
		<?=$error;?>
			<form method="post" action="/admin/removebot/<?=$_GET['id'];?>">
				<input type="hidden" name="token" value="<?=$_SESSION["token_$tokenName"];?>" />
				<input type="submit" name="submit" value="Ja, ich möchte den Bot abgeben" />
			</form>
		</div>          
	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
