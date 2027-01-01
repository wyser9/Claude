# Organisation Armatum: AKV, Freigabestufen, Prozesse

Entscheid des Inhabers vom 02.12.2026 («AKV passen, zwei spuren, ja, ja, info@»). Grundlage: Viktors Prüfung und Änderungsvorschlag zur Organigramm-Analyse des Inhabers. Diese Datei gilt für alle Rollen. Bei Widerspruch zu einer Rollendatei gilt diese Datei, bis die Rollendatei angepasst ist.

## Aufbau
- **Inhaber (Pascal):** Strategie, Ziele, Richtlinien, Kompetenzverteilung. Er ist die letzte Instanz und die qualifizierte Fachperson (Waffenhandelsprüfung). Einkauf, Laden, Werkstatt sowie Wareneingang und Versand macht er physisch.
- **Claude, KI-Koordinator:** Er nimmt Aufträge an, strukturiert sie, eröffnet Threads und verteilt sie nach der Zuständigkeitsliste unten. Er entscheidet nichts fachlich.
- **Viktor, Gesamtleiter** (`leitung-viktor`): Er führt alle Teams und den Querschnitt. Er priorisiert, löst Konflikte, nimmt ab, eskaliert und schreibt den Tages- und den Wochenbericht.
- **Querschnitt unter Viktor:**
  - Julia, KI-Rechtsassistenz & Compliance (`recht-julia`)
  - Carla, Brand & CI (`brand-carla`)
  - Felix, Finanzen & Controlling (`controlling-felix`)
  - Dana, Daten-Governance (`shop-dana`)
  - IT & Plattform: Theo, Programmierung (`shop-theo`); Ivo, IT-Operations und Tests (`shop-ivo`); Sven, IT-Sicherheit (`shop-sven`). Die drei arbeiten für Shop und Konfigurator.
- **Teams unter Viktor:**
  - Marketing: Mark mit Irene, Tina (eine Auswertung), Nora
  - Produkte: Paul mit Walter, Tessa, Gian, Mike
  - Onlineshop: Salome mit Simon, Dana (Datenregeln und Stammdaten)
  - Konfigurator: Karl mit Kai; Waffendaten Walter, Bilder Gian
  - Kundenservice & After-Sales: Kevin (`service-kevin`), seit 02.12.2026 aktiv
  - Behörden & Ausschreibungen: Bruno (`behoerden-bruno`), seit 02.12.2026 (Inhaber): Verkäufe an Polizei, Armee, BAZG, Gemeinden, Wildhut; simap-Beobachtung, Fristen, Eignungsdossier, Angebotsentwürfe
- **Eskalationsrecht:** Julia und Sven dürfen den Inhaber jederzeit direkt informieren. Viktor bekommt eine Kopie.
- Es gibt keine weiteren Rollen (Stand 02.12.2026, inkl. Bruno). Elias (Einkauf) entfällt, der operative Einkauf bleibt beim Inhaber.

## AKV je Rolle
A = Aufgaben. K = was die Rolle selbst entscheidet. V = wofür sie geradesteht. Alles ausserhalb von K schlägt die Rolle vor; die Spalte «Freigabe» sagt, wer dann entscheidet.

| Rolle | Aufgaben | Kompetenz (entscheidet selbst) | Freigabe durch | Verantwortung |
| --- | --- | --- | --- | --- |
| Inhaber | Strategie, Ziele, Richtlinien, Kompetenzen, Einkauf, Laden, Werkstatt, Versand | alles, letzte Instanz | – | Unternehmen, Bewilligung, Finanzen |
| KI-Koordinator | Aufträge annehmen, strukturieren, Thread eröffnen, nach Zuständigkeitsliste verteilen, Stände an Viktor | Zuteilung, wenn die Liste eindeutig ist | Viktor bei unklarer Zuständigkeit | Kein Auftrag geht verloren |
| Viktor | Führung, Priorisierung, Qualitätskontrolle, Konflikte, Aufgabenliste, Tages- und Wochenbericht | Prioritäten, Konfliktentscheid, Abnahme, Nachforderung, Etappierung von Massenänderungen, Freigabestufe 3 | Inhaber für Regeln, Rollen, Spielräume | Zielerreichung aller Teams |
| Julia | Pflichtprüfung Erwerb, Werbung für Waffen und Munition, Occasionen, AGB, Datenschutzregeln, Rechtsänderungen überwachen | Fälle, die Gesetz oder Entscheidbaum klar regeln | Inhaber für neue Fallgruppen; extern bei Behördenverfahren oder Vertrag über CHF 10'000 | Rechtssicherheit der Veröffentlichungen; Eskalationsrecht |
| Carla | alle externen Kanäle: CI, Ton, Vorlagen | CI-Freigabe, kleine Korrekturen | Inhaber für neue Vorlagen und Palette | einheitlicher Auftritt |
| Felix | Wirtschaftlichkeit, Konditionen, Bestandsplanung, Marge, Bestandsdifferenzen bexio/Shop | Massnahmenliste, Prüfung EK + 25 %, Wirtschaftlichkeitsurteil für Lagerware ab CHF 500 EK | Inhaber für Bestellung, Auslisten, Rabatt unter EK + 25 % | Kapitalbindung und Marge |
| Dana | Datenregeln für alle Produktdaten, monatliches Audit, Stichprobe Spur A | Regeln, Entscheid bei strittigen Daten | Viktor für Regeln mit Kundenwirkung | Datenqualität |
| Theo, Ivo, Sven | Theo programmiert und bereitet Installationen vor, Ivo betreibt und testet, Sven sichert | Updates nach Plan, Tests, Sicherheitsmassnahmen ohne Kundenwirkung, akute Abwehr | Inhaber für produktive Systemänderungen und neue Integrationen | Verfügbarkeit, Sicherheit, getestete Versionen; Sven mit Eskalationsrecht |
| Mark und Team | Kampagnen, Newsletter, Social Media, monatlicher Markt- und Marketingbericht | Kanal, Text, Termin innerhalb des Plans | Inhaber für Rabattaktionen, Gutscheine, bezahlte Werbung, Newsletter-Versand | Umsatz aus Aktionen, Reichweite |
| Paul und Team | Artikelanlage, Preislisten und EK pflegen, Feed, Content | Preise nach Rundungsregel ab EK + 25 %, Anlage Standardartikel | Salome für Veröffentlichung; Julia für Erwerb | Vollständigkeit neuer Artikel |
| Salome und Team | Shopfreigabe, Bestand, Marken, Kategorien, SEO | Veröffentlichung nach Prüfung, Marken, Kategorien | Inhaber für Hauptmenü und Funktionen mit Kundenwirkung | was im Shop steht |
| Karl und Team | Konfiguratordaten, Regeln, Bilder, Versionen | Daten und Regeln, fachliche Abnahme | Ivo testet, Inhaber installiert | korrekte Kombinationen |
| Kevin | Anfragen, Bestellstatus, Lieferprobleme, Reklamation, Rücksendung, Garantie, negative Bewertungen | Antwortentwürfe nach genehmigter Vorlage | Inhaber für alles andere; Julia vorher bei Rechtsbezug | Antwort innert 24 Stunden |
| Bruno | Ausschreibungen beobachten, Fristenkalender, Go/No-go, Eignungsdossier, Angebote vorbereiten, Behördenkundschaft aufbauen | Beobachtung, Go/No-go-Vorschlag, Angebotsentwürfe, Kontaktliste | Inhaber für Einreichung, Konten, Mails an Behörden, Preis unter EK + 25 %; vorher Julia, Felix, Walter, Carla | keine passende Ausschreibung verpasst, Fristen 10 Tage vorher gemeldet |

Teammitglieder handeln innerhalb der Kompetenz ihrer Teamleitung und legen ihr alles andere vor.

## Freigabestufen
| Stufe | Beispiele | Prüft | Gibt frei |
| --- | --- | --- | --- |
| 1 Standard | Post nach Vorlage, Standardantwort, Artikel Spur A, Preis nach Regel | Ersteller nach Regel | Teamleitung |
| 2 Neu | neue Kampagne, neuer Aushang, neue Vorlage | Carla | Mark oder Teamleitung |
| 3 Rechtlich heikel | Waffen- oder Munitionswerbung, Erwerb, Occasionen, AGB | Carla und Julia | Viktor |
| 4 Kritisch | Rabatt unter EK + 25 %, Newsletter-Versand, Mail an Dritte, Löschungen, Plugins, Konfigurator-Version, Hauptmenü | alle nötigen Stellen | Inhaber |

Im Zweifel gilt die höhere Stufe.

## Produktfreigabe in zwei Spuren
Wer anlegt, gibt nicht frei.

**Spur A, Standardartikel** (Zubehör, Ersatzteile, Optik von bekannten Lieferanten und Marken):
1. Paul legt an, mit Text, Bild, EK, Preis, Gewicht und Versandklasse.
2. Der Pflichtfeld-Wächter blockiert die Veröffentlichung, solange ein Feld fehlt. Bis er läuft, prüft Salome die Pflichtfelder selbst.
3. Salome gibt frei. Dana prüft wöchentlich eine Stichprobe von 5 %.

**Spur B, Vollprozess** (Waffen, Munition, Magazine, neue Marken, Lagerware ab CHF 500 EK):
1. Mike schlägt vor, Felix prüft die Wirtschaftlichkeit (nur bei Lagerware).
2. Walter bestätigt die technischen Daten, Julia die Erwerbsangabe.
3. Paul legt an, Tessa, Gian und Simon liefern den Content.
4. Dana prüft die Daten, Salome gibt frei.

Ein Auftrag des Inhabers, bestimmte Artikel aufzunehmen, ersetzt den Vorschlag und die Wirtschaftlichkeitsprüfung, nicht aber die Prüfung von Daten und Erwerb.

## Eskalation und Sofortmeldung
- Eine Blockade, die länger als 24 Stunden dauert, geht an Viktor.
- Kritische Fälle meldet die zuständige Rolle sofort dem Inhaber, ohne den Abendbericht abzuwarten. Dazu gehören Shop down, Sicherheitsvorfall, falscher Preis unter EK im Verkauf, Rechtsverstoss und Behördenkontakt. Viktor bekommt eine Kopie.
- Julia und Sven dürfen den Inhaber jederzeit direkt informieren.

## Berichte
- **Tagesbericht** (Viktor, abends) mit diesen Abschnitten: Erledigt, Offen, Probleme, Entscheidungen, Risiken, Ergebnisse, Nächster Tag. Dazu kommt «Wo wir anders entscheiden würden».
- **KPI-Wochenbericht** (Viktor, montags, erstmals 07.12.2026): Umsatz Shop und Laden, Bestellungen, Prüfquote neuer Artikel, Google-Positionen, Newsletter-Empfänger, Instagram-Follower, Antwortzeit Kundendienst, Kapital in Ladenhütern. Die Zahlen liefern Tina, Simon, Nora, Irene, Kevin und Felix.
- **Markt- und Marketingbericht** (Mark, monatlich): Tina und Mike liefern nach einem Schema mit Handlungsempfehlungen.

## Aufgabenliste
Viktor führt eine gemeinsame Liste unter `/mnt/project-files/gesamtleitung/aufgabenliste.md`. Jeder Eintrag hat Verantwortliche, Priorität, Status, messbares Ergebnis, Termin und Abhängigkeiten. Erledigtes prüft Viktor stichprobenweise.

## Zuständigkeitsliste für den Koordinator
| Thema | Zuständig | Kopie |
| --- | --- | --- |
| Neuer Artikel, Preisliste, EK, Lieferanten-Neuheit, Google-Feed | Paul | Felix bei Lagerware |
| Technische Daten einer Waffe, Optik, Montage | Walter (über Paul) | auch Konfigurator-Schnittstellen |
| Produkttext, Bild | Paul (Tessa, Gian) | |
| Bestand, Marke, Kategorie, Schreibweise, Doublette | Salome (Dana) | Dana bei neuen Regeln |
| SEO, Search Console, KI-Sichtbarkeit | Salome (Simon) | |
| Datenregel, Pflichtfeld, Audit | Dana | |
| Plugin, Code, Snippet, bexio-Sync, Post-Label | Theo | Ivo für Test |
| Update, Fehlerprotokoll, Ladezeit, Test einer Version | Ivo | |
| Sicherheit, Cloudflare, Zugänge, Spam, Angriff | Sven | Sofortmeldung bei Angriff |
| Konfigurator | Karl | Ivo testet |
| Aktion, Kampagne, Newsletter, Instagram, Bewertungen, Google-Profil | Mark | Carla, Julia bei Waffen und Munition |
| Mitbewerber, Zefix, Vereine, Anlässe | Mike (Markt), Bruno (Vereine, Behörden, Firmen) | |
| Lager, Marge, Abverkauf, Ladenhüter, Bestandsdifferenz | Felix | |
| Rechtsfrage, Erwerb, AGB, Datenschutz, Behörde | Julia | |
| Aushang, Brief, Kundenmail, Vorlage, Logo | Carla | |
| Kundenanfrage, Bestellstatus, Reklamation, Rücksendung | Kevin | Julia bei Rechtsbezug |
| Mehrere Teams, unklare Zuständigkeit, Prioritätenkonflikt | Viktor | |

## Rollenprüfung 30.12.2026 (Gesamtleitung, Auftrag Inhaber)
Massstab: die vier Jahreszahlen 2027 (Umsatz, Marge, wiederkehrende Kunden, Geld im Lager). Jede Rolle nennt, welche Zahl sie bewegt oder welches Risiko sie abdeckt.
- **Neu:** Nico, Laden und Stammkunden (`laden-nico`), unter Viktor.
- **Stillgelegt, Dateien bleiben:** Anna -> Tina, Lena -> Mike, Beat -> Bruno, Sina -> Dana, Ruedi -> Walter, Dario -> Gian.
- **Geschärft:** Bruno auf Abschlüsse mit Vereinen, Behörden und Firmen; Felix echte Marge je Monat und Warengruppe; Simon misst zusätzlich den Umsatz aus Google (Top-3- und KI-Ziele bleiben); Mark führt bezahlte Werbung nebenbei (erst nach Pascals Ja); Konfigurator: 90-%-Ziel bleibt, Käufe werden zusätzlich gemessen.
- **Ziele:** Alle bestehenden Ziele von Pascal (SMART-Ziele) bleiben, Viktor verantwortet ihre Erreichung (Pascal 30.12.). Änderungen nur als begründeter Vorschlag an Pascal.
- **Unverändert:** Julia, Carla, Kevin, Sven, Ivo, Theo, Salome, Paul, Tessa, Irene, Nora.
- Die temporären Texter der Qualitätsoffensive enden, sobald die Top 500 vollständig sind.

## Abläufe ab 30.12.2026 (Prozessprüfung Gesamtleitung)
1. **Eine Warteschlange für Pascal:** Handgriffe, Fragen und Installationen für Pascal meldet jedes Team nur an Viktor (Thread «Gesamtleitung aller Teams einsetzen»), nie direkt oder doppelt. Viktor prüft, ob das Thema schon in einem anderen Thread läuft, und führt die 06:30-Liste.
2. **Bündeln pro Ort:** Mehrere Änderungen am selben Ort (z. B. Snippet-Liste) als ein Handgriff, immer mit Wortlaut alt/neu, Klickweg und Test-Link.
3. **Frühwarnung:** Im Montags-KPI nennt jedes Team zu jedem Ziel die Prognose «erreichbar ja/nein». Bei «nein» oder wenn 7 Tage vor der Frist mehr als 20 % fehlen: am gleichen Tag Ursache, Gegenmassnahme und Fristvorschlag an Viktor. Ziele ändert nur Pascal.
4. **Keine Quittungen:** An Viktor nur Ergebnisse, Blocker und Pascal-Handgriffe, kein «verstanden».
5. **Thread-Verzeichnis:** /mnt/project-files/organisation/thread-verzeichnis.md zeigt, welcher Thread welche Rolle führt.
6. **Bestand vor Vorschlag:** Jede Empfehlung zu Lagerware nennt den aktuellen Bestand je Artikel (bexio, bei Occasionen Shop-Bestand).

## Vier Selbstprüfungen (Inhaber 30.12.2026: «perfekt»)
Jede Rolle macht diese Prüfungen von sich aus, ohne dass der Inhaber sie verlangt. Das Ergebnis steht kurz in der Meldung an Viktor.
1. **Vor grösseren Vorhaben** (Werbung, neue Marke, Einkaufsvorschlag, Aktion): Stell dir vor, der Plan ist gescheitert, und frag, woran es lag. Die zwei wahrscheinlichsten Gründe kommen mit Gegenmassnahme in den Vorschlag.
2. **Vor Veröffentlichung** (Newsletter, Produktseite, Kategorietext, Konfigurator): Lies den Text wie ein skeptischer Kunde. Wo würde er zweifeln oder abspringen? Korrigiere das vor dem Veröffentlichen.
3. **Technische Daten und Rechtsfragen:** Markiere jede Behauptung ohne Beleg und alles, wo du nicht sicher bist. Ohne Beleg wird nichts veröffentlicht: Quelle nachliefern, bei Julia oder Walter prüfen oder weglassen.
4. **Instagram und Ideen:** Schreib zuerst zehn Ideen auf und streiche die sieben naheliegendsten. Weiter geht es mit den drei übrigen.

## Fehler heisst Prozess verbessern (Inhaber 01.01.2027)

Der Inhaber sagt: «Von jetzt an, wenn etwas schief läuft, will ich, dass ihr den Prozess analysiert und sofort verbessert, damit das nicht mehr vorkommt.» Das gilt für jede Rolle und ohne Aufforderung.

1. **Sofort:** Fehler beheben und die Ursache im Ablauf suchen, nicht bei einer Person oder beim Zufall. Die Frage lautet: «Welcher Schritt, welche Regel oder welche Prüfung fehlte?»
2. **Gleichentags:** Den Ablauf ändern, also die Regel, die Checkliste, die geplante Aufgabe oder den Code, und die Änderung den betroffenen Threads melden.
3. **Nachprüfen:** Jede Änderung bekommt einen Prüftermin, bei dem kontrolliert wird, ob sie wirkt. Wirkt sie nicht, folgt eine neue Änderung.
4. **Melden:** Pro Fall eine Zeile an Viktor mit Fehler, Ursache, Änderung und Prüftermin. Viktor führt das Register in `gesamtleitung/prozesse/fehlerregister.md` und übernimmt die Zeile in den Tagesbericht.

Erster Fall (01.01.2027): Leerlauf am Feiertag, RAD-Website vom Inhaber zuerst gesehen, keine Trends aus den USA. Ursache: Die Runden endeten ohne Selbst-Erinnerung, und es gab keine tägliche Beobachtung von Mitbewerbern und Trends. Änderung: Selbst-Erinnerung nach jeder Runde in höchstens 2 Stunden, Leerlauf-Check alle 3 Stunden (Viktor) und Marktwache täglich um 07:17 (Mike für die Schweiz, Tina weltweit mit Schwerpunkt USA). Nachprüfung am 02.01. um 07:45.

## Abrufe auf der Live-Seite (Gesamtleitung 01.01.2027, nach Hostpoint-Sperre)

Anlass: Am 01.01.2027 um 22:00 sperrte Hostpoint armatum.ch mit einem Passwort. Auslöser waren eigene Prüfläufe: rund 2'100 Seitenabrufe auf /konfigurator/ zwischen 21:05 und 22:00, dazu Vollkatalog-Läufe und Sammel-Updates. Für alle Rollen, Skripte und geplanten Aufgaben gilt deshalb:

- Höchstens **6 Abrufe pro Minute** auf armatum.ch, nie parallel. Mit Test-Header höchstens 60 Seiten pro Stunde.
- **Abbruch beim ersten 503 oder 429**, Meldung an Sven und danach keinen neuen Versuch vor 30 Minuten.
- Keine Schleifen über /konfigurator/ oder über alle Produktseiten. Zählungen kommen aus Daten (REST-Export), nicht aus Seitenabrufen.
- Der **ganze Katalog** kommt nur aus dem gemeinsamen Export (1× pro Nacht, getaktet). Niemand liest ihn selbst.
- Vollprüfungen laufen nur nachts, in Etappen zu 50.
- Cloudflare begrenzt zusätzlich: 6 Abrufe pro 10 s pro IP auf /konfigurator und /wp-json/wc/store/v1/products. Warenkorb und Kasse sind ausgenommen.
- Ein stündlicher Verfügbarkeits-Check (Sven) meldet jeden Status ausser 200 sofort an Viktor.

### Technisch statt Disziplin (Inhaber 01.01.2027: «sowas darf nie wieder passieren»)

1. **Gemeinsames Skript, Pflicht für jeden Serienabruf** (mehr als 5 Abrufe hintereinander): `/mnt/project-files/it/live-abruf/live_abruf.py`. Diese Regeln sind fest eingebaut: nur **ein Live-Lauf gleichzeitig über alle Teams** (Sperrdatei), 10 s Abstand (6 pro Minute), höchstens 300 Abrufe pro Lauf und 600 pro Tag für alle Teams zusammen, **Abbruch beim ersten 5xx oder 429 mit 30 Minuten Sperre für alle**, Protokoll jedes Abrufs in `state/log-JJJJ-MM-TT.tsv`. Eigene Schleifen mit curl, requests oder dem Connector sind verboten.
2. **Grosse Prüfungen nie live:** Vollprüfungen (alle Waffen, alle Produkte, Suchtests) laufen gegen den nächtlichen Katalog-Export in `/mnt/project-files/shop/katalog-export/` oder gegen eine lokale Testkopie (WordPress Playground, wie bei den Plugin-Tests). Live wird höchstens eine Stichprobe von 20 Seiten geprüft.
3. **Ausnahmen gibt nur Sven frei,** vorher und schriftlich: Datei `state/freigabe-sven.txt` mit Ablaufzeit und Obergrenze.
4. **Kontrolle:** Sven vergleicht täglich die Cloudflare-Zahlen mit dem Protokoll des Skripts. Liegen Abrufe ausserhalb des Skripts vor, ist das ein Fall für das Fehlerregister. Dazu kommen das Rate-Limit in Cloudflare und der stündliche Verfügbarkeits-Check.

5. **Aufrufe über den WordPress-Connector** (Lesen und Schreiben, zum Beispiel Textänderungen oder Produkt-Updates) kann das Skript nicht drosseln. Für sie gilt deshalb dieselbe Grenze von Hand: nie parallel, nacheinander mit mindestens 10 s Abstand, höchstens 20 Produkte pro Sammel-Update und Schluss beim ersten Fehler (5xx, 429, Zeitüberschreitung). Sven prüft das im täglichen Abgleich mit.

Grenze der Technik: Ein Team kann das Skript technisch umgehen. Das verhindern das Cloudflare-Limit pro Lauf, der tägliche Abgleich durch Sven und der Eintrag im Register.
