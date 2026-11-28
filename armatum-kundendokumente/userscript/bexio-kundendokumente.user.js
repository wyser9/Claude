// ==UserScript==
// @name         bexio Kundendokumente
// @namespace    armatum.ch
// @version      1.0
// @description  Schickt beim Öffnen eines bexio-Kontakts die Dateinamen aus dem Reiter «Dateien» an den Shop (Prüfung Ausweis/WES/Strafregister).
// @match        https://office.bexio.com/*
// @grant        GM_getValue
// @grant        GM_setValue
// @grant        GM_xmlhttpRequest
// @connect      armatum.ch
// @run-at       document-idle
// ==/UserScript==

(function () {
  'use strict';

  const SHOP = 'https://armatum.ch';
  const log = (...a) => console.log('[bexio-Kundendokumente]', ...a);
  const EXT = /\.(pdf|jpe?g|png|gif|heic|tiff?|bmp|webp|docx?|xlsx?|odt)$/i;

  // Kontakt-ID aus der Adresse, z.B. /index.php/kontakt/show/id/30
  function contactId() {
    const u = location.href;
    const m = u.match(/(?:kontakt|contact)s?\/(?:show|edit)\/id\/(\d+)/i)
      || u.match(/(?:kontakt|contact)s?\/(\d+)(?:[/?#]|$)/i);
    return m ? m[1] : '';
  }

  // Kontaktnummer aus dem Titel «000030 - Roy Hilfiker» (Ersatz, falls die Adresse keine ID hat)
  function contactNr() {
    const el = [...document.querySelectorAll('h1, h2, h3, [class*="title"]')]
      .find(e => /^\s*\d{3,}\s*-\s*\S/.test(e.textContent || ''));
    const m = el && (el.textContent || '').match(/^\s*(\d{3,})\s*-/);
    return m ? m[1] : '';
  }

  function isContactPage() {
    return /kontakt|contact/i.test(location.href) && (contactId() || contactNr());
  }

  // Reiter «Dateien» ist geladen, wenn die Ablage-Zone oder der Speicherplatz-Hinweis sichtbar ist.
  function filesReady() {
    const t = document.body ? document.body.innerText : '';
    return /Dateien hierhin ziehen|belegter Speicherplatz/i.test(t);
  }

  function fileNames() {
    const names = new Set();
    document.querySelectorAll('td, a, span, div, p').forEach(e => {
      if (e.children.length > 1) return;
      const s = (e.textContent || '').trim();
      if (s.length > 3 && s.length < 200 && EXT.test(s) && !/\n/.test(s)) names.add(s);
    });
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

  let box = null;
  function show(msg, color) {
    if (!box) {
      box = document.createElement('div');
      box.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:99999;max-width:360px;padding:10px 14px;border-radius:6px;color:#fff;font:13px/1.4 sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.3);cursor:pointer';
      box.title = 'Klick: erneut senden · Umschalt+Klick: Schlüssel neu eingeben';
      box.addEventListener('click', e => { lastSig = ''; send(e.shiftKey); });
      document.body.appendChild(box);
    }
    box.style.background = color || '#2271b1';
    box.textContent = msg;
  }

  let lastSig = '';
  let busy = false;
  function send(forceKey) {
    if (busy || !isContactPage() || !filesReady()) return;
    const files = fileNames();
    const id = contactId();
    const nr = contactNr();
    const sig = id + '|' + nr + '|' + files.join('|');
    if (sig === lastSig) return;
    const key = getKey(forceKey);
    if (!key) return;
    busy = true;
    lastSig = sig;
    log('sende', { id, nr, files });
    GM_xmlhttpRequest({
      method: 'POST',
      url: SHOP + '/wp-admin/admin-post.php?action=akd_bexio_files',
      headers: { 'Content-Type': 'application/json' },
      data: JSON.stringify({ key, contact: id, nr, files }),
      onload: r => {
        busy = false;
        let j = null;
        try { j = JSON.parse(r.responseText); } catch (e) { /* keine JSON-Antwort */ }
        if (j && j.ok) {
          const c = { ok: '#00a32a', pruefen: '#b78a00', fehlt: '#d63638' }[j.status] || '#2271b1';
          show(j.msg + (j.docs ? '\n' : ''), c);
          box.title = Object.values(j.docs || {}).join('\n');
        } else {
          lastSig = '';
          show('Shop: ' + ((j && j.msg) || ('Fehler ' + r.status)), '#d63638');
        }
      },
      onerror: () => { busy = false; lastSig = ''; show('Shop nicht erreichbar.', '#d63638'); },
    });
  }

  setInterval(send, 2000);
})();
