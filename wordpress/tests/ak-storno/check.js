// Aufruf: node check.js <seite-mit-termin.html> <seite-ohne-termin.html>  (Seiten aus ak-mobile/gen.php, AK_RESTORE='',
// AK_WAFFE_LAGER=onbackorder; erste mit AK_LIEFERTERMIN). Ab 1.0.28 (Julia 31.12.): Storno-Satz erst bei aktivem Knopf,
// Computer direkt über dem Knopf, Handy in der Leiste; mit «Ich habe die Waffe schon» weg; Lieferzeit in der Zusammenfassung.
const { chromium, devices } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const [mit, ohne] = process.argv.slice(2).map(p => 'file://' + path.resolve(p));
const REST = 'sind Storno und Rückgabe ausgeschlossen, sobald wir beim Lieferanten bestellt haben.';
const SATZ_MIT = 'Auf Bestellung, voraussichtlich lieferbar im Februar 2027. Weil wir die Waffe für dich bestellen, ' + REST;
const SATZ_OHNE = 'Auf Bestellung. Weil wir die Waffe für dich bestellen, ' + REST;
let n = 0, fail = 0;
const ok = (c, m) => { n++; if (!c) { fail++; console.log('FEHLER: ' + m); } };

async function run(browser, url, view, satz) {
	const ctx = await browser.newContext(view.opts);
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(e.message));
	await page.goto(url);
	await page.waitForTimeout(500);
	const st = () => page.evaluate(() => {
		const vis = el => !!el && !el.hidden && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0;
		const b = document.querySelector('.ak-konfigurator .ak-bestellung');
		const bar = document.querySelector('.ak-bar-storno');
		const satz = b && b.querySelector('.ak-bestellung-satz');
		const add = document.querySelector('.ak-konfigurator .ak-add');
		const lief = document.querySelector('.ak-line-liefer');
		const txt = document.body.innerText;
		return {
			aktiv: add && !add.disabled, bVis: vis(b), bText: b ? b.textContent.trim() : '', satzVis: vis(satz),
			direkt: !!b && b.nextElementSibling === add, barVis: vis(bar), barText: bar ? bar.textContent.trim() : '',
			barInView: vis(bar) && bar.getBoundingClientRect().bottom <= innerHeight && bar.getBoundingClientRect().top >= 0,
			lief: lief ? lief.textContent.trim() : '', liefVis: vis(lief), alt: txt.indexOf('Storno und Rückgabe ausgeschlossen') >= 0,
		};
	});
	const mobile = !!view.opts.isMobile;
	let s = await st();
	ok(!s.aktiv, view.name + ': Knopf vor dem ersten Teil inaktiv');
	ok(!s.bVis && !s.barVis, view.name + ': kein Storno-Satz vor dem ersten Teil');
	// Ein Teil wählen (erste Mündungs-Karte).
	await page.evaluate(() => { const d = document.querySelectorAll('.ak-step'); d.forEach(x => { x.open = true; }); });
	await page.locator('.ak-panel .ak-card:not(.ak-card-none)').filter({ hasText: 'SureFire SF3P' }).first().click();
	await page.waitForTimeout(300);
	s = await st();
	ok(s.aktiv, view.name + ': Knopf nach Teil aktiv');
	ok(s.direkt, view.name + ': .ak-bestellung steht direkt vor dem Knopf');
	if (mobile) {
		ok(s.barVis && s.barText === satz, view.name + ': Satz in der Leiste: «' + s.barText + '»');
		ok(s.barInView, view.name + ': Satz in der Leiste ohne Scrollen sichtbar');
		ok(!s.satzVis, view.name + ': Satz nicht doppelt in der Zusammenfassung');
	} else {
		ok(s.bVis && s.bText.indexOf(satz) === 0, view.name + ': Satz über dem Knopf: «' + s.bText + '»');
		// 1.0.28 (Runde 01.01.): mitlaufende Zusammenfassung trägt den Satz, solange der Knopf der Zusammenfassung unten
		// ausserhalb liegt; steht die Zusammenfassung im Fenster, ist die Leiste weg.
		await page.evaluate(() => window.scrollTo(0, 0)); await page.waitForTimeout(150);
		const oben = await st();
		ok(oben.barVis && oben.barText === satz, view.name + ': mitlaufende Zusammenfassung mit Satz: «' + oben.barText + '»');
		await page.evaluate(() => document.querySelector('.ak-summary .ak-add').scrollIntoView({ block: 'center' })); await page.waitForTimeout(150);
		const unten = await st();
		ok(!unten.barVis, view.name + ': Leiste weg, wenn die Zusammenfassung im Fenster steht');
	}
	ok(/voraussichtlich/.test(satz) === /voraussichtlich/.test(s.bText + s.barText), view.name + ': «voraussichtlich» genau mit Zeitraum');
	const liefer = satz === SATZ_MIT ? 'Auf Bestellung, voraussichtlich lieferbar im Februar 2027' : 'Auf Bestellung';
	ok(s.liefVis && s.lief === liefer, view.name + ': Lieferzeit in der Zusammenfassung: «' + s.lief + '»');
	// Schalter «Ich habe die Waffe schon»: Satz zur Waffe entfällt.
	await page.locator('.ak-own-cb').check();
	await page.waitForTimeout(300);
	s = await st();
	ok(s.bText.indexOf('Weil wir die Waffe') < 0 && s.barText.indexOf('Weil wir die Waffe') < 0, view.name + ': mit eigener Waffe kein Waffen-Satz');
	ok(!s.lief, view.name + ': mit eigener Waffe keine Lieferzeit der Waffe');
	await page.locator('.ak-own-cb').uncheck();
	await page.waitForTimeout(300);
	s = await st();
	ok((mobile ? s.barText : s.bText).indexOf(satz) === 0, view.name + ': Satz nach Abwählen des Schalters wieder da');
	ok(!errors.length, view.name + ': JS-Fehler ' + errors.join(' | '));
	await page.screenshot({ path: '/tmp/ak-storno-' + view.name + (satz === SATZ_MIT ? '-mit' : '-ohne') + '.png' });
	await ctx.close();
}

(async () => {
	const browser = await chromium.launch();
	const views = [
		{ name: 'iphone13', opts: { ...devices['iPhone 13'] } },
		{ name: 'desktop1400', opts: { viewport: { width: 1400, height: 900 } } },
	];
	for (const v of views) {
		await run(browser, mit, v, SATZ_MIT);
		await run(browser, ohne, v, SATZ_OHNE);
	}
	await browser.close();
	console.log('ak-storno browser: ' + n + ' Prüfungen, ' + fail + ' Fehler');
	process.exit(fail ? 1 : 0);
})();
