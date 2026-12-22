# Armatum Kundendokumente

Prüft bei Bestellungen mit Erwerbsbedingung (Attribut `pa_erwerbsbedingungen`), ob beim bexio-Kontakt des Kunden folgende Dateien liegen:

- Ausweiskopie, noch gültig
- Waffenerwerbsschein (max. 2 Jahre alt) **oder** Strafregisterauszug (max. 3 Monate alt)

Ergebnis: Kasten «Kundendokumente (bexio)» in der Bestellung, Spalte «Dokumente» in der Bestellliste, Bestellnotiz bei Statuswechsel. Fehlt etwas, kann im Kasten eine Erinnerungs-Mail (Text anpassbar) über den WooCommerce-Mailer an den Kunden gesendet werden.

## Ablauf
- Nach der Übertragung an bexio (`bws_order_synced`) und bei Status «In Bearbeitung»/«In Wartestellung» wird die Prüfung eingeplant.
- Dateiverzeichnis: stündlich `GET 3.0/files` und für neue Dateien einmal `GET 3.0/files/{id}/usage` (Zuordnung Datei → Kontakt). Nur lesend, bexio-Token aus dem bexio-Sync-Plugin.
- Erkennung über den Dateinamen (Ausweis/ID/Pass/Identitätskarte/Ausländerausweis, WES/Waffenerwerbsschein/Sammler/Ausnahmebewilligung (neuestes Dokument zählt, max. 2 Jahre), Strafregister, Jagdschein).
- Datum im Dateinamen: beim Ausweis = gültig bis, bei WES/Strafregister = Ausstelldatum. Ohne Datum: Ausweis «prüfen», WES/Strafregister nach Upload-Datum.

Einstellungsseite: WooCommerce → Kundendokumente (Verzeichnisstand, Kontakt testen).

## Tests
- `php tests/test-docs.php` (ohne WordPress)
- `wp eval-file wp-content/plugins/armatum-kundendokumente/tests/integration.php` (nur Testinstallation)
- `tests/checkout.php` (Pflicht-Upload und Status, nur Testinstallation)
- Die Tests liegen nur im Repository, nicht in der ZIP für den Shop.
- Ist alles vorhanden, schreibt das Plugin einmal einen internen Kommentar «Kundendokumente vorhanden …» in den bexio-Auftrag (über BWS_Order_Events::comment).

## Userscript (ab 1.4.0)
bexio gibt die Dateien im Reiter «Dateien» beim Kontakt über die API nicht heraus (3.0/files liefert nur den Posteingang, geprüft 28.11.2026). Das Userscript `userscript/bexio-kundendokumente.user.js` (Tampermonkey, office.bexio.com) liest beim Öffnen eines Kontakts die Dateinamen und schickt sie mit dem Schlüssel (Option `akd_bexio_key`) an `admin-post.php?action=akd_bexio_files`. Offene Bestellungen des Kontakts (90 Tage) werden sofort neu geprüft. Kontakte, die nie übertragen wurden, stehen auf «prüfen».

## Upload für Kunden (ab 1.5.0)
Persönlicher Link `/?akd_upload=<Bestell-ID>&t=<Token>` (steht in der Erinnerungs-Mail). Kunde wählt Art + Datum (Ausweis gültig bis, sonst ausgestellt am), Datei wird «TT.MM.JJJJ Art Vorname Name.ext» benannt, per wp_mail an den bexio-Posteingang (Option `akd_bexio_inbox`, Standard upload.Armatum@bexiofiles.com) geschickt und gelöscht. Der Name wird beim Kontakt (Option `akd_uploads`) und der Bestellung gemerkt und zählt sofort für die Prüfung.

## Mein Konto → Meine Dokumente (ab 1.6.0)
Endpunkt `meine-dokumente`: Kunde sieht Status (Ausweis, WES/Ausnahmebewilligung, Strafregister) aus eigenen Uploads (User-Meta `_akd_uploads`) und den Dateien beim bexio-Kontakt, und lädt neue hoch (gleiche Logik wie Upload-Link, Datei nur an bexio-Posteingang). Hinweise: Kasse (Warenkorb mit Erwerbsbedingung, Unterlagen unvollständig), Danke-Seite, Mail «Bestellung in Bearbeitung/Wartestellung» (Link aufs Konto bzw. Token-Link für Gäste). Die Bestellprüfung zählt Konto-Uploads auch ohne bexio-Kontakt.

## Geburtsdatum (ab 1.7.0)
Bei Ausweis/Ausländerausweis fragt das Upload-Formular das Geburtsdatum. Es wird in der Bestellung/im Konto gemerkt (`_akd_birthday`), ins leere Feld «Geburtstag» des bexio-Kontakts geschrieben (vorhandenes abweichendes Datum wird nicht überschrieben, nur gemeldet) und prüft das Mindestalter 18.

## Munitions-Mail (ab 1.8.0)
Besteht eine Bestellung nur aus Artikeln, deren Erwerbsbedingung Jagdschein, Polizeiausweis oder Munition nennt (z. B. «WES, Jagdschein, Strafregisterauszug oder Polizeiausweis (eines davon, ab 18)»), schlägt die Bestellung die Standard-Mail für den Munitionskauf vor (`AKD_Check::ammo_text`): Betreff «Bestellung {Nr}: Unterlagen für deinen Munitionskauf», nur die fehlenden Punkte (Ausweis und/oder einer der Nachweise WES/Ausnahmebewilligung, Strafregisterauszug, Jagdschein, Polizei-Dienstausweis), Hinweis ab 18, persönlicher Upload-Link. Mit Waffen in derselben Bestellung bleibt die bisherige Mail. Filter `akd_is_ammo` zum Übersteuern. Die Mail wird nie automatisch verschickt, nur über den Knopf in der Bestellung.

## Datumsfelder im Upload (1.8.1)
Fehler Kunde 03.12.2026: Geburtsdaten vor 1990 wurden als fehlend abgelehnt (Datumserkennung für Dateinamen erlaubt nur Jahre ab 1990), Eingaben ohne Punkte (iPhone-Zifferntastatur, z.B. 07071975) oder mit Leerzeichen wurden nicht gelesen. Neu liest `AKD_Upload::input_date()` die Formularfelder: 7.7.1975, 07/07/1975, 07-07-1975, «07. 07. 1975», 1975-07-07, 07071975, zweistellige Jahre (Geburtsdatum 19xx). Fehlermeldungen nennen die Eingabe, vertauschte Geburts-/Ablaufdaten werden erkannt. Tastatur `inputmode="decimal"` (mit Punkt/Komma), kein starres Muster mehr, Feld Geburtsdatum erscheint auch nach Neuladen. Test: `php tests/test-input-date.php`.
## Userscript 1.1 (Plugin 1.8.2)
Knopf «📄 Kundendokumente» unten rechts auf jeder bexio-Seite (zeigt, dass das Skript läuft): grau = kein Kontakt, oliv = Kontakt erkannt, grün/gelb/rot = Ergebnis vom Shop. Klick sendet von Hand (fragt nach Kontaktnummer, falls nicht erkannt), Alt+Klick zeigt und kopiert die Fehlersuche. Liest auch gleichartige iframes. Tampermonkey aktualisiert das Skript selbst über die Adresse im Plugin.

## Kontaktzuordnung (1.8.3)
Die Kontaktnummer aus dem bexio-Titel («000648 - Name») wird über die API in die Kontakt-ID übersetzt (1 Tag zwischengespeichert) und hat Vorrang vor der Zahl aus der Adresse. Die Antwort nennt die Kontakt-ID («Shop, Kontakt 648: …»), die Seite Kundendokumente zeigt die letzten 20 Übertragungen. Userscript 1.2 zählt nur sichtbare Dateinamen.

## Status «Beim Lieferanten bestellt» (1.8.4)
`AKD_Check::open_statuses()` liefert die offenen Status für die Neuprüfung nach einer bexio-Übertragung und nach einem Upload im Kundenkonto: pending, processing, on-hold und lief-bestellt (Status aus dem Shop-Snippet, Pascal 13.12.). Filter `akd_open_order_statuses` (Status ohne wc-Präfix). Der Upload-Link der Bestellung prüft nur den Schlüssel, nicht den Status, und gilt darum auch für diesen Status. Enthält ausserdem: «.pdf»-Symbol in bexio zählt nicht als Datei.

## Cron zur Minute 20 (1.8.5)
`akd_index_refresh` läuft stündlich zur Minute 20 (UTC-Minute = Schweizer Minute), weg von den WooCommerce-Stundenjobs. Ein bestehender Termin zu einer anderen Minute wird beim nächsten Seitenaufruf automatisch verschoben.

## Dienstausweis und Europäischer Feuerwaffenpass (1.8.6)
Pascal 18.12.: Für Munition können Kunden auch einen Dienstausweis (z.B. Polizei) oder den Europäischen Feuerwaffenpass hochladen (Upload-Arten `dienst`, `efp`). Erkennung im Dateinamen: Dienstausweis/Polizeiausweis bzw. Feuerwaffenpass/Waffenpass. Beide gelten nur bei reinen Munitionsbestellungen als Nachweis (`AKD_Docs::evaluate( $files, $now, $ammo )`) und immer mit Status «prüfen» (von Hand ansehen). EFP mit abgelaufenem Datum im Namen zählt nicht. Bei Waffen zählen sie nicht.
1.8.7 (Julia 18.12.): Dienstausweis nur Polizei (fedpol, Kanton, Gemeinde) und bewaffnetes BAZG-Personal, Datum im Namen = Ausstelldatum, max. 2 Jahre, ohne Datum zählt er nicht. EFP nur für Kaliber der eingetragenen Waffen (Hinweis bei der Prüfung von Hand).

## Pflicht-Upload im Checkout (1.9.0)

Auftrag Viktor 14.12.2026, Regeln Julia 14.12./18.12., Status Salome 14.12. Erst nach Julias Datenschutz-Ergänzung einschalten: **WooCommerce → Kundendokumente → «Pflicht-Upload einschalten»** (Standard aus).

- Kasten «Deine Dokumente» über der Kasse (Block- und klassischer Checkout), nur bei Artikeln mit Erwerbsbedingung.
- Angemeldet und Prüfung grün: nur «Deine Dokumente liegen vor». Sonst: Dokumente hochladen (PDF/JPG/PNG, max. 10 MB), «innert 30 Tagen nachreichen» (AGB 8.3) oder «bei Abholung zeigen» (nur mit Abholung). Ohne eines davon lehnt die Kasse die Bestellung ab.
- Verlangt je Erwerbsbedingung: 272 Ausweis; 617 WES oder Ausnahmebewilligung; 649/10794/658 Ausnahmebewilligung; 271 Strafregisterauszug (oder WES); 11629 eines von WES, Ausnahme, Strafregister, Jagdschein, Dienstausweis, Feuerwaffenpass; 11242 nur Hinweis Vertrag. Filter `akd_term_rules`.
- Dateien liegen bis zur Bestellung im geschützten Ordner `uploads/akd-tmp` (ohne Endung, max. 6 Std., stündliches Aufräumen), gehen mit der Bestellung an den bexio-Posteingang und werden gelöscht. Mailfehler: Datei gelöscht, Notiz, Kunde lädt über den Link neu hoch.
- Status «Dokumente fehlen» (`wc-dok-fehlen`): bezahlte Bestellungen ohne grüne Prüfung, gilt als bezahlt und offen (bexio-Abgleich, Filter `bws_open_order_statuses`). «In Bearbeitung» wird zurückgesetzt, solange nicht geprüft. Vorauskasse/Rechnung (wartend) bleibt wartend bis zur Zahlung.
- «Dokumente geprüft» (`wc-dok-geprueft`) setzen: Prüfer und Zeit gemerkt, Prüfung grün (Snippet 234 erlaubt «Beim Lieferanten bestellt»), Bestellung zurück in den alten Status.

## Korrekturen nach Abnahmetest Ivo (1.9.1)

- B1/B2: Zahlung läuft normal über «In Bearbeitung» (Bestellmails, bexio-Übertragung, Prüfung eingeplant), erst danach (Priorität 999) «Dokumente fehlen». Kein Filter auf den Zahlungsstatus mehr. Beim Umstellen wird ein Prüfergebnis «warten» gesetzt, damit Snippet 234 «Beim Lieferanten bestellt» sperrt.
- H7: Dateien gehen erst an bexio, wenn die Bestellung bezahlt oder bestätigt ist (In Bearbeitung, Wartend, Abgeschlossen). Bei Storno/Fehlschlag werden sie gelöscht.
- N1: «Von Hand geprüft» bleibt immer grün, auch ohne bexio-Kontakt.
- N2/H4: Aufräumen läuft immer, beim Ausschalten und Deaktivieren werden Zwischendateien sofort gelöscht.
- N3: Von Hand «Abgeschlossen», «In Bearbeitung» oder «Beim Lieferanten bestellt» aus «Dokumente fehlen» wird zurückgenommen (Hinweis im Backend). Automatisch (bexio-Auftrag erledigt) bleibt es, mit Warnnotiz. Filter `akd_guarded_statuses`.
- N4: Bestellungen aus dem Checkout mit Erwerbsbedingung ohne Kasten-Wahl (z.B. TWINT Express) gehen nach der Zahlung ebenfalls auf «Dokumente fehlen», ausser die Prüfung ist schon grün. Live-Test TWINT Express vor dem Einschalten bleibt nötig.
- N5: Mail an den bexio-Posteingang ohne E-Mail-Adresse und Geburtsdatum (Geburtsdatum geht weiterhin über die Schnittstelle in den Kontakt).

## Korrekturen nach zweitem Abnahmetest (1.9.2)

- N6: «Dokumente fehlen» von Hand auf «Abgeschlossen», «In Bearbeitung» oder «Beim Lieferanten bestellt» wird schon vor dem Speichern zurückgenommen (`woocommerce_before_order_object_save`, wie Snippet 234). Es läuft kein Statuswechsel, also auch keine Abschlussmail.
- N7: Nach «Dokumente geprüft» geht die Bestellung immer in den Status vor der Sperre zurück (In Bearbeitung), nicht in den abgelehnten Status.
- N8: Keine PHP-Warnung mehr im Bestell-Editor bei Ergebnis «warten» ohne bexio-Kontakt.

## Dienstausweis ohne Datum (1.9.3)

Pascal 21.12.2026: Neue Polizeiausweise (z.B. Kapo BE) haben kein Ausstelldatum mehr, nur die Dienstausweisnummer. Julia 21.12. hebt die Regel «max. 2 Jahre» auf:
- Datum im Dateinamen beim Dienstausweis = **Ablaufdatum**. Abgelaufen = fehlt, sonst «prüfen».
- Ohne Datum: «prüfen» (Dienstausweisnummer sichtbar, Name und Foto wie Ausweiskopie, kein Vermerk «ungültig»).
- Upload (Checkout, Konto, Link): Feld «Gültig bis, falls vorhanden», darf leer bleiben, kein Geburtsdatum. Dateiname ohne Datum: «Dienstausweis Name.pdf».
- Munitionsmail ohne «nicht älter als 2 Jahre». EFP und WES unverändert.

## Nachbesserungen aus Test 1.9.8 (1.9.9)

- B4: Die Upload-Seite bietet bei Repetierbüchse mit Sammlerwaffe den Strafregisterauszug an und nimmt ihn an.
- H24: Ein Strafregisterauszug ohne Datum im Dateinamen ist höchstens «prüfen» (das Upload-Datum in bexio sagt nichts über das Ausstelldatum).
- H25: Bei WES, Ausnahmebewilligung, Strafregister und Jagdschein zählt kein Datum in der Zukunft als Ausstelldatum; von mehreren Daten zählt das späteste bis heute.
- H26: Der Kasten sagt beim Strafregisterauszug «nicht nötig, deine Ausnahmebewilligung ist nicht älter als 3 Monate» statt «liegt uns bereits vor».

## Nachbesserungen aus Test 1.9.7 (1.9.8)

- H17: Zu alte Nachweise werden schon beim Hochladen abgelehnt (Strafregisterauszug älter als 3 Monate, WES oder Ausnahmebewilligung älter als 2 Jahre), in der Kasse, auf der Upload-Seite und in «Meine Dokumente».
- H18: «Meine Dokumente» sagt nicht mehr pauschal «vollständig», sondern «reichen für den Kauf von Munition», mit den Regeln für Waffen.
- H19 (Julia 22.12.): Repetierbüchse (Strafregister-Artikel) mit Pistole: kein Auszug, der neue WES im Original deckt sie (Handprüfung: WES höchstens 6 Monate alt, auf den Käufer). Repetierbüchse mit Sammler-/Sportschützenwaffe: die Kasse verlangt zusätzlich den Strafregisterauszug, ausser die Ausnahmebewilligung ist höchstens 3 Monate alt. Die Bestellnotiz nennt beide Fälle.

## Nachbesserungen aus Test 1.9.6 (1.9.7)

- H12 (Julia 22.12.): Strafregister-Artikel (WES-freie Waffen, Art. 10 WG) zählen automatisch nur einen Strafregisterauszug von höchstens 3 Monaten. Ein gespeicherter WES oder eine Bewilligung ergibt höchstens «prüfen», verlangt wird der Auszug. Ein neuer WES im Original für genau diesen Kauf ist bei der Handprüfung in Ordnung. Die Kasse bietet dort nur den Strafregisterauszug zum Hochladen an.
- H11: Die Erinnerung hat keine feste Standardliste mehr. Ohne Prüfergebnis nennt sie, was die Bestellung verlangt. Bei «prüfen» ohne Fehlendes steht nur, dass wir prüfen (bei Sammlerwaffen: ob die Bewilligung für genau diese Waffe gilt).
- H14: Die Upload-Seite einer Bestellung bietet nur die Arten an, die für diese Bestellung zählen, und lehnt andere ab.
- H15: Der bexio-Kommentar nach der Handprüfung lautet «von Hand geprüft durch … am …», ohne aufgezählte Kopien.
- H6: Das Beispiel in der Munitions-Notiz nennt bei Ausnahme-Waffen die Ausnahmebewilligung.

## WES und Ausnahmebewilligung getrennt (1.9.6)

Julia 22.12. (zu Ivos Test 1.9.5, B1–B3, H1–H3, H6):
- Ausnahmebewilligung (Sammler, Sportschütze, kantonal) ist eine eigene Dokumentart, getrennt vom WES. Ein WES reicht nie für eine Waffe mit Ausnahmebewilligungs-Pflicht (Art. 5 WG, Art. 28c ff. WV).
- Ein gespeicherter WES zählt bei einer Waffe nie (gilt nur für den Erwerb, für den er ausgestellt ist). Er zählt nur noch für Munition, höchstens 2 Jahre alt. Waffenbestellungen mit WES-Pflicht bleiben «fehlt», bis das Original von Hand geprüft ist (keine automatische Grün-Meldung, kein bexio-Kommentar «vorhanden», Erinnerung möglich, Express wird gehalten).
- Eine gespeicherte Ausnahmebewilligung gilt bei einer Waffe höchstens als «prüfen»: die Handprüfung gleicht Bewilligung und Waffe ab.
- Danke-Seite, Bestell-Mail und Hinweis in der Kasse rechnen mit dem Bedarf der Bestellung; der Hinweis aufs WES-Original erscheint nur bei Waffen mit WES-Pflicht.
- Upload-Seite: bei Waffen mit WES-Pflicht ist «Waffenerwerbsschein» nicht wählbar, ein WES-Upload wird abgelehnt.
- Julias Munitions-Notiz auch beim Express-Weg und beim Kunden mit gespeicherter Ausnahmebewilligung.
- Tests geben bei Fehlern Exit-Code 1 zurück.

## Waffenerwerbsschein im Original (1.9.5)

- Pascal 22.12.: Bei Waffen wird der Waffenerwerbsschein nicht hochgeladen. Er kommt im Original per Post (Adresse aus den WooCommerce-Einstellungen) oder wird im Laden abgegeben. Die Ausnahmebewilligung bleibt eine Kopie (Pascal 06.12.).
- Kasse: Bei Artikeln mit WES-Pflicht kein Nachweis-Feld mehr, nur die Ausweiskopie und ein Hinweis aufs Original. Liegt die Ausweiskopie schon vor, zeigt der Kasten keine Wahl und nichts zum Hochladen.
- Bestellungen mit WES-Pflicht sind nie vorab grün, auch wenn in bexio ein WES liegt: nach Zahlung «Dokumente fehlen», bis das Original geprüft und «Dokumente geprüft» gesetzt ist.
- Julia 22.12.: WES bzw. Ausnahmebewilligung der Waffe decken die Munition im gleichen Warenkorb (Art. 15 Abs. 1 WG). Die Bestellnotiz nennt die Bedingungen: Munition erst nach der Prüfung versenden (auch bei Teilversand), fällt die Waffe weg, braucht die Munition einen eigenen Nachweis, bei der Prüfung «Munition gedeckt durch WES der Waffe» vermerken.
- Erinnerungs-Mail, «Meine Dokumente», Danke-Seite und Bestell-Mail sagen bei Waffen ebenfalls «im Original per Post».
- Filter `akd_wes_post_text` für den Hinweistext.

## Korrekturen nach Test 1.9.3 (1.9.4)

- Ivo H1: Kasten im Checkout zeigt beim Dienstausweis «(ohne Datum)» bzw. «(gültig bis …)», nicht mehr 01.01.1970.
- Ivo H2: «Meine Dokumente» zeigt Dokumente zur Handprüfung als «vorhanden, wird von uns geprüft (gültig bis …)», rot nur bei «fehlt»; Dienstausweis/EFP «abgelaufen am».
- Ivo H3: Ein gültiger Dienstausweis (datiert oder ohne Datum) geht einem abgelaufenen vor.
- Julia 21.12. (Ivo H4): Ausweise der Militärpolizei/Armee (Dateiname mit Militär, Armee, MP, Feldpolizei) zählen nicht, «fehlt».
- Ivo H5: Bei Munition mit Jagdschein/Dienstausweis/EFP zur Handprüfung verlangt der Upload-Link keinen WES/Strafregisterauszug mehr; die Bestellnotiz nennt diese Dokumente.
