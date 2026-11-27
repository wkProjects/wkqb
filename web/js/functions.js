function showInfo(text){
	document.getElementById("infobox").innerHTML = text;
}
function botlogin(id){
	botAction("/js/botlogin.php", id, {
		"isloggedin": ['<img src="style/error.png" /> Der Bot l&auml;uft doch schon!', "#090"],
		"wrongdata": ['<img src="style/error.png" /> Der Bot konnte nicht eingeloggt werden (Nicht freigeschaltet, gekickt o.ä.)', null],
		"true": ['<img src="style/success.png" /> Der Bot wird gleich im Chat sein!', "#090"]
	});
}
function botlogout(id){
	botAction("/js/botlogout.php", id, {
		"notloggedin": ['<img src="style/error.png" /> Der Bot l&auml;uft doch garnicht!', "#900"],
		"true": ['<img src="style/success.png" /> Das hat geklappt!', "#900"]
	});
}
/**
 * POSTs to the login/logout endpoint and shows the message for its plain text answer.
 * answers maps the answer to [message, color for the bot's name in the navigation, or null].
 */
function botAction(url, id, answers){
	var status = document.getElementById("actionstatus");
	status.style.display = "inline";
	status.innerHTML = '<img src="style/load.gif" />';
	setBotButtonsDisabled(true);
	fetch(url + "?id=" + encodeURIComponent(id), {
		method: "POST",
		headers: {"X-Requested-With": "XMLHttpRequest"},
		body: new URLSearchParams({token: csrfToken()})
	}).then(function(response){
		if (!response.ok) {
			throw new Error("HTTP " + response.status);
		}
		return response.text();
	}).then(function(r){
		var answer = answers[r] || ['<img src="style/error.png" /> Ein Fehler ist aufgetreten!', null];
		if (answer[1] !== null) {
			var name = document.getElementById("bot" + id);
			if (name) {
				name.style.color = answer[1];
			}
		}
		status.innerHTML = answer[0];
		setBotButtonsDisabled(false);
	}).catch(botActionFailed);
}
function setBotButtonsDisabled(disabled){
	document.getElementById("loginbutton").disabled = disabled;
	document.getElementById("logoutbutton").disabled = disabled;
}
function csrfToken(){
	var meta = document.querySelector('meta[name="csrf-token"]');
	return meta ? meta.getAttribute("content") : "";
}
function botActionFailed(){
	document.getElementById("actionstatus").innerHTML = '<img src="style/error.png" /> Ein Fehler ist aufgetreten! Bitte lade die Seite neu.';
	setBotButtonsDisabled(false);
}
