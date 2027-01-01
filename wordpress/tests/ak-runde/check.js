// Aufruf: node check.js <ordner mit testseiten> <screenshot-ordner>   (Seiten baut ak-runde-test.php mit ak-mobile/gen.php)
// 1.0.28, Runde 01.01. (Pascal, Viktor): Verbesserungen aus der Abbruch-Analyse, je Punkt ein Abschnitt.
//  P1: mitlaufende Zusammenfassung am Computer (Total, Lieferzeit, Storno erst bei aktivem Knopf, Erwerb, Knopf).
const { chromium, devices } = require('playwright');
const path = require('path');
const dir = path.resolve(process.argv[2]);
const shots = process.argv[3] || dir;
let n = 0, fail = 0;
const ok = (c, m, info) => { n++; if (!c) { fail++; console.log('FEHLER: ' + m + (info !== undefined ? ' ' + JSON.stringify(info) : '')); } };
const DESK = { viewport: { width: 1400, height: 900 } };
const PHONE = { ...devices['iPhone 13'] };
const url = f => 'file://' + path.join(dir, f);
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function open(browser, opts, file) {
	const ctx = await browser.newContext(opts);
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(e.message));
	await page.goto(url(file));
	await page.waitForTimeout(600);
	return { ctx, page, errors };
}
const shot = (page, name, full) => page.screenshot({ path: path.join(shots, name + '.png'), fullPage: !!full });

const sections = {
	async p1(browser) {
		// Computer, Waffe auf Bestellung mit Termin, Optik vorgewählt (Knopf aktiv).
		let { ctx, page, errors } = await open(browser, DESK, 'p1-aktiv.html');
		const st = () => page.evaluate(() => {
			const bar = document.querySelector('.ak-bar');
			const cs = getComputedStyle(bar);
			const r = bar.getBoundingClientRect();
			const p = document.querySelector('.ak-panel').getBoundingClientRect();
			const s = document.querySelector('.ak-stage').getBoundingClientRect();
			const t = el => (el && !el.hidden && getComputedStyle(el).display !== 'none') ? el.textContent.trim() : '';
			return {
				shown: cs.display !== 'none' && r.height > 0, fixed: cs.position === 'fixed',
				inWin: r.top >= 0 && r.bottom <= innerHeight + 0.5, inPanel: r.left >= p.left - 1 && r.right <= p.right + 1,
				overStage: r.left < s.right && s.left < r.right && r.top < s.bottom && s.top < r.bottom,
				total: t(bar.querySelector('.ak-bar-total strong')), sumTotal: document.querySelector('.ak-summary .ak-total').textContent,
				liefer: t(bar.querySelector('.ak-bar-liefer')), storno: t(bar.querySelector('.ak-bar-storno')), hint: t(bar.querySelector('.ak-bar-hint')),
				btn: !!bar.querySelector('.ak-bar-add') && !bar.querySelector('.ak-bar-add').disabled, h: Math.round(r.height),
			};
		});
		let s = await st();
		ok(s.shown && s.fixed && s.inWin, 'P1 Computer: mitlaufende Zusammenfassung beim Laden ohne Scrollen sichtbar', s);
		ok(s.inPanel, 'P1 Computer: steht über der Auswahl-Spalte', s);
		ok(!s.overStage, 'P1 Computer: verdeckt die Vorschau nicht', s);
		ok(s.total && s.sumTotal.indexOf(s.total) >= 0, 'P1 Computer: Total wie in der Zusammenfassung', s);
		ok(/^Auf Bestellung, voraussichtlich lieferbar im Februar 2027\. Weil wir die Waffe/.test(s.storno), 'P1 Computer: Storno-Satz mit Lieferzeit bei aktivem Knopf', s.storno);
		ok(s.liefer === '', 'P1 Computer: keine doppelte Lieferzeit neben dem Storno-Satz', s.liefer);
		ok(/Erwerb/.test(s.hint), 'P1 Computer: Erwerbs-Kurzhinweis', s.hint);
		ok(s.btn, 'P1 Computer: Warenkorb-Knopf aktiv', s);
		ok(s.h <= 200, 'P1 Computer: höchstens 200 px hoch', s.h);
		await shot(page, 'p1-computer-mitlaufend-oben');
		// Mitte der Auswahl: weiterhin sichtbar
		await page.evaluate(() => window.scrollTo(0, 500)); await sleep(150);
		s = await st();
		ok(s.shown && s.inWin, 'P1 Computer: beim Scrollen durch die Auswahl sichtbar', s);
		await shot(page, 'p1-computer-mitlaufend-scroll');
		// Knopf der Leiste legt das Paket in den Warenkorb (gleiche Funktion)
		await page.click('.ak-bar .ak-bar-add'); await sleep(300);
		ok(await page.evaluate(() => window.__akPosts) === 1, 'P1 Computer: Leisten-Knopf legt das Paket in den Warenkorb');
		// Zusammenfassung im Fenster: Leiste weg; ganz unten ebenfalls
		await page.evaluate(() => document.querySelector('.ak-summary .ak-add').scrollIntoView({ block: 'center' })); await sleep(150);
		s = await st();
		ok(!s.shown, 'P1 Computer: weg, wenn die Zusammenfassung im Fenster steht', s);
		await shot(page, 'p1-computer-zusammenfassung');
		await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight)); await sleep(150);
		ok(!(await st()).shown, 'P1 Computer: weg am Seitenende (nichts über Formularen/Fusszeile)');
		await page.evaluate(() => window.scrollTo(0, 0)); await sleep(150);
		ok((await st()).shown, 'P1 Computer: wieder da nach Zurückscrollen');
		ok(!errors.length, 'P1 Computer: keine JS-Fehler', errors);
		await ctx.close();

		// Computer, ohne Teil: Knopf inaktiv, kein Storno-Satz, Lieferzeit und Grund sichtbar
		({ ctx, page, errors } = await open(browser, DESK, 'p1-leer.html'));
		s = await st();
		ok(s.shown, 'P1 Computer leer: sichtbar', s);
		ok(!s.btn && s.storno === '', 'P1 Computer leer: Knopf inaktiv, kein Storno-Satz', s);
		ok(s.liefer === 'Lieferzeit Waffe: Auf Bestellung, voraussichtlich lieferbar im Februar 2027', 'P1 Computer leer: Lieferzeit der Waffe', s.liefer);
		ok(s.hint.length > 0, 'P1 Computer leer: Hinweis (Grund oder Erwerb)', s.hint);
		await shot(page, 'p1-computer-ohne-teil');
		// Schalter «Ich habe die Waffe schon»: keine Lieferzeit der Waffe
		await page.evaluate(() => document.querySelector('.ak-summary .ak-own-cb').scrollIntoView({ block: 'center' }));
		await page.check('.ak-summary .ak-own-cb'); await sleep(150);
		await page.evaluate(() => window.scrollTo(0, 0)); await sleep(150);
		ok((await st()).liefer === '', 'P1 Computer: mit eigener Waffe keine Lieferzeit der Waffe');
		ok(!errors.length, 'P1 Computer leer: keine JS-Fehler', errors);
		await ctx.close();

		// Waffe an Lager: Lieferzeit «An Lager»
		({ ctx, page, errors } = await open(browser, DESK, 'p1-lager.html'));
		s = await st();
		ok(s.liefer === 'Lieferzeit Waffe: An Lager', 'P1 Computer an Lager: Lieferzeit «An Lager»', s.liefer);
		await ctx.close();

		// Handy unverändert: Leiste ohne Lieferzeit-Zeile, Satz in der Leiste
		({ ctx, page, errors } = await open(browser, PHONE, 'p1-aktiv.html'));
		const m = await page.evaluate(() => ({
			bodyDesk: document.body.classList.contains('ak-desk-bar'),
			liefer: getComputedStyle(document.querySelector('.ak-bar-liefer')).display,
			storno: document.querySelector('.ak-bar-storno').textContent,
			r: document.querySelector('.ak-bar').getBoundingClientRect().bottom <= innerHeight + 0.5,
		}));
		ok(!m.bodyDesk && m.liefer === 'none' && /voraussichtlich/.test(m.storno) && m.r, 'P1 Handy: Leiste wie bisher', m);
		await shot(page, 'p1-handy-leiste');
		ok(!errors.length, 'P1 Handy: keine JS-Fehler', errors);
		await ctx.close();
	},
};

(async () => {
	const browser = await chromium.launch();
	const want = (process.argv[4] || Object.keys(sections).join(',')).split(',');
	for (const k of want) { if (sections[k]) { await sections[k](browser); } }
	await browser.close();
	console.log('ak-runde browser: ' + n + ' Prüfungen, ' + fail + ' Fehler');
	process.exit(fail ? 1 : 0);
})();
