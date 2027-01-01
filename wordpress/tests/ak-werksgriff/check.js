// Aufruf: node check.js <ordner aus gen.php> [shotdir]
// Ab 1.0.23 (Werksgriff, Feld _ak_werks_griff, Winkel _ak_griff_winkel / _ak_neigung): je Variante die Vorschau ohne und
// mit Griff fotografieren und die Pixel zählen: rot = Werks-Griffschale, grün = gewählter Griff.
//  - Ohne Griff: Werksschale sichtbar (rot > 0), kein neuer Griff.
//  - Mit Griff: keine Werksschale mehr sichtbar (rot = 0, kein doppelter Griff), neuer Griff sichtbar, Abdeckung
//    ak-mask-griff vorhanden und die Fläche der alten Schale ganz gefüllt: höchstens 0.5 % ihrer Pixel werden weiss
//    (Lücke zwischen Abdeckung und neuem Griff).
//  - «ohne» (ohne Feld, wie bis 1.0.22): nur Information, zeigt den Rest der Werksschale neben dem senkrechten Griff.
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
		// Klasse je Pixel: r = rot, g = grün, w = weiss, . = anderes
		let s = '';
		for (let i = 0; i < d.length; i += 4) {
			const r = d[i], gr = d[i + 1], bl = d[i + 2];
			s += (r > 140 && gr < 90 && bl < 90) ? 'r' : (gr > 110 && r < 90 && bl < 90) ? 'g' : (r > 235 && gr > 235 && bl > 235) ? 'w' : '.';
		}
		return { w: c.width, h: c.height, s };
	}, buf.toString('base64'));
}
function count(p, ch) { let n = 0; for (const c of p.s) { if (c === ch) { n++; } } return n; }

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
		const stage = page.locator('.ak-stage');
		const before = await pixels(page, await stage.screenshot({ path: path.join(shotdir, `griff-${name}-ohne.png`) }));
		await page.evaluate(() => {
			document.querySelectorAll('.ak-step').forEach(d => { d.open = true; });
			document.querySelector('.ak-step[data-group="griff"] input[value="201"]').click();
		});
		await page.waitForTimeout(300);
		const after = await pixels(page, await stage.screenshot({ path: path.join(shotdir, `griff-${name}-mit.png`) }));
		const masks = await page.evaluate(() => [...document.querySelectorAll('.ak-stage .ak-mask')].map(m => m.className));
		const transform = await page.evaluate(() => { const i = [...document.querySelectorAll('.ak-stage img')].find(x => /griff/i.test(x.alt)); return i ? i.style.transform : null; });
		const res = { redBefore: count(before, 'r'), redAfter: count(after, 'r'), green: count(after, 'g'), gap: 0, transform };
		if (before.w === after.w && before.h === after.h) {
			for (let i = 0; i < before.s.length; i++) { if (before.s[i] === 'r' && after.s[i] === 'w') { res.gap++; } }
		} else {
			res.gap = -1;
		}
		const fails = [];
		if (!res.redBefore) { fails.push('ohne Griff: Werksschale nicht sichtbar'); }
		if (count(before, 'g')) { fails.push('ohne Griff: neuer Griff sichtbar'); }
		if (!res.green) { fails.push('mit Griff: neuer Griff fehlt'); }
		if (v.with) {
			if (res.redAfter) { fails.push('mit Griff: Werksschale noch sichtbar (' + res.redAfter + ' px rot, doppelt)'); }
			if (!masks.some(c => /ak-mask-griff/.test(c))) { fails.push('Abdeckung ak-mask-griff fehlt'); }
			if (res.gap < 0) { fails.push('Vorschau hat die Grösse geändert'); }
			if (res.gap > 0.005 * res.redBefore) { fails.push('Lücke: ' + res.gap + ' px der alten Schale weiss'); }
			if ((v.neigung || v.winkel) && !/rotate\(14\.04deg\)/.test(transform || '')) { fails.push('Griff nicht gedreht: ' + transform); }
		}
		if (errors.length) { fails.push('JS: ' + errors.join('; ')); }
		const ok = !fails.length;
		if (!ok) { fail++; }
		console.log((ok ? 'ok     ' : 'FEHLER ') + name + (v.with ? '' : ' (nur Information, ohne Feld)'), JSON.stringify({ res, masks, fails }));
		await ctx.close();
	}
	await browser.close();
	process.exit(fail ? 1 : 0);
})();
