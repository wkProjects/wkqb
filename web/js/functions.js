// Behaviour of the pages for logged-in users. Everything works through listeners on the document, so the
// templates need no inline JavaScript (the CSP in bootstrap.php forbids it) and the script can load in the head.

// Info box: an element with a <template class="info"> child shows that template's content in #infobox
// when the mouse is over it or a field inside it gets the focus. The text stays until the next one.
function infoTemplate(element){
	for (; element instanceof Element && element !== document.body; element = element.parentElement) {
		for (const child of element.children) {
			if (child.matches("template.info")) {
				return child;
			}
		}
	}
	return null;
}
function showInfo(event){
	const template = infoTemplate(event.target);
	const box = document.getElementById("infobox");
	if (template && box) {
		box.replaceChildren(template.content.cloneNode(true));
	}
}
document.addEventListener("mouseover", showInfo);
document.addEventListener("focusin", showInfo);

document.addEventListener("click", function(event){
	if (!(event.target instanceof Element)) {
		return;
	}
	// Shortcut links in info texts: <a href="#" data-fill="FIELD ID" data-value="VALUE"> puts the value into the field
	const fill = event.target.closest("a[data-fill]");
	if (fill) {
		event.preventDefault();
		const field = document.getElementById(fill.dataset.fill);
		if (field) {
			field.value = fill.dataset.value;
		}
		return;
	}
	// Login/logout buttons of the bot pages: <button data-bot-action="login|logout" data-bot="PUBLIC ID">
	const button = event.target.closest("button[data-bot-action]");
	if (button) {
		if (button.dataset.botAction === "login") {
			botlogin(button.dataset.bot);
		} else {
			botlogout(button.dataset.bot);
		}
	}
});

function botlogin(id){
	botAction("/js/botlogin.php", id, {
		"isloggedin": ['<img src="style/error.png" /> Der Bot l&auml;uft doch schon!', "running"],
		"wrongdata": ['<img src="style/error.png" /> Der Bot konnte nicht eingeloggt werden (Nicht freigeschaltet, gekickt o.ä.)', null],
		"true": ['<img src="style/success.png" /> Der Bot wird gleich im Chat sein!', "running"]
	});
}
function botlogout(id){
	botAction("/js/botlogout.php", id, {
		"notloggedin": ['<img src="style/error.png" /> Der Bot l&auml;uft doch garnicht!', "stopped"],
		"true": ['<img src="style/success.png" /> Das hat geklappt!', "stopped"]
	});
}
/**
 * POSTs to the login/logout endpoint and shows the message for its plain text answer.
 * answers maps the answer to [message, new status of the bot in the navigation ("running"/"stopped"), or null].
 */
function botAction(url, id, answers){
	var status = document.getElementById("actionstatus");
	status.hidden = false;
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
				name.className = "bot-" + answer[1];
				name.title = name.dataset.chat;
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
