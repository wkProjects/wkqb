// Setup of the ALTCHA widget (see README.md). Runs after de.js, which creates globalThis.$altcha.

// The CSP (bootstrap.php) allows no blob: or data: workers, so the proof of work runs in our own worker file
globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () => new Worker(new URL('vendor/pbkdf2.js', import.meta.url)));

// The German texts of de.js address the user as "Sie"; the site says "du"
globalThis.$altcha.i18n.set('de', {
	...globalThis.$altcha.i18n.get('de'),
	enterCodeAria: 'Gib den Code ein, den du hörst. Drück die Leertaste, um die Audio abzuspielen.',
	error: 'Überprüfung fehlgeschlagen. Bitte versuch es später noch einmal.',
	expired: 'Überprüfung abgelaufen. Bitte versuch es noch einmal.',
	enterCodeFromImage: 'Um fortzufahren, gib bitte den Code aus dem Bild unten ein.',
});
