// Live-Sperre für die Browser-Prüfungen (Pascal 02.01.2027): Serienabrufe auf armatum.ch nur über
// /mnt/project-files/it/live-abruf/live_abruf.py. Diese Skripte prüfen lokale Testseiten (file://) und dürfen
// armatum.ch ohne ausdrückliche Freigabe (AK_LIVE_OK=1, nur nach Svens Freigabe) nie aufrufen:
//  - Argumente oder AK_TEST_URL mit Host armatum.ch (auch www./Subdomain): Abbruch mit Exit-Code 2.
//  - Jede Anfrage der Seite an armatum.ch (Bilder, AJAX, Skripte) wird blockiert und am Ende als Fehler gemeldet.
// Einbinden statt require('playwright'):  const { chromium, devices } = require('../live-guard').playwright();
const LIVE_RE = /^(https?:)?\/\/([^/?#@]*\.)?armatum\.ch\.?(:\d+)?([/?#]|$)/i;
const erlaubt = () => process.env.AK_LIVE_OK === '1';
function istLive(u) { return LIVE_RE.test(String(u || '').trim()); }
function pruefeArgs(args) {
	if (erlaubt()) { return; }
	const alle = [...(args || []), process.env.AK_TEST_URL || ''];
	const live = alle.filter(istLive);
	if (live.length) {
		console.error('ABBRUCH: Live-Host armatum.ch ohne Freigabe (' + live.join(', ') + '). Serienabrufe nur über live_abruf.py, Ausnahme nur mit AK_LIVE_OK=1 nach Svens Freigabe.');
		process.exit(2);
	}
}
let blockiert = 0;
async function schuetze(ctx) {
	if (erlaubt()) { return ctx; }
	await ctx.route(LIVE_RE, r => { blockiert++; console.error('BLOCKIERT (Live): ' + r.request().url()); return r.abort('blockedbyclient'); });
	return ctx;
}
function playwright() {
	pruefeArgs(process.argv.slice(2));
	const pw = require('playwright');
	const launch = pw.chromium.launch.bind(pw.chromium);
	const chromium = Object.create(pw.chromium);
	chromium.launch = async (...a) => {
		const b = await launch(...a);
		const newContext = b.newContext.bind(b);
		b.newContext = async (...o) => schuetze(await newContext(...o));
		b.newPage = async (...o) => (await b.newContext(...o)).newPage();
		return b;
	};
	process.on('exit', code => {
		if (blockiert && !code) { console.error(blockiert + ' Anfrage(n) an armatum.ch blockiert.'); process.exitCode = 3; }
	});
	return { ...pw, chromium, devices: pw.devices };
}
module.exports = { istLive, pruefeArgs, schuetze, playwright, LIVE_RE };
