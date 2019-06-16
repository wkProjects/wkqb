function showInfo(text){
	document.getElementById("infobox").innerHTML = text;
}
function botlogin(id){
	$("actionstatus").style.display="inline";
	$("actionstatus").innerHTML='<img src="style/load.gif" />';
	$("loginbutton").disable();
	$("reloadbutton").disable();
	$("logoutbutton").disable();
	new Ajax.Request('/js/botlogin.php?id='+id, {
		onSuccess: function(response) {
			var r = response.responseText;
			if (r == "isloggedin"){
				output='<img src="style/error.png" /> Der Bot l&auml;uft doch schon!';
				$("bot"+id).style.color="#090";
			}else if (r == "wrongdata"){
				output='<img src="style/error.png" /> Der Bot konnte nicht eingeloggt werden (Nicht freigeschaltet, gekickt o.ä.)';
			}else if (r == "true"){
				output='<img src="style/success.png" /> Das hat geklappt!';
				$("bot"+id).style.color="#090";
			}else{
				output='<img src="style/error.png" /> Ein Fehler ist aufgetreten!';
			}
			$("actionstatus").innerHTML=output;
			$("loginbutton").enable();
			$("reloadbutton").enable();
			$("logoutbutton").enable();
		}
	});
}
function botlogout(id){
	$("actionstatus").style.display="inline";
	$("actionstatus").innerHTML='<img src="style/load.gif" />';
	$("loginbutton").disable();
	$("reloadbutton").disable();
	$("logoutbutton").disable();
	new Ajax.Request('/js/botlogout.php?id='+id, {
		onSuccess: function(response) {
			var r = response.responseText;
			if (r == "notloggedin"){
				output='<img src="style/error.png" /> Der Bot l&auml;uft doch garnicht!';
				$("bot"+id).style.color="#900";
			}else if (r == "true"){
				output='<img src="style/success.png" /> Das hat geklappt!';
				$("bot"+id).style.color="#900";
			}else{
				output='<img src="style/error.png" /> Ein Fehler ist aufgetreten!';
			}
			$("actionstatus").innerHTML=output;
			$("loginbutton").enable();
			$("reloadbutton").enable();
			$("logoutbutton").enable();
		}
	});
}
function botreload(id){
	$("actionstatus").style.display="inline";
	$("actionstatus").innerHTML='<img src="style/load.gif" />';
	$("loginbutton").disable();
	$("reloadbutton").disable();
	$("logoutbutton").disable();
	new Ajax.Request('/js/botreload.php?id='+id, {
		onSuccess: function(response) {
			var r = response.responseText;
			if (r == "notloggedin"){
				output='<img src="style/error.png" /> Der Bot l&auml;uft doch garnicht!';
			}else if (r == "true"){
				output='<img src="style/success.png" /> Das hat geklappt!';
			}else{
				output='<img src="style/error.png" /> Ein Fehler ist aufgetreten!';
			}
			$("actionstatus").innerHTML=output;
			$("loginbutton").enable();
			$("reloadbutton").enable();
			$("logoutbutton").enable();
		}
	});
}
