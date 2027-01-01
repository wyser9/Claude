// Aufruf: node check.js <ordner aus gen.php> [shotdir]
// Ab 1.0.20 (Werks-Mündungsteil, Feld _ak_werks_muendung): je Variante die Vorschau ohne und mit Kompensator fotografieren
// und die Pixel zählen: rot = Werks-Mündungsteil, grün = gewählter Kompensator.
//  - Ohne Mündungsteil: Werksteil sichtbar (rot > 0), kein Kompensator.
//  - Mit Kompensator: kein Werksteil mehr sichtbar (rot = 0, kein doppeltes Teil), Kompensator sichtbar und sein hinteres
//    Ende an der Gewindeschulter M (gleiche x-Position wie der Beginn des Werksteils bei «ak», «flip», «vflip»).
//  - «alt» (ohne Feld, Schnitt ab M wie seit 1.0.15): nur Information, zeigt den Rest eines Werkskomps hinter M.
const { chromium } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const fs = require('fs');
const dir = path.resolve(process.argv[2]);
const shotdir = process.argv[3] || dir;
const variants = JSON.parse(fs.readFileSync(path.join(dir, 'varianten.json'), 'utf8'));

async function count(page, buf) {
	return page.evaluate(async (b64) => {
		const img = new Image();
		img.src = 'data:image/png;base64,' + b64;
		await img.decode();
		const c = document.createElement('canvas');
		c.width = img.width; c.height = img.height;
		const g = c.getContext('2d');
		g.drawImage(img, 0, 0);
		const d = g.getImageData(0, 0, c.width, c.height).data;
		const out = { red: 0, green: 0, redMinX: null, greenMinX: null, w: c.width };
		for (let i = 0; i < d.length; i += 4) {
			const r = d[i], gr = d[i + 1], bl = d[i + 2], x = (i / 4) % c.width;
			if (r > 140 && gr < 90 && bl < 90) { out.red++; out.redMinX = out.redMinX === null ? x : Math.min(out.redMinX, x); }
			if (gr > 110 && r < 90 && bl < 90) { out.green++; out.greenMinX = out.greenMinX === null ? x : Math.min(out.greenMinX, x); }
		}
		return out;
	}, buf.toString('base64'));
}

(async () => {
	const browser = await chromium.launch();
	let fail = 0;
	for (const name of Object.keys(variants)) {
		const ctx = await browser.newContext({ viewport: { width: 1200, height: 800 }, deviceScaleFactor: 1 });
		const page = await ctx.newPage();
		const errors = [];
		page.on('pageerror', e => errors.push(e.message));
		await page.goto('file://' + path.join(dir, name + '.html'));
		await page.waitForTimeout(400);
		const stage = page.locator('.ak-stage');
		const shot0 = await stage.screenshot({ path: path.join(shotdir, `${name}-ohne-muendungsteil.png`) });
		const before = await count(page, shot0);
		await page.evaluate(() => {
			document.querySelectorAll('.ak-step').forEach(d => { d.open = true; });
			document.querySelector('.ak-step[data-group="muendungsaufsatz"] input[value="201"]').click();
		});
		await page.waitForTimeout(300);
		const shot1 = await stage.screenshot({ path: path.join(shotdir, `${name}-mit-kompensator.png`) });
		const after = await count(page, shot1);
		const masks = await page.evaluate(() => [...document.querySelectorAll('.ak-stage .ak-mask')].map(m => m.className));
		const fails = [];
		if (!before.red) { fails.push('ohne Mündungsteil: Werksteil nicht sichtbar'); }
		if (before.green) { fails.push('ohne Mündungsteil: Kompensator sichtbar'); }
		if (!after.green) { fails.push('mit Kompensator: Kompensator fehlt'); }
		const info = name === 'alt';
		if (!info) {
			if (after.red) { fails.push('mit Kompensator: Werksteil noch sichtbar (' + after.red + ' px rot, doppelt)'); }
			if (!masks.some(c => /ak-mask-werks/.test(c))) { fails.push('Abdeckung ak-mask-werks fehlt'); }
			if (name !== 'pistole' && Math.abs(after.greenMinX - before.redMinX) > 2) { fails.push('Kompensator nicht an der Gewindeschulter: x ' + after.greenMinX + ' statt ' + before.redMinX); }
		}
		if (errors.length) { fails.push('JS: ' + errors.join('; ')); }
		const ok = !fails.length;
		if (!ok) { fail++; }
		console.log((ok ? 'ok     ' : 'FEHLER ') + name + (info ? ' (nur Information, ohne Feld)' : ''), JSON.stringify({ before, after, masks, fails }));
		await ctx.close();
	}
	await browser.close();
	process.exit(fail ? 1 : 0);
})();
