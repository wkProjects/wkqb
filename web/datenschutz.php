<?php include("_header_nologin.inc.php"); require_once("includes/func.php"); ?>
<div id="content-container">
	<div id="left-sidebar">
		<h3>Start</h3>
		<div class="navi">
			<ul id="sidebar">
				<li><a href="/start">Was ist der wkQB?</a></li>
				<li><a href="/nutzungsbedingungen">Nutzungsbedingungen</a></li>
				<li><a href="/impressum">Impressum</a></li>
				<li><a href="/datenschutz">Datenschutz & Cookies</a></li>
			</ul>
		</div>
	</div>
	<div id="right-content">
		<h3 class="headline">Datenschutz</h3>
		<div class="part">
			<p>Bei einer Registrierung f&uuml;r wkqb.de werden folgende Daten gespeichert:</p>
			<ol>
				<li>Benutzername</li>
				<li>Gehashtes Kennwort (BCrypt oder Argon2)</li>
				<li>Falls angegeben: E-Mail-Adresse zum Zur&uumlcksetzen des Kennworts</li>
				<li>Datum der Registrierung</li>
			</ol>
			<p>Es kann festgelegt werden, ob der Bot bei Neuerungen eine private Chat-Nachricht an seinen Master schickt. Ob das gew&uuml;nscht wird wird ebenfalls im Benutzerkonto gespeichert</p>

			<p>Der wkQB muss f&uuml;r seine Funktionalit&auml;t Chat-Nachrichten lesen und verarbeiten k&ouml;nnen. Gespeichert werden diese jedoch nicht.</p>
		</div>
                <h3 class="headline">L&ouml;schung von Daten</h3>
                <div class="part">
                        <p>Jeder Nutzer kann sich selbst l&ouml;schen, wenn er kein Master eines Bots mehr ist. Dies l&auml;sst sich nicht r&uuml;ckg&auml;ngig machen.</p>
			<p>Innerhalb von sieben Tagen werden die Daten auch aus den Backups entfernt.</p>
                </div>
		<h3 class="headline">Cookies</h3>
		<div class="part">
			<p>Wenn ihr euch einloggt setzen wir ein Cookie, um euch f&uuml;r diese Sitzung erkennen zu k&ouml;nnen. Dieses wird beim Beenden des Browsers gel&ouml;scht. Es enth&auml;lt keinerlei pers&ouml;nliche Daten.</p>
		</div>
                <h3 class="headline">Hosting</h3>
                <div class="part">
			<p>wkqb.de wird auf einem virtuellen Server der Hetzner Online GmbH gehostet. Zugang zu diesem Server hat der im Impressum genannte Administrator.</p>
			<p>E-Mails zum Zur&uuml;cksetzen des Kennworts werden &uuml;ber einen virtuellen Server versendet, der bei der Hetzner Online GmbH gehostet wird. Zugang zu diesem Server hat der im Impressum genannte Administrator.</p>
                </div>

                <h3 class="headline">E-Mails</h3>
                <div class="part">
			<p>Zum Zur&uuml;cksetzen des Kennworts bekommen Nutzer eine E-Mail. Dieser Vorgang wird durch den Nutzer angesto&szlig;en.</p>
			<p>In Ausnahmef&auml;llen k&ouml;nnen E-Mails an alle Nutzer versendet werden. Diese dienen lediglich der Information &uuml;ber diesen Dienst und enthalten keine Werbung.</p>
                </div>

	</div>
	<div class="clear">&nbsp;</div>
</div>
<?php include("_footer.inc.php"); ?>
