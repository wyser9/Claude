// Ab 1.0.25 (Viktor 21.12.): Handy-Leiste, Kauf-Hinweis beim Knopf, «Paket als Anfrage senden».
// Aufruf (aus dem Repo-Stamm):
//   php wordpress/tests/ak-mobile/gen.php wordpress/armatum-konfigurator /tmp/ak-mobile.html 1
//   AK_RESTORE= php wordpress/tests/ak-mobile/gen.php wordpress/armatum-konfigurator /tmp/ak-mobile-leer.html 1
//   NODE_PATH=$(npm root -g) node wordpress/tests/ak-mobile/check-1025.js /tmp/ak-mobile.html /tmp/ak-mobile-leer.html [shotdir]
// Geprüft je Pixel 7 (412 px) und 360×740, Leiste zusätzlich Desktop 1440 (keine Leiste):
//  L1 Leiste vor dem ersten Teil sichtbar, mit Total (Preis der Waffe), Knopf gesperrt mit Grund.
//  L2 Nach dem ersten Teil: Total = Summe, Knopf frei, Leiste ganz im Fenster, nichts liegt über dem Knopf (Hit-Test).
//  L3 Leiste beim Scrollen durch die ganze Seite immer im Fenster; am Seitenende liegt nichts unter ihr (padding-bottom).
//  L4 Tippflächen in der Leiste ≥ 44 px (Paket, Warenkorb, Erwerbshinweis, «Kaufablauf»).
//  L5 Snippet 154 nachgebildet (#armatum-sticky-atc.is-on, body.asa-pad): nicht sichtbar, Abstand unten = Leistenhöhe.
//  L6 body mit transform (Theme/Off-Canvas): Leiste hängt am html und steht trotzdem unten im Fenster.
//  L7 Beim Tippen in ein Textfeld ist die Leiste weg, danach wieder da.
//  E1 Kauf-Hinweis direkt unter dem Paket-Knopf: «Für den Kauf brauchst du: …», «Bewilligungspflichtige Artikel liefern
//     wir erst nach Prüfung deiner Dokumente.» (Julia 21.12.),
//     Link /waffenerwerb/; Kurzfassung nicht doppelt. In der Leiste kompakt «Erwerb: …» + Link /waffenerwerb/.
//  A1 «Paket als Anfrage senden» unter dem Paket-Knopf, dezent (kein gefüllter Knopf), ≥ 44 px, Felder ≥ 44 px,
//     kein Häkchen, darunter Datenschutz-Hinweis mit Link (T7, Julia 21.12.). Pflichtfelder: ohne Name/E-Mail kein Aufruf.
//  A2 Senden: Nonce frisch per GET, bei abgelaufener Nonce einmal neu holen; Daten enthalten Auswahl und Link;
//     Bestätigung «Danke, wir melden uns innert 1 Arbeitstag.»; GA4 paket_anfrage genau einmal, ohne Name/E-Mail/Telefon.
//  A3 Zweite Anfrage innert einer Minute: Meldung des Servers (429) sichtbar.
const { chromium, devices } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const full = path.resolve(process.argv[2]);
const leer = path.resolve(process.argv[3]);
const shotdir = process.argv[4] || __dirname;

const views = [
	{ name: 'pixel7', opts: { ...devices['Pixel 7'], deviceScaleFactor: 2 } },
	{ name: '360', opts: { viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2, userAgent: devices['Pixel 7'].userAgent } },
	{ name: 'desktop1440', opts: { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 } },
];

// Element knapp unter die (auf dem Handy sticky) Vorschau scrollen, damit es im Screenshot nicht darunter liegt.
const below = (page, sel) => page.evaluate((sel) => {
	const st = document.querySelector('.ak-stage'), el = document.querySelector(sel);
	const off = getComputedStyle(st).position === 'sticky' ? st.offsetHeight + 24 : 16;
	window.scrollTo(0, el.getBoundingClientRect().top + scrollY - off);
}, sel);
const ga = () => { window.__ev = []; window.gtag = (t, n, p) => window.__ev.push({ n, p }); };

(async () => {
	const browser = await chromium.launch();
	let failTotal = 0;
	for (const v of views) {
		const mobile = v.name !== 'desktop1440';
		const fails = [];
		const info = {};
		const errors = [];
		const shot = async (page, name) => { await page.screenshot({ path: path.join(shotdir, `1.0.25-${v.name}-${name}.png`) }); };

		// ---------- L1: vor dem ersten Teil ----------
		{
			const ctx = await browser.newContext(v.opts);
			const page = await ctx.newPage();
			page.on('pageerror', e => errors.push(e.message));
			await page.addInitScript(ga);
			await page.goto('file://' + leer);
			await page.waitForTimeout(500);
			const r = await page.evaluate(() => {
				const bar = document.querySelector('.ak-bar');
				const cs = getComputedStyle(bar), b = bar.getBoundingClientRect();
				return { vis: cs.display !== 'none' && b.height > 0 && b.bottom <= innerHeight + 0.5 && b.top < innerHeight, total: bar.querySelector('.ak-bar-total').textContent, disabled: bar.querySelector('.ak-bar-add').disabled, hint: bar.querySelector('.ak-bar-hint').textContent };
			});
			info.vorTeil = r;
			if (mobile) {
				if (!r.vis) { fails.push('L1: Leiste vor dem ersten Teil nicht sichtbar'); }
				if (!/2.490\.00/.test(r.total)) { fails.push('L1: Total fehlt: ' + r.total); }
				if (!r.disabled || !/Wähle mindestens ein Teil/.test(r.hint)) { fails.push('L1: Knopf nicht gesperrt bzw. ohne Grund'); }
				await shot(page, 'leiste-vor-erstem-teil');
				// erstes Teil wählen (erste Optik-Karte antippen)
				await page.evaluate(() => { document.querySelector('.ak-step').open = true; });
				const card = page.locator('.ak-step').first().locator('.ak-card:not([data-id="0"])').first();
				await card.scrollIntoViewIfNeeded();
				await card.click();
				await page.waitForTimeout(400);
				const r2 = await page.evaluate(() => {
					const bar = document.querySelector('.ak-bar');
					const b = bar.getBoundingClientRect();
					const btn = bar.querySelector('.ak-bar-add'), bb = btn.getBoundingClientRect();
					const hit = document.elementFromPoint(bb.left + bb.width / 2, bb.top + bb.height / 2);
					const sum = [...document.querySelectorAll('.ak-lines li:not(.ak-free) > span:last-child')].reduce((s, e) => s + parseFloat(e.textContent.replace(/[^0-9.]/g, '')), 0);
					return { inView: b.top >= 0 && b.bottom <= innerHeight + 0.5, hitOk: !!hit && btn.contains(hit), total: bar.querySelector('.ak-bar-total').textContent, sum, disabled: btn.disabled };
				});
				info.erstesTeil = r2;
				if (!r2.inView) { fails.push('L2: Leiste nach erstem Teil nicht im Fenster'); }
				if (!r2.hitOk) { fails.push('L2: etwas liegt über dem Paket-Knopf'); }
				if (r2.disabled) { fails.push('L2: Knopf nach erstem Teil gesperrt'); }
				if (Math.abs(parseFloat(r2.total.replace(/[^0-9.]/g, '')) - r2.sum) > 0.01) { fails.push('L2: Total ' + r2.total + ' ≠ Summe ' + r2.sum); }
				await shot(page, 'leiste-nach-erstem-teil');
			} else if (r.vis) {
				fails.push('Desktop: Leiste sichtbar');
			}
			await ctx.close();
		}

		// ---------- volle Seite ----------
		const ctx = await browser.newContext(v.opts);
		const page = await ctx.newPage();
		page.on('pageerror', e => errors.push(e.message));
		await page.addInitScript(ga);
		await page.goto('file://' + full);
		await page.waitForTimeout(700);

		// E1: Kauf-Hinweis beim Knopf
		const e1 = await page.evaluate(() => {
			const add = document.querySelector('.ak-summary .ak-add');
			const kauf = document.querySelector('.ak-summary .ak-kauf');
			const out = { fails: [] };
			if (!kauf) { out.fails.push('E1: Kauf-Hinweis fehlt'); return out; }
			out.text = kauf.textContent.trim();
			if (!/^Für den Kauf brauchst du: WES \(Waffenerwerbsschein\) \+ gültige Ausweiskopie \(Pass\/ID\)\./.test(out.text)) { out.fails.push('E1: Text: ' + out.text); }
			if (!/Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente\./.test(out.text)) { out.fails.push('E1: Satz Lieferung fehlt'); }
			if (/Die Waffe liefern/.test(out.text)) { out.fails.push('E1: alter Satz «Die Waffe liefern»'); }
			const a = kauf.querySelector('a');
			if (!a || a.getAttribute('href') !== '/waffenerwerb/') { out.fails.push('E1: Link /waffenerwerb/ fehlt'); }
			// Direkt beim Knopf: zwischen Knopf und Hinweis höchstens Grund/Meldung (leer), Abstand klein
			const ab = add.getBoundingClientRect(), kb = kauf.getBoundingClientRect();
			out.abstand = Math.round(kb.top - ab.bottom);
			if (out.abstand < 0 || out.abstand > 40) { out.fails.push('E1: Hinweis nicht direkt unter dem Knopf (' + out.abstand + ' px)'); }
			const kurz = document.querySelector('.ak-summary .ak-erwerb-kurz');
			if (kurz && getComputedStyle(kurz).display !== 'none') { out.fails.push('E1: Kurzfassung doppelt sichtbar'); }
			return out;
		});
		fails.push(...e1.fails);
		info.kauf = e1.text;

		if (mobile) {
			// L3 + L4 + E1 (Leiste)
			const l = await page.evaluate(() => {
				const out = { fails: [] };
				const bar = document.querySelector('.ak-bar');
				const H = document.documentElement.scrollHeight;
				for (let y = 0; y <= H; y += 120) {
					window.scrollTo(0, y);
					const b = bar.getBoundingClientRect();
					if (b.top < 0 || b.bottom > innerHeight + 0.5 || getComputedStyle(bar).display === 'none') { out.fails.push('L3: Leiste nicht im Fenster bei ' + y); break; }
				}
				window.scrollTo(0, H);
				const last = [...document.querySelectorAll('.ak-konfigurator *')].filter(e => !e.checkVisibility || e.checkVisibility()).reduce((m, e) => Math.max(m, e.getBoundingClientRect().bottom), 0);
				out.endGap = Math.round(bar.getBoundingClientRect().top - last);
				if (out.endGap < -0.5) { out.fails.push('L3: Seitenende liegt unter der Leiste (' + out.endGap + ')'); }
				const pb = parseFloat(getComputedStyle(document.body).paddingBottom);
				out.padding = pb; out.barH = bar.offsetHeight;
				if (pb + 0.5 < bar.offsetHeight) { out.fails.push('L3: padding-bottom ' + pb + ' < Leistenhöhe ' + bar.offsetHeight); }
				const sizes = {};
				[['paket', '.ak-bar-add'], ['warenkorb', '.ak-bar-cart'], ['erwerb', '.ak-bar-hint-btn'], ['kaufablauf', '.ak-bar-kauf']].forEach(([k, s]) => {
					const el = bar.querySelector(s);
					if (!el) { out.fails.push('L4: ' + k + ' fehlt'); return; }
					const r = el.getBoundingClientRect();
					sizes[k] = Math.round(r.height);
					if (r.height < 43.5) { out.fails.push('L4: ' + k + ' < 44 px (' + r.height + ')'); }
					if (r.right > innerWidth + 0.5 || r.left < -0.5) { out.fails.push('L4: ' + k + ' ragt aus dem Fenster'); }
				});
				out.sizes = sizes;
				const hint = bar.querySelector('.ak-bar-hint-text');
				out.hint = hint ? hint.textContent : '';
				if (!/^Erwerb: WES \+ Ausweiskopie$/.test(out.hint)) { out.fails.push('E1: Leiste kompakt: ' + out.hint); }
				const k = bar.querySelector('.ak-bar-kauf');
				if (!k || k.getAttribute('href') !== '/waffenerwerb/') { out.fails.push('E1: Leiste ohne Link /waffenerwerb/'); }
				return out;
			});
			fails.push(...l.fails);
			info.leiste = { endGap: l.endGap, padding: l.padding, barH: l.barH, sizes: l.sizes, hint: l.hint };
			await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
			await page.waitForTimeout(150);
			await shot(page, 'ende-leiste');
			// Kauf-Hinweis im Bild
			await below(page, '.ak-summary .ak-total');
			await page.waitForTimeout(150);
			await shot(page, 'knopf-kaufhinweis');

			// L5: Snippet 154 nachgebildet
			const l5 = await page.evaluate(() => {
				const d = document.createElement('div');
				d.id = 'armatum-sticky-atc';
				d.className = 'is-on';
				d.innerHTML = '<span>CHF 1.00</span><button>In den Warenkorb</button>';
				d.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:9990;height:76px;background:#fff';
				document.body.appendChild(d);
				document.body.classList.add('asa-pad');
				const st = document.createElement('style');
				st.textContent = '@media (max-width:767px){body.asa-pad{padding-bottom:76px}#armatum-sticky-atc{display:flex}}';
				document.head.appendChild(st);
				const bar = document.querySelector('.ak-bar');
				const out = { shown: getComputedStyle(d).display !== 'none', pb: parseFloat(getComputedStyle(document.body).paddingBottom), barH: bar.offsetHeight };
				const bb = bar.querySelector('.ak-bar-add').getBoundingClientRect();
				const hit = document.elementFromPoint(bb.left + bb.width / 2, bb.top + bb.height / 2);
				out.hitOk = !!hit && bar.contains(hit);
				d.remove(); st.remove(); document.body.classList.remove('asa-pad');
				return out;
			});
			info.snippet154 = l5;
			if (l5.shown) { fails.push('L5: Snippet-154-Leiste sichtbar'); }
			if (Math.abs(l5.pb - l5.barH) > 1) { fails.push('L5: Abstand unten ' + l5.pb + ' statt ' + l5.barH); }
			if (!l5.hitOk) { fails.push('L5: Paket-Knopf verdeckt'); }

			// L7: Tippen blendet die Leiste aus
			await page.evaluate(() => { document.querySelector('.ak-anfrage').open = true; });
			await page.locator('.ak-anf-name').focus();
			await page.waitForTimeout(100);
			const typing = await page.evaluate(() => getComputedStyle(document.querySelector('.ak-bar')).display);
			await page.locator('.ak-anf-name').blur();
			await page.waitForTimeout(150);
			const after = await page.evaluate(() => getComputedStyle(document.querySelector('.ak-bar')).display);
			info.tippen = { beim: typing, danach: after };
			if (typing !== 'none' || after === 'none') { fails.push('L7: Leiste beim Tippen ' + typing + ', danach ' + after); }
		}

		// ---------- A1–A3: Anfrage ----------
		await page.evaluate(() => { const d = document.querySelector('.ak-anfrage'); d.open = false; });
		const a1 = await page.evaluate(() => {
			const out = { fails: [] };
			const det = document.querySelector('.ak-summary .ak-anfrage');
			if (!det) { out.fails.push('A1: Anfrage fehlt'); return out; }
			const add = document.querySelector('.ak-summary .ak-add');
			if (!(add.compareDocumentPosition(det) & Node.DOCUMENT_POSITION_FOLLOWING)) { out.fails.push('A1: Anfrage nicht unter dem Paket-Knopf'); }
			const s = det.querySelector('summary'), cs = getComputedStyle(s), ca = getComputedStyle(add);
			out.label = s.textContent.trim();
			if (out.label !== 'Paket als Anfrage senden') { out.fails.push('A1: Beschriftung ' + out.label); }
			if (cs.backgroundColor === ca.backgroundColor) { out.fails.push('A1: nicht dezent (gleicher Hintergrund wie Paket-Knopf)'); }
			out.h = Math.round(s.getBoundingClientRect().height);
			if (out.h < 44) { out.fails.push('A1: Knopf < 44 px'); }
			return out;
		});
		fails.push(...a1.fails);
		await page.locator('.ak-anfrage > summary').scrollIntoViewIfNeeded();
		await page.locator('.ak-anfrage > summary').click();
		await page.waitForTimeout(150);
		const a1b = await page.evaluate((mobile) => {
			const out = { fails: [] };
			const f = document.querySelector('.ak-anfrage-form');
			['.ak-anf-name', '.ak-anf-email', '.ak-anf-tel', '.ak-anf-text', '.ak-anf-send'].forEach(sel => {
				const el = f.querySelector(sel);
				if (!el) { out.fails.push('A1: ' + sel + ' fehlt'); return; }
				const r = el.getBoundingClientRect();
				if (mobile && r.height < 43.5) { out.fails.push('A1: ' + sel + ' < 44 px (' + r.height + ')'); }
				if (r.right > innerWidth + 0.5) { out.fails.push('A1: ' + sel + ' zu breit'); }
			});
			// T7 (Julia 21.12.): kein Häkchen, Hinweis mit Link direkt unter dem Knopf.
			if (f.querySelector('input[type=checkbox]')) { out.fails.push('A1: Häkchen noch da'); }
			const hin = f.querySelector('.ak-anf-ds');
			if (!hin) { out.fails.push('A1: Datenschutz-Hinweis fehlt'); return out; }
			const txt = hin.textContent.replace(/\s+/g, ' ').trim();
			if (txt !== 'Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der Datenschutzerklärung.') { out.fails.push('A1: Hinweis-Text: ' + txt); }
			const ds = hin.querySelector('a');
			if (!ds || !/datenschutz/.test(ds.getAttribute('href')) || ds.textContent !== 'Datenschutzerklärung') { out.fails.push('A1: Datenschutz-Link fehlt'); }
			const sb = f.querySelector('.ak-anf-send').getBoundingClientRect(), hb = hin.getBoundingClientRect();
			if (hb.top < sb.bottom - 0.5 || hb.top - sb.bottom > 30) { out.fails.push('A1: Hinweis nicht direkt unter dem Knopf (' + Math.round(hb.top - sb.bottom) + ' px)'); }
			if (hb.right > innerWidth + 0.5) { out.fails.push('A1: Hinweis zu breit'); }
			const hp = f.querySelector('.ak-anf-hp').getBoundingClientRect();
			if (hp.right > 0 && hp.left < innerWidth && hp.width > 2) { out.fails.push('A1: Honeypot sichtbar'); }
			if (document.documentElement.scrollWidth > innerWidth) { out.fails.push('A1: Überbreite ' + document.documentElement.scrollWidth); }
			return out;
		}, mobile);
		fails.push(...a1b.fails);
		await below(page, '.ak-anfrage');
		await page.waitForTimeout(100);
		await shot(page, 'anfrage-formular');
		// Pflichtfelder
		await page.locator('.ak-anf-send').click();
		await page.waitForTimeout(150);
		const leerMsg = await page.locator('.ak-anf-msg').textContent();
		await page.fill('.ak-anf-name', 'Test Kunde');
		await page.locator('.ak-anf-send').click();
		await page.waitForTimeout(150);
		const ohneMail = await page.locator('.ak-anf-msg').textContent();
		const calls0 = await page.evaluate(() => (window.__akAnf || []).length);
		if (!/Namen/.test(leerMsg) || !/E-Mail/.test(ohneMail) || calls0) { fails.push('A1: Pflichtfelder: «' + leerMsg + '» / «' + ohneMail + '» / Aufrufe ' + calls0); }
		await page.fill('.ak-anf-email', 'kunde@example.ch');
		await page.fill('.ak-anf-tel', '079 123 45 67');
		await page.fill('.ak-anf-text', 'Bitte Liefertermin.');
		await below(page, '.ak-anf-text');
		await page.evaluate(() => document.activeElement && document.activeElement.blur());
		await page.waitForTimeout(150);
		await shot(page, 'anfrage-ausgefuellt');
		await page.evaluate(() => { window.__akNonceAlt = true; window.__ev = []; }); // erste Nonce abgelaufen
		await page.evaluate(() => { const b = document.querySelector('.ak-anf-send'); b.click(); b.click(); }); // Doppeltipp = eine Anfrage
		await page.waitForTimeout(600);
		const a2 = await page.evaluate(() => {
			const out = { fails: [] };
			const calls = window.__akAnf || [];
			out.aufrufe = calls.length; out.nonces = window.__akNonce;
			if (calls.length !== 2 || window.__akNonce !== 2) { out.fails.push('A2: Nonce nicht neu geholt: ' + calls.length + ' Aufrufe, ' + window.__akNonce + ' Nonces'); }
			const d = calls[calls.length - 1] || {};
			if (d.weapon !== 1 || !/^102(,|$)/.test(d.ids) || !/waffe=1/.test(d.url) || !/teile=102/.test(d.url)) { out.fails.push('A2: Auswahl/Link fehlt: ' + JSON.stringify(d)); }
			if (d.name !== 'Test Kunde' || d.email !== 'kunde@example.ch' || d.phone !== '079 123 45 67' || 'consent' in d || d.website !== '') { out.fails.push('A2: Formulardaten falsch'); }
			const danke = document.querySelector('.ak-anf-danke');
			out.danke = danke ? danke.textContent : '';
			if (out.danke !== 'Danke, wir melden uns innert 1 Arbeitstag.') { out.fails.push('A2: Bestätigung: ' + out.danke); }
			const ev = window.__ev.filter(e => e.n === 'paket_anfrage');
			out.ga = ev.map(e => e.p);
			if (ev.length !== 1) { out.fails.push('A2: GA4 paket_anfrage ' + ev.length + '×'); }
			const s = JSON.stringify(ev);
			if (/Test Kunde|kunde@example|079 123|Liefertermin/.test(s)) { out.fails.push('A2: GA4 enthält Personendaten'); }
			if (ev[0] && (ev[0].p.waffe_id !== 1 || !ev[0].p.anzahl_teile)) { out.fails.push('A2: GA4 ohne Waffe/Teile'); }
			return out;
		});
		fails.push(...a2.fails);
		info.anfrage = { aufrufe: a2.aufrufe, nonces: a2.nonces, danke: a2.danke, ga: a2.ga };
		await below(page, '.ak-summary .ak-add');
		await page.waitForTimeout(100);
		await shot(page, 'anfrage-danke');
		await ctx.close();

		// A3: zweite Anfrage innert einer Minute (Server antwortet 429)
		{
			const c3 = await browser.newContext(v.opts);
			const p3 = await c3.newPage();
			p3.on('pageerror', e => errors.push(e.message));
			await p3.addInitScript(() => { window.__akAnf = [{}]; window.__akAnfLimit = true; });
			await p3.goto('file://' + full);
			await p3.waitForTimeout(500);
			await p3.locator('.ak-anfrage > summary').scrollIntoViewIfNeeded();
			await p3.locator('.ak-anfrage > summary').click();
			await p3.fill('.ak-anf-name', 'Test Kunde');
			await p3.fill('.ak-anf-email', 'kunde@example.ch');
			await p3.locator('.ak-anf-send').click();
			await p3.waitForTimeout(400);
			const m = await p3.locator('.ak-anf-msg').textContent();
			const dis = await p3.locator('.ak-anf-send').isDisabled();
			info.limit = m;
			if (!/warte eine Minute/.test(m) || dis) { fails.push('A3: Meldung bei 429: «' + m + '», Knopf gesperrt ' + dis); }
			await c3.close();
		}

		// ---------- L6: body mit transform ----------
		if (mobile) {
			const c6 = await browser.newContext(v.opts);
			const p6 = await c6.newPage();
			p6.on('pageerror', e => errors.push(e.message));
			await p6.addInitScript(() => document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = 'body{transform:translateZ(0)}'; document.head.appendChild(s); }));
			await p6.goto('file://' + full);
			await p6.waitForTimeout(500);
			const l6 = await p6.evaluate(() => {
				window.scrollTo(0, 1500);
				const bar = document.querySelector('.ak-bar'), b = bar.getBoundingClientRect();
				return { parent: bar.parentNode.tagName, inView: b.top >= 0 && b.bottom <= innerHeight + 0.5 };
			});
			info.transform = l6;
			if (l6.parent !== 'HTML' || !l6.inView) { fails.push('L6: body mit transform: ' + JSON.stringify(l6)); }
			await c6.close();
		}

		if (errors.length) { fails.push('JS-Fehler: ' + errors.join(' | ')); }
		failTotal += fails.length;
		console.log(v.name, fails.length ? 'FEHLER' : 'OK', JSON.stringify({ fails, info }));
	}
	await browser.close();
	process.exit(failTotal ? 1 : 0);
})();
