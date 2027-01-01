// Aufruf: node check.js <ordner aus gen.php> [shotdir]
// Ab 1.0.24 (Adapterplatte, Viktor 19.12.): je Variante Rotpunkt mit Adapterplatte wählen, die Vorschau fotografieren
// und in der Mittelspalte des Rotpunkts von oben nach unten zählen: grün = Rotpunkt, blau = Schlitten, rot = Plattenfoto.
//  - Pistole: kein Plattenfoto (rot = 0), flache Platte .ak-plate vorhanden, zwischen Unterseite Rotpunkt und Oberkante
//    Schlitten nur Platte (dunkel), kein Weiss (Optik schwebt nicht), Lücke so hoch wie die Platte (±1.5 px).
//  - Langwaffe mit Foto: unverändert wie bis 1.0.23 (Foto sichtbar, keine flache Platte).
//  - Platzhalter (Bildhinweis winkel): grauer Kasten in Plattenhöhe, Rotpunkt sitzt darauf (kein Weiss dazwischen).
const { chromium } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const fs = require('fs');
const dir = path.resolve(process.argv[2]);
const shotdir = process.argv[3] || dir;
const variants = JSON.parse(fs.readFileSync(path.join(dir, 'varianten.json'), 'utf8'));

async function pixels(page, buf) {
	return page.evaluate(async (b64) => {
		const img = new Image();
		img.src = 'data:image/png;base64,' + b64;
		await img.decode();
		const c = document.createElement('canvas');
		c.width = img.width; c.height = img.height;
		const g = c.getContext('2d');
		g.drawImage(img, 0, 0);
		const d = g.getImageData(0, 0, c.width, c.height).data;
		// Klasse je Pixel: r rot, g grün, b blau, d dunkel (Platte), p hellgrau (Platzhalter), w weiss, . anderes
		let s = '';
		for (let i = 0; i < d.length; i += 4) {
			const r = d[i], gr = d[i + 1], bl = d[i + 2];
			s += (r > 140 && gr < 90 && bl < 90) ? 'r' : (gr > 110 && r < 90 && bl < 90) ? 'g' : (bl > 120 && r < 90 && gr < 90) ? 'b'
				: (r < 80 && gr < 80 && bl < 80) ? 'd' : (r > 235 && gr > 235 && bl > 235) ? 'w' : (Math.abs(r - bl) < 12 && r > 150) ? 'p' : '.';
		}
		return { w: c.width, h: c.height, s };
	}, buf.toString('base64'));
}
function count(p, ch) { let n = 0; for (const c of p.s) { if (c === ch) { n++; } } return n; }
/** Spalte x von oben: unterste grüne Zeile des Rotpunkts, erste blaue Zeile darunter, Klassen dazwischen. */
function column(p, x) {
	let gBot = -1;
	for (let y = 0; y < p.h; y++) { if (p.s[y * p.w + x] === 'g') { gBot = y; } else if (gBot >= 0 && p.s[y * p.w + x] === 'b') { break; } }
	let bTop = -1;
	for (let y = gBot + 1; y < p.h; y++) { if (p.s[y * p.w + x] === 'b') { bTop = y; break; } }
	let gap = '';
	for (let y = gBot + 1; y < bTop; y++) { gap += p.s[y * p.w + x]; }
	return { gBot, bTop, gap };
}

(async () => {
	const browser = await chromium.launch();
	let fail = 0;
	for (const name of Object.keys(variants)) {
		const v = variants[name];
		const ctx = await browser.newContext({ viewport: { width: 1200, height: 800 }, deviceScaleFactor: 1 });
		const page = await ctx.newPage();
		const errors = [];
		page.on('pageerror', e => errors.push(e.message));
		await page.goto('file://' + path.join(dir, name + '.html'));
		await page.waitForTimeout(400);
		await page.evaluate(() => {
			document.querySelectorAll('.ak-step').forEach(d => { d.open = true; });
			document.querySelector('input[name="ak_optic"][value="2"]').click();
		});
		await page.waitForTimeout(600);
		const stage = page.locator('.ak-stage');
		const p = await pixels(page, await stage.screenshot({ path: path.join(shotdir, `platte-${name}.png`) }));
		const dom = await page.evaluate(() => {
			const st = document.querySelector('.ak-stage').getBoundingClientRect();
			const opt = [...document.querySelectorAll('.ak-stage img')].find(i => /Rotpunkt/.test(i.alt));
			const pl = document.querySelector('.ak-stage .ak-plate, .ak-stage .ak-ph');
			const r = opt ? opt.getBoundingClientRect() : null;
			const w = [...document.querySelectorAll('.ak-stage img')].find(i => /Pistole/.test(i.alt)).getBoundingClientRect();
			return {
				cx: r ? Math.round(r.left - st.left + r.width / 2) : -1,
				k: w.width / (1200 * 0.2), // Bildschirm-px pro mm (Waffenbild 1200 px × 0.2 mm)
				plate: pl ? { cls: pl.className, h: pl.getBoundingClientRect().height } : null,
				mount: !!document.querySelector('input[name="ak_mount"]:checked')
			};
		});
		const col = column(p, dom.cx);
		const res = { red: count(p, 'r'), green: count(p, 'g'), col, plate: dom.plate, k: +dom.k.toFixed(3) };
		const fails = [];
		if (!res.green) { fails.push('Rotpunkt fehlt'); }
		if (!dom.mount) { fails.push('keine Adapterplatte gewählt'); }
		if (v.pistol || v.ph) {
			const want = (v.axis > 0 ? v.axis : 3) * dom.k; // Plattenhöhe in Bildschirm-px
			if (res.red) { fails.push('Plattenfoto sichtbar (' + res.red + ' px rot)'); }
			if (!dom.plate || !(v.ph ? /ak-ph/ : /ak-plate/).test(dom.plate.cls)) { fails.push('flache Platte fehlt'); }
			if (col.gBot < 0 || col.bTop < 0) { fails.push('Spalte nicht auswertbar'); }
			if (/w/.test(col.gap)) { fails.push('Weiss zwischen Rotpunkt und Schlitten: Optik schwebt (' + col.gap + ')'); }
			if (Math.abs(col.gap.length - want) > 1.5) { fails.push('Lücke ' + col.gap.length + ' px statt Platte ' + want.toFixed(1) + ' px'); }
			if (!v.ph && !/^d+$/.test(col.gap)) { fails.push('zwischen Rotpunkt und Schlitten nicht nur Platte: ' + col.gap); }
		} else {
			if (!res.red) { fails.push('Langwaffe: Plattenfoto fehlt (sollte wie bis 1.0.23 gezeichnet werden)'); }
			if (dom.plate) { fails.push('Langwaffe: flache Platte gezeichnet'); }
		}
		if (errors.length) { fails.push('JS: ' + errors.join('; ')); }
		const ok = !fails.length;
		if (!ok) { fail++; }
		console.log((ok ? 'ok     ' : 'FEHLER ') + name, JSON.stringify({ res, fails }));
		await ctx.close();
	}
	await browser.close();
	console.log(fail ? fail + ' Fehler' : 'alle ok');
	process.exit(fail ? 1 : 0);
})();
