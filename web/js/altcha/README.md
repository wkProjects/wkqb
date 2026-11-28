The ALTCHA widget for the registration captcha (src/Captcha.php). `vendor/` is not in git: `npm run build`
(see package.json) copies it from the npm package `altcha` (MIT), the Dockerfile does the same for the image.
Locally: `ddev npm ci --ignore-scripts && ddev npm run build`. Dependabot updates the version in package.json.

It is the "external" build, because the CSP (bootstrap.php) blocks the blob:/data: workers of the default build:

- `vendor/altcha.min.js`, `vendor/altcha.css` = `dist/external/…`
- `vendor/pbkdf2.js` = `dist/workers/pbkdf2.js`, the worker for PBKDF2/SHA-256 (the algorithm Captcha uses)
- `vendor/de.js` = `dist/i18n/de.js`
- `setup.js` is ours: registers the worker and changes the German texts to "du", like the rest of the site

RegistrationTest solves a challenge of Captcha with the npm package's own solver (tests/Support/altcha-solve.mjs),
so an update of either side that no longer fits the other fails the tests.
