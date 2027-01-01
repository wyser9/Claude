// Aufruf: node check.js <ordner aus gen.php> [shotdir]
// Ab 1.0.23 (Basis / Schiene, Montage-Art «basis»): Ablauf im Browser mit der echten konfigurator.js.
//  - Zielfernrohr nur über Basis: Schritt «Basis (Schiene)» erscheint, erste Basis vorgewählt, Montage = Ringe auf
//    dem Ausgang der Basis, Knopf frei, Auswahl (selection) und Teilen-Link mit Basis, Zeilen: Waffe, Basis, Montage, Optik.
//  - Ohne Basis verlangt der Konfigurator sie («Wähle eine Basis (Schiene) für: …»), Knopf gesperrt.
//  - Vorschau: Basis sitzt auf der Waffe (Unterkante = Optik-Anker), Ringe und Zielfernrohr auf der Basis (Pixel).
//  - Rotpunkt über Basis mit Magnifier; Rotpunkt direkt auf der Waffe ohne Basis (kein Schritt Basis).
//  - ?teil=<Basis> wählt eine Optik auf dieser Basis, ?teile=Rotpunkt,Basis,Magnifier stellt alles wieder her.
const { chromium } = require('../live-guard').playwright(); // Live-Sperre (Pascal 02.01.2027)
const path = require('path');
const dir = path.resolve(process.argv[2]);
const shotdir = process.argv[3] || dir;

async function rows(page, buf, rgb) {
	return page.evaluate(async ({ b64, rgb }) => {
		const img = new Image();
		img.src = 'data:image/png;base64,' + b64;
		await img.decode();
		const c = document.createElement('canvas');
		c.width = img.width; c.height = img.height;
		const g = c.getContext('2d');
		g.drawImage(img, 0, 0);
		const d = g.getImageData(0, 0, c.width, c.height).data;
		const out = {};
		for (const [k, [r0, g0, b0]] of Object.entries(rgb)) {
			let minY = null, maxY = null, n = 0;
			for (let i = 0; i < d.length; i += 4) {
				if (Math.abs(d[i] - r0) < 25 && Math.abs(d[i + 1] - g0) < 25 && Math.abs(d[i + 2] - b0) < 25) {
					const y = Math.floor(i / 4 / c.width);
					minY = minY === null ? y : Math.min(minY, y); maxY = maxY === null ? y : Math.max(maxY, y); n++;
				}
			}
			out[k] = { n, minY, maxY };
		}
		return out;
	}, { b64: buf.toString('base64'), rgb });
}

(async () => {
	const browser = await chromium.launch();
	const fails = [];
	const errors = [];
	const open = async (name) => {
		const ctx = await browser.newContext({ viewport: { width: 1300, height: 900 }, deviceScaleFactor: 1 });
		const page = await ctx.newPage();
		page.on('pageerror', e => errors.push(name + ': ' + e.message));
		await page.goto('file://' + path.join(dir, name + '.html'));
		await page.waitForTimeout(300);
		await page.evaluate(() => document.querySelectorAll('.ak-step').forEach(d => { d.open = true; }));
		return { ctx, page };
	};
	const state = (page) => page.evaluate(() => {
		return {
			baseHidden: document.querySelector('.ak-step-base').hidden,
			bases: [...document.querySelectorAll('.ak-bases input')].map(i => +i.value),
			baseChecked: (document.querySelector('.ak-bases input:checked') || {}).value || null,
			mounts: [...document.querySelectorAll('.ak-mounts input')].map(i => +i.value),
			mountHidden: document.querySelector('.ak-step-mount').hidden,
			mags: [...document.querySelectorAll('.ak-mags input')].map(i => +i.value),
			why: document.querySelector('.ak-add-why').hidden ? '' : document.querySelector('.ak-add-why').textContent,
			disabled: document.querySelector('.ak-add').disabled,
			lines: [...document.querySelectorAll('.ak-lines li span:first-child')].map(s => s.textContent),
			url: location.href,
			stageImgs: [...document.querySelectorAll('.ak-stage img')].map(i => i.alt),
		};
	});

	// 1) Zielfernrohr über Basis.
	let { ctx, page } = await open('basis');
	const s0 = await state(page);
	if (!s0.baseHidden) { fails.push('ohne Optik: Schritt Basis sichtbar'); }
	await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-list input[value="30"]', { force: true });
	await page.waitForTimeout(300);
	let s = await state(page);
	if (s.baseHidden || s.bases.join() !== '10' || s.baseChecked !== '10') { fails.push('ZF: Basis nicht angeboten/vorgewählt ' + JSON.stringify(s)); }
	if (s.mounts.join() !== '20') { fails.push('ZF: Montage auf der Basis fehlt ' + s.mounts); }
	if (s.disabled || s.why) { fails.push('ZF mit Basis: Knopf gesperrt (' + s.why + ')'); }
	if (s.lines.join('|') !== 'Springfield M1A (Nachbildung)|Basis M1A Picatinny|Ringmontage 30|Zielfernrohr 30|Montage') { fails.push('Zeilen: ' + s.lines.join('|')); }
	const shot = await page.locator('.ak-stage').screenshot({ path: path.join(shotdir, 'basis-zf.png') });
	const px = await rows(page, shot, { waffe: [90, 60, 30], basis: [30, 60, 200], ring: [120, 120, 120], zf: [40, 150, 40] });
	// Basis liegt direkt auf der Waffe (Unterkante Basis = Oberkante Waffe), Ringe auf der Basis, ZF über den Ringen.
	if (!px.basis.n || Math.abs(px.basis.maxY + 1 - px.waffe.minY) > 2) { fails.push('Basis sitzt nicht auf der Waffe ' + JSON.stringify(px)); }
	if (!px.ring.n || Math.abs(px.ring.maxY + 1 - px.basis.minY) > 2) { fails.push('Ringe sitzen nicht auf der Basis ' + JSON.stringify(px)); }
	if (!px.zf.n || px.zf.maxY >= px.basis.minY) { fails.push('ZF nicht über der Basis ' + JSON.stringify(px)); }
	// Auswahl für den Warenkorb.
	await page.click('.ak-add');
	await page.waitForTimeout(200);
	const post = await page.evaluate(() => (window.akPosts.filter(p => /ak_add_package/.test(p.u))[0] || {}).data);
	if (!post || post.basis !== 10 || post.mount !== 20 || post.optic !== 30) { fails.push('Warenkorb-Daten ohne Basis: ' + JSON.stringify(post)); }
	await page.waitForTimeout(1700);
	s = await state(page);
	if (!/teile=30%2C10%2C20|teile=30,10,20/.test(s.url)) { fails.push('Teilen-Link ohne Basis: ' + s.url); }
	await ctx.close();

	// 2) Rotpunkt über Basis mit Magnifier, Rotpunkt direkt ohne Basis.
	({ ctx, page } = await open('basis'));
	await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-list input[value="40"]', { force: true });
	await page.waitForTimeout(200);
	s = await state(page);
	if (s.baseChecked !== '10' || !s.mountHidden || s.mags.join() !== '0,50') { fails.push('Rotpunkt über Basis: ' + JSON.stringify(s)); }
	await page.click('.ak-mags input[value="50"]', { force: true });
	await page.waitForTimeout(200);
	s = await state(page);
	if (s.disabled || s.lines.join('|') !== 'Springfield M1A (Nachbildung)|Basis M1A Picatinny|Rotpunkt Picatinny|Magnifier|Montage') { fails.push('Rotpunkt + Magnifier: ' + JSON.stringify(s.lines) + ' ' + s.why); }
	const shot2 = await page.locator('.ak-stage').screenshot({ path: path.join(shotdir, 'basis-rotpunkt-magnifier.png') });
	const px2 = await rows(page, shot2, { basis: [30, 60, 200], rd: [200, 30, 30], mag: [140, 40, 160] });
	if (!px2.rd.n || !px2.mag.n || Math.abs(px2.rd.maxY + 1 - px2.basis.minY) > 2 || Math.abs(px2.mag.maxY + 1 - px2.basis.minY) > 2) { fails.push('Rotpunkt/Magnifier nicht auf der Basis ' + JSON.stringify(px2)); }
	await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-list input[value="41"]', { force: true });
	await page.waitForTimeout(200);
	s = await state(page);
	if (!s.baseHidden || s.disabled || s.lines.join('|') !== 'Springfield M1A (Nachbildung)|Rotpunkt M1A direkt|Montage') { fails.push('Rotpunkt direkt: ' + JSON.stringify(s)); }
	await ctx.close();

	// 3) Basis fehlt in der Seite: Hinweis wie bei der Adapterschiene, Knopf gesperrt.
	({ ctx, page } = await open('fehlt'));
	await page.click('.ak-step[data-group="optik"] > .ak-step-body > .ak-list input[value="30"]', { force: true });
	await page.waitForTimeout(200);
	s = await state(page);
	if (!s.disabled || s.why !== 'Wähle eine Basis (Schiene) für: Zielfernrohr 30.' || s.mounts.length) { fails.push('ohne Basis: ' + JSON.stringify({ why: s.why, disabled: s.disabled, mounts: s.mounts })); }
	await ctx.close();

	// 4) ?teil=Basis und ?teile=Rotpunkt,Basis,Magnifier.
	({ ctx, page } = await open('teil'));
	s = await state(page);
	if (s.baseChecked !== '10' || !s.lines.includes('Basis M1A Picatinny')) { fails.push('?teil=Basis: ' + JSON.stringify(s)); }
	await ctx.close();
	({ ctx, page } = await open('teile'));
	s = await state(page);
	if (s.baseChecked !== '10' || s.lines.join('|') !== 'Springfield M1A (Nachbildung)|Basis M1A Picatinny|Rotpunkt Picatinny|Magnifier|Montage') { fails.push('?teile=: ' + JSON.stringify(s.lines)); }
	await ctx.close();

	await browser.close();
	if (errors.length) { fails.push('JS: ' + errors.join('; ')); }
	console.log(fails.length ? 'FEHLER\n' + fails.join('\n') : 'ok     Basis: Zielfernrohr, Rotpunkt + Magnifier, direkt, ohne Basis, ?teil=, ?teile=');
	process.exit(fails.length ? 1 : 0);
})();
