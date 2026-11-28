// Solves an ALTCHA challenge (JSON on stdin) with the npm package's own solver, the code the widget runs,
// and prints the payload as the widget sends it in the form field "altcha". Used by RegistrationTest.
import { pbkdf2, solveChallenge } from 'altcha/lib';

let input = '';
for await (const chunk of process.stdin) {
	input += chunk;
}
const challenge = JSON.parse(input);
const solution = await solveChallenge({ challenge, deriveKey: pbkdf2.deriveKey, timeout: 60_000 });
if (!solution) {
	console.error('not solved');
	process.exit(1);
}
const payload = { challenge: { parameters: challenge.parameters, signature: challenge.signature }, solution };
process.stdout.write(Buffer.from(JSON.stringify(payload)).toString('base64'));
