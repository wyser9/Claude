// ==UserScript==
// @name         bexio Kundendokumente
// @namespace    armatum.ch
// @version      1.2
// @description  Knopf «Kundendokumente» in bexio: schickt beim Kontakt die Dateinamen aus dem Reiter «Dateien» an den Shop (Prüfung Ausweis/WES/Strafregister).
// @match        https://office.bexio.com/*
// @match        https://*.bexio.com/*
// @noframes
// @grant        GM_getValue
// @grant        GM_setValue
// @grant        GM_xmlhttpRequest
// @connect      armatum.ch
// @run-at       document-idle
// @downloadURL  https://armatum.ch/wp-content/plugins/armatum-kundendokumente/userscript/bexio-kundendokumente.user.js
// @updateURL    https://armatum.ch/wp-content/plugins/armatum-kundendokumente/userscript/bexio-kundendokumente.user.js
// ==/UserScript==

(function () {
  'use strict';

  const SHOP = 'https://armatum.ch';
  const VERSION = '1.2';
  const log = (...a) => console.log('[bexio-Kundendokumente]', ...a);
  const EXT = /\.(pdf|jpe?g|png|gif|heic|heif|tiff?|bmp|webp|docx?|xlsx?|odt)$/i;

  // Dokumente der Seite und gleicher Herkunft eingebetteter Rahmen (bexio lädt Teile in iframes).
  function docs() {
    const list = [document];
    document.querySelectorAll('iframe').forEach(f => {
      try { if (f.contentDocument && f.contentDocument.body) list.push(f.contentDocument); } catch (e) { /* fremder Rahmen */ }
    });
    return list;
  }
  function urls() {
    const u = [location.href];
    docs().slice(1).forEach(d => { try { u.push(d.location.href); } catch (e) { /* */ } });
    return u;
  }
  function pageText() {
    return docs().map(d => (d.body ? d.body.innerText : '')).join('\n');
  }

  // Kontakt-ID aus der Adresse, z.B. /index.php/kontakt/show/id/30, /contacts/30, #/contact/30
  function contactId() {
    for (const u of urls()) {
      const m = u.match(/(?:kontakt|contact)s?\/(?:show|edit|view|detail)\/(?:id\/)?(\d+)/i)
        || u.match(/(?:kontakt|contact)s?\/(\d+)(?:[/?#]|$)/i)
        || u.match(/(?:kontakt|contact)[^0-9]{0,30}[?&#](?:id|contact_id)=(\d+)/i);
      if (m) return m[1];
    }
    return '';
  }

  // Kontaktnummer aus dem Titel «000030 - Roy Hilfiker» oder «Kontakt-Nr. 30»
  function contactNr() {
    for (const d of docs()) {
      const el = [...d.querySelectorAll('h1, h2, h3, h4, [class*="title"], [class*="Title"], [class*="header"]')]
        .find(e => /^\s*\d{3,}\s*[-–]\s*\S/.test(e.textContent || ''));
      const m = el && (el.textContent || '').match(/^\s*(\d{3,})\s*[-–]/);
      if (m) return m[1];
    }
    const t = pageText().match(/Kontakt(?:-?nr\.?|nummer)\s*:?\s*(\d{1,8})/i);
    return t ? t[1] : '';
  }

  function onContact() {
    return urls().some(u => /kontakt|contact/i.test(u)) || !!contactNr();
  }

  // Reiter «Dateien» ist geladen, wenn die Ablage-Zone oder der Speicherplatz-Hinweis sichtbar ist.
  function filesReady() {
    return /hierhin ziehen|hierher ziehen|belegter Speicherplatz|Datei hochladen|Dateien hochladen/i.test(pageText());
  }

  function fileNames() {
    const names = new Set();
    docs().forEach(d => d.querySelectorAll('td, a, span, div, p, li').forEach(e => {
      if (e.children.length > 1) return;
      if (!e.getClientRects().length) return; // unsichtbare Kopien (Tooltips, Vorlagen) nicht zählen
      const s = (e.textContent || '').replace(/\s+/g, ' ').trim();
      if (s.length < 200 && EXT.test(s) && /[\p{L}\d]{2,}.*\./u.test(s)) names.add(s); // nur echte Namen, nicht «.pdf»-Symbole
    }));
    return [...names].sort();
  }

  function getKey(force) {
    let key = force ? '' : GM_getValue('akd_key', '');
    if (!key) {
      key = (prompt('Schlüssel aus dem Shop eingeben\n(WooCommerce > Kundendokumente > «Userscript für bexio»):') || '').trim();
      if (key) GM_setValue('akd_key', key);
    }
    return key;
  }

  // ---- Knopf unten rechts (immer sichtbar, damit man sieht, dass das Skript läuft) ----
  let btn = null;
  let state = { text: '', color: '', title: '' };
  function ensureButton() {
    if (!document.body) return;
    if (!btn || !document.body.contains(btn)) {
      btn = document.createElement('button');
      btn.type = 'button';
      Object.assign(btn.style, {
        position: 'fixed', right: '20px', bottom: '70px', zIndex: 99999, maxWidth: '380px',
        padding: '9px 14px', font: '600 13px/1.35 Arial, sans-serif', textAlign: 'left', whiteSpace: 'pre-line',
        color: '#fff', border: '0', borderRadius: '6px', boxShadow: '0 2px 8px rgba(0,0,0,.25)', cursor: 'pointer',
      });
      btn.addEventListener('click', onClick);
      document.body.appendChild(btn);
    }
    btn.textContent = '📄 ' + state.text;
    btn.style.background = state.color;
    btn.title = (state.title ? state.title + '\n\n' : '')
      + 'Klick: an Shop senden · Umschalt+Klick: Schlüssel neu eingeben · Alt+Klick: Fehlersuche (wird kopiert)';
  }
  function set(text, color, title) {
    state = { text, color: color || '#556b2f', title: title || '' };
    ensureButton();
  }

  function diag() {
    return [
      'bexio Kundendokumente ' + VERSION,
      'Adresse: ' + urls().join(' | '),
      'Kontakt-ID: ' + (contactId() || '-') + ' · Kontaktnummer: ' + (contactNr() || '-'),
      'Kontaktseite erkannt: ' + (onContact() ? 'ja' : 'nein') + ' · Reiter Dateien erkannt: ' + (filesReady() ? 'ja' : 'nein'),
      'Rahmen (iframes): ' + document.querySelectorAll('iframe').length + ', lesbar: ' + (docs().length - 1),
      'Dateien gefunden: ' + fileNames().length + (fileNames().length ? ' (' + fileNames().slice(0, 8).join(', ') + ')' : ''),
      'Schlüssel gespeichert: ' + (GM_getValue('akd_key', '') ? 'ja' : 'nein'),
    ].join('\n');
  }

  function onClick(e) {
    if (e.altKey) {
      const d = diag();
      log(d);
      try { navigator.clipboard.writeText(d); } catch (err) { /* */ }
      alert(d + '\n\n(Text ist kopiert, bitte an Claude schicken.)');
      return;
    }
    lastSig = '';
    send(e.shiftKey, true);
  }

  let lastSig = '';
  let busy = false;
  function send(forceKey, manual) {
    if (busy) return;
    let id = contactId();
    let nr = contactNr();
    const files = fileNames();
    if (!manual) {
      if (!onContact() || !(id || nr) || !filesReady()) return;
    } else {
      if (!id && !nr) {
        nr = (prompt('Kontakt nicht erkannt. Kontaktnummer aus bexio eingeben (z.B. 30):') || '').replace(/\D/g, '');
        if (!nr) return;
      }
      if (!files.length && !confirm('Auf dieser Seite wurden keine Dateien gefunden.\nIst der Reiter «Dateien» offen? Trotzdem senden (Kontakt hat dann keine Dateien)?')) return;
    }
    const sig = id + '|' + nr + '|' + files.join('|');
    if (sig === lastSig) return;
    const key = getKey(forceKey);
    if (!key) return;
    busy = true;
    lastSig = sig;
    set('Sende ' + files.length + ' Datei(en) an den Shop …', '#2271b1');
    log('sende', { id, nr, files });
    GM_xmlhttpRequest({
      method: 'POST',
      url: SHOP + '/wp-admin/admin-post.php?action=akd_bexio_files',
      headers: { 'Content-Type': 'application/json' },
      data: JSON.stringify({ key, contact: id, nr, files }),
      timeout: 30000,
      onload: r => {
        busy = false;
        let j = null;
        try { j = JSON.parse(r.responseText); } catch (err) { /* keine JSON-Antwort */ }
        if (j && j.ok) {
          const c = { ok: '#00a32a', pruefen: '#b78a00', fehlt: '#d63638' }[j.status] || '#2271b1';
          set(j.msg, c, Object.values(j.docs || {}).join('\n'));
        } else {
          lastSig = '';
          const why = (j && j.msg) || (r.status === 403 && /cloudflare|challenge/i.test(r.responseText) ? 'Cloudflare hat die Anfrage blockiert' : 'Fehler ' + r.status);
          set('Shop: ' + why, '#d63638');
          log('Antwort', r.status, (r.responseText || '').slice(0, 300));
        }
      },
      onerror: () => { busy = false; lastSig = ''; set('Shop nicht erreichbar.', '#d63638'); },
      ontimeout: () => { busy = false; lastSig = ''; set('Shop antwortet nicht (Zeitüberschreitung).', '#d63638'); },
    });
  }

  // Anzeige je nach Seite, automatisch senden sobald Kontakt + Reiter «Dateien» erkannt.
  let lastUrl = '';
  function tick() {
    if (location.href !== lastUrl) {
      lastUrl = location.href;
      lastSig = '';
      state.text = '';
    }
    if (!busy && (!state.text || /^Kundendokumente:/.test(state.text))) {
      if (!onContact()) set('Kundendokumente: bereit (Kontakt öffnen)', '#7a7a7a');
      else if (!filesReady()) set('Kundendokumente: Reiter «Dateien» öffnen', '#556b2f');
      else set('Kundendokumente: an Shop senden', '#556b2f');
    }
    ensureButton();
    send(false, false);
  }

  log('geladen', VERSION);
  tick();
  setInterval(tick, 2000);
})();
