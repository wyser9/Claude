// Aufruf: node check.js <ordner mit testseiten> <screenshot-ordner>   (Seiten baut ak-runde-test.php mit ak-mobile/gen.php)
// 1.0.28, Runde 01.01. (Pascal, Viktor): Verbesserungen aus der Abbruch-Analyse, je Punkt ein Abschnitt.
//  P1: mitlaufende Zusammenfassung am Computer (Total, Lieferzeit, Storno erst bei aktivem Knopf, Erwerb, Knopf).
//  P2: Montage-Empfehlung nach Wahl eines Zielfernrohrs (markiert zuoberst, nicht vorgewählt).
//  P3: Liste nach der Wahl eines Teils eingeklappt, Zeile mit «ändern».
//  P4: Waffe mit Ausnahmebewilligung: «Paket als Anfrage senden» gleichwertig neben dem Warenkorb.
//  P5: Zurücklegen: Geschlossene Tage (Einstellung, vorbelegt 2027-05-27) sind kein Abholtag.
// Runde 3 (01.01.2027):
//  P6: Lampe/Laser je nach Slot: unten hängt der Körper unter der Schiene (Klemme oben, nötigenfalls gespiegelt),
//      seitlich liegt die Körperachse auf dem Seitenpunkt, freigestellt vor dem Handschutz.
//  P7: Link mit Eltern-ID eines variablen Teils (?teile=): Variante gewählt und in der Vorschau.
const { chromium, devices } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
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
	async p2(browser) {
		const st = (page) => page.evaluate(() => {
			const cards = [...document.querySelectorAll('.ak-step-mount .ak-mounts > .ak-card')];
			const rec = document.querySelector('.ak-card-empfehlung');
			return {
				first: cards.length ? +cards[0].dataset.id : 0, rec: rec ? +rec.dataset.id : 0, recs: document.querySelectorAll('.ak-card-empfehlung').length,
				badge: rec ? (rec.querySelector('.ak-card-badge') || {}).textContent : '', reason: rec ? (rec.querySelector('.ak-card-reason') || {}).textContent : '',
				checked: (document.querySelector('.ak-mounts input:checked') || {}).value || '',
				why: document.querySelector('.ak-add-why').textContent, dis: document.querySelector('.ak-summary .ak-add').disabled,
				optikImBild: /optic\.png/.test(document.querySelector('.ak-stage').innerHTML),
				lines: document.querySelector('.ak-summary .ak-lines').textContent,
			};
		});
		const pick = async (page, id) => {
			await page.evaluate(() => { const s = document.querySelector('.ak-step[data-group="optik"]'); if (s) { s.open = true; } });
			if (await page.$('.ak-step[data-group="optik"].ak-zu')) { await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-picked .ak-change'); await sleep(100); } // P3: eingeklappt
			await page.click('.ak-step[data-group="optik"] .ak-card[data-id="' + id + '"]'); await sleep(250);
		};
		// AR-15, Zielfernrohr 56 mm: übliche AR-Höhe 39.0 mm
		let { ctx, page, errors } = await open(browser, DESK, 'p2-ar.html');
		await pick(page, 106);
		let s = await st(page);
		ok(s.first === 303 && s.rec === 303 && s.recs === 1, 'P2 AR: Empfehlung 39.0 mm zuoberst, genau eine', s);
		ok(s.badge === 'Empfehlung' && /Mittelrohr 30 mm und Picatinny-Schiene/.test(s.reason) && /übliche AR-Höhe, Objektiv frei/.test(s.reason), 'P2 AR: Begründung (Mittelrohr, Schnittstelle, Höhe)', s.reason);
		ok(s.checked === '', 'P2 AR: nichts vorgewählt (nur Vorschlag)', s.checked);
		ok(s.dis && /Unsere Empfehlung steht zuoberst/.test(s.why), 'P2 AR: Knopf wartet auf die eigene Wahl', s);
		ok(!/Badger/.test(s.lines), 'P2 AR: Empfehlung nicht im Paket/Total', s.lines);
		ok(s.optikImBild, 'P2 AR: Vorschau zeigt das Zielfernrohr (mit der Empfehlung)');
		await page.evaluate(() => document.querySelector('.ak-step-mount').scrollIntoView({ block: 'start' })); await sleep(150);
		await shot(page, 'p2-computer-montage-empfehlung');
		await page.click('.ak-card-empfehlung'); await sleep(250);
		s = await st(page);
		ok(s.checked === '303' && !s.dis && /Badger/.test(s.lines), 'P2 AR: Empfehlung per Klick gewählt, dann im Paket', s);
		ok(!errors.length, 'P2 AR: keine JS-Fehler', errors);
		await ctx.close();
		// Repetierer (keine AR-Plattform): niedrigste Montage, die das Objektiv freistellt
		({ ctx, page, errors } = await open(browser, DESK, 'p2-repetierer.html'));
		await pick(page, 106);
		s = await st(page);
		ok(s.rec === 307 && /so tief wie möglich/.test(s.reason), 'P2 Repetierer 56 mm: 38.1 mm (niedrigste freie)', s);
		await pick(page, 104);
		s = await st(page);
		ok(s.rec === 308, 'P2 Repetierer 24 mm: 22.0 mm', s);
		ok(!errors.length, 'P2 Repetierer: keine JS-Fehler', errors);
		await ctx.close();
		// Mit Freiraum der Waffe 10 mm: tiefer möglich
		({ ctx, page } = await open(browser, DESK, 'p2-freiraum.html'));
		await pick(page, 106);
		s = await st(page);
		ok(s.rec === 304, 'P2 Freiraum 10 mm, 56 mm: 25.0 mm', s);
		await ctx.close();
		// Gewählte Montage aus dem Link bleibt, Empfehlung trotzdem markiert
		({ ctx, page } = await open(browser, DESK, 'p2-link.html'));
		s = await st(page);
		ok(s.checked === '301' && s.rec === 303 && !s.dis, 'P2 Link mit Montage: bleibt gewählt, Empfehlung markiert', s);
		await ctx.close();
		// Rotpunkt (direkt): keine Empfehlung, Verhalten wie bisher
		({ ctx, page } = await open(browser, DESK, 'p2-ar.html'));
		await pick(page, 105);
		s = await st(page);
		ok(s.recs === 0 && !s.dis, 'P2 Rotpunkt: keine Empfehlung, Knopf aktiv', s);
		await ctx.close();
		// Handy
		({ ctx, page, errors } = await open(browser, PHONE, 'p2-ar.html'));
		await pick(page, 106);
		s = await st(page);
		ok(s.rec === 303 && s.checked === '', 'P2 Handy: Empfehlung, nichts vorgewählt', s);
		await page.evaluate(() => { const c = document.querySelector('.ak-card-empfehlung'); c.scrollIntoView({ block: 'center' }); }); await sleep(200);
		const vis = await page.evaluate(() => { const r = document.querySelector('.ak-card-empfehlung').getBoundingClientRect(); const b = document.querySelector('.ak-bar').getBoundingClientRect(); return r.bottom <= b.top + 1 && r.top >= 0; });
		ok(vis, 'P2 Handy: Empfehlung sichtbar, nicht unter der Leiste');
		await shot(page, 'p2-handy-montage-empfehlung');
		ok(!errors.length, 'P2 Handy: keine JS-Fehler', errors);
		await ctx.close();
	},
	async p3(browser) {
		const info = (page, g) => page.evaluate(g => {
			const st = document.querySelector('.ak-step[data-group="' + g + '"]');
			const list = st.querySelector(':scope > .ak-step-body > .ak-list');
			const row = st.querySelector(':scope > .ak-step-body > .ak-picked');
			const r = row ? row.getBoundingClientRect() : null;
			const stage = document.querySelector('.ak-stage');
			const sticky = getComputedStyle(stage).position === 'sticky';
			const bar = document.querySelector('.ak-bar');
			const barTop = getComputedStyle(bar).display !== 'none' ? bar.getBoundingClientRect().top : innerHeight;
			return {
				zu: st.classList.contains('ak-zu'), listVis: !!list && list.offsetParent !== null,
				row: row ? row.textContent : '', h: Math.round(st.getBoundingClientRect().height),
				rowInView: !!r && r.top >= (sticky ? stage.getBoundingClientRect().bottom - 1 : 0) && r.bottom <= barTop + 1,
				checked: (st.querySelector(':scope > .ak-step-body > .ak-list input:checked') || {}).value || '',
			};
		}, g);
		for (const [vname, opts] of [['computer', DESK], ['handy', PHONE]]) {
			const { ctx, page, errors } = await open(browser, opts, 'p2-ar.html');
			// Schalldämpfer: Teil weit unten in der Liste wählen
			await page.evaluate(() => { const s = document.querySelector('.ak-step[data-group="schalldaempfer"]'); s.open = true; s.scrollIntoView({ block: 'start' }); });
			await sleep(200);
			const H0 = await page.evaluate(() => document.documentElement.scrollHeight);
			await page.locator('.ak-step[data-group="schalldaempfer"] .ak-card[data-id="229"]').scrollIntoViewIfNeeded();
			await page.click('.ak-step[data-group="schalldaempfer"] .ak-card[data-id="229"]'); await sleep(300);
			let s = await info(page, 'schalldaempfer');
			const H1 = await page.evaluate(() => document.documentElement.scrollHeight);
			ok(s.zu && !s.listVis, 'P3 ' + vname + ': Liste nach der Wahl eingeklappt', s);
			ok(/Hausken JD184 XTRM MKII Schalldämpfer 229/.test(s.row) && /ändern/.test(s.row), 'P3 ' + vname + ': Zeile mit Name und «ändern»', s.row);
			ok(s.h < 190, 'P3 ' + vname + ': Schritt kompakt (< 190 px)', s.h);
			ok(s.rowInView, 'P3 ' + vname + ': gewählte Zeile im Bild (nicht unter Vorschau/Leiste)', s);
			ok(H1 < H0 - 150, 'P3 ' + vname + ': Seite kürzer (Liste weg)', { H0, H1 });
			await shot(page, 'p3-' + vname + '-eingeklappt');
			// ändern: Liste wieder offen, Wahl bleibt markiert
			await page.click('.ak-step[data-group="schalldaempfer"] .ak-picked .ak-change'); await sleep(200);
			s = await info(page, 'schalldaempfer');
			ok(!s.zu && s.listVis && s.checked === '229', 'P3 ' + vname + ': «ändern» öffnet die Liste, Wahl markiert', s);
			await shot(page, 'p3-' + vname + '-aendern');
			// «Kein Schalldämpfer» klappt nicht ein
			await page.click('.ak-step[data-group="schalldaempfer"] .ak-card[data-id="0"]'); await sleep(200);
			s = await info(page, 'schalldaempfer');
			ok(!s.zu && s.listVis, 'P3 ' + vname + ': «Kein …» klappt nicht ein', s);
			// Zielfernrohr: Optik-Liste zu, Montage-Liste offen; nach Montage auch diese zu
			await page.evaluate(() => { const s = document.querySelector('.ak-step[data-group="optik"]'); s.open = true; s.scrollIntoView({ block: 'start' }); });
			await page.click('.ak-step[data-group="optik"] .ak-card[data-id="106"]'); await sleep(300);
			s = await info(page, 'optik');
			const mo = await page.evaluate(() => { const m = document.querySelector('.ak-step-mount'); return { zu: m.classList.contains('ak-zu'), vis: m.querySelector('.ak-mounts').offsetParent !== null }; });
			ok(s.zu && mo.vis && !mo.zu, 'P3 ' + vname + ': Zielfernrohr gewählt: Optik-Liste zu, Montage-Liste offen', { s, mo });
			await page.click('.ak-card-empfehlung'); await sleep(300);
			const m2 = await page.evaluate(() => { const m = document.querySelector('.ak-step-mount'); const r = m.querySelector('.ak-picked'); return { zu: m.classList.contains('ak-zu'), row: r ? r.textContent : '' }; });
			ok(m2.zu && /Badger/.test(m2.row) && /ändern/.test(m2.row), 'P3 ' + vname + ': Montage gewählt: Montage-Liste zu mit «ändern»', m2);
			await shot(page, 'p3-' + vname + '-optik-montage');
			// Optik ändern: Montage neu zu wählen (Liste offen)
			await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-picked .ak-change'); await sleep(150);
			await page.click('.ak-step[data-group="optik"] .ak-card[data-id="108"]'); await sleep(300);
			const m3 = await page.evaluate(() => { const m = document.querySelector('.ak-step-mount'); return { zu: m.classList.contains('ak-zu'), checked: !!m.querySelector('.ak-mounts input:checked') }; });
			ok(!m3.zu && !m3.checked, 'P3 ' + vname + ': andere Optik: Montage-Liste wieder offen, nichts gewählt', m3);
			ok(!errors.length, 'P3 ' + vname + ': keine JS-Fehler', errors);
			await ctx.close();
		}
	},
	async p4(browser) {
		const SATZ = 'Unverbindlich: Wir prüfen deine Anfrage und melden uns.';
		const st = (page) => page.evaluate(() => {
			const vis = el => !!el && !el.hidden && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0;
			const add = document.querySelector('.ak-summary .ak-add'), anf = document.querySelector('.ak-summary .ak-anf-direkt');
			const ba = document.querySelector('.ak-bar .ak-bar-add'), bn = document.querySelector('.ak-bar .ak-bar-anf');
			const r = el => { const x = el.getBoundingClientRect(); return { t: Math.round(x.top), w: Math.round(x.width), h: Math.round(x.height), l: Math.round(x.left) }; };
			return {
				anfVis: vis(anf), satz: vis(document.querySelector('.ak-anf-direkt-satz')) ? document.querySelector('.ak-anf-direkt-satz').textContent : '',
				add: r(add), anf: vis(anf) ? r(anf) : null, barAnf: vis(bn), ba: vis(ba) ? r(ba) : null, bn: vis(bn) ? r(bn) : null,
				oldSummary: vis(document.querySelector('.ak-anfrage > summary')), formOpen: document.querySelector('.ak-anfrage').open,
				label: anf ? anf.textContent : '',
			};
		});
		for (const [vname, opts] of [['computer', DESK], ['handy', PHONE]]) {
			let { ctx, page, errors } = await open(browser, opts, 'p4-ausnahme.html');
			let s = await st(page);
			if (vname === 'handy') {
				ok(s.barAnf && s.ba && Math.abs(s.ba.t - s.bn.t) <= 2 && Math.abs(s.ba.w - s.bn.w) <= 2 && s.bn.h >= 44, 'P4 Handy: Anfrage-Knopf in der Leiste neben dem Warenkorb, gleich gross', s);
				await shot(page, 'p4-handy-leiste');
			} else {
				ok(s.barAnf && Math.abs(s.ba.t - s.bn.t) <= 2 && Math.abs(s.ba.w - s.bn.w) <= 2, 'P4 Computer: Anfrage-Knopf in der mitlaufenden Zusammenfassung, gleich gross', s);
				await shot(page, 'p4-computer-mitlaufend');
			}
			await page.evaluate(() => document.querySelector('.ak-summary .ak-add').scrollIntoView({ block: 'center' })); await sleep(200);
			s = await st(page);
			ok(s.anfVis && s.label === 'Paket als Anfrage senden', 'P4 ' + vname + ': Knopf «Paket als Anfrage senden» in der Zusammenfassung', s);
			ok(s.anf && Math.abs(s.add.t - s.anf.t) <= 2 && Math.abs(s.add.w - s.anf.w) <= 2 && s.anf.h >= 44, 'P4 ' + vname + ': gleichwertig neben dem Warenkorb (gleiche Zeile, gleiche Grösse)', s);
			ok(s.satz === SATZ, 'P4 ' + vname + ': Satz darunter', s.satz);
			ok(!s.oldSummary && !s.formOpen, 'P4 ' + vname + ': eigener Aufklapp-Knopf der Anfrage entfällt, Formular zu', s);
			await shot(page, 'p4-' + vname + '-zusammenfassung');
			await page.click('.ak-summary .ak-anf-direkt'); await sleep(300);
			const f = await page.evaluate(() => { const b = document.querySelector('.ak-anfrage'); const r = b.querySelector('.ak-anf-name').getBoundingClientRect(); return { open: b.open, focus: document.activeElement && document.activeElement.classList.contains('ak-anf-name'), inView: r.top >= 0 && r.bottom <= innerHeight }; });
			ok(f.open && f.focus && f.inView, 'P4 ' + vname + ': Knopf öffnet das Formular, Name im Bild und fokussiert', f);
			await page.fill('.ak-anf-name', 'Test Person'); await page.fill('.ak-anf-email', 'test@example.ch');
			await page.click('.ak-anf-send'); await sleep(400);
			const danke = await page.evaluate(() => (document.querySelector('.ak-anf-danke') || {}).textContent || '');
			ok(/Danke/.test(danke), 'P4 ' + vname + ': Anfrage gesendet (nachgebildeter Server)', danke);
			await shot(page, 'p4-' + vname + '-anfrage');
			ok(!errors.length, 'P4 ' + vname + ': keine JS-Fehler', errors);
			await ctx.close();
			// Leisten-Knopf öffnet ebenfalls das Formular
			({ ctx, page, errors } = await open(browser, opts, 'p4-ausnahme.html'));
			await page.click('.ak-bar .ak-bar-anf'); await sleep(300);
			ok(await page.evaluate(() => document.querySelector('.ak-anfrage').open), 'P4 ' + vname + ': Leisten-Knopf öffnet das Formular');
			// Schalter «Ich habe die Waffe schon»: keine Waffe gekauft = normaler Ablauf
			await page.evaluate(() => document.querySelector('.ak-own-cb').scrollIntoView({ block: 'center' }));
			await page.check('.ak-own-cb'); await sleep(200);
			s = await st(page);
			ok(!s.anfVis && !s.barAnf && !s.satz, 'P4 ' + vname + ': mit eigener Waffe kein Anfrage-Knopf', s);
			await ctx.close();
			// Waffe ohne Ausnahmebewilligung: wie bisher
			({ ctx, page } = await open(browser, opts, 'p1-aktiv.html'));
			s = await st(page);
			ok(!s.anfVis && !s.barAnf && s.oldSummary, 'P4 ' + vname + ': ohne Ausnahmebewilligung wie bisher', s);
			await ctx.close();
		}
	},
	async p5(browser) {
		const tage = async (opts, file, name) => {
			const ctx = await browser.newContext(opts);
			const page = await ctx.newPage();
			const errors = [];
			page.on('pageerror', e => errors.push(e.message));
			await page.clock.install({ time: new Date('2027-05-20T10:00:00+02:00') }); // Do 20.05.2027: Fenster 22.05.–19.06.
			await page.goto(url(file));
			await page.clock.runFor(800);
			const vis = await page.evaluate(() => { const z = document.querySelector('.ak-zur'); return !!z && !z.hidden; });
			if (vis) {
				await page.evaluate(() => document.querySelector('.ak-zur').scrollIntoView({ block: 'center' }));
				await page.click('.ak-zur > summary'); await page.clock.runFor(300);
			}
			const opt = await page.evaluate(() => [...document.querySelectorAll('.ak-zur-tag option')].map(o => o.value).filter(Boolean));
			// Für den Screenshot die Auswahlliste aufgeklappt zeigen (size), native Listen erscheinen sonst nicht im Bild.
			if (name) { await page.evaluate(() => { const s = document.querySelector('.ak-zur-tag'); s.size = s.options.length; s.style.height = 'auto'; s.scrollIntoView({ block: 'center' }); }); await shot(page, name); }
			await ctx.close();
			return { vis, opt, errors };
		};
		for (const [vname, opts] of [['computer', DESK], ['handy', PHONE]]) {
			let r = await tage(opts, 'p5-standard.html', 'p5-' + vname + '-abholtage');
			ok(r.vis, 'P5 ' + vname + ': Zurücklegen sichtbar (alles an Lager)', r);
			ok(JSON.stringify(r.opt) === JSON.stringify(['2027-06-03', '2027-06-10', '2027-06-17']), 'P5 ' + vname + ': Do 27.05.2027 (vorbelegt geschlossen) fehlt', r.opt);
			ok(!r.errors.length, 'P5 ' + vname + ': keine JS-Fehler', r.errors);
			r = await tage(opts, 'p5-offen.html');
			ok(r.opt[0] === '2027-05-27' && r.opt.length === 4, 'P5 ' + vname + ': ohne Schliesstage ist 27.05. wählbar', r.opt);
			r = await tage(opts, 'p5-liste.html');
			ok(JSON.stringify(r.opt) === JSON.stringify(['2027-05-27', '2027-06-17']), 'P5 ' + vname + ': eigene Liste (03.06., 10.06.) fällt weg', r.opt);
		}
	},
	async p6(browser) {
		// Eigener Browser mit Dateizugriff, damit die Freistellung (Canvas) file://-Bilder lesen darf wie im Shop die eigenen.
		const b2 = await chromium.launch({ args: ['--allow-file-access-from-files'] });
		const SLOT = { unten: [1300, 270], seite: [1300, 235] }; // gen.php weapon_slot, rifle.png 2000 x 600
		for (const slot of ['unten', 'seite']) {
			for (const id of [241, 242]) {
				const { ctx, page, errors } = await open(b2, DESK, 'p6-' + slot + '-' + id + '.html');
				await page.waitForTimeout(900);
				const r = await page.evaluate(() => {
					const w = [...document.querySelectorAll('.ak-stage img.ak-layer')].find(i => /rifle\.png/.test(i.dataset.src));
					const l = [...document.querySelectorAll('.ak-stage img.ak-layer')].find(i => /lamp\.png/.test(i.dataset.src));
					if (!w || !l) { return null; }
					const a = w.getBoundingClientRect(), b = l.getBoundingClientRect();
					return { w: [a.left, a.top, a.width], l: [b.left, b.top, b.width, b.height], cls: l.className, zw: +w.style.zIndex, zl: +l.style.zIndex };
				});
				ok(r, 'P6 ' + slot + ' ' + id + ': Lampe und Waffe auf der Bühne');
				if (r) {
					const s = r.w[2] / 2000, ls = r.l[2] / 400;
					const sx = r.w[0] + SLOT[slot][0] * s, sy = r.w[1] + SLOT[slot][1] * s;
					const v = / ak-vflip/.test(r.cls);
					// Körper im gezeigten Bild: y 30-110, gespiegelt 90-170; Klemme 110-180 bzw. 20-90.
					const body = v ? [90, 170] : [30, 110];
					const bodyMid = r.l[1] + (body[0] + body[1]) / 2 * ls;
					ok(Math.abs(r.l[0] + 200 * ls - sx) < 2, 'P6 ' + slot + ' ' + id + ': Anker waagrecht auf dem Slot', { sx, l: r.l });
					if (slot === 'unten') {
						const anc = r.l[1] + (v ? 200 - (id === 241 ? 180 : 30) : (id === 241 ? 180 : 30)) * ls;
						ok(v === (id === 241), 'P6 unten ' + id + ': nur die Lampe mit Klemme unten wird gespiegelt', r.cls);
						ok(Math.abs(anc - sy) < 2, 'P6 unten ' + id + ': Klemme am Punkt unten', { anc, sy });
						ok(r.l[1] + body[0] * ls >= sy - 1, 'P6 unten ' + id + ': Körper ganz unter der Schiene (nicht im Handschutz)', { top: r.l[1] + body[0] * ls, sy });
						ok(!/ak-cutout|ak-autocut/.test(r.cls), 'P6 unten ' + id + ': keine Freistellung nötig', r.cls);
					} else {
						ok(!v, 'P6 seite ' + id + ': nicht gespiegelt', r.cls);
						ok(Math.abs(bodyMid - sy) < 2, 'P6 seite ' + id + ': Körperachse auf dem Seitenpunkt (nicht obenauf)', { bodyMid, sy });
						ok(/ak-cutout/.test(r.cls), 'P6 seite ' + id + ': freigestellt (nicht dunkel multipliziert)', r.cls);
						ok(r.zl > r.zw, 'P6 seite ' + id + ': vor der Waffe', { zl: r.zl, zw: r.zw });
					}
				}
				ok(!errors.length, 'P6 ' + slot + ' ' + id + ': keine JS-Fehler', errors);
				if (id === 241) { await page.evaluate(() => document.querySelector('.ak-stage').scrollIntoView({ block: 'center' })); await page.locator('.ak-stage').screenshot({ path: path.join(shots, 'r3-p6-' + slot + '-klemme-unten.png') }); }
				await ctx.close();
			}
		}
		await b2.close();
	},
	async p7(browser) {
		for (const [vname, opts] of [['computer', DESK], ['handy', PHONE]]) {
			const { ctx, page, errors } = await open(browser, opts, 'p7-eltern-allein.html');
			const r = await page.evaluate(() => ({
				stage: [...document.querySelectorAll('.ak-stage .ak-ph, .ak-stage img.ak-layer')].map(e => e.title || e.alt).filter(t => /^B&T/.test(t)).length,
				checked: [...document.querySelectorAll('.ak-konfigurator input:checked')].some(i => /B&T Mündungsbremse/.test((i.closest('label,.ak-card') || i).textContent)),
			}));
			ok(r.stage === 1, 'P7 ' + vname + ': Variante aus Eltern-ID in der Vorschau', r);
			ok(r.checked, 'P7 ' + vname + ': Variante aus Eltern-ID gewählt', r);
			ok(!errors.length, 'P7 ' + vname + ': keine JS-Fehler', errors);
			await ctx.close();
		}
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
