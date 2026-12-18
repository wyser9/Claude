import { chromium } from 'playwright-core';
import { readFileSync } from 'node:fs';
const logo='data:image/png;base64,'+readFileSync('/mnt/project-files/ci/armatum-logo-3121x1064.png').toString('base64');
const box=(t)=>`<div class="cb"><span class="sq"></span>${t}</div>`;
const html=`<!doctype html><html><head><meta charset="utf-8"><style>
@page{size:A4;margin:16mm 18mm 14mm}
*{box-sizing:border-box}body{font-family:Arial,Helvetica,sans-serif;color:#202020;font-size:10.5pt;line-height:1.38;margin:0}
.head{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:3px solid #4e5743;padding-bottom:8px}
.head img{height:17mm}.addr{font-size:8.5pt;color:#555;text-align:right}
h1{font-size:17pt;margin:12px 0 10px}
.line{display:flex;gap:10px;margin:9px 0}.line span{white-space:nowrap}.fill{flex:1;border-bottom:1px solid #202020}
h2{font-size:10.5pt;color:#4e5743;margin:12px 0 4px;text-transform:uppercase;letter-spacing:.04em}
.cb{display:flex;align-items:center;gap:9px;margin:4px 0}.sq{width:4mm;height:4mm;border:1.3px solid #202020;display:inline-block;flex:none}
p{margin:3px 0}.sig{margin-top:18px}.small{font-size:9pt;color:#444}
.foot{position:fixed;bottom:0;left:0;right:0;font-size:7.5pt;color:#888;text-align:center}
</style></head><body>
<div class="head"><img src="${logo}"><div class="addr">Armatum GmbH · Färchstrasse 6b · 4629 Fulenbach SO<br>info@armatum.ch · armatum.ch</div></div>
<h1>Einverständnis für Fotos und Videos</h1>
<div class="line"><span>Name, Vorname:</span><div class="fill"></div></div>
<div class="line"><span>Aufnahme / Anlass:</span><div class="fill"></div><span>Datum:</span><div class="fill" style="flex:.45"></div></div>
<h2>1. Was wir zeigen dürfen</h2><p class="small">Bitte ankreuzen</p>
${box('meine Waffe oder Ausrüstung (ohne Seriennummer)')}${box('mich, ohne erkennbares Gesicht')}${box('mich, mit Gesicht')}
<h2>2. Wo wir es zeigen dürfen</h2>
${box('Instagram und Facebook von Armatum')}${box('armatum.ch und Newsletter')}${box('Aushang im Laden')}
<h2>3. Markierung und Name</h2>
${box('Ihr dürft mein Instagram-Konto markieren: @ ____________________________')}${box('Ihr dürft meinen Vornamen nennen.')}${box('Keine Markierung und kein Name.')}
<h2>4. Unentgeltlich</h2><p>Ich erhalte für die Aufnahmen kein Geld, keine Ware und keinen Rabatt.</p>
<h2>5. Widerruf</h2><p>Ich kann mein Einverständnis jederzeit ohne Begründung per E-Mail an info@armatum.ch widerrufen. Armatum löscht die Beiträge auf den eigenen Kanälen innert 7 Tagen. Kopien, die andere bereits geteilt oder gespeichert haben, kann Armatum nicht zurückholen.</p>
<h2>6. Datenschutz</h2><p>Die Armatum GmbH bearbeitet die Aufnahmen und meine Angaben nur für die oben gewählten Zwecke. Instagram und Facebook gehören der Meta Platforms, Inc. Dabei werden Daten auch in die USA übermittelt. Mehr dazu steht in der Datenschutzerklärung auf armatum.ch.</p>
<h2>7. Sicherheit</h2><p>Armatum zeigt keine Seriennummern, keine Wohnadresse und keine Angaben dazu, wo ich meine Waffen aufbewahre.</p>
<div class="line sig"><span>Ort, Datum:</span><div class="fill"></div><span>Unterschrift:</span><div class="fill"></div></div>
<p class="small" style="margin-top:12px">Bei Personen unter 18 Jahren zusätzlich die Unterschrift einer erziehungsberechtigten Person:</p>
<div class="line"><div class="fill" style="margin-top:14px"></div></div><p class="small" style="margin-top:2px">Name und Unterschrift</p>
<div class="foot">Einverständnis Fotos und Videos · Armatum GmbH · Stand 18.12.2026</div>
</body></html>`;
const b=await chromium.launch({executablePath:'/opt/pw-browsers/chromium'});const p=await b.newPage();
await p.setContent(html,{waitUntil:'networkidle'});await p.pdf({path:'/tmp/ez/z.pdf',format:'A4',preferCSSPageSize:true,printBackground:true});
await p.screenshot({path:'/tmp/ez/z.png',fullPage:true});await b.close();
