# Armatum Konfigurator

WordPress-Plugin für armatum.ch (WooCommerce). Der Konfigurator läuft auf einer eigenen Seite (ab 0.4). Der Kunde wählt dort eine Waffe, dann Optik, Montage und Zubehör, sieht eine massstabsgetreue Vorschau und legt das Paket in den Warenkorb.

- Produktseite einer Waffe: Knopf «Diese Waffe konfigurieren» (öffnet die Seite mit `?waffe=ID`).
- Produktseite von Optik, Montage oder Zubehör: Knopf «Im Konfigurator ansehen» (`?teil=ID`). Passt das Teil nur auf eine Waffe, ist sie gleich gewählt, sonst wählt der Kunde zuerst unter den passenden Waffen. Beim Schalldämpfer wählt der Konfigurator einen passenden HUB (und falls nötig Mündungsaufsatz) mit.
- Jede Gruppe ist ein aufklappbarer Schritt. Ab 7 Artikeln gibt es eine Suche und einen Herstellerfilter (Marke `product_brand` wie im Shop, ohne Marke Attribut «Hersteller» `pa_hersteller`).

- Jede Komponente ist eine **eigene Warenkorbposition** (Lager, bexio, Versandcodes bleiben korrekt).
- Die **Montage** ist im Paket gratis und ab 1.0.12 **keine eigene Warenkorbposition** mehr: Jede Paket-Position trägt den Vermerk «Montage im Paket: gratis» (Warenkorb, Bestellung, Mails), und die Bestellung erhält eine interne Notiz für die Werkstatt. Fehlt im Warenkorb die Waffe oder fehlen alle Teile des Pakets, entfällt der Vermerk.
- Einschiessen ist nicht Teil des Pakets.
- Austauschteile (Schulterstütze, Griff) überdecken das Originalteil nur sauber, wenn ihr Bild freigestellt ist (PNG mit transparentem Hintergrund) und gross genug ist.
- Nur passende Artikel werden angezeigt (Regeln siehe unten). Der Server prüft die Auswahl beim Hinzufügen nochmals.

## Installation

1. Ordner `armatum-konfigurator` als ZIP packen (oder die fertige ZIP verwenden).
2. wp-admin → Plugins → Installieren → Plugin hochladen → aktivieren (bei Update «Ersetzen»).
3. WooCommerce → Konfigurator → «Seite anlegen». Das legt die private Seite «Konfigurator» mit dem Shortcode an.
3. Die Produktseite einer Waffe aus dem Cache von WP Super Cache leeren, nachdem sie eingerichtet ist.

## Testmodus

Nach der Installation ist der Testmodus an: Den Konfigurator sehen nur eingeloggte Admins und Shop-Manager (WP Super Cache liefert eingeloggten Benutzern keine Cache-Seiten aus). Freischalten für alle: unter WooCommerce → Konfigurator den Testmodus ausschalten und die Seite veröffentlichen.

## Einrichtung pro Produkt

Im Produkt-Editor gibt es die Box **Konfigurator**.

| Feld | Waffe | Montage | Optik |
| --- | --- | --- | --- |
| Rolle | Waffe | Montage | Optik |

Ab Version 0.2 gibt es zusätzlich die Rolle **Zubehör** mit Gruppe (Schalldämpfer, Handgriff, Laser, Schulterstütze, Griff), Schnittstelle, Hinweis für Kunden und der Option «Bild ist freigestellt». Die Waffe hat dafür Steckplätze (Mündung, Handschutz unten, Handschutz seitlich/oben, Schaftaufnahme, Griffaufnahme) mit Schnittstellen und je einem Punkt im Bild. Zubehör passt, wenn eine seiner Schnittstellen am Steckplatz vorkommt.

| Feld | Waffe | Montage | Optik |
| Schnittstelle(n) | z.B. `picatinny` (mehrere mit Komma) | `picatinny` | nur bei «direkt»: `picatinny` |
| Mittelrohr [mm] | – | Ringgrösse, z.B. `30` | leer = Attribut «Mittelrohrdurchmesser» |
| direkt auf Schiene | – | – | Rotpunkt oder Optik mit integrierter Montage |
| Gesperrte Produkt-IDs | Ausnahmen, die trotz Regel nicht passen | – | – |

**Punkte im Bild setzen** (Knopf drücken, dann ins Bild klicken):

- **Messpunkt 1 und 2** mit bekanntem Abstand in mm (Waffe: Mündung und Schaftende = Gesamtlänge; Optik: Vorder- und Hinterende = Länge; Montage: Vorder- und Hinterende der Basis).
- **Ankerpunkt**: Waffe = Oberkante Schiene, wo die Optik sitzen soll. Montage = Mitte der Unterseite. Optik mit Mittelrohr = Rohrachse in der Mitte. Rotpunkt = Mitte der Unterseite.
- **Rohrmitte** (nur Montage): Mitte der Ringe.

Zeigt ein Bild die linke Seite, «Bild spiegeln» ankreuzen. Beste Ergebnisse mit Seitenansicht von rechts auf weissem oder transparentem Hintergrund.

## Mündung (ab 0.3)

Die Mündung ist eine Kette: **Gewinde → Mündungsaufsatz → HUB → Schalldämpfer**.

- **Mündungsaufsatz** (Mündungsfeuerdämpfer, Mündungsbremse): Schnittstelle = Laufgewinde (z.B. `1/2x28`). Ersetzt den Original-Aufsatz. «Ausgang» = Schnittstelle für einen HUB (z.B. `taper-lok`), dazu «Ausgangspunkt» = vorderes Ende.
- **HUB**: Schnittstelle = Laufgewinde oder Ausgang eines Mündungsaufsatzes. «Ausgang» = HUB-Standard des Schalldämpfers (z.B. `1.375x24`), dazu «Ausgangspunkt».
- **Schalldämpfer**: Schnittstelle = HUB-Standard. Er erscheint erst, wenn ein passender HUB gewählt ist.
- **Waffe**: Steckplatz Mündung = Laufgewinde mit Punkt an der Gewindeschulter. Optional «Original-Mündungsaufsatz»: Schnittstelle für einen HUB und Punkt am vorderen Ende, dann passt ein HUB auch direkt auf den Original-Aufsatz.

## Attribut «Mündungsgewinde» (ab 0.3.1)

Ist bei Waffe (Steckplatz Mündung), Mündungsaufsatz oder Schalldämpfer keine Schnittstelle eingetragen, nimmt das Plugin das Produktattribut «Mündungsgewinde». Attribut **«HUB-Gewinde»** (Slug `pa_hub-gewinde`, z.B. 1.375x24 UNEF): beim HUB der **Ausgang** zum Schalldämpfer, beim Schalldämpfer der **Eingang**. «Mündungsgewinde» ist beim HUB der Eingang (Laufgewinde). Steht ein HUB-Standard (1.375x24, 1.5x24, 1.5x18, 1.75x24) noch im «Mündungsgewinde», wird er übergangsweise als Ausgang erkannt. Die Felder «Schnittstelle» und «Ausgang» haben Vorrang.

## Regeln

- Optik «direkt»: passt, wenn eine ihrer Schnittstellen auch an der Waffe ist.
- Optik mit Mittelrohr: braucht eine Montage, deren Schnittstelle an der Waffe ist und deren Mittelrohr gleich gross ist.
- Nur veröffentlichte, kaufbare und lieferbare Produkte, die vollständig eingerichtet sind.

## Shortcode

`[armatum_konfigurator]` zeigt die Waffenauswahl (oder mit `?waffe=ID` direkt den Konfigurator). `[armatum_konfigurator waffe="123"]` zeigt den Konfigurator einer festen Waffe.

## Automatisch einmessen (ab 0.5)

Herstellerbilder in gerader Seitenansicht (90°) auf weissem oder transparentem Hintergrund lassen sich automatisch einmessen. Das Plugin erkennt den Umriss des Produkts. Die **Länge** kommt aus dem Feld «Länge [mm]» im Konfigurator oder aus dem Attribut «Länge [mm]» (`pa_laenge`). Daraus berechnet es den Massstab und setzt die Punkte:

| Gruppe | Ankerpunkt | Rohrmitte / Ausgangspunkt |
| --- | --- | --- |
| Waffe | – (selbst setzen, ebenso Steckplätze) | – |
| Optik mit Mittelrohr | Rohrachse in der Mitte (Spalte, deren Höhe dem Mittelrohr entspricht) | – |
| Optik direkt | Mitte Unterseite | – |
| Montage | Mitte Unterseite | Oberkante + Rohrradius + 3 mm (Schätzung, prüfen) |
| Mündungsaufsatz, HUB | hinteres Ende Mitte | vorderes Ende Mitte |
| Schalldämpfer | hinteres Ende Mitte | – |
| Handgriff, Laser | Mitte Oberseite | – |
| Adapterschiene | Mitte Oberseite (Auflage) | Mitte Unterseite (Schiene) |
| Schulterstütze | vorderes Ende Mitte | – |
| Griff | oberer vorderer Punkt | – |

- **Im Produkt:** Knopf «Automatisch einmessen» rechnet mit den Werten im Formular. Danach prüfen und speichern.
- **Für viele Produkte:** WooCommerce → Konfigurator → «Automatisch einrichten». Erst einen Probelauf machen. Bereits eingemessene Produkte werden übersprungen (ausser «Bestehende Punkte überschreiben»).
- **Kategorien zuordnen:** In den Einstellungen Kategorien einer Rolle/Gruppe zuordnen. Produkte ohne Rolle erhalten sie beim automatischen Einrichten.

## Adapterschiene (ab 0.5)

Gruppe «Adapterschiene», z.B. M-LOK auf Picatinny: Schnittstelle `m-lok`, Ausgang `picatinny`. Passt ein Handgriff oder Laser nicht direkt auf den Steckplatz, aber über eine Adapterschiene, zeigt der Konfigurator ihn trotzdem an und wählt die Schiene mit. Sie ist eine eigene Warenkorbposition.

## Schnittstellen-Schreibweise (ab 0.5)

Unter jedem Schnittstellen-Feld stehen die bekannten Werte als Knöpfe. Neue Werte werden rot markiert. Beim Speichern werden Schreibweisen vereinheitlicht (z.B. `mlok`, `M Lok` → `m-lok`; `Picatinny-Schiene`, `1913` → `picatinny`).

## Neu in 0.6

- **Variable Produkte:** Einrichtung einmal am Hauptprodukt. Jede kaufbare Variante erscheint einzeln (eigener Preis, Lager). Mittelrohr kommt aus dem Variantenattribut «Mittelrohrdurchmesser [mm]». Im Warenkorb landet die Variante.
- **Pistolen:** Footprints als Schnittstelle (`rmr`, `dpp`, `rms`, `rmsc`, `acro`, `docter`; Schreibweisen wie «Trijicon RMR/SRO» werden vereinheitlicht). Rotpunkt mit «direkt» + Footprint passt auf die Pistole mit gleichem Footprint. Schalldämpfer mit gleichem Mündungsgewinde passen ohne HUB.
- **Gruppe Lampe** (Waffenlicht). Laser und Lampe passen an die Schiene unten oder seitlich (direkt bevorzugt, sonst über Adapterschiene).
- **Bezeichnungen:** «Frontgriff (am Handschutz)» und «Pistolengriff (beim Abzug)». Das Schnittstellen-Feld heisst je nach Rolle «Optik-Aufnahme» oder «Passt auf (…)», die Knöpfe zeigen nur passende Werte (Rest unter «weitere»).
- **Bildauswahl:** «Vorschaubild aus Produktbildern» zeigt Beitragsbild und Galerie, «andere Bilder» die ganze Mediathek.
- **Fehler melden:** Link «Passt etwas nicht? Melden» unter der Vorschau. Die Auswahl wird mitgeschickt, die Meldung geht per E-Mail an den Shop und steht unter WooCommerce → Konfigurator.

## Bauhöhe (ab 0.7)

Eine Montage passt nur, wenn die Optik nicht auf der Waffe aufsteht:

**Achshöhe der Montage + Freiraum der Waffe ≥ Tiefe der Optik unter der Rohrachse + 1 mm**

- **Achshöhe:** aus Ankerpunkt (Unterseite) und Rohrmitte der Montage. Steht im Produkt unter dem Bild.
- **Tiefe der Optik:** aus dem Punkt «Tiefster Punkt» (meist Unterkante Objektiv, beim Einmessen automatisch gesetzt). Fehlt er, wird sie aus dem Attribut «Objektivdurchmesser» geschätzt (halber Durchmesser + 4 mm). Ohne beides wird nicht geprüft.
- **Freiraum (Waffe):** wie weit unter der Oberkante der Schiene unter Objektiv und Okular Platz ist. Durchgehende Schiene (AR15) = 0, Repetierer mit Montagebasis z.B. 10–15 mm.

## Neu in 0.8

- **Prüfliste** (WooCommerce → Konfigurator-Prüfliste): jedes eingerichtete Produkt mit Bild und Punkten. «OK» markiert es als geprüft, «Bearbeiten» öffnet das Produkt. Filter: Offen, Mit Bildhinweis, Geprüft, Alle; nach Rolle. Neu eingemessene Produkte gelten wieder als offen.
- **Bildhinweise** beim Einmessen: Hintergrund nicht weiss/einheitlich, Produkt angeschnitten, sehr klein, wohl keine gerade Seitenansicht (lange Produkte zu wenig gestreckt). Gespeichert in `_ak_warn`.
- **REST** `ak/v1` (nur `manage_woocommerce`): `GET /products` (Status, Attribute, Filter role/category/status), `POST /setup` (`ids`, `set` = Felder wie role, gruppe, schnittstelle, laenge …, `measure`, `overwrite`, `dry`), `POST /check`.
- **Zweibein**: Gruppe `zweibein`, Steckplatz «Schiene unten vorne» (sonst Steckplatz unten).

## Neu in 0.9

- **Magnifier:** neue Rolle «Magnifier». Mit eigener Halterung «direkt» ankreuzen (Schnittstelle z.B. `picatinny`), sonst Mittelrohr eintragen, dann braucht er eine Montage der Art «nur Magnifier». Im Konfigurator erscheint er unter der Optik («Magnifier dazu?»), aber nur bei Rotpunkten (direkt, ohne Mittelrohr).
- **Rotpunkt rückt nach vorne:** Mit Magnifier sitzt das Paar (Rotpunkt, 10 mm Abstand, Magnifier) mittig um den Optik-Anker der Waffe, der Rotpunkt vorne Richtung Laufende. An der Waffe lassen sich das hintere und vordere Ende der oberen Schiene setzen. Das Paar wird dann so verschoben, dass es auf der Schiene bleibt. Passt es nicht, wird der Magnifier nicht angeboten.
- **Achshöhe:** neues Feld bei Rotpunkt und Magnifier mit Halterung (Höhe der optischen Achse über der Auflagefläche, z.B. 39 mm absolute co-witness, 49 mm lower 1/3). Bei Magnifier-Montagen kommt sie aus Ankerpunkt und Rohrmitte. Magnifier und Rotpunkt passen nur bei höchstens 1.5 mm Unterschied. Leer = nicht geprüft.
- **Montage-Art:** «Optik mit Mittelrohr» (wie bisher), «nur Magnifier» (erscheint nie bei Zielfernrohren) und «Adapterplatte / Erhöhung für Rotpunkt».
- **Adapterplatten:** Montage-Art «Adapterplatte», Schnittstelle = Schiene (`picatinny`), Ausgang = Footprint (z.B. `rmr`, `acro`, `micro`). Ein Rotpunkt mit Footprint erscheint damit auch auf Gewehren mit Picatinny-Schiene, die Platte wird mitgewählt und ist eine eigene Warenkorbposition. Beim Einmessen ist die «Rohrmitte» die Mitte der Oberseite. Neuer Footprint `micro` (Aimpoint Micro T1/T2).
- **Einmessen:** Schräge Bilder (Hinweis «wohl keine gerade Seitenansicht») oder nicht lesbare Bilder werden automatisch durch das geradeste Galeriebild ersetzt (gespeichert als Vorschaubild). Produkte, die eingemessen, aber nicht vollständig eingerichtet sind, werden nicht mehr als «Schon eingemessen» übersprungen.
- **Kategorien zuordnen:** neue Ziele «Montage nur für Magnifier», «Adapterplatte», «Magnifier mit Halterung», «Magnifier ohne Halterung».
- **REST:** `set` kennt zusätzlich `montage_art`, `achshoehe`, `rail_front`, `rail_rear` (Punkt «x,y»). `status` zeigt `montage_art`, `achshoehe`, `axis_height`.

## Neu in 1.0

- **Waffenart Pistole / Langwaffe:** Feld «Waffenart» an der Waffe (leer = automatisch aus der Kategorie: Pistole/Revolver, sonst Langwaffe). Die Waffenauswahl zeigt Reiter «Langwaffen» und «Pistolen» (`?art=pistole`), sobald es beide gibt. Bei Pistolen heisst der Schritt «Rotpunkt»: nur Rotpunkte (direkt auf den Optik-Schnitt oder über eine Adapterplatte), keine Zielfernrohre und Magnifier. Mündung = Laufgewinde (Kompensator, Adapter), Unterschiene = Lampe.
- **Plattformen:** Feld «Plattform» (ar15, ar10, ak, repetierer, pistole, flinte, andere). Waffe: eine Plattform. Teil: eine oder mehrere, leer = passt auf alle. Ein Teil mit Plattform erscheint nur bei Waffen dieser Plattform.
- **Kaliber-Prüfung:** Mündungsteile passen nur, wenn ihr Kaliber (Bohrung) mindestens so gross ist wie das der Waffe. Kaliber aus Feld «Kaliber», sonst Attribut «Kaliber», sonst Produktname (.308, 6.5 Creedmoor, .30 cal, 9mm …). Unbekannt = keine Einschränkung.
- **Achshöhe von Hand bei Montagen:** überschreibt die Bildmessung (bei Schrägbildern oft zu hoch). Status zeigt «von Hand» oder «gemessen».
- **Vorbelegung aus Attributen:** Schnittstelle, Ausgang, Mündungsgewinde der Waffe und Kaliber zeigen im Produkt-Editor als Platzhalter, was das Plugin aus den Attributen nimmt. Schienenteile nehmen die Schnittstelle aus dem Attribut «Montage» (Picatinny, M-LOK), wenn das Feld leer ist.
- **REST ak/v1/setup:** setzt jetzt auch Bildpunkte (anchor, p1, p2, tube_anchor, bottom, muzzle_device_anchor, slot_*_anchor als «x,y»), Steckplätze slot_*_if, muzzle_device_if, ref_mm, gesperrt, waffenart, plattform, kaliber. Der Status liefert Steckplätze, Punkte mit Bildgrösse, Waffenart, Plattform, Kaliber und gemessene Achshöhe.

## Neu in 1.0.8

- **Frontgriff und Zweibein nur bei Langwaffen:** Pistolen (Waffenart Pistole, auch automatisch aus der Kategorie) bekommen diese Gruppen nicht mehr angeboten.
- **Pistolen- und KK-Schalldämpfer:** Ein Schalldämpfer gilt als Kurzwaffen-Dämpfer, wenn seine Plattform nur `pistole` ist, das Feld «Für Waffenart» auf Kurzwaffe steht oder sein Kaliber nur Pistolenkaliber nennt (z.B. «9x19 mm», «.45 ACP»). Er erscheint nur an Waffen mit Pistolenkaliber (Pistole oder Pistolenkaliber-Karabiner); an Pistolen ohne erkanntes Kaliber ebenfalls. Ein KK-Dämpfer (nur «.22 LR», «.22 WMR», «.17 HMR», «5.6 mm lfB», Randfeuer) erscheint nur an Randfeuerwaffen. Nennt der Dämpfer ein Gewehrkaliber (z.B. «.243 Win», «5.56 / 9mm»), gilt wie bisher nur die Bohrungsregel (Bohrung ≥ Kaliber der Waffe), ein .243-Dämpfer passt also weiter an .22-Waffen. Status (REST) zeigt `kaliber_klasse`, `sd_fuer` und `platzhalter`.
- **Platzhalter für Schrägbilder:** Teile mit Bildhinweis «wohl keine gerade Seitenansicht» (`winkel` in `_ak_warn`) zeigt die Vorschau als grauen Platzhalter in Originallänge (Länge aus den Messpunkten bzw. Feld Länge) mit kurzem Namen statt als Foto. Auswahl, Karte und Warenkorb bleiben normal. Waffen nie als Platzhalter.
- **Herstellerfilter auf Marke:** Der Filter in den Schritten nimmt die Marke (`product_brand`), ohne Marke weiter das Attribut «Hersteller».
- **Cache gezielter:** Nur Änderungen an Konfigurator-Produkten leeren den Cache: `_ak_`-Felder (ausser Bildhinweis, Prüfvermerk, Hinweis, freigestellt), Rolle, Status, Name, Preis, Lager, Bild, Attribute, Kategorie. Änderung an einer Waffe leert nur diese Waffe, Änderung an einem Teil alle. Die Teile-Listen je Rolle sind jetzt auch zwischengespeichert (schnellere erste Berechnung je Waffe). Im Hintergrund werden die 30 meistbesuchten Waffen vorgerechnet (Besuche in Option `ak_visits`).
- **Kaliber-Erkennung:** auch «9x19mm», «9×19 mm», «5.6 mm lfB», «5.7x28»; «5.6 mm» wird nicht mehr als 6 mm gelesen. Tests: `php wordpress/tests/ak-kaliber-test.php` (ohne WordPress).

## Neu in 1.0.9

- **Erwerbs-Zusammenfassung** (Pflicht vor Go-live, Julia 27.11.: sonst irreführend nach Art. 3 Abs. 1 Bst. b UWG): Unter der Zusammenstellung, direkt über «Paket in den Warenkorb», steht «Für diese Zusammenstellung brauchst du mindestens: …», darunter aufklappbar «Je Teil» mit Begründung. Die gleiche Angabe steht im Warenkorb und in der Bestellung bei der Waffe («Erwerb (Paket)»). Jede Karte zeigt die Bedingung des Teils («Erwerb: …»).
  - Grundlage: Attribut «Erwerbsbedingungen» (`pa_erwerbsbedingungen`, Attribut 12) je Teil, strengste Bedingung zählt. Stufen: Ausweiskopie < schriftlicher Vertrag < Strafregisterauszug < WES < Ausnahmebewilligung (Sportschütze/Sammler) < kantonale Ausnahmebewilligung. Ausnahmebewilligungen nach Art. 5 Abs. 2 WG (Schalldämpfer, Laser) stehen je Stück als eigene Angabe.
  - Regeln zentral in `includes/class-ak-erwerb.php` (`AK_Erwerb::evaluate`), Tests `php wordpress/tests/ak-erwerb-test.php` (ohne WordPress):
    - **Schalldämpfer, Laser** (Gruppe Laser, Lampe mit Laser am Namen oder Feld «Laser»), **Nachtsicht-/Wärmebildoptik**: kantonale Ausnahmebewilligung, auch wenn das Attribut fehlt.
    - **Schulterstütze oder Brace an Pistole**: gilt als Handfeuerwaffe (Art. 4a Abs. 1 WV), Magazingrenze 10 statt 20; klappbare/ausziehbare Brace wie Klappschaft (Julia C2).
    - **Magazin** (Waffe: Feld «Magazin», sonst Attribut «Magazinkapazität»; Teil: Feld «Magazin +Schuss» für Verlängerungen) über 20 (Faust) bzw. 10 (Hand) Schuss an halbautomatischer Zentralfeuerwaffe: Ausnahmebewilligung. Randfeuer ausgenommen. Magazine sind heute keine Gruppe im Konfigurator, die Felder sind vorbereitet.
    - **Klapp-/Teleskopschaft an Halbautomat**: Gesamtlänge eingeklappt unter 60 cm = kantonale Ausnahmebewilligung, keine Sportschützen-Ausnahme. Originalschaft: Waffenfeld «Gesamtlänge mit eingeklapptem Originalschaft» (`laenge_eingeklappt`, laut Waffenhersteller). Fremdschaft: nur mit belegter Zusatzlänge beim Schaft (`laenge_eingeklappt`, ab Puffer-/Gehäuseende) plus «Länge ohne Schaft» der Waffe. Fehlt ein Wert oder ist die Waffenlänge nur aus dem Bild geschätzt (und nicht klar unter 50 cm): **«Abklärung durch Armatum»**, nie stillschweigend erlaubt. Feld «eingeklappt schussfähig = nein» (z.B. AR15-Klappadapter) schaltet die Regel ab.
    - **Langwaffe ohne Schulterstütze** (Bauart «kein Schaft»): gesperrt (Art. 33 Abs. 3 WV), auch serverseitig. Der Konfigurator selbst entfernt keinen Schaft, «Keine Schulterstütze» heisst jetzt «Original-Schulterstütze behalten».
    - **Repetierer mit Klapp-/Teleskopschaft oder Brace** (gewählter Schaft oder Originalschaft laut Waffenfeld «Originalschaft»): WES + Ausweiskopie (Pascal 17.11., Julia C5). Bauart unbekannt: «Abklärung durch Armatum». Halbautomat mit Originalklappschaft ohne Längenangabe: «Abklärung durch Armatum».
    - IR-Strahler (X300V, M340V, M640V, KM1), Laserrail-Montagen, Fernschalter und Lampen ohne Laser (P.ID, GTL II) gelten nicht als Laser (Julia C1).
    - Bauart der Schulterstütze, Funktionsweise der Waffe, Brace und Laser werden aus Name/Kategorie/Plattform erkannt, wenn das Feld leer ist; Unbekanntes führt zu «Abklärung durch Armatum».
  - Neue Felder im Editor und in REST `ak/v1/setup`: Waffe `funktion`, `schaft_art` (Originalschaft), `laenge_ohne_schaft`, `laenge_eingeklappt`, `magazin`; Zubehör `schaft_art` (fest/teleskop/klapp/ohne), `laenge_eingeklappt`, `eingeklappt_funktion` (nein), `brace`, `laser` (yes/no), `magazin_plus`. Der Status (`GET /products`) zeigt unter `erwerb` Text und Längen.
- **Teilen-Link**: Die Adresszeile enthält die ganze Zusammenstellung (`?waffe=ID&teile=ID,ID,…`), Knopf «Link kopieren» (mit `einstieg=teilen`). Beim Laden wird sie wiederhergestellt; nicht mehr passende oder unbekannte Teile fallen still weg.
- **GA4-Ereignisse** (nur wenn `gtag` auf der Seite ist, kein Personenbezug, Parameter `einstieg` aus der URL): `konfigurator_auswahl`, `konfigurator_start`, `komponente_gewaehlt` (nur bei Klick), `paket_in_warenkorb`, Standard-`add_to_cart` mit allen Positionen (`item_list_name` Konfigurator), `paket_fehler`, `konfigurator_meldung`, `konfigurator_link_kopiert`; serverseitig `konfigurator_kauf` auf der Bestätigungsseite (einmal je Bestellung, Merker `_ak_ga_gesendet`). Bestellpositionen tragen neu `_ak_group` und `_ak_role`. Das Paket löst weiterhin kein `added_to_cart` aus (sonst doppeltes `add_to_cart`).
- **Produktseiten-Knopf**: Priorität 34 (vor «Vorneigung berechnen»), Links mit `einstieg=produkt`, bei Waffen kein Knopf mehr, wenn die zwischengespeicherte Auswahl leer ist.
- **Feste Vorwärm-Liste**: WooCommerce → Konfigurator → «Immer zuerst vorrechnen» (Option `ak_warm_fixed`, Waffen-IDs), z.B. Kampagnenwaffen. Sie werden nach jeder Änderung vor den 30 meistbesuchten Waffen vorgerechnet, die Einstellungsseite zeigt je ID, ob sie schon vorgerechnet ist.
- **Last**: Sperre gegen gleichzeitiges Neuberechnen derselben Waffe; während ein Prozess rechnet, sehen andere die letzte Auswahl (der Warenkorb prüft immer frisch). Cache-Einträge 7 Tage statt 12 h (Gültigkeit regelt die Version). `?teil=` rechnet höchstens 3 s statt 8 s.

## Neu in 1.0.10

- **Handy-Layout** (Meldung Inhaber 27.11.: «Mobile ist es nicht optimal», Android 412 px):
  - **Keine Überbreite mehr:** Ein langer Name im Schritt-Kopf (z.B. gewählte Optik, einzeilig mit «…») gab dem einspaltigen Raster seine volle Textbreite (`1fr` = mindestens Inhaltsbreite). Die Seite wurde dadurch bis rund 630 px breit, Suchfeld, Herstellerfilter und Karten waren rechts abgeschnitten (auch am Desktop ragte die rechte Spalte leicht über den Rahmen). Neu überall `minmax(0, 1fr)` bzw. `min-width: 0`, Kartentexte brechen um.
  - **Vorschau nicht mehr über Karten und Preisen:** Die Vorschau war auch auf dem Handy `sticky`. Beim Scrollen liefen die Karten darunter durch; durchgestrichene Preise (`del`, vom Theme halbtransparent und damit in eigener Ebene) und der Text unter der Vorschau lagen übereinander. Bis 860 px steht die Vorschau jetzt fest oben in voller Breite, darunter die Schritte einspaltig. Die Bildebenen der Vorschau bleiben in ihrem eigenen Bereich (`isolation`), Vorschau-Block mit weissem Hintergrund.
  - **Filterleiste** (Suchen, Alle Hersteller) bricht um statt zu überlaufen.
  - **Bedienelemente mind. 44 px hoch:** Knöpfe, Suchfeld, Auswahl, Schritt-Köpfe, Karten, «Passt etwas nicht? Melden», «Je Teil»; «Link kopieren» und Meldung brechen um.
  - Auf dem Handy weniger Innenabstand und 6em Abstand nach unten, damit schwebende Theme-Knöpfe (z.B. Warenkorb unten links) am Ende nichts verdecken.
  - Prüfung: `wordpress/tests/ak-mobile/` (Testseite aus `AK_Frontend::render()` mit Beispieldaten, Playwright auf Pixel 7, 360×740 und Desktop 1440: keine Überbreite, keine Überlappung mit der Vorschau, Bedienelemente ≥ 44 px).

## Neu in 1.0.11

- **Handy-Leiste statt schwebendem Warenkorb-Knopf** (Screenshot Inhaber 27.11. zu 1.0.10: der Fly-Cart-Knopf unten links verdeckte die Zeile «HUB (Schalldämpfer-Adapter)»):
  - **Feste Leiste unten**, nur bis 860 px Breite und nur auf der Konfigurator-Seite mit gewählter Waffe (nicht in der Waffenauswahl): Total, «Paket in den Warenkorb», kleiner Warenkorb-Link mit Anzahl, darüber eine Zeile Erwerbs-Kurzhinweis (Satz aus der Erwerbs-Zusammenfassung, bei Sperre rot; nach dem Hinzufügen kurz «Paket liegt im Warenkorb.»). Knöpfe mind. 44 px, `safe-area-inset-bottom` (iPhone-Balken) berücksichtigt. Die Leiste hängt am `body` (kein Theme-Container mit `transform` kann sie verschieben).
  - **Gleicher Knopf, gleiche Funktion:** Leisten-Knopf und Paket-Knopf sind dieselbe Aktion (`add()`), gemeinsam gesperrt/freigegeben (Rechensperre, fehlende Montage). Ein laufender Aufruf sperrt weitere Klicks, GA4 `paket_in_warenkorb` und `add_to_cart` kommen genau einmal.
  - **Anzahl im Warenkorb-Link:** liest den Zähler des Fly-Cart-Plugins (`#wcspc-count-number`) laufend mit, sonst Wert vom Server und nach dem Hinzufügen aus der Antwort; zusätzlich WooCommerce-Fragment `span.ak-bar-count`.
  - **Schwebender Warenkorb-Knopf:** auf der Konfigurator-Seite auf dem Handy ausgeblendet (Vorgabe) oder über die Leiste geschoben. Einstellung WooCommerce → Konfigurator → «CSS-Selektor schwebender Warenkorb» (Optionen `ak_flycart_sel`, `ak_flycart_mode` = `hide`/`lift`). Vorgabe `#wcspc-count, .wcspc-count` = Knopf des Plugins «WooCommerce Modal Fly Cart + Ajax Add to Cart PRO» (aThemeArt, Ordner `woocommerce-modal-fly-cart-pro`, 2.0.3; Markup `<div id="wcspc-count" class="wcspc-count wcspc-count-bottom-left">`, aus dem Quelltext von armatum.ch am 27.11.2026). Das Fly-Cart-Fenster `#wcspc-area` bleibt unberührt. Die Regel steht in `:is(…)` und übernimmt damit die Spezifität des Selektors (schlägt die `!important`-Farben des Plugins). Leer = nichts anpassen. «Über die Leiste schieben» verdeckt weiterhin Inhalt (nur höher), deshalb ist Ausblenden die Vorgabe; der Warenkorb ist über die Leiste erreichbar.
  - **Body-Klassen:** `ak-konfigurator-seite` (PHP über `body_class` für die Konfigurator-Seite bzw. Seiten mit dem Shortcode, JS setzt sie zusätzlich) und `ak-has-bar` (JS, sobald die Leiste da ist). Alle Regeln gelten nur mit beiden Klassen.
  - **Abstandsreserve:** `body.ak-has-bar` erhält unten `padding-bottom` = gemessene Leistenhöhe (`--ak-bar-h`, ResizeObserver), damit am Seitenende nichts unter der Leiste liegt. Blocksy-«Nach oben»-Knopf (`.ct-back-to-top`) wird über die Leiste geschoben. Der 6em-Zusatzabstand aus 1.0.10 entfällt mit Leiste.
  - Desktop (> 860 px): keine Leiste, Fly-Cart-Knopf unverändert.
- **Prüfung** `wordpress/tests/ak-mobile/`: Testseite mit Nachbau des Fly-Cart-Knopfs (Markup wie live, Lage 40/40 px unten links), nachgebildete Server-Antworten (Erwerb, Paket). `check.js` prüft zusätzlich: Knopf verdeckt keine Schritt-Zeile oder Karte, Leiste sichtbar (nur Handy) mit Knöpfen ≥ 44 px, am Seitenende nichts unter der Leiste, Doppeltipp auf den Leisten-Knopf = ein Aufruf, GA4 je einmal. Optionen der Testseite über `AK_OPTS` (JSON). Screenshots vorher/nachher: `/mnt/project-files/konfigurator/screenshots/1.0.11-*`.

## Neu in 1.0.12

- **Prüf-API:** `/ak/v1/products` liefert zusätzlich `flip` (Bild gespiegelt), `lager` (Lagerstatus). So lässt sich die Bildausrichtung aller Teile ohne Einzelabfragen prüfen.
- **Montage nicht mehr als eigenes Produkt** (Inhaber 28.11.: Position ohne Bild, wird ohnehin gratis erledigt):
  - Das Plugin legt keine Position «Montage (gratis im Paket)» (SKU `AK-MONTAGE`, CHF 0.00) mehr in den Warenkorb und legt das Produkt nicht mehr an.
  - **Alte Warenkörbe:** Liegt noch eine solche Position in einem Warenkorb (Sitzung von 1.0.11 oder früher), wird sie beim Laden des Warenkorbs entfernt (`woocommerce_cart_loaded_from_session`; erkannt an der Produkt-ID aus `ak_montage_product_id` bzw. der SKU oder an der Paket-Rolle `service`). Das Produkt selbst bleibt im Shop bestehen und kann weiterhin nicht einzeln gekauft werden; es kann von Hand auf Entwurf oder privat gesetzt werden.
  - **Vermerk an jeder Paket-Position** (Waffe und Teile): «Montage im Paket: gratis» im Warenkorb und Checkout (`woocommerce_get_item_data`, auch Block-Warenkorb) und als Positions-Meta in Bestellung und Mails (`woocommerce_checkout_create_order_line_item`). Die Paket-ID steht wie bisher in «Paket» (sichtbar) und `_ak_group` (verborgen). Der Vermerk gilt nur, solange Waffe und mindestens ein Teil des Pakets im Warenkorb liegen.
  - **Interne Bestellnotiz für die Werkstatt** (nicht an den Kunden), eine je Paket: «Konfigurator-Paket: Montage gratis. Waffe: <Name> (Art.-Nr. <SKU>). Montieren: <Teil (SKU)>, … (Paket <ID>)». Hooks `woocommerce_checkout_order_created` (klassischer Checkout) und `woocommerce_store_api_checkout_order_processed` (Block-Checkout). Doppelschutz über Order-Meta `_ak_werkstatt_notiz` (Hash des Inhalts): gleiche Notiz wird nie zweimal geschrieben, auch nicht bei erneutem Zahlversuch.
  - GA4 `add_to_cart`/`paket_in_warenkorb` enthielt die Montage schon bisher nicht als Artikel; die Antwort von `ak_add_package` enthält jetzt nur noch Waffe und Teile. `konfigurator_kauf` zählt alte Bestellungen mit Montage-Position unverändert richtig.
  - Konfigurator-Oberfläche unverändert: Zeile «Montage gratis» in der Zusammenstellung und der Hinweis «Die Montage ist im Paket gratis» bleiben (Hinweis, kein Produkt).
- **Prüfung** `wordpress/tests/ak-cart-test.php` (CLI, ohne WordPress): Aufräumen alter Positionen, Vermerk im Warenkorb und in der Bestellung, Werkstatt-Notiz (Text, intern, keine Doppelnotiz bei beiden Hooks, kein Paket ohne Waffe).
- **Handy: Bild der Waffe bleibt oben stehen** (Inhaber 28.11.: «fixiere das bild der waffe und scrolle nur unten weiter»). Bis 860 px ist die Vorschau (`.ak-stage`) `position: sticky`, nur die Auswahl darunter scrollt. Desktop unverändert (Vorschau-Block wie bisher sticky in der linken Spalte).
  - Sticky ist nur das Bild: Hinweistext «Vorschau mit Herstellerbildern…», Platzhalter-Hinweis und «Passt etwas nicht? Melden» scrollen normal weg (`.ak-stage-wrap` ist auf dem Handy `display: contents`).
  - Deckender weisser Hintergrund samt weissem Rand über den Innenabstand, dezente Trennlinie und Schatten unten, `z-index: 20`: Karten, Streichpreise (`del` mit Deckkraft aus dem Theme) und Hinweise laufen unter der Vorschau durch, nichts darüber. Die Leiste unten (`z-index: 9990`) bleibt frei.
  - Höhe höchstens 38 % der Fensterhöhe (bzw. so, dass über der Leiste mindestens ~150 px für Auswahlzeilen bleiben). Wird das Bild höher, skaliert `draw()` es in diese Höhe und mittelt es (Seitenverhältnis bleibt).
  - Fester Theme-Header (Blocksy-Sticky-Header, Admin-Leiste): JS misst beim Scrollen dessen Unterkante und setzt `--ak-sticky-top`; die Vorschau klebt darunter. Ohne festen Header 0.
  - Querformat bzw. Fensterhöhe unter 500 px: nicht sticky (die Vorschau würde die Auswahl verdecken).
  - Prüfung `wordpress/tests/ak-mobile/check.js` erweitert: Vorschau bleibt beim Scrollen durch die ganze Auswahl oben und ganz im Fenster, Hit-Test (nichts liegt über der Vorschau), Karte unter der Vorschau läuft drunter durch, Karte darunter antippbar, Platz für zwei Zeilen, Leiste frei, Theme-Header 60 px, Querformat nicht sticky, Desktop weiter sticky.

## Neu in 1.0.13

Aus den Tests mit 100 simulierten Kunden (Berichte `konfigurator/testkunden-2026-11-28/`, Auftrag Inhaber 28.11.).

- **Kaliber 5.45 nicht mehr als .45 gelesen:** Die Muster für `.45` (in `AK_Data::CALIBERS` und `PISTOL_RE`) treffen nur noch, wenn davor keine Ziffer, kein Punkt und kein Komma steht (`(?<![\d.,])\.45`). Vorher galt 5.45x39 als 11.5 mm und Pistolenkaliber: An den WBP-Jack 5.45 gab es keinen Dämpfer. Prüfung in `ak-kaliber-test.php` ergänzt.
- **Mündungskette ohne Sackgasse:** Ein HUB ist nur noch wählbar, wenn für die Waffe mindestens ein passender Schalldämpfer (Kaliber, Waffenart, Ausgang des HUBs) darauf sitzt (`compute_options_for_weapon`). Beispiel: 1.375x24-HUB an 9-mm-Waffen ohne 9-mm-Dämpfer mit 1.375x24 entfällt. Mündungsaufsätze bleiben wie bisher (sie sind auch allein sinnvoll). Neue Prüfung im Kaliber-Test mit `compute_options_for_weapon`.
- **Waffen ohne jede Option:** Die Waffenauswahl zeigt sie nicht mehr. Gleiche Regel wie der Knopf auf der Produktseite (`AK_Frontend::known_empty`: Auswahl der Waffe liegt im Cache und ist leer; ungerechnete Waffen bleiben sichtbar). Wird eine solche Waffe über einen alten Link geöffnet, erscheint statt des einzelnen Satzes eine Seite mit «Andere Waffe wählen», «Zur Produktseite» und einem Kontakt-Hinweis aus den Shop-Einstellungen (WooCommerce-Ladenadresse, Absender-Mail `woocommerce_email_from_address`, sonst `admin_email`). Fehlt eine Angabe, wird sie weggelassen, nichts erfunden.
- **Erwerb, Klapp-/Teleskopschaft (R4):** Ist `laenge_ohne_schaft` der Waffe erfasst (nicht nur aus dem Bild geschätzt) und mindestens 600 mm, ist die Waffe mit jedem eingeklappten Schaft mindestens 60 cm lang. Dann keine «Abklärung» mehr wegen fehlender Schaftlänge oder unbekannter Schaft-Bauart, weder beim Fremd- noch beim Originalschaft (Julia, Entscheide 27.11. Abschnitt C; Bestätigung über Karl 28.11.: Art. 5 Abs. 1 Bst. d WG greift dann unabhängig von der Bauart nicht). Unverändert: geschätzte Länge zählt nicht als Beleg, unter 600 mm bleibt alles wie bisher, die Repetierer-Regel R6 (WES bei Klapp-/Teleskopschaft, Bauart unbekannt = Abklärung) ist davon nicht betroffen. Prüfung: PCC/MP als Langwaffe mit Pistolenkaliber nimmt die Magazingrenze 10 (Handfeuerwaffe), Tests in `ak-erwerb-test.php`.
- **Handy-Leiste:** Der Erwerbshinweis ist ein Knopf (mind. 44 px hoch, «Details ›»). Antippen scrollt zur Erwerbs-Zusammenfassung unter die Sticky-Vorschau und klappt «Je Teil» auf.
- **Optik-Schritt:** Ab 7 Optiken Filter-Chips «Alle», «Zielfernrohr» (Optik mit Mittelrohr, braucht Montage) und «Rotpunkt / direkt» (Feld `direct`: eigene Halterung oder Adapterplatte), nur wenn beide Arten vorkommen (Pistole: keine Chips). Kombinierbar mit Suche und Hersteller.
- **Montage-Liste:** Karten zeigen die Achshöhe (`axisHeight` in mm und Zoll, nur wenn erfasst). Suche und Herstellerfilter wie bei der Optik (ab 7 Montagen). Sortierung nach Passung, nur aus vorhandenen Feldern:
  - Waffe mit Plattform `ar15`/`ar10`: zuerst Montagen in den üblichen AR-Höhen 1.5" bis 1.57" (Band 37.5–40.5 mm), nach Abstand zu 1.535" (39.0 mm); danach die übrigen aufsteigend nach Achshöhe.
  - Alle anderen Waffen (Repetierer, AK, Flinte …): aufsteigend nach Achshöhe, die niedrigste passende zuerst.
  - Ohne erfasste Achshöhe am Schluss; bei Gleichstand Preis, dann bisherige Reihenfolge. Die erste Montage der Liste wird wie bisher vorgewählt. Ob eine Montage passt (Rohr, Schiene, Freiraum), entscheidet weiterhin der Server.
- **Nach «Paket in den Warenkorb»:** Meldung mit Knopf «Zum Warenkorb» und dem Satz «So geht es weiter: Im Warenkorb schliesst du die Bestellung ab. Die Waffe liefern wir erst nach Prüfung der Erwerbsdokumente aus. Optik und Zubehör montieren wir im Paket kostenlos.» Keine Lieferfristen. Auf dem Handy zeigt die Leiste 8 s lang die Meldung mit Link «Zum Warenkorb ›».
- **Neue Gruppe «Blast Regulator»** (`_ak_gruppe` = `blastregulator`, z.B. SureFire Warden; Datenkorrektur Ruedi 28.11.). Eigener Schritt in der Mündungskette, Darstellung wie Mündungsaufsatz (Ankerpunkt = hinteres Ende, Ausgangspunkt = vorderes Ende). Sitzt auf dem Laufgewinde (Warden Direct, Schnittstelle `1/2x28`), dem Original-Mündungsaufsatz oder dem Ausgang eines gewählten Mündungsaufsatzes (Warden QD, Schnittstelle `surefire-socom`/`surefire-socom-762`). Kaliber wie beim Mündungsaufsatz (Bereich, z.B. «5.56x45mm - 7.62x51mm»). Er ist Kettenende: Mit Blast Regulator gibt es keinen HUB und keinen Dämpfer. Erwerb: nur das eigene Attribut, keine Schalldämpfer-Regel (Julia 28.11.: frei). Die Warden-Produkte bitte von `muendungsaufsatz` auf `blastregulator` umstellen.
- **Feld «Tiefe manuell»** (`_ak_tiefe`, mm unter der Rohrachse, Optik): Gesetzt ersetzt es den Bildpunkt «Tiefster Punkt» für die Prüfung Achshöhe + Freiraum ≥ Tiefe + 1 (z.B. Optiken mit Schrägbild). Leer = wie bisher. Admin: Feld «Tiefe manuell [mm]» bei Optiken, Status zeigt «(von Hand)».
- **Feld «Freigegebene Kaliber»** (`_ak_kaliber_frei`, Mündungsteile, v.a. Schalldämpfer): Liste mit Komma, Semikolon oder `|`; Einträge sind Kaliber genau wie im Attribut «Kaliber» der Waffe (Vergleich ohne Leerzeichen, «mm», Gross/klein, Komma = Punkt, z.B. «.300 AAC Blackout, 7.62x35 mm») und/oder die Klassen `kk`, `pistole`, `gewehr`. Gesetzt passt das Teil nur noch an Waffen mit einem dieser Kaliber bzw. dieser Klasse, zusätzlich zur Bohrungsregel; Waffe ohne Kaliberangabe passt dann nicht. Leer = nur Bohrungsregel wie bisher. Fall: Acheron ACS E1 .300 BLK (110-006-060) nicht mehr an .308 / .300 WM.
- **Prüfung** `wordpress/tests/ak-mobile/check.js` erweitert (Pixel 7, 360 px, Desktop): Blast Regulator wählbar, blendet Dämpfer aus und nach Abwahl wieder ein; Meldung mit Warenkorb-Link und ohne Lieferfrist, Erwerbshinweis antippbar ≥ 44 px und springt sichtbar zur Zusammenfassung, Art-Chips filtern richtig, Montage-Reihenfolge, Achshöhe auf der Karte, Montage-Suche filtert nur die Montagen. Die Testseite (`gen.php`) enthält dazu Zielfernrohre und acht Montagen mit verschiedenen Achshöhen. Screenshots: `/mnt/project-files/konfigurator/screenshots/1.0.13-*`.

## Neu in 1.0.27 (Handy-Ladezeit, Wochenversion, vorbereitet 25.12.)

Grundlage: Messung 24.12. (`/mnt/project-files/konfigurator/handy-ladezeit-2026-12-24/bericht.md`, Top 5). LCP der Konfigurator-Seiten auf dem Handy kalt 3.9–4.6 s; grösster Posten ist das Vorschau-Bild (Original 1600 px), dann die Daten im HTML (DDM4 1.6 MB im Attribut `data-config`) und der Aufbau aller Listen vor dem ersten Zeichnen.

- **Installation nur nachts oder mit schonendem Wärmen:** Die Version hat drei Stellen, `code_version()` wechselt von 1.0.26 auf 1.0.27. Beim ersten Laden erhöht `cache_hooks()` darum `ak_cache_ver` (`bump_cache()`), alle Stände (Auswahl je Waffe, Waffenauswahl) werden neu gerechnet (rund 925 Waffen, Vorrechnen in Etappen wie 1.0.26.2, tagsüber 120 s Pause). Bis dahin rechnet der erste Aufruf einer Waffe selbst (TTFB-Ausreisser). Darum nach 22 Uhr installieren oder danach die beliebten Waffen schonend vorwärmen. Die Regeln selbst ändern sich nicht.
- **1 Vorschau-Bilder in passender Grösse:** `item_payload()` gibt neu `imgSet` aus (`AK_Data::img_srcset()`): Zwischengrössen `medium_large` (768) und `large` (1024) plus Original, nur mit gleichem Seitenverhältnis (`wp_image_matches_ratio`, nie die beschnittenen `woocommerce_single`/`woocommerce_thumbnail`/`thumbnail`) und kleiner als das Original; Dateinamen relativ zum Ordner des Originals (kurz). Ohne passende Grösse, bei Dateinamen mit Leerzeichen/Komma oder anderem Ordner leer = Original wie bisher. `konfigurator.js` setzt `srcset`/`sizes` an `img.ak-layer`; Positionen rechnen weiter mit `imgW`/`imgH` des Originals, mit srcset steht auch die Höhe im style (gerundete Zwischengrössen wie 1024×307 verschieben sonst um Bruchteile). Waffe mit `sizes` = `AK_Frontend::STAGE_SIZES` (`(max-width: 860px) 75vw, 800px`), Teile mit ihrer Breite in px. Freistellung im Browser (`autoCut`, Schaft/Griff) ohne srcset (braucht das Original).
- **2 Waffenbild früh laden:** Auf `?waffe=` gibt `wp_head` (`AK_Frontend::preload_weapon()`, Priorität 2) `<link rel="preload" as="image" imagesrcset=… imagesizes=… fetchpriority="high">` aus, gleiche Kandidaten (ganze URLs, `img_srcset_full()`) und gleiche sizes wie im JavaScript, damit der Browser dieselbe Datei nimmt. Nur wenn `early_weapon()` die Waffe zeigt (nicht beim Hinweis «wird berechnet»). Das Waffenbild in der Vorschau hat zusätzlich `fetchpriority="high"`.
- **3 Vorschau zuerst, Listen danach:** `renderSteps()` baut sofort den offenen ersten Schritt (Optik) und die Schritte, die `?teil=`/`?teile=` betreffen (bei der Mündungskette alle Kettenglieder); von den übrigen nur Kopf (Titel, aktuelle Wahl). Ihre Listen baut `fillLazy()` nach dem ersten Zeichnen (`requestIdleCallback`, Safari: nach dem nächsten Frame), spätestens beim Klick auf den Kopf oder beim Öffnen (`toggle`, auch per Skript). `fillStep()` übernimmt den Stand (Auswahl, Adapterschiene, Passung der Mündungskette). Testseite: beim Start 13 statt 54 Karten.
- **4 Daten kleiner:** Daten als `<script type="application/json" class="ak-config">` statt Attribut `data-config` (`AK_Frontend::config_json()`, `JSON_HEX_TAG` = kein `<` im Block, Schrägstriche und Umlaute ungeschützt). JavaScript liest den Block, älteres HTML aus dem Seiten-Cache mit `data-config` geht weiter. `priceHtml` fällt weg (`AK_Data::price_fields()`): das JavaScript baut den Kartenpreis aus `price` und dem Streichpreis `reg` wie `wc_price()`/`wc_format_sale_price()` (Betrag mit Währungssymbol, `<del>`/`<ins>`, Text für Screenreader «Ursprünglicher Preis war: … / Aktueller Preis ist: …»), Trennzeichen aus WooCommerce (`thouSep`, `decSep`). `priceHtml` bleibt nur, wenn die Anzeige nicht aus den Zahlen entsteht: kein Preis, Preis 0, «Preis auf Anfrage» oder anderer Text per Filter (Betrag fehlt im HTML), Preisspanne/andere Produkttypen. Total und Leiste unverändert (`fmt()`). Nicht übernommen: Upload-Pfad kürzen (`url`/`thumb`/`img`), Optiken per REST nachladen (1.0.28).
- **5 Waffenauswahl:** `.ak-weapon-card { content-visibility: auto; contain-intrinsic-size: auto 200px auto 250px; }`: Karten ausserhalb des Bildschirms zeichnet der Browser erst beim Hinscrollen. Notiz: Die grössere Etappen-Variante (erste 24–48 Karten als HTML, Rest als JSON) ist nicht klein und sicher (Filter-Zähler, Suche, `ak_weapons_cache`/Picker-Cache, Links für Google), darum nicht in 1.0.27.
- **Messung lokal** (Testseite `ak-mobile/gen.php`, gleiche Daten): HTML 90.1 → 46.9 KB (gepackt 8.3 → 7.5 KB). Live-Bilder (öffentliche Dateien, 25.12. geladen): Glock 34 Original 249 KB → 1024er 70 KB (768er 41 KB), DDM4-PNG 288 KB → 1024er 180 KB (768er 105 KB). iPhone 13 (390 px, DPR 3) wählt mit `STAGE_SIZES` die 1024er. Erwartet live: DDM4-HTML entpackt rund 1.6 → 0.9 MB (priceHtml mit Wrapper des Staffelpreis-Plugins rund 300 KB, Attribut-Maskierung), Vorschau-Bilder je Konfiguration 0.2–0.5 MB weniger, LCP kalt −0.5 bis −1.5 s (Preload + kleinere Datei), Vorschau warm früher (Listen nach dem Zeichnen). Nachmessen nach der Installation mit dem Aufbau vom 24.12.
- **Optisch gleich (Playwright, alt 1.0.26.2 gegen neu, iPhone 13 und Desktop 1440, ohne und mit `?teile=`):** Lage und Grösse aller Ebenen gleich (auf 0.1 px), Kartenpreise (Text und Screenreader-Text), Auswahl, Häkchen, ausgeblendete Kettenglieder und Total gleich; ganze Seite pixelgleich ausser der Vorschau (verkleinerte Bilddatei, Kanten). Preis-HTML aus dem JavaScript gegen `get_price_html()` der lokalen WooCommerce geprüft: gleicher Aufbau (inkl. `translate="no" dir="auto"`), nur die Sprache des Screenreader-Texts (live Deutsch). Hinweis: live setzt das Staffelpreis-Plugin einen Wrapper um den Preis und in der Store-API typografische Apostrophe (’); im Konfigurator steht neu das Trennzeichen aus den WooCommerce-Einstellungen (') wie schon im Total.
- **Neubau nur bei wirksamer Änderung (Kai, 26.12.):** Live 25.12. 19:26–23:06 UTC 73 Erhöhungen von `ak_cache_ver`, alle aus Texter-Speichern (`PUT /wc/v3/products/<id>` mit `attributes`): ergänzte `pa_laenge` (Strike-Griffe, Rolle zubehoer, Länge schon in `_ak_laenge`), `pa_montage`/`pa_mittelrohrdurchmesser` (Unity-Montagen, Schnittstelle schon in `_ak_schnittstelle`). Das Attribut ist dort nur Ersatz und ändert nichts. Neu: Attribut-Änderungen an Teilen gehen in eine Warteschlange (`attr_changed`), am Ende der Anfrage (oder vor `cache_version()`) vergleicht `attr_flush()` den Fingerabdruck dessen, was der Konfigurator liest (`attr_fingerprint`: Schnittstellen, Ausgänge, Rohr, Länge, Kaliber, Objektiv, Gewinde, HUB, Marke, Erwerb, Magazin, bei variablen Teilen samt Varianten) mit `_ak_fp`; nur bei Unterschied Neubau. Ohne gespeicherten Abdruck: Neubau (sicher); Cron `ak_fp_fill` legt die Abdrücke nach der Installation einmalig an (300 je Minute). Kategorie, Produkttyp, `_ak_`-Felder, Status: wie bisher.
- **Bündeln:** `request_bump()` schreibt `[AK] bump: <Grund> <Produkt>` ins Log und baut höchstens alle 10 Minuten neu (`BUMP_DEBOUNCE`, Filter `ak_bump_debounce`, 0 = sofort); Ausstehendes holt Cron `ak_bump_flush` nach (Option `ak_bump_pending`). Status (Papierkorb, veröffentlicht), Löschen, Rolle und Kaufbarkeit: sofort. Mit `define( 'AK_BUMP_LOG', true )` auch «kein Neubau»-Zeilen.
- Tests: `ak-teilaenderung-test.php` an 1.0.27 angepasst (Begriffe hinter eigenem Feld oder ohne Eintrag: gleich; wirksames Mündungsgewinde +1, nur Position gleich), Bündeln dort aus.
- Tests: neu `wordpress/tests/ak-ladezeit-test.php` (26, AK_WP_LOAD: srcset nur proportional, kleines Bild ohne srcset, priceHtml nur ohne Betrag, Streichpreis, Wrapper, Preload-Tag, JSON-Block); `ak-mobile/gen.php` mit `AK_LZ=1` (Daten wie 1.0.27 mit verkleinerten Bildkopien); Tests, die `data-config` lasen, lesen den JSON-Block; `ak-speicher-test.php` prüft `code_version()` unabhängig von der Version; die `gen.php` der Browser-Tests haben die seit 1.0.26 fehlenden Platzhalter (`prime_items`, `check_time`).

## Neu in 1.0.26.3 (Speicherbremse im Vorrechnen, 25.12.)

Live nach 1.0.26.2 (Ivo 25.12., 08:04–08:34 UTC): jede Etappe «Speicherbremse bei 200–220 MB», «0 Waffen gerechnet» nach 2–3 s; «Waffenauswahl g: Neubau im Hintergrund abgebrochen (Speicher)» nach fast jeder Etappe, danach baute ein Besucher sie (rund 8 s).

- **Ursache (lokal nachgestellt, 925 Waffen, rund 3900 Teile, Objektcache wie APCu Manager):** `prime_parts()` lud alle Teile in einer Abfrage (+168 MB vom System belegt), die Speicherbremse wurde danach **vor der ersten Waffe** geprüft und griff sofort (lokal «Speicherbremse bei 234 MB», 0 Waffen, wie live). `memory_ratio()` misst den vom System belegten Speicher; nach dem Freigeben blieb er ohne `gc_mem_caches()` hoch (288 MB → nach gc_mem_caches 86 MB), darum griff auch die Bremse der Waffenauswahl danach.
- `prime_parts()` und `query_role()` laden in Häppchen zu 200 Teilen (`PRIME_CHUNK`), lokal +104 MB statt +168 MB; Filter `ak_prime_parts` (false = Teile einzeln laden wie bis 1.0.26.1).
- Etappe: Waffen-Speicher vor den Teilen freigeben; vor der ersten Waffe nur die obere Grenze `MEM_PICKER` (85 %), danach Stand nach der ersten Waffe + 10 % (`MEM_GROW`, mindestens 70 %, höchstens 85 %). Kein Freigeben und Neuladen alle 25 Waffen mehr.
- `free_memory()`/`memory_high()` geben freie Speicherblöcke zurück (`gc_mem_caches`). Vor dem Neubau der Waffenauswahl im Cron wird freigegeben.
- `/ak/v1/stats`: neu `cache` = `version`, `ak_code_ver`, `ak_cache_ver`, `waffen`, `offen`, `naechste_etappe` (Ivo T1).
- Lokal (256 MB memory_limit): 1.0.26.2 je Etappe 0 Waffen (Peak 238 MB), Waffenauswahl abgebrochen; 1.0.26.3 je Etappe 176–230 Waffen (Peak 132 MB), mit 90 MB Grundlast 23–36 Waffen (Bremse bei 218 MB, kein Fatal), Waffenauswahl gebaut (0,6 s).
- Test `wordpress/tests/ak-speicher-etappe-test.php`.

## Neu in 1.0.26.2 (Vorrechnen, 24.12.)

Live nach 1.0.26.1: «[AK] Vorrechnen: Etappe» ab 07:14 UTC über eine Stunde ohne Ende, alle 30–80 s eine Etappe mit 10 s CPU und 145–178 MB.

- **Ursache (Log und lokal belegt):** Kein Kreis, sondern sehr langsames Nachrechnen nach Änderungen an Teilen: 07:13–07:25 fünfmal `ak_cache_ver` erhöht (jeweils «Waffenauswahl g: Neubau», Etappe danach nur 7–8 Waffen = Vorwärm-Liste ungültig), danach alle rund 925 Waffen neu. Je Etappe gingen die 10 s grösstenteils verloren: (1) Teile-Liste je Rolle (`ak_role_*`) lag nur im Transient, im vollen APCu verdrängt, darum lud jede Etappe alle Teile einzeln neu (lokal rund 3000 Abfragen, 4–7 s); (2) ab 50 % memory_limit (live ab 128 MB, Cron liegt bei 140–150 MB) gab `memory_tick()` nach jeder Waffe den Objektcache frei, die nächste Waffe lud die Teile wieder einzeln (lokal 1600 Abfragen); (3) jede Etappe lud zuerst die ganze Vorwärm-Liste (30 Waffen) aus der Sicherung und schrieb sie in den APCu zurück (rund 1.5 MB je Etappe). Live blieben so rund 10 Waffen je Etappe, ein ganzer Lauf rund 1 h; jede weitere Teil-Änderung beginnt ihn neu. Lokal (728 Waffen, APCu 8 MB): 1.0.26.1 in 4 Etappen 13 Waffen, 1.0.26.2 66 Waffen (12–21 je Etappe), ganzer Lauf 32 Etappen, danach 0.7 s und Ende ohne neue Etappe.
- **Was offen ist** (`warm_todo()`): Merker «Auswahl leer» (`ak_emp_last_<id>`) nicht in der aktuellen Version, Vorwärm-Liste zuerst. Fertige Waffen werden nicht mehr geladen. Fortsetzen ergibt sich aus den Merkern; ist nichts offen, endet der Lauf. Kam eine Auswahl aus einer schon aktuellen Sicherung, wird der Merker nachgeführt (`mark_empty()`), sonst bliebe die Waffe offen.
- **Vorrechnen schreibt nur in die Datenbank** (`bulk`, mit externem Objektcache kein Transient `ak_opt_<id>`): der erste Aufruf einer Waffe liest die Sicherung (rund 2 ms) und füllt den Transient.
- **Teile-Liste je Rolle** zusätzlich in `ak_role_db_<rolle>` (wie `ak_opt_db_<id>`, gepackt, ohne Autoload, gleiche Version). `query_role()` und `prime_parts()` laden Beiträge, Felder und Begriffe aller Teile mit wenigen Sammelabfragen (`_prime_post_caches`). Im Vorrechnen Freigeben nur alle 25 Waffen und danach `prime_parts()`; Speicherbremse (70 %) unverändert.
- **Pause zwischen Etappen** (`warm_pause()`): tagsüber 06–22 Uhr 120 s, nachts 30 s (bisher immer 30 s), Filter `ak_warm_pause`.
- Patch: `code_version()` bleibt 1.0.26, keine Stände verworfen, Ausgabe unverändert. Test: `wordpress/tests/ak-vorrechnen-test.php`.
- **Teil-Änderungen ohne Neubau, wenn der Konfigurator sie nicht liest** (Ivo: Texter setzen über die Feiertage rund 200 Artikel/Tag Attribute wie Material; 24.12. 08:13–08:25 fünfmal `ak_cache_ver` erhöht). Bei Teilen (Rolle ausser «waffe») lösen Begriffe und Attribute `bump_cache()` nur noch aus, wenn eine Taxonomie aus `AK_Data::CONFIG_TAXONOMIES` wirklich geändert wurde (Filter `ak_config_taxonomies`): `pa_montage`, `pa_mittelrohrdurchmesser`, `pa_muendungsgewinde`, `pa_hub-gewinde`, `pa_laenge`, `pa_kaliber`, `pa_objektivdurchmesser`, `pa_hersteller`, `product_brand`, `pa_erwerbsbedingungen`, `pa_magazinkapazitaet`, `pa_schrotkaliber`, `pa_lauflaenge`, `product_cat`, `product_type` (per grep über `get_attribute`, `wp_get_post_terms`, `get_the_terms` im Plugin ermittelt). Geprüft werden `set_object_terms` (alt/neu), `_product_attributes` (nur die Einträge dieser Taxonomien, alter Stand vor dem Schreiben gemerkt; unlesbar = Neubau) und `attribute_pa_*` an Varianten. Unverändert: `_ak_*` (ausser `CACHE_IGNORE_META`), Rolle, Status, Name, Bild, Kaufbarkeit, eigene Variantenattribute (`attribute_<name>`, unbekannt = Neubau). Waffen wie bisher (nur diese Waffe). Beschreibung, Kurzbeschreibung und Yoast-Felder lösten schon vorher nichts aus (kein Haken auf `save_post`, nur Titel und Status), jetzt im Test belegt. Test: `wordpress/tests/ak-teilaenderung-test.php`.

## Neu in 1.0.26.1 (Hotfix Speicher, 23.12.)

Live nach 1.0.26 und der Leerung des Seitencaches: «Allowed memory size of 268435456 bytes exhausted», meist in APCu Manager (`apcu_fetch`), auch in `platforms()`, `unpack_value()` und im Aufbau der Waffenauswahl.

- **Ursache (lokal gemessen, 730 Waffen):** APCu Manager behält jeden gelesenen Eintrag bis zum Ende der Anfrage im Speicher (`local_cache`, rund 0.34 MB je Auswahl), `release()` kann dort nichts löschen. Schleifen über alle Waffen hielten so jede Auswahl. `/konfigurator/?teil=` (Link des Knopfs auf jeder Zubehörseite): 1.0.25 rund 75–107 MB, 1.0.26 rund 300 MB, weil die Sicherung `ak_opt_db_*` jede Waffe schnell liefert (das Zeitbudget griff nicht mehr) und jede wieder in den APCu schrieb. Knopf auf der Zubehörseite bei vollem APCu: 290 MB. Mit 1.0.26.1: 38–48 MB bzw. 45 MB.
- **Etappen:** `AK_Data::free_memory()` leert eigene Merker und bei externem Objektcache dessen Kopien (`wp_cache_flush_runtime` bzw. `flush_runtime()` von APCu Manager; Einträge bleiben im APCu und in der Datenbank). `memory_tick()` alle 25 Waffen (über 50 % des `memory_limit` jedes Mal): Knopf auf Zubehörseiten, `weapons_for_part` (?teil=), Vorrechnen. Waffenauswahl: Karten in Etappen à 100 (`PICKER_STAGE`), Bilder und Begriffe je Etappe.
- **Schleifen schreiben nicht zurück:** `AK_Data::bulk()`: in Schleifen wird die Sicherung aus der Datenbank gelesen, aber nicht in den Transient geschrieben. `options_cached()` prüft weiter nur den Transient.
- **Speicherbremse** (wie die Zeitbremse, nur mit `guard()`): über 70 % des `memory_limit` (nach dem Freigeben) wirft `check_time()` `AK_Busy('speicher')` (Konfigurator-Seite: Hinweis mit 503, Vorrechnen: nächste Etappe). Knopf auf Zubehörseiten: Link ohne Vorauswahl der Waffe; ?teil=: übrige Waffen ungeprüft. Neubau der Waffenauswahl ab 85 %: letzter Stand (nicht in den Seiten-Cache) bzw. Hinweis.
- **error_log** (`[AK] …`): Neubau der Waffenauswahl Start/Ende mit Peak, Vorrechnen Etappe Start/Ende, Speicherbremse (einmal je Anfrage).
- **Patch-Version:** `AK_Data::code_version()` = erste drei Stellen von `AK_VERSION`. `ak_code_ver`, Schlüssel der Waffenauswahl und Filter-Speicher nutzen sie: 1.0.26 → 1.0.26.1 verwirft keine Stände (`ak_cache_ver` bleibt). Ein Patch darf darum Regeln und Ausgabe nicht ändern.
- Ausgabe unverändert (Vergleich 1.0.26 / 1.0.26.1: Waffenauswahl, 25 Waffen, 11 Teile mit Produktseite und ?teil=, gleiche md5). Test: `wordpress/tests/ak-speicher-test.php`.

## Neu in 1.0.26

Anlass (Ivo 23.12., `/mnt/project-files/shop/hosting/ivo-timeouts-und-apcu-2026-12-23.md`): 156 PHP-Timeouts (30 s) seit 16.12., Hauptursache APCu (voll, ganzer Objektcache alle ~4 Min geleert). Danach rechnen alle Anfragen kalt; der Konfigurator verstärkte das (2 Timeouts in `item_payload()`). Ausgaben, Auswahl und Preise bleiben gleich (lokal 25 Waffen Byte für Byte verglichen).

- **Sperre auch ohne alten Stand (Ivo Punkt 1):** `options_for_weapon()` nimmt die Sperre (`try_lock`, INSERT IGNORE in `wp_options`, unabhängig vom Objektcache) jetzt immer, nicht nur, wenn noch ein alter Transient da ist. Wer sie nicht bekommt: alter Stand da → wie bisher zeigen (Seite dann nicht in den Seiten-Cache); kein Stand → bis 3 s (je Anfrage gesamt, alle 0,3 s) auf das Ergebnis warten; dann auf der Konfigurator-Seite Hinweis «wird gerade vorbereitet» mit HTTP 503, `Retry-After: 5`, noindex und no-cache (gleiche Header wie die Waffenauswahl seit 1.0.23 H5, `wait_headers`), Neuladen nach 5 s. Andere Aufrufer (Produktseite, `?teil=`) rechnen danach wie bisher selbst. Für `?waffe=` fällt der Entscheid vor der ersten Ausgabe (`AK_Frontend::early_weapon`, `template_redirect`), damit der Statuscode auch ohne Ausgabepuffer ankommt.
- **Sicherung in der Datenbank (Punkt 2):** Jede gerechnete Auswahl je Waffe liegt zusätzlich in `ak_opt_db_<id>` (wp_options, ohne Autoload, gepackt rund 5 KB statt 50 KB, direkt per SQL am Objektcache vorbei). Nach einer APCu-Leerung wird sie gelesen und der Transient wieder gefüllt, statt neu zu rechnen. Versioniert mit `ak_cache_ver`: eine ältere Sicherung gilt nie als aktuell, nur als Überbrückung, solange eine andere Anfrage rechnet (wie der alte Transient). `drop_weapon` löscht sie. Die fertige Waffenauswahl (`ak_picker_html_*`) und die Merker (`ak_emp_last_*`) waren schon Optionen ohne Autoload.
- **Vorladen (Punkt 3):** `render()` lädt vor den `item_payload()`-Aufrufen Beiträge, Felder und Begriffe aller Teile, ihrer Hauptprodukte und Bilder in wenigen Sammelabfragen (`AK_Data::prime_items`, `AK_Frontend::payload_ids`). Lokal (SQLite, 25 Waffen): kalt 79 367 → 26 815 Abfragen, warm 5 285 → 2 386.
- **Zeitbremse (Punkt 4):** Auf der Konfigurator-Seite bricht die Neuberechnung bzw. der Aufbau nach 20 s ab Beginn der Anfrage ab (`AK_Data::TIME_BUDGET`, `AK_Busy('zeit')`), speichert kein Teilergebnis, gibt die Sperre frei und zeigt den Hinweis (503, falls die Header noch offen sind). Ebenso im Vorrechnen per WP-Cron (nicht in WP-CLI): Etappe abbrechen, später weiter. Sperren, die eine abgebrochene Anfrage noch hält, gibt `shutdown` frei.
- **Waffenauswahl nur bei relevanten Feldern ungültig (Punkt 5):** `ak_picker_gen` steigt nur noch bei Feldern aus einer Whitelist (`AK_Data::picker_meta_relevant`: `_ak_*` ausser `_ak_checked`, `_price`, `_regular_price`, `_sale_price`, `_tax_status`, `_tax_class`, `_stock_status`, `_sku`, `_thumbnail_id`, `_product_attributes`, `attribute_*`) und nur bei Waffen (ausser `_ak_role`, das immer zählt). Begriffe nur, wenn sich die Zuordnung ändert; statt `save_post` nur Status, Titel und Hauptprodukt. Nicht mehr: `_wc_gla_*`, `_bws_*`, `_bexio_*`, `_stock`, `_edit_lock`, `_edit_last`, Zeitstempel. Änderungen an Teilen wirken wie bisher über `ak_cache_ver` und die Merker.
- Tests: `wordpress/tests/ak-last-test.php` (ohne WordPress), `wordpress/tests/ak-last-http-test.php` (HTTP, Testumgebung).

## Neu in 1.0.25

Anlass (GA4 seit 1.12.): 68 Konfigurator-Starts, 927× `komponente_gewaehlt` von 32 Nutzern, aber 0× `paket_in_warenkorb` und 0× `paket_fehler`: Die Leute stellen zusammen, drücken den Paket-Knopf aber nie. Entscheid Viktor 21.12.: drei Punkte.

- **1. Handy-Leiste immer sichtbar** (Paketpreis und «Paket in den Warenkorb», fest unten bis 860 px):
  - Die Leiste gibt es seit 1.0.11. Sie steht vom Start an mit Total (zuerst Preis der Waffe, Knopf gesperrt mit Grund «Wähle mindestens ein Teil …»), ab dem ersten Teil mit Gesamtpreis und freiem Knopf.
  - **Warum sie unter Umständen nicht sichtbar war** (Code-Prüfung; die Live-Seite liess sich von hier nicht laden, Cloudflare-Challenge):
    - `position: fixed` gilt nur relativ zum Fenster, solange kein Vorfahr `transform`, `filter`, `perspective`, `contain` oder `will-change` hat. Setzt das Theme oder ein Plugin so etwas auf den `body` (z. B. Off-Canvas-Menü, Animations-/Lazy-Load-Plugins), klebte die Leiste unten an der **Seite** statt am Bildschirm, also meist ausserhalb der Sicht. Neu hängt sie dann am `html` (`barParent()`).
    - Ein Element mit höherem `z-index` als 9990 (Cookie-Banner, Chat- oder Bewertungs-Widget) konnte sie überdecken.
    - Neu prüft `checkBar()` auf dem Handy 1,5 s nach dem Laden und beim ersten Scrollen, ob die Leiste unten im Fenster steht und ob am Paket-Knopf wirklich die Leiste getroffen wird. Falls nicht: an `html` hängen bzw. nach vorne holen (`z-index` 2147483000) und **einmal je Seitenaufruf** GA4 `konfigurator_leiste_problem` (`grund` = ausgeblendet/ausserhalb/verdeckt, `element` = Tag#id.Klasse des Verdeckers, `breite`, `waffe_id`; keine Personendaten). So sehen wir live, ob und was sie verdeckt.
    - Über 860 px (Handy quer, Tablet quer) gibt es weiterhin keine Leiste (offener Punkt).
  - **Beim Tippen** (Suche, Anfrage-Formular, Melden) ist die Leiste ausgeblendet (`html.ak-typing`), damit sie über der Handy-Tastatur kein Feld verdeckt; danach ist sie sofort wieder da.
  - **Kein verdeckter Inhalt:** `body.ak-has-bar` hat unten `padding-bottom` = gemessene Leistenhöhe (seit 1.0.11, geprüft: am Seitenende liegt nichts unter der Leiste).
  - **Snippet 154** (Handy-Warenkorb-Leiste `#armatum-sticky-atc`, Pascal 05.12.) erscheint nur auf Produktseiten (`is_product()`), nicht auf der Konfigurator-Seite (Code am 21.12. gelesen). Zur Sicherheit: Stünde der Konfigurator je auf einer Seite mit dieser Leiste, wird sie ausgeblendet und der Abstand unten richtet sich nach unserer Leiste (`body.asa-pad`).
  - Tippflächen in der Leiste je 44 px: Paket-Knopf, Warenkorb, Erwerbshinweis, neuer Link «Kaufablauf ›».
- **2. Erwerbsbedingungen direkt beim Knopf:**
  - Unter «Paket in den Warenkorb» steht zuoberst im Erwerbs-Kasten: «Für den Kauf brauchst du: **WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID)**. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente. [So läuft der Kauf ab](/waffenerwerb/)» (`AK_Erwerb::kauf_html()`, Seite 19031).
  - Die Liste ist der volle Satz der Erwerbs-Zusammenfassung als Liste (`kauf_liste()`, nie weniger, UWG Art. 3 Abs. 1 Bst. b), also für die ganze Zusammenstellung, nicht nur die Waffe (Schalldämpfer, Laser usw. zählen mit). Vertrag/Strafregister: «schriftlicher Vertrag + Strafregisterauszug (höchstens 3 Monate alt) + Ausweiskopie, ab 18 Jahren». Gesperrt oder nur «Abklärung»: kein Kauf-Satz, es bleibt der bisherige Satz. Die bisherige Kurzfassung (`ak-erwerb-kurz`) ist daneben im Konfigurator ausgeblendet (doppelt), «Details» bleibt. Warenkorb und Bestellung unverändert.
  - Handy-Leiste kompakt: «Erwerb: WES + Ausweiskopie  Details › Kaufablauf ›» (Link /waffenerwerb/, nicht bei Sperre).
  - Texte für Julia: `/mnt/project-files/konfigurator/texte-1.0.25-fuer-julia.md` (Stellen T1–T9 im Code markiert).
- **3. «Paket als Anfrage senden»** (`includes/class-ak-anfrage.php`, Endpunkte `?wc-ajax=ak_anfrage_nonce` (GET) und `?wc-ajax=ak_anfrage` (POST)):
  - Zweiter, dezenter Knopf (weisser Kasten mit Rand, 44 px) unter dem Paket-Knopf und dem Kauf-Hinweis. Klappt ein Formular auf: Name, E-Mail, Telefon (freiwillig), Nachricht (freiwillig), Knopf «Anfrage senden», darunter der Datenschutz-Hinweis mit Link (kein Häkchen, siehe «Nach Julias Prüfung»).
  - Die Mail geht **nur an info@armatum.ch** (`AK_Anfrage::TO`, fest, kein Filter, kein Cc/Bcc). Inhalt: Kontakt, Nachricht, Waffe und Teile mit Art.-Nr. und Preis, Total (Montage gratis), Erwerb laut Konfigurator, Link zur Zusammenstellung (`AK_Mail::clean_url`, nur eigene Domain, nur `waffe`/`teile`). Reply-To = Kunde («Name <adresse>», Name ohne Zeichen, die die Adresse sprengen), Absender wie die Shop-Mails (FluentSMTP erzwingt shop@).
  - **Der Kunde bekommt keine Mail.** Er sieht nur «Danke, wir melden uns innert 1 Arbeitstag.»
  - Spamschutz: Honeypot `website` (Antwort wie Erfolg, keine Mail), `wp_nonce` (Aktion `ak_anfrage`; wird vor jedem Senden frisch geholt, weil die Seite aus dem Cache kommen kann, bei abgelaufener Nonce einmal neu), höchstens **1 Anfrage pro Minute je IP** (Transient `ak_anf_ip_<wp_hash>` 60 s, `AK_Anfrage::sperre_key()`; hinter Cloudflare die Besucher-IP, Kopf nur aus Cloudflare-Netzen geglaubt). Doppeltipp = eine Anfrage. Schlägt der Versand fehl, wird die Sperre wieder frei.
  - Gespeichert wird nichts ausser dieser Sperre (gesalzener Hash der IP, 60 s). Kein FluentCRM, keine Warteschlange.
  - GA4 `paket_anfrage` (`waffe_id`, `anzahl_teile`, `value`, `currency`), ohne Name, E-Mail, Telefon, Nachricht.
- **Tests** (alle grün am 21.12., lokal; WP-Tests mit der Testumgebung `/tmp/akperf/wp`):
  - neu `php wordpress/tests/ak-anfrage-test.php` (82, ohne WordPress): nur info@, genau 1 Mail, keine Kundenmail, kein Cc/Bcc, Reply-To, Absender, Inhalt (Art.-Nr., Preise, Total, Link, Kontakt), Honeypot, Rate-Limit (60 s, andere IP, Cloudflare-IP, gefälschter Kopf), Nonce, Pflichtfelder, fremder Link, Teil statt Waffe, Header-Injection, Versandfehler, nichts gespeichert.
  - neu `AK_WP_LOAD=… php wordpress/tests/ak-anfrage-wp-test.php` (14, echte Nonce/Transients/Produkte, Mail über `pre_wp_mail` abgefangen).
  - neu `wordpress/tests/ak-mobile/check-1025.js` (Pixel 7, 360×740, Desktop 1440; Testseite aus `gen.php`, mit `AK_RESTORE=` ohne Teile): Leiste vor/nach dem ersten Teil mit Total, im Fenster beim Scrollen durch die ganze Seite, Hit-Test Paket-Knopf, padding-bottom, 44 px, Snippet 154 nachgebildet, body mit `transform`, Tippen blendet aus; Kauf-Hinweis direkt unter dem Knopf mit Link, Leiste kompakt mit Link; Anfrage: dezent, 44 px, Pflichtfelder, Nonce neu, Doppeltipp, Bestätigung, GA4 einmal ohne Personendaten, 429-Meldung.
  - `ak-erwerb-test.php` erweitert (127): Kauf-Satz Glock, SIG516 + Dämpfer (= voller Satz), Vertrag/Strafregister, gesperrt, nur Abklärung.
  - bestehend grün: ak-basis 52, ak-cart, ak-hinweis 32 (`AK_TEST_URL=http://localhost:8899/konfigurator/`), ak-kaliber 194, ak-mail 24, ak-merkliste 9, ak-picker-cache 82, ak-preis 25, ak-werksgriff 21, ak-werksmuendung 17; Browser ak-mobile/check.js, ak-adapterplatte, ak-basis, ak-werksgriff, ak-werksmuendung.
  - Screenshots: `/mnt/project-files/konfigurator/screenshots/1.0.25-*.png`.
- **Nach Julias Prüfung (21.12., `/mnt/project-files/recht/julia-konfigurator-1.0.25-2026-12-21.md`):**
  - T1/T1b zweiter Satz neu: «Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.» (`AK_Erwerb::KAUF_LIEFERUNG`; gilt auch, wenn nur Zubehör bewilligungspflichtig ist).
  - Sportschützen-Bewilligung (Term 649) nie ohne Sammler: `terms_text()` schreibt immer «Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler», auch wenn am Produkt nur 649 hinterlegt ist (Term 10794 daneben mit Julias Wortlaut statt «Ausnahmebewilligung klein (Sammler)»; 10794 allein bleibt beim Shop-Begriff). Wirkt überall, wo der volle Satz steht (Konfigurator, Kauf-Hinweis, Warenkorb, Bestellung, Mails).
  - T7 (Entscheid Karl nach Julias Empfehlung): **kein Pflicht-Häkchen** mehr. Unter «Anfrage senden» steht «Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der [Datenschutzerklärung](get_privacy_policy_url()).» Server und Browser verlangen kein `consent` mehr, die Meldung «Bitte bestätige den Datenschutz-Hinweis.» entfällt.
  - Spam-Sperre: IP nicht mehr als md5 (rückrechenbar), sondern gesalzen `wp_hash( 'ak_anfrage|' . $ip )` (HMAC mit den Salts aus wp-config). Dauer 60 s unverändert.
  - Tests: ak-anfrage 86, ak-anfrage-wp 16, ak-erwerb 135, ak-mobile/check-1025.js (Hinweis statt Häkchen, Satz neu), übrige unverändert grün.

## Neu in 1.0.24

- **Adapterplatte auf der Pistole (Viktor 19.12.):** Bisher schwebte die Optik über dem Schlitten. Ursache: Bei Platten (Montage-Art `footprint`) setzt `item_payload()` die Rohrmitte (Ausgang) bei eingetragener Achshöhe (`_ak_achshoehe`, meist 3 mm) direkt über den Anker; die Vorschau zeichnete aber das Produktfoto (Schräg- oder Explosionsbild, z. B. CZ 1091-1420-01, Holosun 78005310/78006409) in voller gemessener Höhe (26–41 mm) darunter. Optik und Foto passten nicht zusammen: Optik mit Luft über dem Schlitten, Foto schräg daneben bzw. kaum sichtbar.
  - Neu: Auf der **Pistole** wird jede Adapterplatte als **flache Platte** (`.ak-plate`, dunkel) gezeichnet, Länge = `_ak_laenge` (sonst 40 mm), Höhe = `_ak_achshoehe` (ohne Angabe: gemessene Höhe, wenn ≤ 10 mm, sonst 3 mm). Die Optik sitzt auf deren Oberseite, die Platte auf dem Anker der Waffe. Platten mit Bildhinweis `winkel` (Platzhalter) werden überall so gezeichnet (grauer Kasten in Plattenhöhe).
  - Langwaffen mit Plattenfoto: unverändert.
  - Test (neu): `tests/ak-adapterplatte/` (Pixel: kein Plattenfoto, kein Weiss zwischen Optik und Schlitten, Lücke = Plattenhöhe, auch gespiegelt; mit 1.0.23 rot).
- **H9:** Waffen ohne Preis bzw. nicht kaufbar fehlen in der Waffenauswahl (`AK_Data::sellable()`, gleiche Regel wie der Knopf auf der Produktseite seit 1.0.23).
- **H11:** Ändert sich Preis (`_price`) oder Status einer Waffe, wird die gespeicherte Waffenauswahl ungültig (`ak_picker_gen`) und die Konfigurator-Seite (`ak_page_id`, live 32961) am Ende der Anfrage einmal aus dem Cache von WP Super Cache genommen (`wpsc_delete_post_cache`, sonst `wp_cache_post_change`; Hook `ak_page_cache_purged`). Test (neu): `tests/ak-preis-test.php`.
- **Nachbesserung nach Ivos Test (H12–H14):**
  - **H12:** Der Neubau der Waffenauswahl war rund 15× langsamer, weil `sellable()` je Waffe `wc_get_product()` aufrief. Jetzt prüft `sellable()` einfache und variable Produkte direkt über Status und Feld `_price` (gleiche Regel wie `is_purchasable()`; bei variablen Produkten hält WooCommerce `_price` am Hauptprodukt mit den Preisen der sichtbaren Varianten nach). Andere Typen, Varianten und ein fremder Filter `woocommerce_is_purchasable` gehen weiter über das WC-Objekt. `build_picker()` lädt die Begriffe vor dem Filter gesammelt. Lokal (702 Waffen, SQLite): Neubau 1,4–1,6 s / 760 Abfragen → 0,49–0,57 s / 14 Abfragen, gleich wie 1.0.23, Ausgabe bytegleich.
  - **H13:** Auch eine Änderung des Lagerstatus einer Waffe (`_stock_status`, Haken `woocommerce_product_set_stock_status`) macht die Waffenauswahl ungültig und nimmt die Konfigurator-Seite aus dem Seiten-Cache (einmal je Anfrage).
  - **H14:** Direktaufruf `?waffe=` einer Waffe ohne Preis bzw. nicht kaufbar: wie «Zurzeit nicht lieferbar» (Hinweis im Kopf, Paket-Knopf gesperrt mit Grund).
  - Test `ak-preis-test.php` erweitert (25 Prüfungen), Testseiten (`gen.php`) mit `sellable()`.

## Neu in 1.0.23

- **A) Werksgriff abdecken (Gruppe «griff»):** Neues Waffenfeld `_ak_werks_griff` (Vieleck «x1,y1;x2,y2;…», 3–64 Punkte, oder Rechteck «x1,y1,x2,y2» wie beim Werksteil der Mündung, in Bildpixeln vor Spiegelung). Ist ein Griff gewählt, wird diese Fläche weiss abgedeckt (Maske `ak-mask-werks ak-mask-griff`), der neue Griff liegt darüber. Ohne Griff bleibt der Werksgriff sichtbar.
  - Drehung: `_ak_griff_winkel` (Waffe, Grad) plus `_ak_neigung` (Griff-Teil, Grad), je höchstens ±45, Drehpunkt ist der Ankerpunkt des Griffs; `flip`/`vflip` werden berücksichtigt.
  - Admin: Werkzeug «Werksgriff (Vieleck)» (Punkte ins Bild klicken, «fertig»), Feld Griffwinkel, beim Zubehör Feld Neigung. Hinweis, wenn der Griff-Ankerpunkt nicht in der Nähe des Vielecks liegt.
  - `/ak/v1/setup`: `werks_griff`, `griff_winkel`, `neigung` setzbar und im Status sichtbar (`werks_griff_aktiv`, `werks_griff_hinweis`). Prüfbild (Review) zeichnet das Vieleck ein.
- **B) Zweistufige Kette Waffe → Basis → Optik:** Neue Montage-Art `basis` (`montage_art: "basis"`): Schnittstelle = Waffe (z. B. `m1a`, `marlin-1895-schiene`), Ausgang = Schiene (z. B. `picatinny`), `tube_anchor` = Oberkante der Schiene. Auf der Basis passen dann Rotpunkt direkt, Zielfernrohr mit Montage/Ringen und Magnifier wie auf einer Waffenschiene.
  - Nur Optiken, die **nicht** direkt auf die Waffe passen, laufen über eine Basis. Ohne gewählte Basis fragt der Konfigurator «Wähle eine Basis (Schiene) für: …», Warenkorb und Prüfung (`validate_selection`, Fehler `ak_basis`) verlangen sie. Basis erscheint im Warenkorb vor der Montage, im Bericht und beim Erwerb.
  - «Auswahl leer» (known_empty) zählt Optiken über eine Basis mit. Für Waffen ohne Basis bleibt die Auswahl gleich (alle 729 Waffen lokal verglichen, identisch zu 1.0.22).
- **Ivo H5:** Hinweisseite ohne gespeicherten Stand (Neubau läuft in anderer Anfrage) antwortet mit `503`, `Retry-After: 5`, `X-Robots-Tag: noindex, nofollow` und `noindex` im Kopf.
- **Ivo H6:** Kein-Cache-Header (`DONOTCACHEPAGE`, `nocache_headers()`) werden jetzt vor jeder Ausgabe in `template_redirect` gesetzt (`AK_Frontend::early_picker`), also auch ohne Ausgabepuffer. Die Sperre wird dort genommen; gerechnet wird wie bisher im Shortcode (Seite bytegleich zu 1.0.22).
- Tempo: Waffenauswahl aus dem Speicher Median 0,29 s wie 1.0.22 (81 Abfragen), kalt 0,84–0,94 s wie 1.0.22.
- Tests (neu): `ak-werksgriff-test.php` 21/21, `ak-basis-test.php` 52/52, `ak-hinweis-test.php` 32/32 (HTTP, braucht `AK_TEST_URL`), Browser `tests/ak-werksgriff/` (Pixel: Werksgriff ganz abgedeckt, auch gespiegelt/gedreht) und `tests/ak-basis/`. Bestehend grün: ak-picker-cache 82/82, ak-werksmuendung 17/17, ak-erwerb 119, ak-kaliber 194, ak-cart, ak-merkliste, ak-mail, ak-mobile.

Beispiele `/ak/v1/setup`:

```json
{"ids":[WAFFE], "set":{"werks_griff":"700,300;820,300;760,540;640,540", "griff_winkel":"14", "slot_griff_if":"1911-griff", "slot_griff_anchor":"820,300"}, "measure":false}
{"ids":[GRIFF], "set":{"neigung":"-3"}}
{"ids":[M1A], "set":{"schnittstelle":"m1a"}}
{"ids":[BASIS], "set":{"role":"montage", "montage_art":"basis", "schnittstelle":"m1a", "ausgang":"picatinny", "anchor":"…", "tube_anchor":"…"}}
```

## Neu in 1.0.22

- **Anlass:** Ausfall 14.12. (15:50–15:57 UTC, Cloudflare 522 auf allen Seiten). Ursache nicht eindeutig belegbar (kein PHP-Fehlerlog, keine Server-Logs), PHP-FPM wurde um 15:56:24 UTC neu gestartet. 1.0.21 kann mitgewirkt haben: Nach jeder Produktänderung rechnete **jede** Gast-Anfrage die Waffenauswahl gleichzeitig neu (live rund 4,5 s je Anfrage, ohne Sperre, Ivo H3), dazu das Vorrechnen per Cron (Etappe 20 s plus Waffenauswahl) ohne Sperre gegen überlappende Läufe.
- **Sperre beim Neubau der Waffenauswahl** (`AK_Frontend::stored_picker`, Option `ak_lock_picker_g`/`_a`, verwaist nach 60 s): nur eine Anfrage rechnet und speichert. Alle anderen bekommen bis dahin den letzten gespeicherten Stand, auch wenn er veraltet ist, oder, wenn es noch keinen gibt (erster Aufruf überhaupt), einen kurzen Hinweis, der die Seite nach 5 s neu lädt. Beides wird nicht in WP Super Cache abgelegt (`DONOTCACHEPAGE`). Nie zwei Neubauten gleichzeitig. Lokal: 6 gleichzeitige Gäste nach einer Änderung → 1 Neubau (4,4 s), 5 × letzter Stand (0,01 s).
- **Sperren atomar** (`AK_Data::try_lock`, `INSERT IGNORE` wie beim Paketzähler): auch die bestehende Sperre je Waffe (`ak_lock_<id>`); `add_option` konnte zwei Prozessen gleichzeitig «erhalten» melden.
- **Vorrechnen (`ak_warm_cache`):** Sperre `ak_lock_warm` (nie zwei Läufe gleichzeitig, verwaist nach 120 s; ist sie belegt, wird neu geplant). Etappe höchstens 10 s statt 20 s (`WARM_STAGE_SECONDS`), damit ein Lauf mit Waffenauswahl unter `max_execution_time` (live 30 s) bleibt. Den Gäste-Stand rechnet der Cron nur, wenn er veraltet ist und gerade keine Anfrage rechnet.
- **Ivo B1:** Bild in der Mediathek bearbeitet (drehen, zuschneiden) oder Grössen neu erzeugt (`_wp_attached_file`, `_wp_attachment_metadata` am Anhang) macht die gespeicherte Waffenauswahl ungültig.
- **Ivo B2:** `ak_cache_ver` steht im Schlüssel der Waffenauswahl (steigt bei jedem Versionswechsel, auch Rückstufung und zurück). Beim Deaktivieren wird `ak_picker_gen` hochgezählt.
- **Ivo N1:** Meldungen «… ist zurzeit nicht lieferbar» und «Für … braucht es (k)eine Adapterschiene» mit dem gespeicherten Produktnamen (`get_name`, `AK_Data::plain_name`) statt `get_the_title` (z. B. «1/2x28» statt «1/2&#215;28»).
- Nicht geändert: Angemeldete Kunden und `?teil=` werden weiterhin bei jedem Aufruf frisch gerechnet (ohne Speicher).
- Tests: `ak-picker-cache-test.php` 82/82 (neu: Sperre, letzter Stand, Hinweis, Cron-Sperre, B1, B2, N1), `ak-werksmuendung-test.php` 17/17, Repo-Tests ohne WordPress grün.

## Neu in 1.0.21

- **Waffenauswahl fertig gespeichert:** Live brauchte /konfigurator/ mit 1.0.20 weiterhin 4,5 s Rechenzeit auf dem Server (WP Super Cache: «Dynamic page generated in 4.534 seconds», 772 Waffen), andere Shop-Seiten 0,5–0,6 s. Die Zeit geht in die 772 Karten (Produkt laden, Preis mit allen Preis-Filtern der Live-Plugins, Bild mit srcset); lokal ohne diese Plugins 1,0 s. Neu wird die ganze Waffenauswahl ohne `?teil=` gespeichert (Option `ak_picker_html_g` für Gäste, `ak_picker_html_a` für Admins mit Entwürfen, gepackt rund 60 KB, nicht autoload). Angemeldete Kunden bekommen sie immer frisch gerechnet (falls Preise je Kunde abweichen).
  - Ungültig über den Zähler `ak_picker_gen` (`AK_Data::picker_cache_hooks`): jedes Feld, jeder Begriff und jeder Status eines Produkts oder einer Variante (Lager, Preis, Name, Bild, eingerichtet, Rolle …), Bilder, Merker «Auswahl leer», wenn er wechselt; dazu Filter-Speicher-Version, Testmodus, Plugin-Version. Spätestens nach einer Stunde (`PICKER_TTL`) neu. Massenänderungen schreiben den Zähler höchstens einmal je Sekunde, Ausstehendes vor dem nächsten Lesen und am Ende der Anfrage.
  - Neu gerechnet wird beim ersten Aufruf danach und im Hintergrund: `ak_warm_cache` rechnet nach jeder Etappe den Gäste-Stand neu, falls ungültig; jede Änderung plant `ak_warm_cache` ein.
  - Die Links der Karten enthalten weiterhin die Parameter der Anfrage (Platzhalter `{ak_waffe:ID}`, beim Ausgeben ersetzt).
  - Lokal (730 Waffen): Aufruf 1,0 s → 0,16–0,20 s, 74 Abfragen; Auswahl aus dem Speicher 5 ms. HTML gleich wie frisch gerechnet (Gast, Admin, nach Lager-, Preis- und Merker-Änderung). `ak-picker-cache-test.php` 57/57.

## Neu in 1.0.20

- Waffenauswahl (/konfigurator/ ohne Waffe) schneller (Ziel unter 4 s auch ungecacht; live mit 1.0.19 rund 5 bis 11 s). Ursache: rund 7000 Datenbankabfragen je Aufruf, vier je Waffe nur für die Filter (Attribute über `wc_get_product_terms`, Marke), dazu je Waffe Felder, Bild und die ganze zwischengespeicherte Auswahl (je rund 50 KB) nur für «Auswahl leer». Neu rund 15 Abfragen:
  - Felder, Begriffe und Bilder aller Waffen werden gesammelt geladen (`_prime_post_caches`, `update_object_term_cache`).
  - «Auswahl leer» (known_empty) aus kleinen Merkern `ak_emp_last_<id>` (Option, nicht autoload, ohne Ablauf) mit einer Abfrage (`AK_Data::known_empty_map`). Der Merker wird zusammen mit `ak_opt_<id>` geschrieben, `drop_weapon()` löscht beide. Nach `bump_cache()` gilt der letzte Merker weiter, bis neu gerechnet ist (siehe «Nachbesserung nach Ivos Test» unten).
  - Filterwerte (Kategorie, Marke, Kaliber, Schrotkaliber, Lauflänge) im Speicher `ak_weapons_cache` (Option, nicht autoload). Je Waffe mit Fingerabdruck (zugeordnete Begriffe und `_product_attributes`): Ändert sich eine Waffe, wird nur sie neu gerechnet. Begriff umbenannt/verschoben/gelöscht/umsortiert oder Attribut-Einstellung geändert: Version `ak_weapons_cache_ver` +1, WP-Cron füllt neu. Neue Plugin-Version: ebenfalls neu.
  - Welche Waffen erscheinen (veröffentlicht, eingerichtet, Reihenfolge) wird weiterhin bei jedem Aufruf frisch geprüft. Ergebnis gleich wie 1.0.19 (HTML lokal verglichen).
- Test: `wordpress/tests/ak-picker-cache-test.php` (braucht eine WordPress-Testumgebung, `AK_WP_LOAD=/pfad/wp-load.php`): Waffe über `/ak/v1/setup` ein- und ausblenden, Merker und Filter-Speicher bleiben aktuell.
- **Funnel 14.12. (Bremsen vor dem Warenkorb):**
  - **Sackgassen:** Waffen, deren Auswahl sicher leer ist (kein passendes Zubehör), erscheinen nicht in der Waffenauswahl (`known_empty_map`, ohne Mehrabfragen). Neu rechnet WP-Cron (`ak_warm_cache`) nach den meistbesuchten Waffen auch alle übrigen Waffen ohne gültigen Merker nach (Etappen à 20 s), sonst blieben nicht besuchte leere Waffen sichtbar. Die Waffenauswahl stösst das an, wenn Merker fehlen. Hinweis: Nach einer Teil-Änderung, die die Auswahl ändern kann (Cache-Version +1), rechnet der Hintergrund alle Waffen neu (lokal 730 Waffen rund 200 s Rechenzeit, verteilt); Sackgassen bleiben in dieser Zeit ausgeblendet. Lager- und Preisänderungen zählen nicht dazu (siehe unten). Direktaufruf `?waffe=` einer leeren Waffe zeigt wie bisher die Seite «noch kein passendes Zubehör».
  - **Lager:** Karte mit Kennzeichen «An Lager» (Lagerstatus `instock`) bzw. kurzer Zeile «Auf Bestellung». Schalter «Nur an Lager (n)» bei den Filtern (nur wenn es Waffen an Lager und auf Bestellung gibt). Waffen an Lager stehen zuerst, sonst Reihenfolge wie bisher. Vor dem Warenkorb steht der Storno-Satz (siehe «Rechtliche Korrekturen» unten; ersetzt den langen Liefertext des Shops).
  - **Handy-Einstieg (bis 600 px):** Waffenname 1.2rem, Einleitung kleiner, weniger Abstand oben. Die Vorschau beginnt auf dem iPhone 13 (390×664) im ersten Bildschirm (Testseite mit Live-Kopf nachgebildet: Vorschau oben bei 472 px statt 679 px). Nur Plugin-CSS.
  - **Gesperrter Knopf:** Grund unter dem Knopf (`.ak-add-why`) und in der Leiste: «Wähle mindestens ein Teil, zum Beispiel eine Optik oder Zubehör.», «Wähle eine Montage für die Optik.», «Wähle eine Montage für den Magnifier.», «Wähle eine Adapterschiene für: <Teil>.» Bei Erwerbssperre: «Diese Zusammenstellung können wir so nicht anbieten. Grund siehe unten.» (Grund rot im Erwerbshinweis).
  - **Erwerbshinweis:** Reihenfolge Total → Knopf → Erwerbshinweis. Sichtbar ist die Kurzfassung (`AK_Erwerb::short_sentence`, nennt immer das strengste Dokument und ob weitere dazukommen; Ausnahme Vertrag/Strafregister, siehe unten), der volle Satz und die Angaben je Teil unter «Details». Leiste: noch kürzer (`bar_sentence`, z.B. «Erwerb: WES + Ausweiskopie») + «Details ›». Normale Schrift, dezenter Rahmen in CI statt orangem Balken. Sperre und Abklärung bleiben sichtbar.
  - **Zähler auf dem Server:** `ajax_add_package` zählt je Tag Pakete und Summe CHF in der Option `ak_stats_<JJJJ-MM>` (nicht autoload). Lesen: `GET /wp-json/ak/v1/stats?monat=JJJJ-MM` (nur `manage_woocommerce`).
  - GA4: `item_name` ohne «&amp;» (`wp_specialchars_decode`). Adresszeile (`replaceState`) wird gebündelt (1,5 s nach der letzten Änderung, sofort beim Verlassen/Ausblenden der Seite) und nur bei echter Änderung gesetzt; GA4 zählt jedes `replaceState` als `page_view` (vorher eines je Teilewahl).
- **Rechtliche Korrekturen (Julia 14.12., verbindlich):**
  - Schreibweise überall «Waffenerwerbsschein» (mit s), in der Handy-Leiste «WES». Der Begriff im Shop (Attribut 12, Term 617) ist noch ohne Fugen-s geschrieben; `AK_Erwerb::schreibweise()` korrigiert ihn beim Lesen (`terms()`), damit Konfigurator, Karte «Erwerb: …», Warenkorb, Bestellung und Bestellmails richtig schreiben. Mail an den Kunden und Merkliste enthalten keinen Erwerbstext, ein PDF gibt es nicht.
  - Fall Vertrag/Strafregister (strengste Stufe schriftlicher Vertrag oder Strafregisterauszug): genau ein Satz, voll und kurz, kein «strengstes Dokument»: «Für diese Zusammenstellung brauchst du einen schriftlichen Vertrag, einen Strafregisterauszug (höchstens 3 Monate alt) und eine Ausweiskopie, ab 18 Jahren.» (`AK_Erwerb::SATZ_VERTRAG`). Leiste: «Erwerb: Vertrag + Strafregisterauszug + Ausweiskopie».
  - Auf Bestellung: «Storno und Rückgabe ausgeschlossen, sobald wir beim Lieferanten bestellt haben.» (`AK_Frontend::STORNO`) steht auf jeder Karte «Auf Bestellung» der Waffenauswahl und vor dem Warenkorb, sobald die Waffe oder ein gewählter Teil auf Bestellung ist: Desktop in der Zusammenfassung (mit «Auf Bestellung: <Artikel>.»), Handy fest in der Leiste (in der Zusammenfassung dann nur die Artikel). Ersetzt den langen Liefertext des Shops (ein Satz je Ansicht).
- **Werks-Mündungsteil ausblenden (Pascal 14.12.):** Neues Waffenfeld `_ak_werks_muendung` = Bildrechteck des montierten Werksteils (Mündungsbremse, Feuerdämpfer, Kompensator) als «x1,y1,x2,y2» in Pixeln des Vorschaubilds (`_ak_image_id` bzw. Produktbild) vor dem Spiegeln, wie alle Punkte.
  - Ohne gewähltes Mündungsteil zeigt die Vorschau die Waffe wie geliefert. Sitzt ein Mündungsaufsatz, Blast Regulator, HUB oder Schalldämpfer auf dem Laufgewinde (Punkt M), deckt die Vorschau genau dieses Rechteck weiss ab (gespiegelt wie alle Punkte, auch `flip`/`vflip`); der neue Teil sitzt an M. Ein HUB auf dem Original-Aufsatz (`muzzle_device_*`) lässt das Werksteil stehen.
  - Ohne Feld wie seit 1.0.15: alles vor M über die ganze Bildhöhe abdecken. Das reicht nicht, wenn das Werksteil hinter M reicht (Kompensator über dem Lauf, z.B. PDP PRO, 80X) oder vor M noch anderes im Bild ist; deshalb das Rechteck.
  - Wirkt nur bei Waffen mit Steckplatz Mündung (Gewinde und Punkt M). Ändert nichts an der Auswahl (kein Leeren des Caches, «Auswahl leer» bleibt gleich).
  - **M muss an der Gewindeschulter liegen** (hinteres Ende des Werksteils). Wo M bisher vorne am Werksteil gesetzt ist (WBP Jack: «davor angehängt»), M zurücksetzen. Editor, REST (`werks_muendung_hinweis`) und Prüfliste zeigen einen Hinweis bzw. das Rechteck.
  - Setzen: im Produkt-Editor «Rechteck setzen (2 Ecken klicken)» oder per REST `POST /ak/v1/setup` `{"ids":[23742],"set":{"werks_muendung":"1700,205,1845,265","slot_muendung_anchor":"1700,235"},"measure":false}`; leer = löschen. Antwort `state.werks_muendung`, `werks_muendung_aktiv`, `werks_muendung_hinweis`.
  - Eine Vorschau auf dem Server (Teilen-Bild, Mail-/PDF-Vorschau) gibt es nicht; Mail und Merkliste zeigen Produktbilder.
- **Nachbesserung nach Ivos Test von 1.0.20 (14.12.):**
  - **F1 Sackgassen bleiben ausgeblendet («stale-while-revalidate»):** Der Merker «Auswahl leer» je Waffe (`ak_emp_last_<id>`, Option ohne Ablauf, `array( v => Version, e => 1|0 )`) gilt auch nach einer neuen Cache-Version weiter, bis `warm_cache()` die Waffe neu gerechnet hat. Vorher erschienen nach jeder Teil-Änderung alle rund 104 Sackgassen wieder, bis der Hintergrund fertig war (live je nach Host-Cron 50 Minuten bis Stunden). Nur Waffen ohne je berechneten Merker oder selbst geändert (`drop_weapon`) gelten als «unbekannt» und erscheinen. Nachgerechnet werden zuerst bisher leere Waffen (ein neues Teil könnte passen), dann unbekannte, dann übrige. Der Knopf auf der Produktseite (`known_empty`) liest denselben Merker.
  - **Lager und Preis ändern die Auswahl nicht mehr:** Die gespeicherte Auswahl (`ak_opt_<id>`, `products_by_role`, `variations`) enthält auch nicht vorrätige Teile. Ein Lagerwechsel (auch durch eine Bestellung) und eine Preisänderung lösen darum kein Neurechnen aus (`AK_Data::STOCK_PRICE_KEYS`). Ausnahme: Ein Teil wird durch den Preis kaufbar oder nicht mehr kaufbar (leerer Preis, `purchasable_changed`), dann Version +1 wie bisher. Bild, Attribute, Status, Name und `_ak_`-Felder eines Teils wie bisher.
  - **Rolle einer Waffe:** `_ak_role` von «waffe» auf leer oder umgekehrt betrifft nur diese Waffe (`drop_weapon`), nicht mehr alle. Rollenwechsel bei Teilen weiterhin Version +1.
  - **F2 nicht vorrätige Waffen (`outofstock`):** nicht in der Waffenauswahl und ohne Knopf auf der Produktseite. Direktaufruf `?waffe=`: Hinweis «Zurzeit nicht lieferbar.» oben, Knopf gesperrt mit Grund «Zurzeit nicht lieferbar: Diese Waffe können wir im Moment nicht bestellen.» (unter dem Knopf und in der Leiste), kein Storno-Satz. Lagertext im Konfigurator: `instock` «An Lager», `onbackorder` «Lieferbar auf Bestellung» (+ Storno-Satz), `outofstock` «Nicht lieferbar» (neu Feld `lager` im Artikel).
  - **Nicht vorrätige Teile** werden beim Anzeigen ausgeblendet (`AK_Data::available_options`): auch eine Optik, deren Montagen alle nicht vorrätig sind, und Zubehör ohne lieferbare Adapterschiene. Ist dadurch nichts mehr wählbar: «Für diese Waffe ist zurzeit kein passendes Zubehör lieferbar.» Der Warenkorb prüft frisch: «<Teil> ist zurzeit nicht lieferbar. Bitte ein anderes Teil wählen.» bzw. «Diese Waffe ist zurzeit nicht lieferbar.» (`validate_selection`, Code `ak_stock`). Restfall: Waffe, deren passende Teile alle nicht vorrätig sind, bleibt in der Waffenauswahl und zeigt diesen Satz.
  - Fehlermeldung von WooCommerce beim Paket ohne doppelte Maskierung (`AK_Cart::notice_text`, vorher sichtbar «&amp;quot;»).
  - H4: Zähler `ak_stats_<JJJJ-MM>` mit einfacher Sperre (`INSERT IGNORE` auf `ak_stats_lock`, atomar; höchstens rund 2 s warten, verwaist nach 10 s; ohne Sperre wird trotzdem gezählt).
  - H2: Handy (bis 600 px) letzte Zeile der Einleitung mit `.9rem` Abstand, damit der weisse Rand der Vorschau sie nicht abdeckt. Montage-Hinweis und «gratis» unverändert.
  - Tests: `ak-picker-cache-test.php` erweitert (57 Prüfungen: Teilpreis ändern, Preis leer, Teil auf Bestellung, Bestellung verkauft das letzte Stück, Rolle einer anderen Waffe: keine neue Version und Sackgasse bleibt ausgeblendet; nicht vorrätige Waffe nicht in der Liste, Direktaufruf mit Hinweis, Text «Nicht lieferbar», kein Storno-Satz, Warenkorb `ak_stock`; nicht vorrätiges Teil nicht wählbar), `ak-cart-test.php` (Meldung ohne `&quot;`). Waffenauswahl lokal (730 Waffen) gleich schnell wie 878e666: 84 Abfragen, rund 1.0 s.
- Tests: `ak-erwerb-test.php` (Schreibweise, Vertrag/Strafregister), `ak-werksmuendung-test.php` (Testumgebung: REST, Cache, Storno-Satz auf der Karte), `ak-werksmuendung/gen.php` + `check.js` (nachgebildete Bilder, Pixelprüfung: mit Kompensator kein Werksteil mehr sichtbar, ohne Mündungsteil sichtbar; Varianten flip, vflip, Kompensator hinter M), `ak-mobile/check.js` (Storno-Satz genau einmal sichtbar).

## Neu in 1.0.19

- Notfall 10.12.: Waffenauswahl (/konfigurator/ ohne Waffe) und Produktseiten von Zubehör brachen mit «kritischer Fehler» ab (Speicher über 256 MB). Ursache: Schleifen über alle Waffen hielten jede zwischengespeicherte Auswahl im Speicher. Neu gibt AK_Data::release() die Auswahl nach jeder Waffe frei (Waffenauswahl, Knopf auf Zubehörseiten, Vorrechnen per Cron).

- H3: Kann ein Bild nicht freigestellt werden (fremde Domain, Canvas gesperrt, Ladefehler), wird es trotzdem sichtbar (Klasse ak-autocut entfernt).
- LH1 (Ivo 09.12.): «Alles auf die Merkliste» meldet die angefragten IDs zurück, so wird das Herz auch bei Varianten gefüllt (z. B. HUB QDM). Die Meldung nennt die Gesamtzahl und die neuen («7 Artikel auf der Merkliste (6 neu).»).

## Neu in 1.0.18

Nachbesserung nach Ivos Test von 1.0.17 (08.12.2026):
- Optik mit Montage wird im Browser freigestellt (wie Schaft und Griff). Damit verdeckt sie die Montage auch bei normalen Fotos auf weissem Grund (vorher wirkte «Montage unter der Optik» nur bei freigestellten Bildern).
- Admins können Waffen im Entwurf oder privat wieder im Konfigurator öffnen. Waffen im Papierkorb bleiben für alle gesperrt.
- Einmessung kennt «Senkrecht spiegeln»: Zubehör ohne eigene Regel (Lampe, Laser) bekommt dann den Anker unten im Originalbild. Der Knopf im Editor gibt vflip mit.
- `vflip` in der REST-Antwort (`ak/v1/products`, `setup`) und in der Prüfliste (Bild und Marker gespiegelt).
- Platzhalter in der Mündungskette liegen immer ab dem Anker nach vorne und mittig auf der Laufachse, ohne Lücke zum nächsten Teil.

## Neu in 1.0.17

- **Nach Pascals Screenshots (07.12.):** ZF-Montagen liegen unter der Optik (die generierten schwarzen Silhouetten verdeckten das Zielfernrohr). Neues Feld `_ak_vflip` (senkrecht spiegeln, auch im Admin und per REST setzbar) für Lampen, deren Foto die Klemme unten zeigt; Punkte bleiben im Originalbild. Mündungskette: Nach einem grauen Platzhalter geht die Kette waagrecht am Ende des Platzhalters weiter (kein Höhenversatz bei schrägen Bildern).
- Teilen-Link auf eine Waffe, die nicht veröffentlicht ist (z. B. Papierkorb), öffnet die Waffenauswahl (4f27d25).

## Neu in 1.0.16

- **Zusammenstellung per Mail (Pascal 06.12.):** Unter «Link kopieren» klappt «Zusammenstellung per Mail schicken» auf: E-Mail, Einwilligung (Checkbox mit Link Datenschutz), Knopf. Endpunkt `?wc-ajax=ak_mail` (`email`, `consent`, `weapon`, `ids`, `url`, Honeypot `website`). Die Mail kommt sofort (WooCommerce-Mailvorlage, Artikel mit Art.-Nr. und aktuellem Preis, Total, Knopf «Zusammenstellung öffnen», Antworten geht an die Shop-Adresse). Nach 3 Tagen genau eine Erinnerung (WP-Cron `ak_mail_reminder`); «günstiger geworden» nur, wenn das Total mindestens CHF 1 tiefer ist, bei Preiserhöhung ein neutraler Hinweis. Texte und Farben nach CI-Prüfung Carla (Knopf #4e5743, «gratis», Versand nach Prüfung der Unterlagen). Keine Erinnerung, wenn die Adresse inzwischen bestellt hat, der Kunde abbestellt (`?ak_mail_stop=TOKEN`) oder die Waffe nicht mehr im Shop ist. Danach werden Adresse und Auswahl gelöscht (Option `ak_mail_queue`, höchstens 500 offen). Kein Eintrag in FluentCRM. Spätestens nach 7 Tagen wird alles gelöscht (täglicher Cron `ak_mail_cleanup` und bei jeder neuen Anfrage, Julia 06.12.). Firmenadresse aus der Fusszeile der WooCommerce-Mailvorlage, ohne Rahmen eigene Zeile (Art. 3 Abs. 1 Bst. s UWG). Schutz: 3 Mails pro Stunde je IP, 1 pro Tag je Adresse, Link nur auf die eigene Domain mit `waffe`/`teile`. GA4-Ereignis `konfigurator_mail`. Tests: `wordpress/tests/ak-mail-test.php`.
- **Nach Test Ivo (07.12.):** F1 Absender wie Shop-Mails (`woocommerce_email_from_name`/`_address`, nur für diesen Versand). F2 fehlen Teile, gibt es in der Erinnerung keinen Preisvergleich, sondern den Hinweis «nicht mehr erhältlich». F3 Adressen, die `sanitize_email()` umbauen müsste, werden abgelehnt (auch im Browser strenger). F4 Rahmen aus `email-header.php`/`email-footer.php` ohne `wptexturize()` (kein «×» und «’» mehr). F5 getrennte Meldungen für «heute schon geschickt» und IP-Grenze. R1 hinter Cloudflare zählt `CF-Connecting-IP`, aber nur wenn `REMOTE_ADDR` in einem Cloudflare-Netz liegt.

## Neu in 1.0.15

- **Mündungsteil ersetzt den Werks-Aufsatz in der Vorschau (Pascal 03.12.):** Sitzt ein Mündungsaufsatz, Blast Regulator, HUB oder Schalldämpfer direkt auf dem Laufgewinde (Punkt M), wird das Waffenbild vor M abgedeckt (wie bei der Schulterstütze). Der Original-Feuerdämpfer der Waffe liegt damit nicht mehr sichtbar unter dem neuen Teil. Sitzt ein Teil auf dem Werks-Aufsatz (z. B. Dämpfer auf QDN), bleibt dieser sichtbar.
- **Merkliste (Pascal 04.12.):** In der Zusammenfassung hat jede Zeile ein Herz, das den Artikel auf die Blocksy-Merkliste legt; «Alles auf die Merkliste» legt Waffe und alle gewählten Teile ab. Endpunkt `?wc-ajax=ak_merkliste` (`ids=1,2,3`, höchstens 30, nur veröffentlichte sichtbare Produkte, Variation → Elternprodukt). Gespeichert wie Blocksy: angemeldet in der Benutzer-Meta `blc_products_wish_list` (`{"v":2,"items":[{"id":…}]}`), Gast im gleichnamigen Cookie. Neue Artikel vorne, keine Doppelten. Knöpfe nur, wenn das Theme eine Merkliste-Seite hat (`woocommerce_wish_list_page`, heute 43303). GA4-Ereignis `konfigurator_merkliste`. Tests: `wordpress/tests/ak-merkliste-test.php`.
- **Nachtrag 04.12. (Test Ivo):** Die Handy-Leiste zeigt nach dem Merken «Zur Merkliste ›» statt «Zum Warenkorb ›» (F1). Das Herz wird nur bei Artikeln gefüllt, die der Server angenommen hat (Antwort `ids`).

## Neu in 1.0.14

Gewinde und Zielfernrohr-Schienen aus Ruedis Datenpflege (30.11.).

- **Neue Gewinde:** `m16x1-lh` (KRISS Vector .45 Gen2), `.578x28` (KRISS Vector .45 Gen3) und `m13.5x1-rh` als bekannte Werte (Art `gewinde`). Der Abgleich bleibt wie bisher: gleiches Gewinde plus Kaliberregeln (Bohrung, Bereich beim Mündungsaufsatz, Kaliberklasse beim Schalldämpfer). .45 ACP ist Klasse `pistole`, Pistolen-/KK-Dämpfer passen also an den Vector, 9-mm-Dämpfer nicht (Bohrung). Prüfungen in `ak-kaliber-test.php` (Abschnitt 7).
- **Schreibweisen** (`AK_Data::split`, auch beim Speichern): `M16x1LH`, `M16 x 1 links`, `M14x1 left` → `-lh`; `.578-28 UNEF`, `0.578x28` → `.578x28`; «mm» hinter metrischen Gewinden fällt weg (`M13.5 x 1 mm` → `m13.5x1`). `RH`/`rechts`/`right` fällt weg, weil Rechtsgewinde der Normalfall ohne Zusatz ist (`M15x1 RH` → `m15x1`, vorher ein eigener Wert, der nirgends passte).
- **M13.5x1 nur mit Drehrichtung:** Dieses Gewinde gibt es links- und rechtsgängig (`AK_Data::THREADS_NEED_DIRECTION`). Mit Richtung gilt `m13.5x1-lh` bzw. `m13.5x1-rh`. Ohne Richtung (z.B. SIG MPX «M13.5 x 1 mm») bleibt der Wert `m13.5x1` gespeichert und sichtbar, wird aber mit nichts abgeglichen (`AK_Data::matchable` in Schnittstellen, Ausgängen und Steckplätzen): Die Waffe bekommt dann keine Mündungsteile, bis die Drehrichtung erfasst ist.
- **Zielfernrohr-Schienen:** neue Schnittstellen `zeiss-schiene` (Zeiss ZM/VM) und `swarovski-schiene` (Swarovski SR), Art `optik`, untereinander nicht kompatibel. Schreibweisen: `Zeiss Schiene`, `ZM/VM`, `Zeiss-Rail` → `zeiss-schiene`; `Swarovski SR`, `SR-Schiene`, `Swarovski-Rail` → `swarovski-schiene`. Einrichtung: Optik «direkt» mit Schnittstelle `zeiss-schiene` bzw. `swarovski-schiene`. Sie erscheint erst, wenn es eine passende Montage gibt (Art «Adapterplatte / Erhöhung», Schnittstelle = Schiene der Waffe, Ausgang = `zeiss-schiene`/`swarovski-schiene`); bis dahin bleibt sie unsichtbar. Ein Zielfernrohr mit Schiene nimmt keinen Magnifier und erscheint nie an Pistolen (`AK_Data::is_rail_scope`).
- **Nachtrag 02.12. (Test Ivo):** «1/2-28 RH» und «5/8-24 LH» werden korrekt zu `1/2x28` bzw. `5/8x24-lh` (vorher blieb der Bindestrich stehen, wenn eine Drehrichtung angehängt war).
- Noch nicht angepasst (erst nötig, wenn Schienen-Montagen im Shop sind): Im Optik-Schritt zählt ein Zielfernrohr mit Schiene zum Chip «Rotpunkt / direkt», die Karte zeigt «mit Adapterplatte» und der Montage-Schritt heisst «Adapterplatte»; die Bauhöhen-Prüfung (Tiefe unter der Rohrachse) gilt nur für Optiken mit Mittelrohr.
