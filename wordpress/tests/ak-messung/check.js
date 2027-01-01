// Aufruf: node check.js <testseite.html aus ak-mobile/gen.php>
// Ab 1.0.28 (Abbruch-Analyse 31.12.): GA4-Messung, ob Preis/Knopf und Erwerbshinweis gesehen werden.
//  - konfigurator_preis_gesehen: Handy und (ab Runde 01.01.) Computer sofort mit der Leiste (ort leiste), am Computer die
//    mitlaufende Zusammenfassung; ohne sichtbare Leiste erst mit dem Total der Zusammenfassung (ort zusammenfassung).
//    Je Seitenaufruf genau einmal.
//  - konfigurator_erwerb_details: «Details» in der Zusammenfassung bzw. «Details ›» in der Leiste, je Ort einmal.
//  - konfigurator_kaufablauf: Link «So läuft der Kauf ab» / «Kaufablauf ›».
//  - komponente_gewaehlt mit waffe_name (Dimension war in GA4 «(not set)»).
const { chromium, devices } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const file = 'file://' + path.resolve(process.argv[2]);
const fails = [];
const ok = (name, cond, info) => { if (!cond) { fails.push(name + (info !== undefined ? ' ' + JSON.stringify(info) : '')); } };

(async () => {
	const browser = await chromium.launch();
	const init = () => {
		window.__ev = [];
		window.gtag = function (t, n, p) { window.__ev.push({ n: n, p: JSON.parse(JSON.stringify(p || {})) }); };
		document.addEventListener('click', function (e) { const a = e.target.closest && e.target.closest('a'); if (a) { e.preventDefault(); } }, true);
	};
	const evs = (page, n) => page.evaluate((n) => window.__ev.filter(e => e.n === n), n);

	// Desktop 1400 × 900
	{
		const ctx = await browser.newContext({ viewport: { width: 1400, height: 900 } });
		const page = await ctx.newPage();
		await page.addInitScript(init);
		await page.goto(file);
		await page.waitForSelector('.ak-summary .ak-total');
		await page.waitForTimeout(600);
		const start = await evs(page, 'konfigurator_start');
		ok('Desktop: konfigurator_start einmal', start.length === 1, start.length);
		const inView = await page.evaluate(() => { const r = document.querySelector('.ak-summary .ak-total').getBoundingClientRect(); return r.top < innerHeight && r.bottom > 0; });
		let pg = await evs(page, 'konfigurator_preis_gesehen');
		const deskBar = await page.evaluate(() => document.body.classList.contains('ak-desk-bar'));
		ok('Desktop: mitlaufende Zusammenfassung beim Laden sichtbar (Total nicht im Fenster)', deskBar && !inView, { deskBar, inView });
		ok('Desktop: preis_gesehen sofort (Leiste)', pg.length === 1 && pg[0].p.ort === 'leiste', pg);
		await page.evaluate(() => document.querySelector('.ak-summary .ak-total').scrollIntoView({ block: 'center' }));
		await page.waitForTimeout(400);
		await page.evaluate(() => window.scrollTo(0, 0));
		await page.waitForTimeout(200);
		await page.evaluate(() => document.querySelector('.ak-summary .ak-total').scrollIntoView({ block: 'center' }));
		await page.waitForTimeout(400);
		pg = await evs(page, 'konfigurator_preis_gesehen');
		ok('Desktop: preis_gesehen genau einmal', pg.length === 1, pg.length);
		ok('Desktop: preis_gesehen ort leiste', pg[0] && pg[0].p.ort === 'leiste', pg[0]);
		ok('Desktop: Leiste weg, wenn die Zusammenfassung im Fenster steht', await page.evaluate(() => !document.body.classList.contains('ak-desk-bar') && getComputedStyle(document.querySelector('.ak-bar')).display === 'none'));
		ok('Desktop: preis_gesehen mit waffe_id, waffe_name, bereit', pg[0] && pg[0].p.waffe_id && pg[0].p.waffe_name && (pg[0].p.bereit === 0 || pg[0].p.bereit === 1), pg[0]);
		ok('Desktop: preis_gesehen mit einstieg aus der URL nur wenn vorhanden', pg[0] && !('einstieg' in pg[0].p), pg[0]);
		// Erwerb «Details» zweimal öffnen/schliessen = ein Ereignis
		await page.waitForSelector('details.ak-erwerb-details > summary');
		for (let i = 0; i < 3; i++) { await page.click('details.ak-erwerb-details > summary'); await page.waitForTimeout(100); }
		const det = await evs(page, 'konfigurator_erwerb_details');
		ok('Desktop: erwerb_details einmal', det.length === 1, det.length);
		ok('Desktop: erwerb_details ort zusammenfassung', det[0] && det[0].p.ort === 'zusammenfassung' && det[0].p.waffe_id, det[0]);
		// Kaufablauf
		const hasLink = await page.$('a.ak-kauf-link');
		ok('Desktop: Link «So läuft der Kauf ab» vorhanden', !!hasLink);
		if (hasLink) {
			await page.evaluate(() => document.querySelector('a.ak-kauf-link').click());
			const ka = await evs(page, 'konfigurator_kaufablauf');
			ok('Desktop: kaufablauf einmal, ort zusammenfassung', ka.length === 1 && ka[0].p.ort === 'zusammenfassung', ka);
		}
		// komponente_gewaehlt mit waffe_name
		await page.evaluate(() => { const c = [...document.querySelectorAll('.ak-step .ak-card:not(.ak-card-none)')].find(c => !c.classList.contains('is-selected') && c.offsetParent); c.click(); });
		await page.waitForTimeout(300);
		const kg = await evs(page, 'komponente_gewaehlt');
		ok('Desktop: komponente_gewaehlt nach Klick', kg.length >= 1, kg.length);
		ok('Desktop: komponente_gewaehlt mit waffe_name', kg[0] && typeof kg[0].p.waffe_name === 'string' && kg[0].p.waffe_name.length > 0, kg[0]);
		const bar = await evs(page, 'konfigurator_preis_gesehen');
		ok('Desktop: preis_gesehen weiterhin genau einmal', bar.length === 1, bar);
		await ctx.close();
	}

	// Handy (iPhone 13): Leiste mit Total und Knopf ist sofort sichtbar
	{
		const ctx = await browser.newContext({ ...devices['iPhone 13'] });
		const page = await ctx.newPage();
		await page.addInitScript(init);
		await page.goto(file);
		await page.waitForSelector('.ak-bar .ak-bar-add', { state: 'visible' });
		await page.waitForTimeout(1800);
		let pg = await evs(page, 'konfigurator_preis_gesehen');
		ok('Handy: preis_gesehen einmal mit ort leiste', pg.length === 1 && pg[0].p.ort === 'leiste', pg);
		await page.evaluate(() => document.querySelector('.ak-summary .ak-total').scrollIntoView({ block: 'center' }));
		await page.waitForTimeout(400);
		pg = await evs(page, 'konfigurator_preis_gesehen');
		ok('Handy: Zusammenfassung zählt nicht doppelt', pg.length === 1, pg.length);
		await page.waitForSelector('.ak-bar button.ak-bar-hint-btn', { state: 'visible', timeout: 5000 }).catch(() => {});
		const btn = await page.$('.ak-bar button.ak-bar-hint-btn');
		ok('Handy: Leiste mit Knopf «Details ›»', !!btn);
		if (btn) {
			await btn.click(); await page.waitForTimeout(200); await page.evaluate(() => window.scrollTo(0, 0)); await btn.click();
			const det = await evs(page, 'konfigurator_erwerb_details');
			ok('Handy: erwerb_details einmal mit ort leiste', det.filter(e => e.p.ort === 'leiste').length === 1, det);
		}
		const ka = await page.$('.ak-bar a.ak-bar-kauf');
		if (ka) {
			await page.evaluate(() => document.querySelector('.ak-bar a.ak-bar-kauf').click());
			const k = await evs(page, 'konfigurator_kaufablauf');
			ok('Handy: kaufablauf ort leiste', k.length === 1 && k[0].p.ort === 'leiste', k);
		} else { ok('Handy: Link «Kaufablauf ›» in der Leiste', false); }
		await ctx.close();
	}
	await browser.close();
	if (fails.length) { console.log('FEHLER\n - ' + fails.join('\n - ')); process.exit(1); }
	console.log('OK ak-messung');
})().catch(e => { console.log('FEHLER ' + e.stack); process.exit(1); });
