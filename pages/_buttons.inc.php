<div class="centertext">Chat: <?=e($botdata["cid"]);?> auf server<?=e($botdata["server"]);?></div>
<div class="centertext">
  <button type="button" id="loginbutton" onclick="botlogin(<?=e(json_encode($_GET['id'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));?>);return false;"><span style="color:#080;font-weight:bold;">Login</span></button>
  <button type="button" id="logoutbutton" onclick="botlogout(<?=e(json_encode($_GET['id'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));?>);return false;"><span style="color:#800;font-weight:bold;">Logout</span></button>
</div>
<div id="actionstatus" style="display:none;"></div>
