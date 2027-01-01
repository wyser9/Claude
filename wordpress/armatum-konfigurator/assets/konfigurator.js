/* Armatum Konfigurator – Vorschau und Paket-Auswahl */
(function ($) {
	'use strict';

	function fmt(n, cfg) {
		var parts = n.toFixed(cfg.decimals).split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, "'");
		return cfg.currency + ' ' + parts.join('.');
	}

	/**
	 * Ab 1.0.27 (Handy-Ladezeit): Kartenpreis aus price/reg statt priceHtml vom Server. Gleicher Aufbau wie wc_price()
	 * und wc_format_sale_price() von WooCommerce (Streichpreis mit Text für Screenreader). Kommt priceHtml mit (kein Preis,
	 * «Preis auf Anfrage», Preisspanne), gilt es wie bisher.
	 */
	function priceText(n, cfg) {
		var parts = Number(n || 0).toFixed(cfg.decimals).split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, esc(cfg.thouSep == null ? "'" : cfg.thouSep));
		return cfg.currency + '&nbsp;' + parts.join(esc(cfg.decSep == null ? '.' : cfg.decSep));
	}

	function amountHtml(n, cfg) {
		var t = priceText(n, cfg).split('&nbsp;');
		return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol" translate="no" dir="auto">' + t[0] + '</span>&nbsp;' + t.slice(1).join('&nbsp;') + '</bdi></span>';
	}

	function priceHtml(item, cfg) {
		if (item.priceHtml != null) { return item.priceHtml; }
		if (item.reg > item.price) {
			return '<del aria-hidden="true">' + amountHtml(item.reg, cfg) + '</del> <span class="screen-reader-text">Ursprünglicher Preis war: ' + priceText(item.reg, cfg) + '.</span>' +
				'<ins aria-hidden="true">' + amountHtml(item.price, cfg) + '</ins><span class="screen-reader-text">Aktueller Preis ist: ' + priceText(item.price, cfg) + '.</span>';
		}
		return amountHtml(item.price, cfg);
	}

	/** Ab 1.0.27: srcset eines Vorschau-Bilds (imgSet: Dateinamen im Ordner des Originals oder ganze URLs), einmal je Artikel. */
	function imgSrcset(item) {
		if (!item.imgSet || !item.img) { return ''; }
		if (item._srcset == null) {
			var dir = item.img.slice(0, item.img.lastIndexOf('/') + 1);
			item._srcset = String(item.imgSet).split(', ').map(function (c) { return /^(https?:)?\/\/|^\//.test(c) ? c : dir + c; }).join(', ');
		}
		return item._srcset;
	}

	/** Ab 1.0.27: Arbeit nach dem ersten Zeichnen der Vorschau (Safari kennt requestIdleCallback nicht). */
	function afterPaint(cb) {
		if (window.requestIdleCallback) { window.requestIdleCallback(cb, { timeout: 1500 }); return; }
		(window.requestAnimationFrame || function (f) { return setTimeout(f, 16); })(function () { setTimeout(cb, 0); });
	}

	/** Herz für «Auf die Merkliste» (ab 1.0.15). */
	var HEART = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.1C.9 8.6 3 5 6.6 5c2 0 3.4 1.1 4.4 2.5C12 6.1 13.4 5 15.4 5 19 5 21.1 8.6 19.6 11.9 17.5 16.4 12 21 12 21z" fill="currentColor" fill-opacity="0" stroke="currentColor" stroke-width="2"/></svg>';

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/** Ankerpunkt in Bildpixeln, bei gespiegeltem Bild x gespiegelt. */
	function pt(item, p) {
		if (!p) { return [0, 0]; }
		return [item.flip ? item.imgW - p[0] : p[0], item.vflip ? item.imgH - p[1] : p[1]]; // 1.0.17: senkrecht spiegeln (Lampen mit Klemme unten)
	}

	/** Länge des Platzhalters in mm: Länge des Teils (Messpunkte bzw. Feld Länge), sonst Bildbreite im Massstab. */
	function phLength(item) {
		return item.length > 0 ? item.length : item.imgW * item.mmPerPx;
	}

	/** Höhe des Platzhalters in mm (geschätzt, die Länge stimmt). */
	function phHeight(item) {
		var len = phLength(item);
		if (item.group === 'adapterschiene' && item.anchor && item.tubeAnchor) {
			var h = Math.abs(item.tubeAnchor[1] - item.anchor[1]) * item.mmPerPx;
			if (h > 2) { return h; }
		}
		if (item.tube > 0) { return item.tube * 1.5; }
		if (item.group === 'schalldaempfer') { return Math.min(50, Math.max(25, len * 0.25)); }
		return Math.min(60, Math.max(8, len * 0.3));
	}

	/**
	 * 1.0.24: Adapterplatte (Montage-Art footprint) als flache Platte statt Foto? Auf der Pistole immer (die Platte sitzt
	 * im Optik-Schnitt des Schlittens, Produktfotos sind Schräg- oder Explosionsbilder), sonst nur als Platzhalter.
	 * Liefert Breite und Höhe in mm, sonst null. Höhe = Achshöhe von Hand (_ak_achshoehe); ohne sie die aus dem Bild
	 * gemessene, auf der Pistole aber nur bis PLATE_MAX (sonst misst das Foto die Schrägansicht), sonst PLATE_H.
	 * Breite = Länge der Platte, sonst PLATE_W.
	 */
	var PLATE_H = 3, PLATE_MAX = 10, PLATE_W = 40;
	function plateBox(mount, pistol) {
		if (!mount || mount.mountType !== 'footprint' || !(pistol || mount.ph)) { return null; }
		var h = mount.axis > 0 ? mount.axis : mount.axisHeight;
		if (!(h > 0) || (pistol && !(mount.axis > 0) && h > PLATE_MAX)) { h = PLATE_H; }
		return { w: mount.length > 0 ? mount.length : PLATE_W, h: h };
	}

	/**
	 * Rechteck eines Bildes in Millimetern, wenn sein Punkt p auf (x, y) liegen soll.
	 * Platzhalter (Teil hat nur eine Schrägansicht): Lage wie der Punkt im Bild liegt
	 * (Punkt hinten = Teil ragt nach vorne, Punkt unten = Teil steht darauf, sonst mittig).
	 */
	function place(item, p, x, y) {
		var s = item.mmPerPx;
		var a = pt(item, p);
		if (item.ph) {
			var len = phLength(item), hgt = phHeight(item);
			var fx = item.imgW ? a[0] / item.imgW : 0.5, fy = item.imgH ? a[1] / item.imgH : 0.5;
			return {
				item: item, ph: true, w: len, h: hgt,
				left: fx < 0.3 ? x : (fx > 0.7 ? x - len : x - len / 2),
				top: fy < 0.35 ? y : (fy > 0.65 ? y - hgt : y - hgt / 2)
			};
		}
		return { item: item, left: x - a[0] * s, top: y - a[1] * s, w: item.imgW * s, h: item.imgH * s };
	}

	function meets(a, b) {
		return (a || []).some(function (x) { return (b || []).indexOf(x) >= 0; });
	}

	var CHAIN = ['muendungsaufsatz', 'blastregulator', 'hub', 'schalldaempfer']; // 1.0.13: Blast Regulator = Kettenende

	/** Einstieg (z.B. produkt, startseite, teilen) aus der URL, für alle GA4-Ereignisse. */
	var EINSTIEG = (function () {
		try { return (new URLSearchParams(window.location.search).get('einstieg') || '').slice(0, 40); } catch (e) { return ''; }
	})();

	/**
	 * GA4-Ereignis (ab 1.0.9). Nur wenn gtag auf der Seite ist (GA-Plugin, Einwilligung nach Snippet 52).
	 * Kein Personenbezug: nur Produkt-IDs, Artikelnummern, Namen, Preise.
	 */
	function track(name, params) {
		if (typeof window.gtag !== 'function') { return; }
		params = params || {};
		if (EINSTIEG && !params.einstieg) { params.einstieg = EINSTIEG; }
		try { window.gtag('event', name, params); } catch (e) { /* Messung darf den Konfigurator nie stören */ }
	}

	/** Teile, deren Shop-Bild im Browser freigestellt wird, damit sie das Originalteil der Waffe verdecken. */
	var AUTOCUT = ['schaft', 'griff'];
	var CUT_CACHE = {};

	/** Hintergrund vom Rand her entfernen (einfarbiger Fotohintergrund), Ergebnis als PNG zwischenspeichern. */
	function autoCut(img) {
		var url = img.getAttribute('data-src');
		var run = function () {
			try {
				var max = 900, sc = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
				var w = Math.max(1, Math.round(img.naturalWidth * sc)), h = Math.max(1, Math.round(img.naturalHeight * sc));
				var c = document.createElement('canvas');
				c.width = w; c.height = h;
				var ctx = c.getContext('2d');
				ctx.drawImage(img, 0, 0, w, h);
				var d = ctx.getImageData(0, 0, w, h), px = d.data;
				var seen = new Uint8Array(w * h), stack = [];
				var push = function (x, y) {
					var i = y * w + x;
					if (!seen[i]) { seen[i] = 1; stack.push(i); }
				};
				var x, y;
				for (x = 0; x < w; x++) { push(x, 0); push(x, h - 1); }
				for (y = 0; y < h; y++) { push(0, y); push(w - 1, y); }
				// Hintergrund = helle, wenig gesättigte Pixel, die vom Rand her zusammenhängen.
				var bg = function (i) {
					var o = i * 4, r = px[o], g = px[o + 1], b = px[o + 2];
					if (px[o + 3] < 20) { return true; }
					var mx = Math.max(r, g, b), mn = Math.min(r, g, b);
					return mn > 200 && mx - mn < 25;
				};
				while (stack.length) {
					var i = stack.pop();
					if (!bg(i)) { continue; }
					px[i * 4 + 3] = 0;
					x = i % w; y = (i - x) / w;
					if (x > 0) { push(x - 1, y); }
					if (x < w - 1) { push(x + 1, y); }
					if (y > 0) { push(x, y - 1); }
					if (y < h - 1) { push(x, y + 1); }
				}
				ctx.putImageData(d, 0, 0);
				CUT_CACHE[url] = c.toDataURL('image/png');
				img.removeAttribute('srcset'); // 1.0.27: sonst gewänne das srcset über das freigestellte Bild
				img.src = CUT_CACHE[url];
				$(img).removeClass('ak-autocut').addClass('ak-cutout');
			} catch (e) {
				// Fremdes Bild (Canvas gesperrt): Bild bleibt wie es ist, muss aber sichtbar werden (H3).
				$(img).removeClass('ak-autocut');
			}
		};
		if (img.complete && img.naturalWidth) { run(); } else {
			img.addEventListener('load', run, { once: true });
			img.addEventListener('error', function () { $(img).removeClass('ak-autocut'); }, { once: true });
		}
	}

	/**
	 * 1.0.28 (Runde 01.01., Seitenmontage): Lampen und Laser sitzen je nach Waffe unten (Slot «unten») oder seitlich
	 * (Slot «seite»), das Produktfoto hat aber nur eine Lage: mal mit der Klemme unter dem Körper (SureFire M340/M640,
	 * Holosun IRIS), mal darüber (Streamlight HL-X, Holosun P.ID). Der Anker liegt an der Klemme. Bis 1.0.27 wurde der
	 * Anker immer auf den Slot-Punkt gelegt, egal in welchem Slot: unten lag der Körper dann im Handschutz (dunkel, weil
	 * das Foto auf Weiss multipliziert wird), seitlich stand er auf dem Handschutz.
	 * Jetzt: Achse des Körpers = Punkt «Rohranker» (tubeAnchor), sonst Mitte der breiten Zeilen des Inhalts (vom Bild gemessen,
	 * sonst Bildmitte). Unten hängt der Körper unter der Klemme (Foto senkrecht gespiegelt, wenn die Klemme unten ist),
	 * seitlich liegt die Achse auf dem Slot-Punkt und das Teil wird freigestellt vor dem Handschutz gezeichnet.
	 */
	var FLEX_GROUPS = ['lampe', 'laser'];
	var BOX = {}; // Bild-URL -> [y0, y1] Körper (breite Zeilen des Inhalts) in Originalpixeln, false = nicht messbar, null = läuft
	function measureBox(item, done) {
		var url = item.img;
		if (!url || Object.prototype.hasOwnProperty.call(BOX, url)) { return; }
		BOX[url] = null;
		var im = new Image();
		im.crossOrigin = 'anonymous';
		im.onload = function () {
			try {
				var k = Math.min(1, 300 / Math.max(im.naturalWidth, im.naturalHeight));
				var w = Math.max(1, Math.round(im.naturalWidth * k)), h = Math.max(1, Math.round(im.naturalHeight * k));
				var c = document.createElement('canvas'); c.width = w; c.height = h;
				var g = c.getContext('2d'); g.drawImage(im, 0, 0, w, h);
				// Je Zeile die Breite des Inhalts (nicht weiss, nicht durchsichtig). Körper = Zeilen mit mindestens 60 % der
				// grössten Breite; die Klemme ist schmaler und zählt nicht zur Achse.
				var px = g.getImageData(0, 0, w, h).data, rw = [], max = 0, y0 = -1, y1 = -1, y, x;
				for (y = 0; y < h; y++) {
					var a0 = -1, a1 = -1;
					for (x = 0; x < w; x++) {
						var o = (y * w + x) * 4;
						if (px[o + 3] > 20 && Math.min(px[o], px[o + 1], px[o + 2]) < 225) { if (a0 < 0) { a0 = x; } a1 = x; }
					}
					rw[y] = a0 < 0 ? 0 : a1 - a0 + 1;
					max = Math.max(max, rw[y]);
				}
				for (y = 0; y < h; y++) { if (max && rw[y] >= max * 0.6) { if (y0 < 0) { y0 = y; } y1 = y; } }
				var f = (item.imgH || im.naturalHeight) / h;
				BOX[url] = y0 >= 0 ? [y0 * f, (y1 + 1) * f] : false;
			} catch (e) { BOX[url] = false; } // fremdes Bild: Bildmitte
			if (BOX[url]) { done(); }
		};
		im.onerror = function () { BOX[url] = false; };
		im.src = url;
	}
	/** Senkrechte Lage der Körperachse im Originalbild (ungespiegelt). */
	function bodyAxisY(item) {
		if (item.tubeAnchor) { return item.tubeAnchor[1]; }
		var b = BOX[item.img];
		return b ? (b[0] + b[1]) / 2 : (item.imgH || 0) / 2;
	}
	/**
	 * Lage eines Lampen-/Laserbilds im Slot: { item (ggf. gespiegelte Kopie), p (Punkt, der auf den Slot kommt), cut }.
	 * Rein rechnerisch, testbar über Konfigurator.flexPlacement.
	 */
	function flexPlacement(item, slot) {
		var ay = bodyAxisY(item);
		if (slot === 'seite') {
			return { item: item, p: [item.anchor[0], ay], cut: !item.cutout && !item.ph };
		}
		if (slot === 'unten') {
			// Klemme im angezeigten Bild unter der Körperachse? Dann senkrecht spiegeln, damit der Körper unten hängt.
			var shownAnchor = item.vflip ? item.imgH - item.anchor[1] : item.anchor[1];
			var shownAxis = item.vflip ? item.imgH - ay : ay;
			if (!item.ph && shownAnchor > shownAxis + 1) { return { item: $.extend({}, item, { vflip: !item.vflip }), p: item.anchor, cut: false }; }
		}
		return { item: item, p: item.anchor, cut: false };
	}

	var NONE = {
		optik: 'Keine Optik',
		schaft: 'Original-Schulterstütze behalten',
		hub: 'Kein HUB',
		blastregulator: 'Kein Blast Regulator',
		muendungsaufsatz: 'Original-Mündungsaufsatz behalten',
		griff: 'Original-Griff behalten',
		handgriff: 'Kein Frontgriff',
		laser: 'Kein Laser',
		lampe: 'Keine Lampe',
		zweibein: 'Kein Zweibein'
	};
	var FILTER_MIN = 6;

	function Konfigurator($root) {
		this.$root = $root;
		// 1.0.27: Daten aus <script type="application/json" class="ak-config">, älteres HTML (Seiten-Cache) mit data-config.
		var $json = $root.children('script.ak-config');
		this.cfg = $json.length ? JSON.parse($json[0].textContent) : $root.data('config');
		this.mountsById = {};
		var self = this;
		$.each(this.cfg.mounts, function (_, m) { self.mountsById[m.id] = m; });
		this.railsById = {};
		$.each(this.cfg.adapters || [], function (_, r) { self.railsById[r.id] = r; });
		this.magsById = {};
		$.each(this.cfg.mags || [], function (_, m) { self.magsById[m.id] = m; });
		this.magMountsById = {};
		$.each(this.cfg.magMounts || [], function (_, m) { self.magMountsById[m.id] = m; });
		this.basesById = {}; // 1.0.23: Basis (Schiene) unter der Optik, z.B. auf der M1A-Aufnahme
		$.each(this.cfg.bases || [], function (_, b) { self.basesById[b.id] = b; });
		this.basis = null;
		this.rails = {};
		this.merked = {}; // Ab 1.0.15: in dieser Sitzung auf die Merkliste gelegte IDs.
		this.optic = null;
		this.mount = null;
		this.mag = null;
		this.magMount = null;
		this.parts = {};
		this.groups = this.cfg.groups || [];
		this.erwerbSeq = 0;
		this.erwerbKey = ''; // Zusammenfassung ohne Teile kommt schon fertig vom Server.
		this.sperre = false;
		this.ausnahme = !!this.cfg.ausnahme; // 1.0.28 (Runde 01.01., P4): Waffe braucht eine Ausnahmebewilligung
		this.renderSteps();
		this.initBar();
		this.bind();
		if (this.cfg.restore && this.cfg.restore.length) {
			this.restore(this.cfg.restore);
		} else {
			this.preselect(parseInt(this.cfg.preselect, 10) || 0);
		}
		this.update();
		$(window).on('resize', function () { self.draw(); });
		this.initStickyTop();
		// 1.0.27 (Handy-Ladezeit, Punkt 3): Listen der übrigen Schritte erst nach dem Zeichnen der Vorschau bauen.
		afterPaint(function (d) { self.fillLazy(d); });
		var w = this.cfg.weapon;
		track('konfigurator_start', {
			waffe_id: w.id, waffe_name: w.name, artikelnummer: w.sku || '',
			waffenart: w.art === 'pistole' ? 'kurzwaffe' : 'langwaffe',
			teil_id: parseInt(this.cfg.preselect, 10) || 0
		});
		this.initMessung();
	}

	/**
	 * 1.0.28 (Abbruch-Analyse 31.12.): GA4 misst, ob Preis/Knopf und Erwerbshinweis überhaupt gesehen werden.
	 *  - konfigurator_preis_gesehen: einmal je Seitenaufruf, sobald Total und Paket-Knopf der Zusammenfassung im Fenster
	 *    stehen (ort = zusammenfassung) oder die Handy-Leiste mit Total und Knopf sichtbar ist (ort = leiste).
	 *  - konfigurator_erwerb_details: Erwerb im Detail geöffnet (Zusammenfassung «Details» oder Leiste «Details ›»).
	 *  - konfigurator_kaufablauf: Link «So läuft der Kauf ab» bzw. «Kaufablauf ›» angeklickt.
	 * Nur Ereignisse, kein Personenbezug. Ohne IntersectionObserver (alte Browser) entfällt nur preis_gesehen/zusammenfassung.
	 */
	Konfigurator.prototype.initMessung = function () {
		var self = this;
		var w = this.cfg.weapon;
		var base = function (extra) { return $.extend({ waffe_id: w.id, waffe_name: w.name || '' }, extra || {}); };
		var gesehen = false;
		var preis = function (ort) {
			if (gesehen) { return; }
			gesehen = true;
			track('konfigurator_preis_gesehen', base({ ort: ort, bereit: self.ready && !self.sperre ? 1 : 0 }));
		};
		afterPaint(function () {
			if (self.$bar && self.$bar.is(':visible')) { preis('leiste'); }
		});
		var total = this.$root.find('.ak-summary .ak-total')[0];
		if (total && window.IntersectionObserver) {
			var io = new window.IntersectionObserver(function (entries) {
				entries.forEach(function (e) {
					if (e.isIntersecting) { preis('zusammenfassung'); io.disconnect(); }
				});
			}, { threshold: 0.5 });
			io.observe(total);
		}
		var offen = {};
		var details = function (ort) {
			if (offen[ort]) { return; }
			offen[ort] = true;
			track('konfigurator_erwerb_details', base({ ort: ort }));
		};
		// Klick auf «Details» (toggle blubbert nicht, darum delegiert über den Klick, auch für neu gezeichnete Erwerbsboxen).
		this.$root.on('click', 'details.ak-erwerb-details > summary', function () {
			if (!this.parentNode.open) { details('zusammenfassung'); }
		});
		if (this.$bar) {
			this.$bar.on('click', 'button.ak-bar-hint-btn', function () { details('leiste'); });
			this.$bar.on('click', 'a.ak-bar-kauf', function () { track('konfigurator_kaufablauf', base({ ort: 'leiste' })); });
		}
		this.$root.on('click', 'a.ak-kauf-link', function () { track('konfigurator_kaufablauf', base({ ort: 'zusammenfassung' })); });
	};

	/** GA4 komponente_gewaehlt: nur bei Klick des Kunden (nicht bei Vorwahl, Wiederherstellen oder automatischer Auswahl). */
	Konfigurator.prototype.trackPick = function (typ, item) {
		if (!item) { return; }
		track('komponente_gewaehlt', {
			typ: typ, artikelnummer: item.sku || '', item_id: item.id, item_name: item.name,
			preis: item.price, waffe_id: this.cfg.weapon.id, waffe_name: this.cfg.weapon.name || '' // 1.0.28: Dimension waffe_name war (not set)
		});
	};

	/**
	 * Teilen-Link wiederherstellen (?teile=ID,ID,…, ab 1.0.9). Reihenfolge: Optik mit Montage und Magnifier,
	 * dann die Gruppen (Mündungskette zuerst), dann Adapterschienen. Was nicht (mehr) passt, fällt still weg.
	 */
	Konfigurator.prototype.restore = function (ids) {
		var self = this;
		var want = {};
		$.each(ids, function (_, id) { want[parseInt(id, 10)] = true; });
		var pick = function (list) { return (list || []).filter(function (id) { return want[id]; })[0] || 0; };
		var optic = this.cfg.optics.filter(function (o) { return want[o.id]; })[0];
		if (optic) {
			this.setOptic(optic.id, pick(optic.mounts), pick((optic.bases || []).map(function (b) { return b.id; })));
			var magId = pick(this.opticMags());
			if (magId && this.magsById[magId]) {
				this.renderMags(magId, pick(this.magMountList(this.magsById[magId])));
			}
		}
		$.each(this.groups, function (_, g) {
			var it = g.items.filter(function (x) { return want[x.id]; })[0];
			if (!it) { return; }
			if (CHAIN.indexOf(g.key) >= 0) {
				self.filterMuzzle();
				if (!self.chainFits(g.key, it.id)) { return; }
			}
			self.setPart(g.key, it.id);
			if (it.adapters && it.adapters.length) { self.renderRails(g.key, pick(it.adapters)); }
		});
	};

	/** Alle gewählten Produkt-IDs (für Teilen-Link und Erwerbs-Zusammenfassung). */
	Konfigurator.prototype.selectedIds = function () {
		var self = this;
		var ids = [];
		if (this.optic) {
			ids.push(this.optic.id);
			if (this.basis) { ids.push(this.basis.id); }
			if (this.mount) { ids.push(this.mount.id); }
			if (this.mag) { ids.push(this.mag.id); }
			if (this.mag && this.magMount) { ids.push(this.magMount.id); }
		}
		$.each(this.selectedParts(), function (_, x) {
			ids.push(x.item.id);
			if (self.rails[x.g.key]) { ids.push(self.rails[x.g.key].id); }
		});
		return ids;
	};

	/** Link auf die aktuelle Zusammenstellung. */
	Konfigurator.prototype.shareUrl = function (forShare) {
		var u = new URL(window.location.href);
		u.searchParams.set('waffe', this.cfg.weapon.id);
		u.searchParams.delete('teil');
		var ids = this.selectedIds();
		if (ids.length) { u.searchParams.set('teile', ids.join(',')); } else { u.searchParams.delete('teile'); }
		if (forShare) { u.searchParams.set('einstieg', 'teilen'); }
		u.hash = '';
		return u.toString();
	};

	Konfigurator.prototype.copyLink = function () {
		var url = this.shareUrl(true);
		var $msg = this.$root.find('.ak-share-msg');
		var done = function () { $msg.text('Link kopiert.'); };
		var fallback = function () {
			var ta = document.createElement('textarea');
			ta.value = url;
			ta.setAttribute('readonly', '');
			ta.style.position = 'absolute';
			ta.style.left = '-9999px';
			document.body.appendChild(ta);
			ta.select();
			var ok = false;
			try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
			document.body.removeChild(ta);
			if (ok) { done(); } else { $msg.text(url); }
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(url).then(done, fallback);
		} else {
			fallback();
		}
		track('konfigurator_link_kopiert', { waffe_id: this.cfg.weapon.id, anzahl_teile: this.selectedIds().length });
	};

	/** Erwerbs-Zusammenfassung vom Server holen (Regeln stehen zentral in AK_Erwerb). */
	Konfigurator.prototype.loadErwerb = function () {
		var self = this;
		var ids = this.selectedIds().join(',');
		var key = (this.own ? 'own:' : '') + ids; // 1.0.28: Kundenwaffe ohne eigene Bedingung, Kombinationsregeln bleiben
		if (key === this.erwerbKey) { return; }
		this.erwerbKey = key;
		var seq = ++this.erwerbSeq;
		clearTimeout(this.erwerbTimer);
		var $box = this.$root.find('.ak-erwerb').addClass('ak-loading');
		this.erwerbTimer = setTimeout(function () {
			$.post(self.cfg.erwerbUrl, { weapon: self.cfg.weapon.id, ids: ids, own_weapon: self.own ? 1 : 0 }).done(function (res) {
				if (seq !== self.erwerbSeq || !res || !res.data) { return; }
				$box.html(res.data.html);
				self.sperre = !!res.data.sperre;
				if (typeof res.data.ausnahme !== 'undefined') { self.ausnahme = !!res.data.ausnahme; } // 1.0.28 (P4)
				self.teilePflicht = !!res.data.teile_pflicht; // 1.0.28 (Julia 30.12.)
				// 1.0.28 (Nachauftrag 4): Schalldämpfer ohne Rückstossverstärker an Pistole mit kippendem Lauf.
				self.$root.find('.ak-technik').html(res.data.technik || '').prop('hidden', !res.data.technik);
				self.zurIntro();
				self.updateButton();
				self.barHint();
			}).fail(function () {
				if (seq !== self.erwerbSeq) { return; }
				$box.html('<p class="ak-erwerb-abkl">Wir klären die Erwerbsbedingung für diese Waffe ab und melden uns vor der Bestellung.</p>'); // 1.0.28 (Julia 31.12.)
				self.barHint();
			}).always(function () {
				if (seq === self.erwerbSeq) { $box.removeClass('ak-loading'); }
			});
		}, 200);
	};

	Konfigurator.prototype.card = function (item, name, extra, type) {
		return '<label class="ak-card" data-id="' + item.id + '"' + (type ? ' data-type="' + esc(type) + '"' : '') + ' data-search="' + esc((item.name + ' ' + (item.brand || '')).toLowerCase()) + '" data-brand="' + esc(item.brand || '') + '">' +
			'<input type="radio" name="' + name + '" value="' + item.id + '">' +
			'<img src="' + esc(item.thumb) + '" alt="" loading="lazy">' +
			'<span class="ak-card-text"><span class="ak-card-name">' + esc(item.name) + '</span>' +
			'<span class="ak-card-price">' + priceHtml(item, this.cfg) + '</span>' +
			'<span class="ak-card-stock">' + esc(item.stock) + (extra ? ' · ' + esc(extra) : '') + '</span>' +
			(item.hinweis ? '<span class="ak-card-hint">' + esc(item.hinweis) + '</span>' : '') +
			(item.erwerb ? '<span class="ak-card-erwerb">Erwerb: ' + esc(item.erwerb) + '</span>' : '') + '</span>' +
			'</label>';
	};

	Konfigurator.prototype.noneCard = function (name, label) {
		return '<label class="ak-card ak-card-none" data-id="0"><input type="radio" name="' + name + '" value="0" checked>' +
			'<span></span><span class="ak-card-text"><span class="ak-card-name">' + esc(label) + '</span></span></label>';
	};

	/** Suche und Herstellerfilter, sobald eine Liste mehr als FILTER_MIN Artikel hat. */
	Konfigurator.prototype.filterBar = function (items, chips) {
		if (items.length <= FILTER_MIN) { return ''; }
		var chipHtml = '';
		if (chips && chips.length) {
			chipHtml = '<div class="ak-type-chips" role="group" aria-label="Art"><button type="button" class="ak-chip is-active" data-type="" aria-pressed="true">Alle (' + items.length + ')</button>';
			$.each(chips, function (_, c) {
				chipHtml += '<button type="button" class="ak-chip" data-type="' + esc(c.type) + '" aria-pressed="false" title="' + esc(c.title) + '">' + esc(c.label) + ' (' + c.n + ')</button>';
			});
			chipHtml += '</div>';
		}
		var brands = [];
		$.each(items, function (_, it) {
			if (it.brand && brands.indexOf(it.brand) < 0) { brands.push(it.brand); }
		});
		brands.sort();
		var html = chipHtml + '<div class="ak-filter"><input type="search" class="ak-search" placeholder="Suchen …" aria-label="Suchen">';
		if (brands.length > 1) {
			html += '<select class="ak-brand" aria-label="Hersteller"><option value="">Alle Hersteller</option>';
			$.each(brands, function (_, b) { html += '<option value="' + esc(b) + '">' + esc(b) + '</option>'; });
			html += '</select>';
		}
		return html + '</div>';
	};

	/** Pistole: Optik-Schritt heisst «Rotpunkt» (nur Rotpunkte, direkt oder mit Adapterplatte). */
	Konfigurator.prototype.isPistol = function () {
		return this.cfg.weapon && this.cfg.weapon.art === 'pistole';
	};

	Konfigurator.prototype.noneOptic = function () {
		return this.isPistol() ? 'Kein Rotpunkt' : NONE.optik;
	};

	Konfigurator.prototype.step = function (key, title, inner, open) {
		return '<details class="ak-step" data-group="' + esc(key) + '"' + (open ? ' open' : '') + '>' +
			'<summary><span class="ak-step-title">' + esc(title) + '</span><span class="ak-step-choice"></span></summary>' +
			'<div class="ak-step-body">' + inner + '</div></details>';
	};

	Konfigurator.prototype.renderSteps = function () {
		var self = this;
		var html = '';
		var pistol = this.isPistol();
		// 1.0.27 (Handy-Ladezeit, Punkt 3): Sofort gebaut werden der offene erste Schritt und Schritte, die ?teil= oder
		// ?teile= betreffen (bei der Mündungskette alle Kettenglieder). Die übrigen Listen kommen nach dem ersten Zeichnen
		// (fillLazy) oder spätestens beim Aufklappen (fillStep). Der Kopf jedes Schritts steht immer sofort da.
		var want = {};
		$.each(this.cfg.restore || [], function (_, id) { want[parseInt(id, 10)] = true; });
		if (parseInt(this.cfg.preselect, 10)) { want[parseInt(this.cfg.preselect, 10)] = true; }
		var eager = {};
		$.each(this.groups, function (_, g) {
			if (g.items.some(function (it) { return want[it.id]; })) {
				eager[g.key] = true;
				if (CHAIN.indexOf(g.key) >= 0) { $.each(CHAIN, function (_, k) { eager[k] = true; }); }
			}
		});
		this.lazy = {};
		if (this.cfg.optics.length) {
			var list = this.noneCard('ak_optic', this.noneOptic());
			// 1.0.13: Art-Filter «Zielfernrohr» (Mittelrohr, braucht Montage) / «Rotpunkt / direkt» (eigene Halterung
			// oder Footprint), aus dem vorhandenen Feld direct. Nur wenn beide Arten vorkommen (Pistole: nur Rotpunkte).
			var nZf = 0;
			$.each(this.cfg.optics, function (_, o) {
				var base = o.bases && o.bases.length; // 1.0.23: nur über eine Basis (Schiene) auf der Waffe
				var sub = base ? 'auf Basis (Schiene)' : (o.mounts && o.mounts.length ? 'mit Adapterplatte' : (pistol ? 'direkt auf Schlitten' : 'direkt auf Schiene'));
				if (!o.direct) { nZf++; }
				list += self.card(o, 'ak_optic', o.direct ? sub : 'Mittelrohr ' + o.tube + 'mm' + (base ? ', auf Basis (Schiene)' : ''), o.direct ? 'direkt' : 'zf');
			});
			var nDir = this.cfg.optics.length - nZf;
			var chips = !pistol && nZf && nDir ? [
				{ type: 'zf', label: 'Zielfernrohr', n: nZf, title: 'Optik mit Mittelrohr, wird mit Montage (Ringe) aufgesetzt' },
				{ type: 'direkt', label: 'Rotpunkt / direkt', n: nDir, title: 'Rotpunkt und Optik mit eigener Halterung oder Adapterplatte' }
			] : null;
			html += this.step('optik', pistol ? 'Rotpunkt' : 'Optik', this.filterBar(this.cfg.optics, chips) + '<div class="ak-list" role="radiogroup">' + list + '</div>' +
				'<div class="ak-step-base" hidden><h4>Basis (Schiene)</h4><div class="ak-list ak-bases" role="radiogroup"></div></div>' +
				'<div class="ak-step-mount" hidden><h4>Montage</h4><div class="ak-mount-filter"></div><div class="ak-list ak-mounts" role="radiogroup"></div></div>' +
				'<div class="ak-step-mag" hidden><h4>Magnifier dazu?</h4><div class="ak-list ak-mags" role="radiogroup"></div>' +
				'<div class="ak-step-magmount" hidden><h4>Halterung für den Magnifier</h4><div class="ak-list ak-magmounts" role="radiogroup"></div></div></div>', true);
		}
		$.each(this.groups, function (i, g) {
			var note = g.key === 'schalldaempfer' ? 'Kein Schalldämpfer passt direkt auf das Mündungsgewinde. Wähle zuerst einen passenden HUB.' : g.key === 'hub' ? 'Für die gewählte Mündung ist kein HUB erfasst.' : '';
			var inner = function () {
				var list = self.noneCard('ak_g_' + g.key, NONE[g.key] || 'Kein ' + g.label);
				$.each(g.items, function (_, it) { list += self.card(it, 'ak_g_' + g.key, it.adapters && it.adapters.length ? 'mit Adapterschiene' : ''); });
				return (note ? '<p class="ak-step-note">' + esc(note) + '</p>' : '') + self.filterBar(g.items) + '<div class="ak-list" role="radiogroup">' + list + '</div>' +
					'<div class="ak-step-adapter" hidden><h4>Adapterschiene</h4><div class="ak-list ak-adapters" role="radiogroup"></div></div>';
			};
			var open = !html;
			if (open || eager[g.key]) {
				html += self.step(g.key, g.label, inner(), open);
			} else {
				self.lazy[g.key] = inner;
				html += self.step(g.key, g.label, '', false);
			}
		});
		this.$root.find('.ak-steps').html(html);
	};

	/**
	 * Ab 1.0.27: Liste eines später gebauten Schritts einsetzen und den Stand übernehmen (Auswahl, Adapterschiene,
	 * Passung in der Mündungskette, Suchfilter). Ohne Wirkung, wenn der Schritt schon gebaut ist.
	 */
	Konfigurator.prototype.fillStep = function (key) {
		if (!this.lazy || !this.lazy[key]) { return; }
		var build = this.lazy[key];
		delete this.lazy[key];
		var $step = this.$root.find('.ak-step[data-group="' + key + '"]');
		$step.children('.ak-step-body').html(build());
		var it = this.parts[key];
		$step.find('input[name="ak_g_' + key + '"][value="' + (it ? it.id : 0) + '"]').prop('checked', true);
		if (it && it.adapters && it.adapters.length) { this.renderRails(key, this.rails[key] ? this.rails[key].id : 0); }
		if (CHAIN.indexOf(key) >= 0) { this.filterMuzzle(); }
	};

	/** Ab 1.0.27: alle noch fehlenden Listen bauen, in Etappen (höchstens ein paar Schritte je Leerlauf). */
	Konfigurator.prototype.fillLazy = function (deadline) {
		var self = this;
		var keys = Object.keys(this.lazy || {});
		while (keys.length) {
			this.fillStep(keys.shift());
			if (deadline && deadline.timeRemaining && deadline.timeRemaining() < 4) { break; }
		}
		if (keys.length) { afterPaint(function (d) { self.fillLazy(d); }); }
	};

	Konfigurator.prototype.bind = function () {
		var self = this;
		var $steps = this.$root.find('.ak-steps');
		// 1.0.27: Schritt vor dem Aufklappen bauen (Klick), sonst spätestens beim Öffnen (toggle, auch per Skript).
		$steps.on('click', '.ak-step > summary', function () { self.fillStep($(this).parent().data('group')); });
		if ($steps[0] && $steps[0].addEventListener) {
			$steps[0].addEventListener('toggle', function (e) {
				var d = e.target;
				if (d && d.open && d.classList && d.classList.contains('ak-step')) { self.fillStep(d.getAttribute('data-group')); }
			}, true);
		}
		$steps.on('change', '.ak-step[data-group="optik"] > .ak-step-body > .ak-list input', function () {
			self.setOptic(parseInt(this.value, 10));
			self.trackPick('optik', self.optic);
			self.update();
			self.collapse($(this).closest('.ak-step'), !!self.optic); // 1.0.28 (Runde 01.01., P3)
		});
		$steps.on('change', '.ak-bases input', function () {
			self.setBasis(parseInt(this.value, 10));
			self.trackPick('basis', self.basis);
			self.update();
		});
		$steps.on('change', '.ak-mounts input', function () {
			self.mount = self.mountsById[parseInt(this.value, 10)] || null;
			self.trackPick('montage', self.mount);
			self.renderMags(self.mag ? self.mag.id : 0, self.magMount ? self.magMount.id : 0);
			self.update();
			self.collapse($(this).closest('.ak-step-mount'), !!self.mount); // 1.0.28 (Runde 01.01., P3)
		});
		$steps.on('change', '.ak-mags input', function () {
			self.setMag(parseInt(this.value, 10));
			self.trackPick('magnifier', self.mag);
			self.update();
		});
		$steps.on('change', '.ak-magmounts input', function () {
			self.magMount = self.magMountsById[parseInt(this.value, 10)] || null;
			self.trackPick('magnifier_montage', self.magMount);
			self.update();
		});
		$steps.on('change', '.ak-step:not([data-group="optik"]) > .ak-step-body > .ak-list input', function () {
			var key = $(this).closest('.ak-step').data('group');
			self.setPart(key, parseInt(this.value, 10));
			self.trackPick(key, self.parts[key]);
			self.update();
			self.collapse($(this).closest('.ak-step'), !!self.parts[key]); // 1.0.28 (Runde 01.01., P3)
		});
		// 1.0.28 (Runde 01.01., P3): «ändern» klappt die Liste wieder auf.
		$steps.on('click', '.ak-change', function (e) {
			e.preventDefault();
			var $box = $(this).closest('.ak-step-mount').length ? $(this).closest('.ak-step-mount') : $(this).closest('.ak-step');
			$box.removeClass('ak-zu');
			self.pickedRows();
			var $in = $box.find($box.hasClass('ak-step-mount') ? '.ak-mounts input:checked' : '> .ak-step-body > .ak-list input:checked').first();
			if ($in.length) {
				var card = $in.closest('.ak-card')[0];
				var list = card && card.parentNode;
				if (list && list.scrollHeight > list.clientHeight) { list.scrollTop = card.offsetTop - list.offsetTop - 8; }
				$in[0].focus({ preventScroll: true });
			}
		});
		$steps.on('change', '.ak-adapters input', function () {
			var key = $(this).closest('.ak-step').data('group');
			self.rails[key] = self.railsById[parseInt(this.value, 10)] || null;
			self.trackPick('adapter_' + key, self.rails[key]);
			self.update();
		});
		$steps.on('input change', '.ak-search, .ak-brand', function () {
			var $m = $(this).closest('.ak-step-mount');
			self.applyFilter($m.length ? $m : $(this).closest('.ak-step'));
		});
		$steps.on('click', '.ak-chip', function () {
			$(this).addClass('is-active').attr('aria-pressed', 'true').siblings('.ak-chip').removeClass('is-active').attr('aria-pressed', 'false');
			self.applyFilter($(this).closest('.ak-step'));
		});
		this.$add.on('click', function () { self.add(); });
		this.$root.find('.ak-report-send').on('click', function () { self.report(); });
		this.$root.find('.ak-share-copy').on('click', function () { self.copyLink(); });
		this.$root.find('.ak-lines').on('click', '.ak-merk', function () { self.remember([parseInt($(this).data('id'), 10)], $(this)); });
		this.$root.find('.ak-merk-alle').on('click', function () { self.remember([self.cfg.weapon.id].concat(self.selectedIds()), $(this)); });		this.$root.find('.ak-mail-send').on('click', function () { self.mailMe($(this)); });
		this.$root.find('.ak-anf-send').on('click', function () { self.anfrage($(this)); }); // 1.0.25
		this.$root.find('.ak-anf-direkt').on('click', function () { self.openAnfrage('zusammenfassung'); }); // 1.0.28 (P4)
		this.$root.find('.ak-anfrage').on('input change', 'input, textarea', function () { self.$root.find('.ak-anf-msg.ak-error').removeClass('ak-error').text(''); });
		// 1.0.27 (Pascal 28.12., Julia 28.12.): «Zurücklegen, im Laden bezahlen».
		this.$root.find('.ak-zur-send').on('click', function () { self.zuruecklegen($(this)); });
		// 1.0.28 (Viktor 30.12.): «Ich habe die Waffe schon»: nur Teile in den Warenkorb, Total ohne Waffe.
		this.$root.find('.ak-own-cb').on('change', function () { self.own = !!this.checked; self.update(); });
		this.$root.find('.ak-zur').on('toggle', function () { if (this.open) { self.zurTage(); } })
			.on('input change', 'input, textarea, select', function () { self.$root.find('.ak-zur-msg.ak-error').removeClass('ak-error').text(''); });
	};

	/**
	 * 1.0.27 (Pascal 28.12., Julia 28.12., Viktor 28.12.): Wunschtag für «Zurücklegen» wie auf dem Server
	 * (class-ak-zuruecklegen.php): Auswahlliste der Ladentage im Fenster [heute + 2, heute + 30] Tage, Europe/Zurich.
	 * Ladentage = cfg.zurTage.wt (ISO-Wochentage, Standard Donnerstag) plus cfg.zurTage.daten (z.B. offene Samstage),
	 * beides aus den Einstellungen. Die Seite kann im Cache liegen, darum filtert der Browser mit dem heutigen Datum.
	 * Feiertage nicht berücksichtigt.
	 */
	var WOTAG = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
	var ZUR_KEIN_TAG = 'Zurzeit kein Abholtag wählbar, bitte schick uns eine Anfrage.';
	function zurHeute() {
		try {
			var p = {};
			new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Zurich', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date())
				.forEach(function (x) { p[x.type] = x.value; });
			if (p.year && p.month && p.day) { return p.year + '-' + p.month + '-' + p.day; }
		} catch (e) { /* alter Browser: lokales Datum */ }
		var d = new Date();
		return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
	}
	function zurDate(ymd) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || ''); return m ? new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])) : null; }
	function zurYmd(d) { return d.toISOString().slice(0, 10); }
	function zurPlus(d, n) { return new Date(d.getTime() + n * 86400000); }
	function zurDatum(ymd) { var d = zurDate(ymd); return d ? WOTAG[d.getUTCDay()] + ', ' + ymd.slice(8, 10) + '.' + ymd.slice(5, 7) + '.' + ymd.slice(0, 4) : ''; }
	/** Wählbare Tage (Y-m-d) im Fenster; t = cfg.zurTage { wt: [ISO], daten: [Y-m-d], zu: [Y-m-d] (1.0.28: Schliesstage) }. */
	function zurListe(t, heute) {
		t = t || {};
		var wt = t.wt || [], daten = t.daten || [], zu = t.zu || [], h = zurDate(heute || zurHeute()), out = [];
		for (var i = 2; i <= 30; i++) {
			var d = zurPlus(h, i), iso = d.getUTCDay() || 7, ymd = zurYmd(d);
			if (zu.indexOf(ymd) !== -1) { continue; } // 1.0.28 (Runde 01.01., P5): Schliesstag
			if (wt.indexOf(iso) !== -1 || daten.indexOf(ymd) !== -1) { out.push(ymd); }
		}
		return out;
	}

	/** Auswahlliste beim Öffnen füllen (Auswahl bleibt, wenn der Tag noch wählbar ist). Leer: Hinweis, Senden gesperrt. */
	Konfigurator.prototype.zurTage = function () {
		var $sel = this.$root.find('.ak-zur-tag'), alt = $sel.val(), tage = zurListe(this.cfg.zurTage);
		var html = tage.length ? '<option value="">Bitte Tag wählen</option>' + tage.map(function (y) {
			return '<option value="' + y + '"' + (y === alt ? ' selected' : '') + '>' + esc(zurDatum(y)) + '</option>';
		}).join('') : '<option value="">' + esc(ZUR_KEIN_TAG) + '</option>';
		$sel.html(html).prop('disabled', !tage.length);
		this.$root.find('.ak-zur-send').prop('disabled', !tage.length);
		return tage;
	};

	/**
	 * 1.0.27 (Pascal 28.12., Julia 28.12.): Knopf nur, wenn alle Positionen an Lager sind (lager «instock», Waffe und
	 * Teile, nicht die Gratis-Montage), das Paket in den Warenkorb dürfte und keine Erwerbssperre gilt.
	 * Aufruf aus updateButton(), also bei jeder Teileänderung und nach dem Erwerbshinweis.
	 */
	/**
	 * 1.0.28 (Julia 30.12.): Einleitung des Zurücklegens. Mit «Ich habe die Waffe schon» der Satz für Teile, der Zusatz
	 * zu den Erwerbsdokumenten nur, wenn mindestens ein Teil bewilligungspflichtig ist (teile_pflicht vom Server).
	 * Gleich wie AK_Zuruecklegen::intro().
	 */
	Konfigurator.prototype.zurIntro = function () {
		var $p = this.$root.find('.ak-zur-intro');
		if (!$p.length) { return; }
		var t = this.own ? ($p.attr('data-kunde') || '') + (this.teilePflicht ? ($p.attr('data-pflicht') || '') : '') : ($p.attr('data-paket') || '');
		if (t && $p.text() !== t) { $p.text(t); }
	};

	Konfigurator.prototype.zurShow = function () {
		var $box = this.$root.find('.ak-zur');
		if (!$box.length || $box.data('gesendet')) { return; }
		var show = !!this.cfg.zurUrl && !!this.ready && !this.sperre && !!this.allInStock;
		if ($box.prop('hidden') !== !show) {
			$box.prop('hidden', !show);
			if (!show) { $box.prop('open', false); }
		}
	};

	/**
	 * 1.0.27 (Pascal 28.12., Julia 28.12.): «Zurücklegen, im Laden bezahlen». Wie anfrage(): nur Mail an info@ (Server),
	 * keine Kundenmail, Nonce jedes Mal frisch. Der Server prüft Lager und Wunschtag nochmals. GA4 paket_zurueckgelegt
	 * ohne Personendaten. Julia: nie «Reservation» im Kundentext.
	 */
	Konfigurator.prototype.zuruecklegen = function ($btn) {
		var self = this;
		if (this.sendingZur) { return; }
		var $box = this.$root.find('.ak-zur');
		var $msg = $box.find('.ak-zur-msg').removeClass('ak-error').text('');
		var val = function (c) { return $.trim($box.find(c).val() || ''); };
		var name = val('.ak-zur-name'), email = val('.ak-zur-email'), tel = val('.ak-zur-tel'), tag = val('.ak-zur-tag');
		var err = function (t, c) { $msg.addClass('ak-error').text(t); if (c) { $box.find(c).trigger('focus'); } };
		// Meldungen wie auf dem Server (class-ak-zuruecklegen.php).
		if (!name) { return err('Bitte gib deinen Namen an.', '.ak-zur-name'); }
		if (!/^[^@\s<>,;"()]+@[^@\s<>,;"()]+\.[^@\s<>,;"()]+$/.test(email)) { return err('Bitte eine gültige E-Mail-Adresse eingeben.', '.ak-zur-email'); }
		if (!/^[0-9 +()\-\/.]{3,30}$/.test(tel)) { return err('Bitte gib deine Telefonnummer an (nur Ziffern), damit wir dich erreichen können.', '.ak-zur-tel'); }
		var tage = this.zurTage(); // nochmals filtern (Seite kann seit Mitternacht offen sein)
		if (!tage.length) { return err(ZUR_KEIN_TAG); }
		if (tage.indexOf(tag) === -1) { return err('Bitte wähle einen Wunschtag für die Abholung.', '.ak-zur-tag'); }
		var ids = this.selectedIds();
		var data = {
			name: name, email: email, phone: tel, tag: tag, message: $box.find('.ak-zur-text').val() || '',
			website: $box.find('.ak-zur-hp').val(), weapon: this.cfg.weapon.id, ids: ids.join(','), url: this.shareUrl(false),
			own_weapon: this.own ? 1 : 0 // 1.0.28: nur Teile, Mail mit «Kundenwaffe»
		};
		var own = !!this.own;
		this.sendingZur = true;
		$btn.prop('disabled', true).addClass('loading');
		var reset = function () { self.sendingZur = false; $btn.prop('disabled', false).removeClass('loading'); };
		var fail = function (xhr) {
			$msg.addClass('ak-error').text(xhr && xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Senden fehlgeschlagen. Bitte versuch es nochmals.');
			reset();
		};
		var send = function (retry) {
			$.ajax({ url: self.cfg.zurNonce, type: 'GET', cache: false, dataType: 'json' }).done(function (n) {
				data.nonce = n && n.data ? n.data.nonce : '';
				$.post(self.cfg.zurUrl, data).done(function (res) {
					$box.data('gesendet', true); // Bestätigung stehen lassen, auch wenn danach ein Teil geändert wird.
					$box.find('.ak-zur-form').html('<p class="ak-anf-danke" role="status" tabindex="-1">' + esc(res.data.message) + '</p>');
					$box.find('.ak-anf-danke').trigger('focus');
					$(document.documentElement).removeClass('ak-typing');
					track('paket_zurueckgelegt', {
						waffe_id: self.cfg.weapon.id, waffe_name: self.cfg.weapon.name || '', artikelnummer: self.cfg.weapon.sku || '',
						anzahl_teile: ids.length, value: self.total, currency: 'CHF', kundenwaffe: own ? 1 : 0
					});
					reset();
				}).fail(function (xhr) {
					if (retry && xhr.status === 403 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.nonce) { send(false); return; }
					fail(xhr);
				});
			}).fail(fail);
		};
		send(true);
	};

	/**
	 * 1.0.25 (Viktor 21.12.): «Paket als Anfrage senden». Geht nur an info@ (Server), der Kunde bekommt keine Mail,
	 * nur die Bestätigung hier. Nonce wird jedes Mal frisch geholt (die Seite kann aus dem Cache kommen).
	 * GA4 paket_anfrage ohne Personendaten.
	 */
	Konfigurator.prototype.anfrage = function ($btn) {
		var self = this;
		if (this.sendingAnfrage) { return; }
		var $box = this.$root.find('.ak-anfrage');
		var $msg = $box.find('.ak-anf-msg').removeClass('ak-error').text('');
		var val = function (c) { return $.trim($box.find(c).val() || ''); };
		var name = val('.ak-anf-name'), email = val('.ak-anf-email'), tel = val('.ak-anf-tel');
		var err = function (t, c) { $msg.addClass('ak-error').text(t); if (c) { $box.find(c).trigger('focus'); } };
		// T8 (Texte für Julia): Meldungen wie auf dem Server (class-ak-anfrage.php).
		if (!name) { return err('Bitte gib deinen Namen an.', '.ak-anf-name'); }
		if (!/^[^@\s<>,;"()]+@[^@\s<>,;"()]+\.[^@\s<>,;"()]+$/.test(email)) { return err('Bitte eine gültige E-Mail-Adresse eingeben.', '.ak-anf-email'); }
		if (tel && !/^[0-9 +()\-\/.]{3,30}$/.test(tel)) { return err('Bitte die Telefonnummer nur mit Ziffern angeben (oder leer lassen).', '.ak-anf-tel'); }
		// T7 (Julia 21.12.): kein Häkchen mehr, nur der Datenschutz-Hinweis unter dem Knopf.
		var data = {
			name: name, email: email, phone: tel, message: $box.find('.ak-anf-text').val() || '',
			website: $box.find('.ak-anf-hp').val(), weapon: this.cfg.weapon.id, ids: this.selectedIds().join(','), url: this.shareUrl(false)
		};
		var ids = this.selectedIds();
		this.sendingAnfrage = true;
		$btn.prop('disabled', true).addClass('loading');
		var reset = function () { self.sendingAnfrage = false; $btn.prop('disabled', false).removeClass('loading'); };
		var fail = function (xhr) {
			$msg.addClass('ak-error').text(xhr && xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Senden fehlgeschlagen. Bitte versuch es nochmals.');
			reset();
		};
		var send = function (retry) {
			$.ajax({ url: self.cfg.anfrageNonce, type: 'GET', cache: false, dataType: 'json' }).done(function (n) {
				data.nonce = n && n.data ? n.data.nonce : '';
				$.post(self.cfg.anfrageUrl, data).done(function (res) {
					$box.find('.ak-anfrage-form').html('<p class="ak-anf-danke" role="status" tabindex="-1">' + esc(res.data.message) + '</p>');
					$box.find('.ak-anf-danke').trigger('focus');
					$(document.documentElement).removeClass('ak-typing');
					track('paket_anfrage', { waffe_id: self.cfg.weapon.id, anzahl_teile: ids.length, value: self.total, currency: 'CHF' });
					reset();
				}).fail(function (xhr) {
					// Nonce abgelaufen (z. B. Seite sehr lange offen): einmal neu holen und nochmals senden.
					if (retry && xhr.status === 403 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.nonce) { send(false); return; }
					fail(xhr);
				});
			}).fail(fail);
		};
		send(true);
	};

	/** Ab 1.0.16: Zusammenstellung per Mail, mit Einwilligung und einer Erinnerung nach 3 Tagen. */
	Konfigurator.prototype.mailMe = function ($btn) {
		var self = this;
		var $box = this.$root.find('.ak-mailme');
		var $msg = $box.find('.ak-mail-msg').removeClass('ak-error').text('');
		var email = $.trim($box.find('.ak-mail-email').val());
		if (!/^[^@\s<>,;"()]+@[^@\s<>,;"()]+\.[^@\s<>,;"()]+$/.test(email)) { $msg.addClass('ak-error').text('Bitte eine gültige E-Mail-Adresse eingeben.'); return; }
		if (!$box.find('.ak-mail-ok').is(':checked')) { $msg.addClass('ak-error').text('Bitte bestätige, dass wir dir die Mail schicken dürfen.'); return; }
		$btn.prop('disabled', true);
		$.post(this.cfg.mailUrl, {
			email: email, consent: 1, website: $box.find('.ak-mail-hp').val(),
			weapon: this.cfg.weapon.id, ids: this.selectedIds().join(','), url: this.shareUrl(false)
		}).done(function (res) {
			$msg.text(res.data.message);
			track('konfigurator_mail', { waffe_id: self.cfg.weapon.id, anzahl_teile: self.selectedIds().length });
		}).fail(function (xhr) {
			$msg.addClass('ak-error').text(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Senden fehlgeschlagen.');
		}).always(function () { $btn.prop('disabled', false); });
	};

	/** Ab 1.0.15: Artikel auf die Merkliste legen (Server schreibt in Blocksys Liste: Benutzer-Meta bzw. Cookie). */
	Konfigurator.prototype.remember = function (ids, $btn) {
		var self = this;
		ids = $.grep(ids, function (id) { return id > 0; });
		if (!ids.length || !this.cfg.merkUrl) { return; }
		var $msg = this.$root.find('.ak-merk-msg').removeClass('ak-error').text('');
		$btn.prop('disabled', true);
		$.post(this.cfg.merkUrl, { ids: ids.join(',') }).done(function (res) {
			// Nur als gemerkt markieren, was der Server angenommen hat (Hinweis Ivo 04.12.).
			$.each(res.data.ids || [], function (_, id) { self.merked[id] = true; });
			self.$root.find('.ak-merk').each(function () {
				if (self.merked[$(this).data('id')]) { $(this).addClass('is-on'); }
			});
			var link = res.data.url || self.cfg.merkPage;
			$msg.html(esc(res.data.message) + ' <a href="' + esc(link) + '">Zur Merkliste</a>');
			self.barMsgUntil = Date.now() + 6000;
			self.barHint(res.data.message, 'ak-bar-ok', link, 'Zur Merkliste');
			setTimeout(function () { self.barHint(); }, 6100);
			track('konfigurator_merkliste', { waffe_id: self.cfg.weapon.id, anzahl: ids.length });
		}).fail(function (xhr) {
			$msg.addClass('ak-error').text(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Merken fehlgeschlagen.');
		}).always(function () { $btn.prop('disabled', false); });
	};

	/**
	 * Handy-Leiste (ab 1.0.11): fest unten bis 860 px (CSS), Total, Erwerbs-Kurzhinweis, derselbe Paket-Knopf
	 * (gleiche Funktion add(), GA4 nur dort) und Warenkorb-Link mit Anzahl. Hängt am body, damit kein Theme-Container
	 * mit transform die feste Position bricht. body.ak-has-bar reserviert unten die Leistenhöhe (--ak-bar-h).
	 */
	Konfigurator.prototype.initBar = function () {
		var self = this;
		var cfg = this.cfg;
		var svg = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm10 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM5.2 4l.6 2H21l-2.6 8.4a2 2 0 0 1-1.9 1.4H8.2a2 2 0 0 1-1.9-1.5L3.7 4H2V2h3a1 1 0 0 1 .9.7L6.3 4z"/></svg>';
		this.$bar = $('<div class="ak-bar" role="region" aria-label="Paket">' +
			'<p class="ak-bar-hint" role="status"></p>' +
			'<p class="ak-bar-liefer" hidden></p>' + // 1.0.28 (Runde 01.01.): Lieferzeit der Waffe, nur Computer
			'<p class="ak-bar-storno" hidden></p>' +
			'<div class="ak-bar-row">' +
			'<span class="ak-bar-total"></span>' +
			'<button type="button" class="button alt ak-add ak-bar-add" disabled>Paket in den Warenkorb</button>' +
			'<button type="button" class="button ak-bar-anf" hidden>' + esc(cfg.anfLeiste || 'Als Anfrage senden') + '</button>' + // 1.0.28 (P4)
			'<a class="ak-bar-cart" href="' + esc(cfg.cartUrl) + '">' + svg + '<span class="ak-bar-count">0</span></a>' +
			'</div></div>').appendTo(barParent());
		this.$add = this.$root.find('.ak-add').add(this.$bar.find('.ak-add'));
		this.$bar.on('click', 'button.ak-bar-hint-btn', function () { self.showErwerb(); });
		this.$bar.on('click', 'button.ak-bar-anf', function () { self.openAnfrage('leiste'); }); // 1.0.28 (P4)
		$(document.body).addClass('ak-konfigurator-seite ak-has-bar');
		// 1.0.25: Beim Tippen (Suche, Anfrage-Formular) Leiste ausblenden, damit sie über der Handy-Tastatur kein Feld verdeckt.
		var TYPE = 'input[type="text"], input[type="email"], input[type="tel"], input[type="search"], input:not([type]), textarea';
		this.$root.on('focusin', TYPE, function () { $(document.documentElement).addClass('ak-typing'); })
			.on('focusout', TYPE, function () { setTimeout(function () { if (!$(document.activeElement).is(TYPE)) { $(document.documentElement).removeClass('ak-typing'); } }, 50); });
		this.checkBar();
		this.initDeskBar(); // 1.0.28 (Runde 01.01., Viktor Ja): mitlaufende Zusammenfassung am Computer
		var root = document.documentElement;
		var bar = this.$bar[0];
		var measure = function () {
			var h = bar.offsetHeight;
			if (h) { root.style.setProperty('--ak-bar-h', h + 'px'); }
		};
		if (window.ResizeObserver) { new ResizeObserver(measure).observe(bar); }
		$(window).on('resize', measure);
		measure();
		// Anzahl: Zähler des Fly-Cart-Plugins (#wcspc-count-number) mitlesen, sonst Wert vom Server bzw. aus dem Paket-Aufruf.
		this.setCount(cfg.cartCount || 0);
		var fc = document.getElementById('wcspc-count-number');
		if (fc) {
			var sync = function () { var n = parseInt(fc.textContent, 10); if (!isNaN(n)) { self.setCount(n); } };
			sync();
			if (window.MutationObserver) { new MutationObserver(sync).observe(fc, { childList: true, characterData: true, subtree: true }); }
		}
	};

	/**
	 * 1.0.28 (Runde 01.01., Viktor Ja): Am Computer (ab 861 px) dieselbe Leiste als mitlaufende Zusammenfassung unten über
	 * der Spalte mit der Auswahl: Lieferzeit, Storno-Satz (erst bei aktivem Knopf), Erwerbs-Kurzhinweis, Total, Paket-Knopf,
	 * Warenkorb. Sichtbar, solange der Paket-Knopf der Zusammenfassung noch nicht im Fenster war (darunter oder nicht
	 * erreicht); steht die Zusammenfassung im Fenster oder ist man darüber hinaus, verschwindet sie (nichts doppelt, nichts
	 * über Formularen oder Fusszeile). Position per CSS-Variablen (--ak-desk-left, --ak-desk-w), Handy unverändert.
	 */
	Konfigurator.prototype.initDeskBar = function () {
		var self = this;
		if (!this.$bar || !window.matchMedia) { return; }
		var mq = window.matchMedia('(min-width: 861px)');
		var sum = this.$root.find('.ak-summary .ak-add')[0];
		var panel = this.$root.find('.ak-panel')[0];
		var bar = this.$bar[0];
		var body = $(document.body);
		var apply = function () {
			var on = false;
			if (mq.matches && sum && panel) {
				var s = sum.getBoundingClientRect();
				var p = panel.getBoundingClientRect();
				var H = window.innerHeight || document.documentElement.clientHeight;
				// Knopf der Zusammenfassung noch unterhalb des Fensters und Auswahl-Spalte im Fenster.
				on = s.top > H - 8 && p.top < H && p.bottom > 0;
				if (on) {
					bar.style.setProperty('--ak-desk-left', Math.round(p.left) + 'px');
					bar.style.setProperty('--ak-desk-w', Math.round(p.width) + 'px');
				}
			}
			if (on !== body.hasClass('ak-desk-bar')) { body.toggleClass('ak-desk-bar', on); }
		};
		this.deskBar = apply;
		var queued = false;
		var q = function () { if (queued) { return; } queued = true; (window.requestAnimationFrame || setTimeout)(function () { queued = false; apply(); }); };
		$(window).on('scroll resize', q);
		if (window.ResizeObserver) { new ResizeObserver(q).observe(this.$root[0]); }
		apply();
	};

	/**
	 * 1.0.25: Wo die Leiste hängt. position: fixed bezieht sich nur auf das Fenster, wenn kein Vorfahr transform,
	 * filter, perspective, contain oder will-change hat. Hat der body so etwas (Theme, Plugin, Off-Canvas-Menü),
	 * klebte die Leiste unten an der Seite statt am Bildschirm, also meist ausserhalb der Sicht. Dann ans html hängen.
	 */
	function makesContainingBlock(el) {
		if (!el || !window.getComputedStyle) { return false; }
		var cs = window.getComputedStyle(el);
		var has = function (v) { return v && v !== 'none' && v !== 'auto' && v !== 'normal'; };
		return has(cs.transform) || has(cs.filter) || has(cs.perspective) || has(cs.backdropFilter || cs.webkitBackdropFilter) ||
			/paint|layout|strict|content/.test(cs.contain || '') || /transform|filter|perspective/.test(cs.willChange || '');
	}
	function barParent() {
		return makesContainingBlock(document.body) ? document.documentElement : document.body;
	}

	/**
	 * 1.0.25: Prüft auf dem Handy, ob die Leiste wirklich unten im Fenster steht und nichts darüber liegt.
	 * Falls nicht: an html hängen bzw. nach vorne holen und einmal GA4 konfigurator_leiste_problem senden
	 * (nur Grund und Element-Kennung, keine Personendaten), damit wir live sehen, was sie verdeckt.
	 */
	Konfigurator.prototype.checkBar = function () {
		var self = this;
		var bar = this.$bar && this.$bar[0];
		if (!bar || !window.matchMedia) { return; }
		var mq = window.matchMedia('(max-width: 860px)');
		var sent = false;
		var desc = function (el) {
			if (!el) { return ''; }
			return (el.tagName || '').toLowerCase() + (el.id ? '#' + el.id : '') + (typeof el.className === 'string' && el.className ? '.' + $.trim(el.className).split(/\s+/).slice(0, 2).join('.') : '');
		};
		var check = function () {
			if (!mq.matches || document.documentElement.classList.contains('ak-typing')) { return; }
			var r = bar.getBoundingClientRect();
			var vh = window.innerHeight || document.documentElement.clientHeight;
			var grund = '', el = null;
			if (window.getComputedStyle(bar).display === 'none' || r.height < 40) {
				grund = 'ausgeblendet';
			} else if (r.bottom > vh + 2 || r.top >= vh) {
				grund = 'ausserhalb';
				if (bar.parentNode !== document.documentElement) { document.documentElement.appendChild(bar); }
			} else {
				var btn = self.$bar.find('.ak-bar-add')[0];
				var b = btn ? btn.getBoundingClientRect() : r;
				el = document.elementFromPoint && document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2);
				if (el && !bar.contains(el)) {
					grund = 'verdeckt';
					bar.style.zIndex = '2147483000';
				}
			}
			if (grund && !sent) {
				sent = true;
				track('konfigurator_leiste_problem', { grund: grund, element: desc(el || bar.parentNode).slice(0, 80), breite: window.innerWidth, waffe_id: self.cfg.weapon.id });
			}
		};
		setTimeout(check, 1500);
		var once = function () { $(window).off('scroll', once); setTimeout(check, 300); };
		$(window).on('scroll', once);
	};

	/**
	 * 1.0.12: Sticky-Vorschau auf dem Handy. Misst, ob oben ein fester/sticky Theme-Header (Blocksy, Admin-Leiste o.ä.)
	 * steht, und setzt dessen Unterkante als --ak-sticky-top, damit die Vorschau darunter und nicht dahinter klebt.
	 * Ohne festen Header bleibt der Wert 0. Neu gemessen bei Scrollen (Blocksy macht den Header erst beim Scrollen fest)
	 * und bei Grössenänderung.
	 */
	Konfigurator.prototype.initStickyTop = function () {
		var root = document.documentElement;
		var konf = this.$root[0];
		var mq = window.matchMedia ? window.matchMedia('(max-width: 860px)') : null;
		var last = -1;
		var pending = false;
		var fixed = function (el) {
			var p = window.getComputedStyle(el).position;
			return p === 'fixed' || p === 'sticky';
		};
		var measure = function () {
			pending = false;
			var top = 0;
			if (mq && mq.matches) {
				var seen = [];
				var add = function (el) {
					for (; el && el !== document.body && el !== root; el = el.parentElement) {
						if (seen.indexOf(el) >= 0 || konf.contains(el) || (el.closest && el.closest('.ak-bar'))) { continue; }
						seen.push(el);
						if (!fixed(el)) { continue; }
						var r = el.getBoundingClientRect();
						if (r.top <= 1 && r.bottom > 0 && r.height < window.innerHeight / 2 && r.width >= window.innerWidth / 2) {
							top = Math.max(top, Math.round(r.bottom));
						}
					}
				};
				var pts = document.elementsFromPoint ? document.elementsFromPoint(window.innerWidth / 2, 1) : [];
				for (var i = 0; i < pts.length; i++) { add(pts[i]); }
				$('#wpadminbar, #header [data-sticky], .ct-sticky-container > *, header.site-header').each(function () { add(this); });
			}
			if (top !== last) {
				last = top;
				root.style.setProperty('--ak-sticky-top', top + 'px');
			}
		};
		var queue = function () {
			if (pending) { return; }
			pending = true;
			(window.requestAnimationFrame || setTimeout)(measure);
		};
		$(window).on('scroll resize', queue);
		measure();
	};

	Konfigurator.prototype.setCount = function (n) {
		n = parseInt(n, 10) || 0;
		this.$bar.find('.ak-bar-count').text(n).prop('hidden', !n);
		this.$bar.find('.ak-bar-cart').attr('aria-label', 'Warenkorb, ' + n + ' Artikel');
	};

	/**
	 * Eine Zeile in der Leiste: Meldung nach dem Hinzufügen (mit Link zum Warenkorb), sonst Erwerbs-Kurzhinweis.
	 * Ab 1.0.13 ist der Erwerbshinweis ein Knopf (mind. 44 px): Antippen springt zur Erwerbs-Zusammenfassung und klappt
	 * «Je Teil» auf, damit der abgeschnittene Text ganz lesbar ist.
	 */
	Konfigurator.prototype.barHint = function (text, cls, link, linkLabel) {
		if (!this.$bar) { return; }
		var $box = this.$root.find('.ak-erwerb');
		var erwerb = false;
		if (text === undefined) {
			if (this.barMsgUntil && Date.now() < this.barMsgUntil) { return; }
			var $s = $box.find('.ak-erwerb-sperre').first();
			cls = $s.length ? 'ak-bar-sperre' : '';
			// 1.0.20: Knopf gesperrt (ohne Erwerbssperre): Grund statt Erwerbshinweis (der steht in der Zusammenfassung).
			if (!$s.length && this.why) {
				this.$bar.find('.ak-bar-hint').attr('class', 'ak-bar-hint ak-bar-why').text(this.why).prop('hidden', false).attr('title', this.why);
				return;
			}
			var $k = $s.length ? $s : $box.find('.ak-erwerb-kurz, .ak-erwerb-satz, .ak-erwerb-abkl').first();
			text = $.trim($k.attr('data-leiste') || $k.text()); // 1.0.20: eigener kurzer Satz für die Leiste
			erwerb = true;
		}
		var inner = '';
		if (text && erwerb) {
			inner = '<button type="button" class="ak-bar-hint-btn" aria-label="' + esc(text + ' Erwerb im Detail ansehen') + '"><span class="ak-bar-hint-text">' + esc(text) + '</span><span class="ak-bar-hint-more" aria-hidden="true">Details ›</span></button>';
			// 1.0.25 (T3): kompakter Link auf den Ablauf des Waffenkaufs, neben dem Erwerbshinweis (nicht bei Sperre).
			if (this.cfg.kaufInfoUrl && cls !== 'ak-bar-sperre') {
				inner = '<span class="ak-bar-hint-row">' + inner + '<a class="ak-bar-kauf" href="' + esc(this.cfg.kaufInfoUrl) + '">Kaufablauf ›</a></span>';
			}
		} else if (text && link) {
			inner = '<a class="ak-bar-hint-btn" href="' + esc(link) + '"><span class="ak-bar-hint-text">' + esc(text) + '</span><span class="ak-bar-hint-more">' + esc(linkLabel || 'Zum Warenkorb') + ' ›</span></a>';
		} else {
			inner = esc(text || '');
		}
		this.$bar.find('.ak-bar-hint').attr('class', 'ak-bar-hint' + (cls ? ' ' + cls : '')).html(inner).prop('hidden', !text).attr('title', text);
	};

	/** 1.0.13: Zur Erwerbs-Zusammenfassung scrollen (unter die Sticky-Vorschau) und die Details aufklappen. */
	Konfigurator.prototype.showErwerb = function () {
		var box = this.$root.find('.ak-erwerb')[0];
		if (!box) { return; }
		$(box).find('details.ak-erwerb-details').prop('open', true);
		var stage = this.$root.find('.ak-stage')[0];
		var off = 8;
		if (stage && window.getComputedStyle(stage).position === 'sticky') {
			off += stage.offsetHeight + (parseFloat(window.getComputedStyle(document.documentElement).getPropertyValue('--ak-sticky-top')) || 0);
		}
		var y = box.getBoundingClientRect().top + window.pageYOffset - off;
		try { window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' }); } catch (e) { window.scrollTo(0, Math.max(0, y)); }
		box.setAttribute('tabindex', '-1');
		try { box.focus({ preventScroll: true }); } catch (e) { /* ältere Browser */ }
	};

	/** Suche, Hersteller und (Optik) Art-Chip. $box = Schritt oder (ab 1.0.13) der Montage-Teil des Optik-Schritts. */
	Konfigurator.prototype.applyFilter = function ($box) {
		var mount = $box.hasClass('ak-step-mount');
		var $bar = mount ? $box.find('.ak-mount-filter') : $box.find('> .ak-step-body > .ak-filter');
		var $chips = mount ? $() : $box.find('> .ak-step-body > .ak-type-chips');
		var q = ($bar.find('.ak-search').val() || '').toLowerCase().trim();
		var brand = $bar.find('.ak-brand').val() || '';
		var type = $chips.find('.ak-chip.is-active').attr('data-type') || '';
		var $cards = mount ? $box.find('.ak-mounts > .ak-card') : $box.find('> .ak-step-body > .ak-list > .ak-card');
		$cards.each(function () {
			var $c = $(this);
			if ($c.data('id') === 0 || $c.find('input').prop('checked')) { $c.removeClass('ak-hide-filter'); return; }
			var ok = (!q || String($c.data('search')).indexOf(q) >= 0) && (!brand || $c.data('brand') === brand) && (!type || $c.attr('data-type') === type);
			$c.toggleClass('ak-hide-filter', !ok);
		});
	};

	Konfigurator.prototype.group = function (key) {
		return this.groups.filter(function (x) { return x.key === key; })[0] || null;
	};

	Konfigurator.prototype.setOptic = function (id, mountId, baseId) {
		this.optic = this.cfg.optics.filter(function (o) { return o.id === id; })[0] || null;
		this.mount = null;
		this.$root.find('input[name="ak_optic"][value="' + (this.optic ? id : 0) + '"]').prop('checked', true);
		this.renderBases(baseId || this.baseFor(mountId));
		this.renderMounts(mountId);
		this.renderMags(0, 0);
	};

	/**
	 * Ab 1.0.23: Optik nur über eine Basis (Schiene auf einer eigenen Aufnahme der Waffe, z.B. M1A). Die Basis wird wie
	 * eine Adapterschiene gewählt (erste vorgewählt). Montagen und Magnifier gelten je Basis (Ausgang der Basis).
	 */
	Konfigurator.prototype.baseEntry = function () {
		var o = this.optic, b = this.basis;
		if (!o || !o.bases || !o.bases.length || !b) { return null; }
		return o.bases.filter(function (e) { return e.id === b.id; })[0] || null;
	};
	Konfigurator.prototype.needsBase = function () {
		return !!(this.optic && this.optic.bases && this.optic.bases.length);
	};
	Konfigurator.prototype.opticMounts = function () {
		if (!this.optic) { return []; }
		var e = this.baseEntry();
		return e ? e.mounts : (this.needsBase() ? [] : this.optic.mounts);
	};
	Konfigurator.prototype.opticMags = function () {
		if (!this.optic) { return []; }
		var e = this.baseEntry();
		return e ? e.mags : (this.needsBase() ? [] : (this.optic.mags || []));
	};
	Konfigurator.prototype.magMountList = function (mag) {
		if (!mag) { return []; }
		var e = this.baseEntry();
		return e ? ((e.magMounts || {})[mag.id] || []) : (mag.mounts || []);
	};
	/** Basis, auf der die Montage mountId für die gewählte Optik sitzt (Vorwahl über ?teil=), sonst 0. */
	Konfigurator.prototype.baseFor = function (mountId) {
		if (!mountId || !this.needsBase()) { return 0; }
		return (this.optic.bases.filter(function (e) { return e.mounts.indexOf(mountId) >= 0; })[0] || {}).id || 0;
	};
	Konfigurator.prototype.renderBases = function (baseId) {
		var self = this;
		var $box = this.$root.find('.ak-step-base');
		this.basis = null;
		if (!this.needsBase()) {
			$box.prop('hidden', true).find('.ak-bases').empty();
			return;
		}
		var html = '';
		$.each(this.optic.bases, function (_, e) {
			var b = self.basesById[e.id];
			if (b) { html += self.card(b, 'ak_basis', b.outs && b.outs.length ? 'Ausgang ' + b.outs.join(', ') : ''); }
		});
		$box.prop('hidden', false).find('.ak-bases').html(html);
		var $pick = baseId ? $box.find('input[value="' + baseId + '"]') : $();
		if (!$pick.length) { $pick = $box.find('input').first(); }
		$pick.prop('checked', true);
		this.basis = this.basesById[parseInt($pick.val(), 10)] || null;
	};
	Konfigurator.prototype.setBasis = function (id) {
		var mountId = this.mount ? this.mount.id : 0, magId = this.mag ? this.mag.id : 0, mmId = this.magMount ? this.magMount.id : 0;
		this.renderBases(id);
		this.renderMounts(mountId);
		this.renderMags(magId, mmId);
	};

	/** Passt der Magnifier (mit Halterung mm) hinter den gewählten Rotpunkt (mit Platte)? Wie AK_Data::mag_combo_ok. */
	Konfigurator.prototype.magFits = function (mag, mm) {
		var o = this.optic;
		if (!o) { return false; }
		var plate = this.mount;
		var a = o.axis > 0 ? o.axis + (plate ? plate.axisHeight : 0) : 0;
		var b = mm ? mm.axisHeight : mag.axis;
		if (a > 0 && b > 0 && Math.abs(a - b) > this.cfg.weapon.magTol) { return false; }
		return !!this.pairOffsets(mag, mm);
	};

	/** x-Lage von Rotpunkt und Magnifier in mm (Mitte des Paars am Anker, Rotpunkt vorne, innerhalb der Schiene). */
	Konfigurator.prototype.pairOffsets = function (mag, mm) {
		var w = this.cfg.weapon;
		var lr = Math.max(this.optic.length || 0, this.mount ? this.mount.length || 0 : 0);
		var lm = Math.max(mag.length || 0, mm ? mm.length || 0 : 0);
		var total = lr + w.magGap + lm;
		var xr = total / 2 - lr / 2;
		var xm = -total / 2 + lm / 2;
		if (w.railFront === null || w.railRear === null || w.railFront === undefined || w.railRear === undefined) { return [xr, xm]; }
		var front = Math.max(w.railFront, w.railRear), rear = Math.min(w.railFront, w.railRear);
		if (total > front - rear + 0.5) { return null; }
		var shift = Math.min(0, front - (xr + lr / 2)) + Math.max(0, rear - (xm - lm / 2));
		return [xr + shift, xm + shift];
	};

	/** Magnifier-Auswahl unter der Optik (nur Rotpunkte). */
	Konfigurator.prototype.renderMags = function (magId, mountId) {
		var self = this;
		var $box = this.$root.find('.ak-step-mag');
		var list = this.opticMags().map(function (id) { return self.magsById[id]; }).filter(function (m) {
			var mm = self.magMountList(m);
			return m && (mm.length ? mm.some(function (mid) { return self.magMountsById[mid] && self.magFits(m, self.magMountsById[mid]); }) : self.magFits(m, null));
		});
		if (!list.length) {
			this.mag = null;
			this.magMount = null;
			$box.prop('hidden', true).find('.ak-mags').empty();
			$box.find('.ak-step-magmount').prop('hidden', true).find('.ak-magmounts').empty();
			return;
		}
		var html = this.noneCard('ak_mag', 'Kein Magnifier');
		$.each(list, function (_, m) { html += self.card(m, 'ak_mag', self.magMountList(m).length ? 'braucht Halterung' : 'mit Halterung'); });
		$box.prop('hidden', false).find('.ak-mags').html(html);
		var keep = list.some(function (m) { return m.id === magId; }) ? magId : 0;
		this.setMag(keep, mountId);
	};

	Konfigurator.prototype.setMag = function (id, mountId) {
		var self = this;
		this.mag = id ? this.magsById[id] || null : null;
		this.magMount = null;
		this.$root.find('input[name="ak_mag"][value="' + (this.mag ? id : 0) + '"]').prop('checked', true);
		var $box = this.$root.find('.ak-step-magmount');
		if (!this.mag || !this.magMountList(this.mag).length) {
			$box.prop('hidden', true).find('.ak-magmounts').empty();
			return;
		}
		var html = '';
		$.each(this.magMountList(this.mag), function (_, mid) {
			var mm = self.magMountsById[mid];
			if (mm && self.magFits(self.mag, mm)) { html += self.card(mm, 'ak_magmount'); }
		});
		$box.prop('hidden', false).find('.ak-magmounts').html(html);
		var $pick = mountId ? $box.find('input[value="' + mountId + '"]') : $();
		if (!$pick.length) { $pick = $box.find('input').first(); }
		$pick.prop('checked', true);
		this.magMount = this.magMountsById[parseInt($pick.val(), 10)] || null;
	};

	Konfigurator.prototype.setPart = function (key, id) {
		var g = this.group(key);
		this.parts[key] = id && g ? (g.items.filter(function (it) { return it.id === id; })[0] || null) : null;
		this.$root.find('input[name="ak_g_' + key + '"][value="' + (this.parts[key] ? id : 0) + '"]').prop('checked', true);
		this.renderRails(key);
	};

	/** Adapterschiene für ein Zubehör, das nicht direkt auf den Steckplatz passt (z.B. Picatinny-Laser auf M-LOK). */
	Konfigurator.prototype.renderRails = function (key, railId) {
		var self = this;
		var it = this.parts[key];
		var $box = this.$root.find('.ak-step[data-group="' + key + '"] .ak-step-adapter');
		this.rails[key] = null;
		if (!it || !it.adapters || !it.adapters.length) {
			$box.prop('hidden', true).find('.ak-adapters').empty();
			return;
		}
		var html = '';
		$.each(it.adapters, function (_, id) {
			if (self.railsById[id]) { html += self.card(self.railsById[id], 'ak_r_' + key); }
		});
		$box.prop('hidden', false).find('.ak-adapters').html(html);
		var $pick = railId ? $box.find('input[value="' + railId + '"]') : $();
		if (!$pick.length) { $pick = $box.find('input').first(); }
		$pick.prop('checked', true);
		this.rails[key] = this.railsById[parseInt($pick.val(), 10)] || null;
	};

	/** Teil aus ?teil= vorwählen; beim Schalldämpfer eine passende Kette (Aufsatz/HUB) suchen. */
	Konfigurator.prototype.preselect = function (id) {
		if (!id) { return; }
		var self = this;
		var key = null;
		if (this.cfg.optics.some(function (o) { return o.id === id; })) {
			this.setOptic(id);
			key = 'optik';
		} else if (this.basesById[id]) {
			// 1.0.23: Basis aus ?teil=: erste Optik, die auf dieser Basis sitzt.
			var ob = this.cfg.optics.filter(function (x) { return (x.bases || []).some(function (e) { return e.id === id; }); })[0];
			if (ob) { this.setOptic(ob.id, 0, id); key = 'optik'; }
		} else if (this.mountsById[id]) {
			var o = this.cfg.optics.filter(function (x) { return x.mounts.indexOf(id) >= 0; })[0];
			if (o) { this.setOptic(o.id, id); key = 'optik'; }
		} else if (this.magsById[id] || this.magMountsById[id]) {
			var magId = this.magsById[id] ? id : ((this.cfg.mags || []).filter(function (m) { return m.mounts.indexOf(id) >= 0; })[0] || {}).id;
			// 1.0.23: auch Magnifier und Halterungen auf einer Basis.
			var viaBase = 0;
			if (!magId) {
				$.each(this.cfg.optics, function (_, x) {
					$.each(x.bases || [], function (_, e) {
						$.each(e.magMounts || {}, function (mid, list) {
							if (!magId && list.indexOf(id) >= 0) { magId = parseInt(mid, 10); viaBase = e.id; }
						});
					});
				});
			}
			var ro = this.cfg.optics.filter(function (x) { return (x.mags || []).indexOf(magId) >= 0; })[0];
			if (!ro) {
				ro = this.cfg.optics.filter(function (x) {
					return (x.bases || []).some(function (e) { if (e.mags.indexOf(magId) >= 0 && (!viaBase || viaBase === e.id)) { viaBase = e.id; return true; } return false; });
				})[0];
			}
			if (ro && magId) {
				this.setOptic(ro.id, 0, viaBase);
				this.renderMags(magId, this.magMountsById[id] ? id : 0);
				key = 'optik';
			}
		} else {
			$.each(this.groups, function (_, g) {
				if (g.items.some(function (it) { return it.id === id; })) { key = g.key; }
			});
			if (key && CHAIN.indexOf(key) >= 0) {
				this.preselectChain(key, id);
			} else if (key) {
				this.setPart(key, id);
			}
		}
		if (!key) { return; }
		this.$root.find('.ak-step').prop('open', false);
		var $step = this.$root.find('.ak-step[data-group="' + key + '"]').prop('open', true);
		if ($step[0] && $step[0].scrollIntoView) {
			setTimeout(function () { self.$root[0].scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
		}
	};

	/** Probiert Kombinationen der vorgelagerten Kettenglieder, bis das Teil passt. */
	Konfigurator.prototype.preselectChain = function (key, id) {
		var self = this;
		var idx = CHAIN.indexOf(key);
		var before = CHAIN.slice(0, idx);
		var options = before.map(function (g) {
			var grp = self.group(g);
			return [0].concat(grp ? grp.items.map(function (it) { return it.id; }) : []);
		});
		var combo = [];
		var found = false;
		var tryAt = function (i) {
			if (found) { return; }
			if (i === before.length) {
				$.each(before, function (j, g) { self.setPart(g, combo[j]); });
				self.setPart(key, id);
				if (self.chainFits(key, id)) { found = true; }
				return;
			}
			for (var k = 0; k < options[i].length && !found; k++) {
				combo[i] = options[i][k];
				tryAt(i + 1);
			}
		};
		tryAt(0);
		if (!found) {
			$.each(CHAIN, function (_, g) { self.setPart(g, 0); });
		}
	};

	/** Passt das Kettenglied key/id zu den aktuell gewählten vorgelagerten Teilen? */
	Konfigurator.prototype.chainFits = function (key, id) {
		var it = this.group(key).items.filter(function (x) { return x.id === id; })[0];
		var state = this.muzzle(key);
		// Vorgelagerte Teile müssen selbst sitzen.
		for (var g in state.placed) {
			if (Object.prototype.hasOwnProperty.call(state.placed, g) && !state.placed[g]) { return false; }
		}
		if (key === 'muendungsaufsatz') { return !!(state.thread && meets(it.ifs, state.thread.ifs)); }
		return state.ends.some(function (e) { return meets(it.ifs, e.ifs); });
	};

	/**
	 * 1.0.28 (Runde 01.01., P3): Nach der Wahl eines Teils die Liste dieser Gruppe einklappen: statt Suche, Filter und
	 * Karten steht eine Zeile «<Bild> <Name> · <Preis> ändern». Unterschritte (Montage, Magnifier, Adapterschiene) bleiben
	 * sichtbar, die Montage-Liste klappt nach ihrer Wahl ebenso ein. «Kein …» klappt nicht ein. Steht die Zeile danach über
	 * dem Fenster (bzw. unter der Vorschau am Handy), wird sie ins Bild geholt, damit man nicht drei Bildschirme scrollt.
	 */
	Konfigurator.prototype.collapse = function ($box, picked) {
		if (!$box.length) { return; }
		if (!picked) { $box.removeClass('ak-zu'); this.pickedRows(); return; }
		$box.addClass('ak-zu');
		this.pickedRows();
		var row = $box.find('.ak-picked')[0];
		if (!row) { return; }
		var stage = this.$root.find('.ak-stage')[0];
		var top = 8;
		if (stage && window.getComputedStyle(stage).position === 'sticky') { top += stage.getBoundingClientRect().bottom; }
		var r = row.getBoundingClientRect();
		var H = window.innerHeight || document.documentElement.clientHeight;
		if (r.top < top || r.bottom > H - 40) { window.scrollBy(0, r.top - top - 44); }
	};

	/** Zeile «gewählt … ändern» in jedem eingeklappten Schritt aktuell halten (nach jedem update()). */
	Konfigurator.prototype.pickedRows = function () {
		var self = this;
		var row = function (it, label) {
			return '<div class="ak-picked"><img src="' + esc(it.thumb) + '" alt="" loading="lazy"><span class="ak-picked-text"><span class="ak-picked-name">' + esc(it.name) + '</span>' +
				'<span class="ak-picked-price">' + priceHtml(it, self.cfg) + '</span></span>' +
				'<button type="button" class="ak-change" aria-label="' + esc(label + ' ändern') + '">ändern</button></div>';
		};
		this.$root.find('.ak-step').each(function () {
			var $s = $(this), key = $s.data('group');
			var it = key === 'optik' ? self.optic : self.parts[key];
			var $body = $s.children('.ak-step-body');
			$body.children('.ak-picked').remove();
			if (!$s.hasClass('ak-zu')) { return; }
			if (!it) { $s.removeClass('ak-zu'); return; }
			$body.prepend(row(it, $s.find('> summary .ak-step-title').text()));
		});
		var $m = this.$root.find('.ak-step-mount');
		$m.children('.ak-picked').remove();
		if ($m.hasClass('ak-zu')) {
			if (this.mount && !$m.prop('hidden')) { $m.children('h4').after(row(this.mount, 'Montage')); } else { $m.removeClass('ak-zu'); }
		}
	};

	/** Zeigt im Kopf jedes Schritts die aktuelle Wahl. */
	Konfigurator.prototype.updateChoices = function () {
		var self = this;
		this.$root.find('.ak-step').each(function () {
			var key = $(this).data('group');
			var text;
			if (key === 'optik') {
				text = self.optic ? self.optic.name + (self.basis ? ' + ' + self.basis.name : '') + (self.mount ? ' + ' + self.mount.name : '') + (self.mag ? ' + ' + self.mag.name : '') : self.noneOptic();
			} else {
				var g = self.group(key);
				text = self.parts[key] ? self.parts[key].name + (self.rails[key] ? ' + ' + self.rails[key].name : '') : (NONE[key] || 'Kein ' + (g ? g.label : ''));
			}
			$(this).toggleClass('ak-step-set', key === 'optik' ? !!self.optic : !!self.parts[key])
				.find('.ak-step-choice').text(text);
		});
	};

	/** Punkt des Waffenbildes in Welt-Millimetern (Hauptanker = 0,0). */
	Konfigurator.prototype.weaponPoint = function (p) {
		var w = this.cfg.weapon;
		var a = pt(w, w.anchor);
		var q = pt(w, p);
		return [(q[0] - a[0]) * w.mmPerPx, (q[1] - a[1]) * w.mmPerPx];
	};

	Konfigurator.prototype.selectedParts = function () {
		var self = this;
		return this.groups.map(function (g) { return { g: g, item: self.parts[g.key] }; })
			.filter(function (x) { return x.item; });
	};

	Konfigurator.prototype.renderMounts = function (mountId) {
		var self = this;
		var $step = this.$root.find('.ak-step-mount');
		this.mount = null;
		if (!this.optic || !this.opticMounts().length) {
			$step.prop('hidden', true).find('.ak-mounts, .ak-mount-filter').empty();
			return;
		}
		// Rotpunkt mit Footprint auf einer Schiene: Adapterplatte statt Ringmontage.
		$step.find('h4').text(this.optic.direct ? 'Adapterplatte' : 'Montage');
		var list = this.sortMounts(this.opticMounts().map(function (id) { return self.mountsById[id]; }).filter(Boolean));
		// 1.0.28 (Runde 01.01., P2): Zielfernrohr: markierte Empfehlung zuoberst, nur Vorschlag (nichts vorgewählt).
		var rec = this.optic.direct ? null : this.recommendMount(list);
		this.mountRec = rec ? rec.m : null;
		$step.removeClass('ak-zu'); // 1.0.28 (P3): neue Optik = Montage neu wählen
		if (rec) { list = [rec.m].concat(list.filter(function (m) { return m !== rec.m; })); }
		var html = '';
		$.each(list, function (_, m) {
			var c = self.card(m, 'ak_mount', m.axisHeight > 0 ? 'Achshöhe ' + axisText(m.axisHeight) : '');
			if (rec && m === rec.m) {
				c = c.replace('<label class="ak-card"', '<label class="ak-card ak-card-empfehlung"')
					.replace('<span class="ak-card-text">', '<span class="ak-card-text"><span class="ak-card-badge">' + esc(MOUNT_REC_BADGE) + '</span>')
					.replace(/<\/span><\/label>$/, '<span class="ak-card-reason">' + esc(rec.why) + '</span></span></label>');
			}
			html += c;
		});
		$step.find('.ak-mount-filter').html(this.filterBar(list));
		$step.prop('hidden', false).find('.ak-mounts').html(html);
		var $pick = mountId ? $step.find('.ak-mounts input[value="' + mountId + '"]') : $();
		// Bis 1.0.27 war die erste Montage vorgewählt. Zielfernrohr jetzt ohne Vorwahl (Pascal 01.01.: nur Vorschlag,
		// automatisch kommt nichts in den Warenkorb); Adapterplatte für Rotpunkt wie bisher.
		if (!$pick.length && this.optic.direct) { $pick = $step.find('.ak-mounts input').first(); }
		$pick.prop('checked', true);
		this.mount = $pick.length ? (this.mountsById[parseInt($pick.val(), 10)] || null) : null;
	};

	/**
	 * 1.0.28 (Runde 01.01., P2): Empfohlene Montage für ein Zielfernrohr. Die Liste kommt schon gefiltert vom Server
	 * (gleiches Mittelrohr, Schnittstelle der Waffe, Objektiv steht nicht auf). Gewählt wird nach der Höhe:
	 *  - nötig = Tiefe der Optik unter der Rohrachse + 1 mm Luft − Freiraum der Waffe (AK_Data::height_ok),
	 *  - AR-15/AR-10: nahe der üblichen AR-Höhe 39.0 mm (1.535"), mindestens die nötige Höhe,
	 *  - andere Waffen: die niedrigste Montage, die das Objektiv freistellt (tiefe Visierlinie).
	 * Ohne Achshöhe, oder ohne Tiefe der Optik bei Nicht-AR: keine Empfehlung (lieber keine als eine geratene).
	 * Gleichstand: günstiger zuerst. Rückgabe { m, why } oder null.
	 */
	var MOUNT_REC_BADGE = 'Empfehlung';
	var IF_NAMES = { picatinny: 'Picatinny-Schiene', weaver: 'Weaver-Schiene', prisma11: '11-mm-Prisma', dovetail11: '11-mm-Prisma', blaser: 'Blaser-Sattelmontage' };
	Konfigurator.prototype.recommendMount = function (list) {
		var o = this.optic, w = this.cfg.weapon;
		if (!o || !list.length) { return null; }
		var plats = w.platforms || [];
		var ar = plats.indexOf('ar15') >= 0 || plats.indexOf('ar10') >= 0;
		var depth = o.depth > 0 ? o.depth : 0;
		if (!depth && !ar) { return null; }
		var need = depth ? depth + 1 - (w.clearance > 0 ? w.clearance : 0) : 0;
		var c = list.filter(function (m) { return m.axisHeight > 0 && m.axisHeight >= need - 0.01; });
		if (!c.length) { return null; }
		var target = ar ? Math.max(AR_AXIS, need) : need;
		c.sort(function (a, b) {
			var da = ar ? Math.abs(a.axisHeight - target) : a.axisHeight, db = ar ? Math.abs(b.axisHeight - target) : b.axisHeight;
			return da !== db ? da - db : (a.price || 0) - (b.price || 0);
		});
		var m = c[0];
		var ifs = (w.ifs || []).filter(function (i) { return (m.ifs || []).indexOf(i) >= 0; });
		var ifName = ifs.length ? (IF_NAMES[ifs[0]] || ifs[0]) : '';
		var parts = [];
		if (o.tube > 0) { parts.push('Mittelrohr ' + String(o.tube).replace('.', ',') + ' mm'); }
		if (ifName) { parts.push(ifName); }
		var why = 'Passt zu ' + parts.join(' und ') + '. ' + (ar
			? 'Höhe ' + axisText(m.axisHeight) + ': übliche AR-Höhe' + (depth ? ', Objektiv frei.' : '.')
			: 'Höhe ' + axisText(m.axisHeight) + ': so tief wie möglich, Objektiv frei.');
		return { m: m, why: parts.length ? why : why.replace(/^Passt zu \. /, '') };
	};

	/**
	 * 1.0.13: Montagen nach Passung sortieren, nur aus vorhandenen Feldern (Plattform der Waffe, Achshöhe der Montage).
	 *  - Waffe mit Plattform AR-15/AR-10: zuerst Montagen in den üblichen AR-Höhen 1.5" bis 1.57" (38.1 bis 39.9 mm,
	 *    Band AR_LO..AR_HI), nach Abstand zu 1.535" (39.0 mm); danach die übrigen aufsteigend nach Achshöhe.
	 *  - Alle anderen Waffen (Repetierer, Flinte, AK …): aufsteigend nach Achshöhe (niedrigste passende zuerst).
	 *  - Ohne erfasste Achshöhe: am Schluss. Gleichstand: Preis, dann bisherige Reihenfolge.
	 * Welche Montagen überhaupt passen (Rohr, Schiene, Freiraum), entscheidet weiter der Server.
	 */
	var AR_AXIS = 39.0, AR_LO = 37.5, AR_HI = 40.5;
	function axisText(h) {
		return h.toFixed(1) + ' mm (' + (h / 25.4).toFixed(2) + '")';
	}
	Konfigurator.prototype.sortMounts = function (list) {
		var plats = this.cfg.weapon.platforms || [];
		var ar = plats.indexOf('ar15') >= 0 || plats.indexOf('ar10') >= 0;
		var key = function (m, i) {
			var h = m.axisHeight > 0 ? m.axisHeight : 0;
			var band = !h ? 2 : (ar && h >= AR_LO && h <= AR_HI ? 0 : 1);
			return [band, band === 0 ? Math.abs(h - AR_AXIS) : h, m.price || 0, i];
		};
		return list.map(function (m, i) { return { m: m, k: key(m, i) }; }).sort(function (a, b) {
			for (var j = 0; j < a.k.length; j++) { if (a.k[j] !== b.k[j]) { return a.k[j] - b.k[j]; } }
			return 0;
		}).map(function (x) { return x.m; });
	};

	/**
	 * Mündungskette auflösen: liefert pro gewähltem Teil den Weltpunkt, an dem es sitzt,
	 * und die Schnittstellen, die danach nach vorne frei sind.
	 */
	Konfigurator.prototype.muzzle = function (upTo) {
		var w = this.cfg.weapon;
		var thread = w.slots && w.slots.muendung ? { ifs: w.threadIfs, at: this.weaponPoint(w.slots.muendung) } : null;
		var original = w.deviceAnchor && w.deviceIfs.length ? { ifs: w.deviceIfs, at: this.weaponPoint(w.deviceAnchor) } : null;
		var ends = [original, thread].filter(Boolean);
		var placed = {};
		for (var i = 0; i < CHAIN.length; i++) {
			var g = CHAIN[i];
			if (g === upTo) { break; }
			var it = this.parts[g];
			if (!it) { continue; }
			var base = g === 'muendungsaufsatz' ? (thread && meets(it.ifs, thread.ifs) ? thread : null)
				: ends.filter(function (e) { return meets(it.ifs, e.ifs); })[0];
			if (!base) { placed[g] = null; continue; }
			placed[g] = base.at;
			if (g !== 'blastregulator' && it.outs && it.outs.length && it.ph) {
				// 1.0.17: grauer Platzhalter liegt waagrecht auf der Laufachse, Kette am Ende fortsetzen.
				ends = [{ ifs: it.outs, at: [base.at[0] + phLength(it), base.at[1]] }];
			} else if (g !== 'blastregulator' && it.outs && it.outs.length && it.tubeAnchor) {
				var a = pt(it, it.anchor), t = pt(it, it.tubeAnchor);
				ends = [{ ifs: it.outs, at: [base.at[0] + (t[0] - a[0]) * it.mmPerPx, base.at[1] + (t[1] - a[1]) * it.mmPerPx] }];
			} else {
				ends = [];
			}
		}
		return { ends: ends, placed: placed, thread: thread };
	};

	/** Blendet Mündungsteile aus, die zur aktuellen Kette nicht passen, und setzt ungültige zurück. */
	Konfigurator.prototype.filterMuzzle = function () {
		var self = this;
		$.each(CHAIN, function (_, g) {
			var $step = self.$root.find('.ak-step[data-group="' + g + '"]');
			if (!$step.length) { return; }
			var state = self.muzzle(g);
			var fits = function (it) {
				return g === 'muendungsaufsatz' ? !!(state.thread && meets(it.ifs, state.thread.ifs))
					: state.ends.some(function (e) { return meets(it.ifs, e.ifs); });
			};
			var grp = self.group(g);
			$.each(grp.items, function (_, it) {
				var ok = fits(it);
				$step.find('input[value="' + it.id + '"]').closest('.ak-card').toggleClass('ak-hide-fit', !ok);
				if (!ok && self.parts[g] && self.parts[g].id === it.id) {
					self.parts[g] = null;
					$step.find('input[value="0"]').prop('checked', true);
				}
			});
			var visible = grp.items.some(function (it) { return fits(it); });
			$step.toggleClass('ak-step-empty', !visible);
		});
	};

	Konfigurator.prototype.layers = function () {
		var self = this;
		var w = this.cfg.weapon;
		var list = [$.extend(place(w, w.anchor, 0, 0), { z: 1 })];
		var mz = this.muzzle();
		$.each(this.selectedParts(), function (_, x) {
			var at;
			if (CHAIN.indexOf(x.g.key) >= 0) {
				at = mz.placed[x.g.key];
				if (!at) { return; }
			} else {
				var sp = w.slots && w.slots[x.item.slot || x.g.slot];
				if (!sp) { return; }
				at = self.weaponPoint(sp);
				var r = self.rails[x.g.key];
				if (r) {
					list.push($.extend(place(r, r.anchor, at[0], at[1]), { z: x.g.layer - 1 }));
					var ra = pt(r, r.anchor), rt = pt(r, r.tubeAnchor);
					at = [at[0] + (rt[0] - ra[0]) * r.mmPerPx, at[1] + (rt[1] - ra[1]) * r.mmPerPx];
				}
			}
			if (x.g.key === 'griff') {
				// 1.0.23 (Ruedi 15.12.): Werks-Griffschale abdecken (Polygon im Originalbild), der neue Griff liegt darüber.
				var gm = self.werksGriffMask(list[0]);
				if (gm) { list.push(gm); }
			}
			if (x.g.key === 'schaft') {
				// Original-Schulterstütze abdecken: alles hinter dem Gehäuseende (Mündung zeigt nach rechts).
				var wl = list[0];
				if (at[0] > wl.left) {
					list.push({ mask: true, left: wl.left, top: wl.top, w: at[0] - wl.left, h: wl.h, z: 1 });
				}
			}
			// 1.0.28 (Runde 01.01.): Lampe/Laser je nach Slot hängend (unten) bzw. mit der Achse auf dem Punkt (seite).
			var flex = null;
			if (FLEX_GROUPS.indexOf(x.g.key) >= 0 && CHAIN.indexOf(x.g.key) < 0) {
				if (!x.item.tubeAnchor) { measureBox(x.item, function () { self.draw(); }); }
				flex = flexPlacement(x.item, x.item.slot || x.g.slot);
			}
			var pl = flex ? place(flex.item, flex.p, at[0], at[1]) : place(x.item, x.item.anchor, at[0], at[1]);
			if (pl.ph && CHAIN.indexOf(x.g.key) >= 0) {
				// 1.0.18 (Ivo F5): Platzhalter in der Mündungskette immer ab dem Anker nach vorne und mittig auf der Laufachse,
				// deckungsgleich mit muzzle() (Kette geht bei Anker + Länge weiter).
				pl.left = at[0];
				pl.top = at[1] - pl.h / 2;
			}
			// 1.0.23: Griff drehen (Winkel der Waffe + Neigung des Teils, Grad im Uhrzeigersinn, um den Ankerpunkt).
			var rot = x.g.key === 'griff' && !pl.ph ? (w.griffWinkel || 0) + (x.item.neigung || 0) : 0;
			list.push($.extend(pl, { z: x.g.layer, autocut: (AUTOCUT.indexOf(x.g.key) >= 0 || (flex && flex.cut)) && !x.item.cutout && !x.item.ph, rot: rot, pivot: rot ? pt(x.item, x.item.anchor) : null }));
		});
		// Ab 1.0.15 (Pascal 03.12.): Sitzt ein Mündungsteil direkt auf dem Laufgewinde (Punkt M), den Original-Aufsatz der Waffe
		// abdecken. Sonst liegt die neue Bremse sichtbar über dem Werks-Feuerdämpfer.
		var mask = this.werksMask(list[0], mz);
		if (mask) { list.push(mask); }
		// Mit Magnifier: Rotpunkt nach vorne, Magnifier dahinter.
		var off = this.optic && this.mag ? this.pairOffsets(this.mag, this.magMount) : null;
		var dx = off ? off[0] : 0;
		// 1.0.23: Basis (Schiene) am Optik-Anker der Waffe, Optik und Magnifier sitzen auf ihrem Ausgangspunkt.
		var bo = [0, 0];
		if (this.optic && this.basis) {
			var b = this.basis;
			list.push($.extend(place(b, b.anchor, 0, 0), { z: 3, autocut: !b.cutout && !b.ph }));
			if (b.ph) {
				bo = [0, -phHeight(b)];
			} else if (b.tubeAnchor) {
				var ba = pt(b, b.anchor), bt = pt(b, b.tubeAnchor);
				bo = [(bt[0] - ba[0]) * b.mmPerPx, (bt[1] - ba[1]) * b.mmPerPx];
			}
		}
		var pistol = this.isPistol();
		var mounted = function (item, mount, x, z) {
			x += bo[0];
			if (!mount) {
				list.push($.extend(place(item, item.anchor, x, bo[1]), { z: z }));
				return;
			}
			// 1.0.24 (Viktor): Adapterplatte auf der Pistole bzw. als Platzhalter als flache Platte zeichnen, Optik auf
			// deren Oberseite. Vorher lag die Optik auf der eingetragenen Achshöhe (_ak_achshoehe, meist 3 mm), gezeichnet
			// wurde aber das Produktfoto (Schrägansicht, Teile daneben) bis zur gemessenen Höhe (26–41 mm): Optik schwebte
			// über dem Schlitten, das Foto hing schräg daneben oder war kaum zu sehen.
			var flat = plateBox(mount, pistol);
			if (flat) {
				list.push($.extend(place(item, item.anchor, x, bo[1] - flat.h), { z: z, autocut: !item.cutout && !item.ph }));
				list.push({ plate: !mount.ph, ph: !!mount.ph, item: mount, left: x - flat.w / 2, top: bo[1] - flat.h, w: flat.w, h: flat.h, z: z - 1 });
				return;
			}
			var a = pt(mount, mount.anchor);
			var t = pt(mount, mount.tubeAnchor);
			// 1.0.18 (Ivo F1): Fotos auf Weiss werden multipliziert, dann wirkt die Reihenfolge nicht. Optik deshalb
			// im Browser freistellen (wie Schaft und Griff), damit sie die Montage darunter wirklich verdeckt.
			list.push($.extend(place(item, item.anchor, x + (t[0] - a[0]) * mount.mmPerPx, bo[1] + (t[1] - a[1]) * mount.mmPerPx), { z: z, autocut: !item.cutout && !item.ph }));
			list.push($.extend(place(mount, mount.anchor, x, bo[1]), { z: z - 1 })); // 1.0.17: Montage unter der Optik (Pascal 07.12.: schwarze Blöcke)
		};
		// 1.0.28 (P2): Zielfernrohr ohne gewählte Montage: Vorschau mit der Empfehlung (nur Bild, nicht im Paket/Total).
		var pm = this.mount || (this.optic && !this.optic.direct ? this.mountRec : null);
		if (this.optic && (this.optic.direct || pm)) {
			mounted(this.optic, pm, dx, 4);
		}
		if (off) {
			mounted(this.mag, this.magMount, off[1], 4);
		}
		return list;
	};

	/**
	 * Abdeckung des Werks-Mündungsteils, wenn ein Teil der Mündungskette auf dem Laufgewinde (Punkt M) sitzt, sonst null.
	 * Ab 1.0.20 (Pascal 14.12.): mit Feld werksMuendung (x1,y1,x2,y2 im Originalbild) genau dieses Rechteck, über pt()
	 * gespiegelt wie alle Punkte (flip, vflip). Ohne Feld wie seit 1.0.15: alles vor M über die ganze Bildhöhe.
	 * Ohne gewähltes Mündungsteil (oder HUB auf dem Original-Aufsatz) bleibt das Werksteil sichtbar.
	 */
	Konfigurator.prototype.werksMask = function (wl, mz) {
		var w = this.cfg.weapon;
		if (!mz.thread || !CHAIN.some(function (g) { return mz.placed[g] === mz.thread.at; })) { return null; }
		var r = w.werksMuendung;
		if (r && r.length === 4 && !w.ph) {
			var a = pt(w, [r[0], r[1]]), b = pt(w, [r[2], r[3]]), s = w.mmPerPx;
			var x1 = Math.max(0, Math.min(a[0], b[0])), x2 = Math.min(w.imgW, Math.max(a[0], b[0]));
			var y1 = Math.max(0, Math.min(a[1], b[1])), y2 = Math.min(w.imgH, Math.max(a[1], b[1]));
			if (x2 <= x1 || y2 <= y1) { return null; }
			return { mask: true, werks: true, left: wl.left + x1 * s, top: wl.top + y1 * s, w: (x2 - x1) * s, h: (y2 - y1) * s, z: 1 };
		}
		var mx = mz.thread.at[0], right = wl.left + wl.w;
		return mx > wl.left && mx < right ? { mask: true, left: mx, top: wl.top, w: right - mx, h: wl.h, z: 1 } : null;
	};

	/**
	 * Ab 1.0.23 (Ruedi 15.12.): Abdeckung der Werks-Griffschale, wenn ein Griff gewählt ist. Feld werksGriff = Punkte
	 * [[x,y],…] im Originalbild, über pt() gespiegelt wie alle Punkte (flip, vflip). Weisse Fläche in Polygonform
	 * (clip-path) über dem Waffenbild, der neue Griff liegt darüber (Ebene 2). Ohne Feld: nichts (wie bis 1.0.22).
	 */
	Konfigurator.prototype.werksGriffMask = function (wl) {
		var w = this.cfg.weapon;
		var poly = w.werksGriff;
		if (!poly || poly.length < 3 || w.ph) { return null; }
		var s = w.mmPerPx;
		var pts = poly.map(function (p) {
			var q = pt(w, p);
			return [Math.max(0, Math.min(w.imgW, q[0])), Math.max(0, Math.min(w.imgH, q[1]))];
		});
		var xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
		var x1 = Math.min.apply(null, xs), x2 = Math.max.apply(null, xs), y1 = Math.min.apply(null, ys), y2 = Math.max.apply(null, ys);
		if (x2 <= x1 || y2 <= y1) { return null; }
		return {
			mask: true, werks: true, griff: true, z: 1,
			left: wl.left + x1 * s, top: wl.top + y1 * s, w: (x2 - x1) * s, h: (y2 - y1) * s,
			poly: pts.map(function (p) { return [(p[0] - x1) / (x2 - x1) * 100, (p[1] - y1) / (y2 - y1) * 100]; })
		};
	};

	Konfigurator.prototype.draw = function () {
		var self = this;
		var $stage = this.$root.find('.ak-stage');
		var layers = this.layers();
		var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
		$.each(layers, function (_, l) {
			minX = Math.min(minX, l.left); minY = Math.min(minY, l.top);
			maxX = Math.max(maxX, l.left + l.w); maxY = Math.max(maxY, l.top + l.h);
		});
		var width = $stage.width() || 600;
		var k = width / (maxX - minX);
		// 1.0.12: Auf dem Handy ist die Vorschau sticky und in der Höhe begrenzt (CSS max-height). Dann das Bild in diese
		// Höhe einpassen (Seitenverhältnis bleibt) und waagrecht mitteln, statt es unten abzuschneiden.
		var maxH = $stage[0] ? parseFloat(window.getComputedStyle($stage[0]).maxHeight) : NaN;
		var dx = 0;
		if (maxH > 0 && (maxY - minY) * k > maxH) {
			k = maxH / (maxY - minY);
			dx = (width - (maxX - minX) * k) / 2;
		}
		var html = '';
		$.each(layers, function (i, l) {
			var box = 'left:' + (dx + (l.left - minX) * k).toFixed(1) + 'px;top:' + ((l.top - minY) * k).toFixed(1) + 'px;' +
				'width:' + (l.w * k).toFixed(1) + 'px;';
			if (l.mask) {
				var clip = '';
				if (l.poly) {
					// 1.0.23: Polygon (Werksgriff) als clip-path in Prozent der Box.
					clip = 'polygon(' + l.poly.map(function (p) { return p[0].toFixed(2) + '% ' + p[1].toFixed(2) + '%'; }).join(',') + ')';
					clip = '-webkit-clip-path:' + clip + ';clip-path:' + clip + ';';
				}
				html += '<div class="ak-mask' + (l.werks ? ' ak-mask-werks' : '') + (l.griff ? ' ak-mask-griff' : '') + '" style="' + box + 'height:' + (l.h * k).toFixed(1) + 'px;' + clip + 'z-index:' + l.z + '"></div>';
				return;
			}
			if (l.plate) {
				// 1.0.24: Adapterplatte als flache Platte (siehe plateBox), mindestens 2 px hoch.
				html += '<div class="ak-plate" title="' + esc(l.item.name) + '" style="' + box + 'height:' + Math.max(2, l.h * k).toFixed(1) + 'px;z-index:' + l.z + '"></div>';
				return;
			}
			if (l.ph) {
				// Platzhalter statt Schrägbild: grau, in richtiger Länge, mit kurzem Namen.
				var hpx = l.h * k;
				html += '<div class="ak-ph" title="' + esc(l.item.name + ' (kein Seitenbild, Platzhalter in Originallänge)') + '" style="' + box +
					'height:' + hpx.toFixed(1) + 'px;font-size:' + Math.max(8, Math.min(13, hpx * 0.45)).toFixed(1) + 'px;z-index:' + (l.z || (i + 1)) + '">' +
					'<span>' + esc(l.item.short || l.item.name) + '</span></div>';
				return;
			}
			var src = l.autocut && CUT_CACHE[l.item.img] ? CUT_CACHE[l.item.img] : l.item.img;
			var cut = l.item.cutout || (l.autocut && CUT_CACHE[l.item.img]);
			var tf = '';
			if (l.rot && l.pivot) {
				// 1.0.23: Drehen um den Ankerpunkt. Spiegeln bleibt um die Bildmitte (wie .ak-flip), danach die Drehung.
				var bw = l.w * k, bh = l.h * k, mm = l.item.mmPerPx * k;
				var px = l.pivot[0] * mm - bw / 2, py = l.pivot[1] * mm - bh / 2;
				tf = 'transform:translate(' + px.toFixed(1) + 'px,' + py.toFixed(1) + 'px) rotate(' + Number(l.rot).toFixed(2) + 'deg) translate(' + (-px).toFixed(1) + 'px,' + (-py).toFixed(1) + 'px)' +
					(l.item.flip || l.item.vflip ? ' scale(' + (l.item.flip ? -1 : 1) + ',' + (l.item.vflip ? -1 : 1) + ')' : '') + ';';
			}
			// 1.0.27 (Handy-Ladezeit, Punkt 1): kleinere Datei aus dem srcset (768/1024/Original), Grösse und Lage der Ebene
			// bleiben gleich (Breite und, nur mit srcset, Höhe aus imgW/imgH des Originals im style, damit gerundete
			// Zwischengrössen wie 1024×307 statt 307.2 die Höhe nicht um Bruchteile verschieben). Waffe mit den sizes des Preloads im Kopf,
			// Teile mit ihrer Breite in px. Nicht bei der Freistellung im Browser (autoCut braucht das Original).
			var set = l.autocut ? '' : imgSrcset(l.item);
			var isWeapon = l.item === self.cfg.weapon;
			var sizes = isWeapon && self.cfg.stageSizes ? self.cfg.stageSizes : Math.max(1, Math.ceil(l.w * k)) + 'px';
			html += '<img class="ak-layer' + (l.item.flip ? ' ak-flip' : '') + (l.item.vflip ? ' ak-vflip' : '') + (cut ? ' ak-cutout' : '') + (l.autocut && !cut ? ' ak-autocut' : '') +
				'" alt="' + esc(l.item.name) + '"' + (set ? ' srcset="' + esc(set) + '" sizes="' + esc(sizes) + '"' : '') + (isWeapon ? ' fetchpriority="high"' : '') +
				' src="' + esc(src) + '" data-src="' + esc(l.item.img) + '" style="' + box + (set ? 'height:' + (l.h * k).toFixed(1) + 'px;' : '') + tf + 'z-index:' + (l.z || (i + 1)) + '">';
		});
		$stage.css('height', ((maxY - minY) * k).toFixed(0) + 'px').html(html);
		if (this.$root[0] && $stage[0]) { this.$root[0].style.setProperty('--ak-stage-h', $stage[0].offsetHeight + 'px'); }
		this.$root.find('.ak-ph-note').prop('hidden', !layers.some(function (l) { return l.ph; }));
		$stage.find('img.ak-autocut').each(function () { autoCut(this); });
	};

	Konfigurator.prototype.update = function () {
		var cfg = this.cfg;
		this.filterMuzzle();
		this.updateChoices();
		this.pickedRows(); // 1.0.28 (Runde 01.01., P3)
		var own = !!this.own; // 1.0.28: Kundenwaffe, nicht in den Warenkorb und nicht im Total
		var lines = own ? [] : [cfg.weapon];
		if (this.basis && this.optic) { lines.push(this.basis); }
		if (this.mount && this.optic) { lines.push(this.mount); }
		if (this.optic) { lines.push(this.optic); }
		if (this.optic && this.magMount && this.mag) { lines.push(this.magMount); }
		if (this.optic && this.mag) { lines.push(this.mag); }
		var self = this;
		var railMissing = false;
		$.each(this.selectedParts(), function (_, x) {
			lines.push(x.item);
			if (self.rails[x.g.key]) { lines.push(self.rails[x.g.key]); }
			if (x.item.adapters && x.item.adapters.length && !self.rails[x.g.key]) { railMissing = true; }
		});
		var total = 0;
		var nParts = own ? lines.length : lines.length - 1;
		var html = own ? '<li class="ak-own-line"><span>Deine Waffe: ' + esc(cfg.weapon.name || '') + '</span><span>bringst du mit</span></li>' : '';
		var merk = !!cfg.merkPage;
		$.each(lines, function (_, l) {
			total += l.price;
			// Ab 1.0.15: Herz je Zeile legt den Artikel auf die Merkliste (Blocksy), wenn es die Seite gibt.
			var heart = merk ? ' <button type="button" class="ak-merk' + (self.merked[l.id] ? ' is-on' : '') + '" data-id="' + l.id + '" aria-label="' + esc(l.name) + ' auf die Merkliste" title="Auf die Merkliste">' + HEART + '</button>' : '';
			// 1.0.28 (Julia 31.12., Punkt 3): Lieferzeit der Waffe aus den hinterlegten Daten (cfg.lieferWaffe vom Server).
			var liefer = l === cfg.weapon && cfg.lieferWaffe ? '<small class="ak-line-liefer">' + esc(cfg.lieferWaffe) + '</small>' : '';
			html += '<li><span>' + esc(l.name) + liefer + '</span><span>' + fmt(l.price, cfg) + heart + '</span></li>';
		});
		if (nParts > 0) {
			html += '<li class="ak-free"><span>Montage</span><span>gratis</span></li>';
		}
		this.$root.find('.ak-lines').html(html);
		this.$root.find('.ak-total').html('Total <strong>' + fmt(total, cfg) + '</strong>');
		if (this.$bar) {
			this.$bar.find('.ak-bar-total').html('<small>Total</small> <strong>' + fmt(total, cfg) + '</strong>');
			this.barHint();
		}
		var baseMissing = this.needsBase() && !this.basis; // 1.0.23
		var opticOk = !baseMissing && (!this.optic || !this.opticMounts().length || this.mount) && (!this.mag || !this.magMountList(this.mag).length || this.magMount);
		var soldOut = cfg.weapon.lager === 'outofstock'; // 1.0.20 (Ivo F2): Waffe nicht lieferbar (nur per Direktaufruf).
		this.ready = !soldOut && opticOk && !railMissing && nParts > 0;
		// 1.0.20 (Funnel 14.12.): Grund, wenn der Knopf gesperrt ist (unter dem Knopf und in der Leiste).
		var why = '';
		if (soldOut) {
			why = 'Zurzeit nicht lieferbar: Diese Waffe können wir im Moment nicht bestellen.';
		} else if (nParts < 1) {
			why = own && cfg.own ? cfg.own.ohne : 'Wähle mindestens ein Teil, zum Beispiel eine Optik oder Zubehör.';
		} else if (baseMissing) {
			why = 'Wähle eine Basis (Schiene) für: ' + this.optic.name + '.';
		} else if (this.optic && this.opticMounts().length && !this.mount) {
			why = this.mountRec ? 'Wähle eine Montage für das Zielfernrohr. Unsere Empfehlung steht zuoberst.' : 'Wähle eine Montage für die Optik.'; // 1.0.28 (P2)
		} else if (this.mag && this.magMountList(this.mag).length && !this.magMount) {
			why = 'Wähle eine Montage für den Magnifier.';
		} else if (railMissing) {
			var g = this.selectedParts().filter(function (x) { return x.item.adapters && x.item.adapters.length && !self.rails[x.g.key]; })[0];
			why = 'Wähle eine Adapterschiene' + (g ? ' für: ' + g.item.name : '') + '.';
		}
		this.why = why;
		// 1.0.20 (Julia 14.12.): Storno-Satz vor dem Warenkorb, sobald die Waffe oder ein gewählter Teil auf Bestellung ist.
		// 1.0.28 (Julia 31.12.): Waffe auf Bestellung = «Auf Bestellung[, voraussichtlich lieferbar …]. Weil wir die Waffe für
		// dich bestellen, sind » + bisheriger Satz (cfg.bestellWaffe). Mit «Ich habe die Waffe schon» entfällt er (lines ohne
		// Waffe); sind dann nur Teile auf Bestellung, gilt der bisherige Satz. Angezeigt erst bei aktivem Knopf (stornoShow).
		var bestell = lines.filter(function (l) { return l.lager ? l.lager === 'onbackorder' : (l.stock && l.stock !== 'An Lager'); });
		var waffeBest = !own && !soldOut && cfg.bestellWaffe && bestell.indexOf(cfg.weapon) >= 0;
		var teileBest = bestell.filter(function (l) { return l !== cfg.weapon; });
		var storno = soldOut ? '' : (waffeBest ? cfg.bestellWaffe : (bestell.length && cfg.bestellText ? cfg.bestellText : '')); // 1.0.20: nicht bei nicht lieferbarer Waffe
		this.stornoInfo = { text: storno, teile: (waffeBest ? teileBest : bestell).map(function (l) { return l.name; }) };
		// 1.0.27 (Pascal 28.12., Julia 28.12.): «Zurücklegen» nur, wenn alle Positionen an Lager sind (nicht onbackorder).
		this.allInStock = !soldOut && lines.length > 0 && lines.every(function (l) { return l.lager === 'instock'; }); // 1.0.28: mit Kundenwaffe nur die Teile
		this.total = total;
		this.lineCount = lines.length;
		this.updateButton();
		this.draw();
		this.loadErwerb();
		this.queueUrl();
	};

	/**
	 * Adresszeile zeigt die Zusammenstellung (Teilen über den Browser, Neuladen behält die Auswahl).
	 * 1.0.20: gebündelt (1,5 s nach der letzten Änderung, sofort beim Verlassen/Ausblenden der Seite) und nur bei
	 * echter Änderung. Grund: GA4 (erweiterte Messung) zählt jedes replaceState als page_view.
	 */
	Konfigurator.prototype.queueUrl = function () {
		var self = this;
		if (!window.history || !window.history.replaceState) { return; }
		clearTimeout(this.urlTimer);
		this.urlTimer = setTimeout(function () { self.flushUrl(); }, 1500);
		if (!this.urlBound) {
			this.urlBound = true;
			$(window).on('pagehide beforeunload', function () { self.flushUrl(); });
			document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { self.flushUrl(); } });
		}
	};

	Konfigurator.prototype.flushUrl = function () {
		clearTimeout(this.urlTimer);
		var url = this.shareUrl(false);
		if (url === window.location.href) { return; }
		try { window.history.replaceState(null, '', url); } catch (e) { /* z.B. file:// */ }
	};

	Konfigurator.prototype.updateButton = function () {
		var locked = !this.ready || this.sperre;
		this.$add.prop('disabled', locked);
		// 1.0.28: Beschriftung je nach Schalter «Ich habe die Waffe schon».
		var label = this.own && this.cfg.own ? this.cfg.own.knopf : 'Paket in den Warenkorb';
		this.$add.each(function () { if ($(this).text() !== label) { $(this).text(label); } });
		// 1.0.20: Grund unter dem Knopf. Erwerbssperre: Grund steht rot im Erwerbshinweis direkt darunter.
		var why = !this.ready ? (this.why || '') : (this.sperre ? 'Diese Zusammenstellung können wir so nicht anbieten. Grund siehe unten.' : '');
		this.$root.find('.ak-add-why').text(why).prop('hidden', !why);
		this.stornoShow(); // 1.0.28 (Julia 31.12.)
		this.anfDirekt(); // 1.0.28 (Runde 01.01., P4)
		this.zurShow(); // 1.0.27
		this.zurIntro(); // 1.0.28
		this.barHint();
	};

	/**
	 * 1.0.28 (Julia 31.12.): Storno-Satz erst, wenn der Paket-Knopf aktiv ist, dann direkt beim Knopf: Computer über dem
	 * Knopf (.ak-bestellung), Handy in der Leiste neben dem Knopf (.ak-bar-storno; in der Zusammenfassung dann nur die Teile).
	 */
	Konfigurator.prototype.stornoShow = function () {
		var info = this.stornoInfo || { text: '', teile: [] };
		var aktiv = !!this.ready && !this.sperre;
		var text = aktiv ? info.text : '';
		var $best = this.$root.find('.ak-bestellung');
		if (text) {
			var teile = info.teile.length ? '<span class="ak-bestellung-teile">Auf Bestellung: ' + esc(info.teile.join(', ')) + '.</span>' : '';
			$best.html('<span class="ak-bestellung-satz">' + esc(text) + ' </span>' + teile).prop('hidden', false);
		} else {
			$best.empty().prop('hidden', true);
		}
		if (this.$bar) {
			this.$bar.find('.ak-bar-storno').text(text).prop('hidden', !text);
			// 1.0.28 (Runde 01.01.): Lieferzeit der Waffe in der Leiste (nur Computer, CSS). Steht der Storno-Satz zur Waffe,
			// nennt er die Lieferzeit schon; ohne Waffe (Schalter) keine Zeile.
			var lief = !this.own && this.cfg.lieferWaffe && !(text && text === this.cfg.bestellWaffe) ? 'Lieferzeit Waffe: ' + this.cfg.lieferWaffe : '';
			this.$bar.find('.ak-bar-liefer').text(lief).prop('hidden', !lief);
		}
		if (this.deskBar) { this.deskBar(); }
	};

	/**
	 * 1.0.28 (Runde 01.01., P4, Pascal): Braucht die gekaufte Waffe eine Ausnahmebewilligung, steht «Paket als Anfrage
	 * senden» gleichwertig neben dem Warenkorb-Knopf (Zusammenfassung und Leiste), darunter «Wir prüfen deine Unterlagen
	 * und melden uns.». Der Knopf öffnet das Anfrage-Formular (dessen eigener Aufklapp-Knopf entfällt dann). Mit «Ich habe
	 * die Waffe schon» oder ohne Ausnahmebewilligung wie bisher.
	 */
	Konfigurator.prototype.anfDirekt = function () {
		var on = !!this.ausnahme && !this.own && !!this.$root.find('.ak-anfrage').length;
		this.$root.toggleClass('ak-ausnahme', on);
		this.$root.find('.ak-anf-direkt, .ak-anf-direkt-satz').prop('hidden', !on);
		if (this.$bar) {
			this.$bar.toggleClass('ak-bar-ausnahme', on).find('.ak-bar-anf').prop('hidden', !on);
		}
	};

	Konfigurator.prototype.openAnfrage = function (ort) {
		var $box = this.$root.find('.ak-anfrage');
		if (!$box.length) { return; }
		$box.prop('open', true);
		track('konfigurator_anfrage_offen', { waffe_id: this.cfg.weapon.id, ort: ort });
		var $n = $box.find('.ak-anf-name');
		var el = $n.length ? $n[0] : $box[0];
		var H = window.innerHeight || document.documentElement.clientHeight;
		var bar = this.$bar && this.$bar.is(':visible') ? this.$bar[0].getBoundingClientRect().height : 0;
		var stage = this.$root.find('.ak-stage')[0];
		var top = stage && window.getComputedStyle(stage).position === 'sticky' ? stage.getBoundingClientRect().bottom : 0;
		var r = el.getBoundingClientRect();
		// Namensfeld ins Bild holen: unter Vorschau (Handy) und über der Leiste, mit etwas Platz für die Einleitung.
		if (r.top < top + 8 || r.bottom > H - bar - 16) { window.scrollBy(0, r.top - top - Math.min(120, (H - bar - top) / 3)); }
		if ($n.length) { $n[0].focus({ preventScroll: true }); }
	};

	/** Auswahl als Formulardaten (für Warenkorb und Meldung). */
	Konfigurator.prototype.selection = function () {
		var self = this;
		var data = {
			weapon: this.cfg.weapon.id,
			optic: this.optic ? this.optic.id : 0,
			mount: this.optic && this.mount ? this.mount.id : 0,
			basis: this.optic && this.basis ? this.basis.id : 0,
			mag: this.optic && this.mag ? this.mag.id : 0,
			mag_mount: this.optic && this.mag && this.magMount ? this.magMount.id : 0
		};
		if (this.own) { data.own_weapon = 1; } // 1.0.28: nur Teile, Server prüft trotzdem mit der Waffe
		$.each(this.selectedParts(), function (_, x) {
			data['parts[' + x.g.key + ']'] = x.item.id;
			if (self.rails[x.g.key]) { data['adapters[' + x.g.key + ']'] = self.rails[x.g.key].id; }
		});
		return data;
	};

	Konfigurator.prototype.report = function () {
		var $r = this.$root.find('.ak-report');
		var $msg = $r.find('.ak-report-msg').removeClass('ak-error').text('');
		var text = $.trim($r.find('.ak-report-text').val());
		if (text.length < 5) { $msg.addClass('ak-error').text('Bitte kurz beschreiben, was nicht stimmt.'); return; }
		var $btn = $r.find('.ak-report-send').prop('disabled', true);
		var data = $.extend(this.selection(), {
			text: text, email: $r.find('.ak-report-mail').val(), website: $r.find('.ak-report-hp').val(), url: window.location.href
		});
		var self = this;
		$.post(this.cfg.reportUrl, data).done(function (res) {
			$msg.text(res.data.message);
			track('konfigurator_meldung', { waffe_id: self.cfg.weapon.id });
			$r.find('.ak-report-text').val('');
		}).fail(function (xhr) {
			$msg.addClass('ak-error').text(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Senden fehlgeschlagen.');
		}).always(function () { $btn.prop('disabled', false); });
	};

	Konfigurator.prototype.add = function () {
		var self = this;
		if (this.adding) { return; } // Doppeltipp oder beide Knöpfe: nur ein Aufruf, GA4 nur einmal.
		this.adding = true;
		var $btn = this.$add.prop('disabled', true).addClass('loading');
		var $msg = this.$root.find('.ak-msg').removeClass('ak-error ak-msg-ok').text('');
		var data = this.selection();
		$.post(this.cfg.ajaxUrl, data).done(function (res) {
			// 1.0.13: Meldung mit Warenkorb-Link und nächsten Schritten (ohne Lieferfristen, die kennt der Konfigurator nicht).
			$msg.addClass('ak-msg-ok').html('<strong>' + esc(res.data.message) + '</strong> <a class="button ak-msg-cart" href="' + esc(self.cfg.cartUrl) + '">Zum Warenkorb</a>' +
				'<span class="ak-msg-next">So geht es weiter: Im Warenkorb schliesst du die Bestellung ab. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung der Erwerbsdokumente aus. ' +
				esc(res.data.own && self.cfg.own ? self.cfg.own.text : 'Optik und Zubehör montieren wir im Paket kostenlos.') + '</span>');
			if (typeof res.data.count === 'number') { self.setCount(res.data.count); }
			self.barMsgUntil = Date.now() + 8000;
			self.barHint(res.data.message, 'ak-bar-ok', self.cfg.cartUrl);
			setTimeout(function () { self.barHint(); }, 8100);
			// Kein added_to_cart auslösen: sonst sendet das GA-Plugin add_to_cart doppelt.
			$(document.body).trigger('wc_fragment_refresh');
			self.trackCart(res.data);
		}).fail(function (xhr) {
			var m = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Fehler beim Hinzufügen.';
			$msg.addClass('ak-error').text(m);
			self.barMsgUntil = Date.now() + 8000;
			self.barHint(m, 'ak-bar-sperre');
			setTimeout(function () { self.barHint(); }, 8100);
			track('paket_fehler', { fehler: String(m).slice(0, 100), waffe_id: self.cfg.weapon.id });
		}).always(function () {
			self.adding = false;
			$btn.removeClass('loading');
			self.updateButton();
		});
	};

	/** GA4 nach erfolgreichem Hinzufügen: paket_in_warenkorb (eigenes) und add_to_cart (Standard, alle Positionen). */
	Konfigurator.prototype.trackCart = function (d) {
		var cfg = this.cfg;
		var lines = (d && d.lines) || [];
		var value = d && typeof d.value === 'number' ? d.value : this.total;
		// 1.0.28: «Ich habe die Waffe schon»: teile_in_warenkorb und add_to_cart ohne Waffe, Parameter vom Server
		// (AK_Eigene_Waffe::ga), damit sie gleich bleiben wie im Test.
		if (d && d.own && d.ga) {
			track(d.ga.event, $.extend({}, d.ga.params));
			if (d.ga.items && d.ga.items.length) { track('add_to_cart', { currency: 'CHF', value: d.ga.params.value, items: d.ga.items }); }
			return;
		}
		var parts = lines.filter(function (l) { return l.role !== 'service'; });
		track('paket_in_warenkorb', {
			value: value, currency: 'CHF', anzahl_teile: parts.length || this.lineCount,
			waffe_id: cfg.weapon.id, waffe_name: cfg.weapon.name || '', artikelnummer: cfg.weapon.sku || '',
			paket_id: (d && d.package) || ''
		});
		if (!parts.length) { return; }
		track('add_to_cart', {
			currency: 'CHF', value: value,
			items: parts.map(function (l) {
				return {
					item_id: String(l.id), item_name: l.name, price: l.price, quantity: 1,
					item_category: l.role, item_list_id: 'konfigurator', item_list_name: 'Konfigurator'
				};
			})
		});
	};

	/** Waffenauswahl: Suche und Filter im Browser. */
	function initPicker($root) {
		var $cards = $root.find('.ak-weapon-card');
		var $count = $root.find('.ak-pf-count');
		var $none = $root.find('.ak-pf-none');
		function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
		$cards.each(function () { this._q = norm($(this).attr('data-q')); });
		function apply() {
			var words = norm($root.find('.ak-pf-q').val()).split(/\s+/).filter(Boolean);
			var sel = {};
			$root.find('.ak-pf-sel').each(function () { if (this.value) { sel[$(this).data('facet')] = this.value; } });
			var chip = $root.find('.ak-pf-chips button.is-active').attr('data-value');
			if (chip) { sel.cat = chip; }
			if ($root.find('.ak-pf-lager-cb').prop('checked')) { sel.lager = '1'; } // 1.0.20: nur Waffen an Lager
			var n = 0;
			$cards.each(function () {
				var el = this, ok = words.every(function (w) { return el._q.indexOf(w) >= 0; });
				Object.keys(sel).forEach(function (f) {
					if (ok && String($(el).attr('data-' + f) || '').split('|').indexOf(sel[f]) < 0) { ok = false; }
				});
				el.hidden = !ok;
				if (ok) { n++; }
			});
			$count.text(n + (n === 1 ? ' Waffe' : ' Waffen'));
			$none.prop('hidden', n > 0);
		}
		$root.on('input change', '.ak-pf-q, .ak-pf-sel, .ak-pf-lager-cb', apply);
		track('konfigurator_auswahl', { anzahl_waffen: parseInt($root.data('anzahl'), 10) || $cards.length, teil_id: parseInt($root.data('teil'), 10) || 0 });
		$root.on('click', '.ak-pf-chips button', function () {
			$(this).addClass('is-active').siblings().removeClass('is-active');
			apply();
		});
	}

	$(function () {
		$('.ak-picker').each(function () { initPicker($(this)); });
		$('.ak-konfigurator').not('.ak-picker, .ak-empty').each(function () { $(this).data('akKonfigurator', new Konfigurator($(this))); });
	});
})(jQuery);
