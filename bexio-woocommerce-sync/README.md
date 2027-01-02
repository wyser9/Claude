# bexio WooCommerce Sync

WordPress-Plugin, das einen WooCommerce-Shop mit dem ERP **bexio** verbindet.

| Was | Richtung | Wann |
|---|---|---|
| Artikel (Produkte & Varianten) | WooCommerce → bexio | bei jedem Speichern eines Produkts |
| **Lagerstatus** | **bexio → WooCommerce** | **täglich** (Uhrzeit einstellbar), Standard |
| Bestellungen als **Auftrag** | WooCommerce → bexio | bei Status „In Bearbeitung“ / „Abgeschlossen“ (konfigurierbar) |
| Besteller als **Kontakt** | WooCommerce → bexio | zusammen mit der Bestellung |

WooCommerce führt die Artikel-Stammdaten (Texte, Bilder, Preise), **bexio führt das Lager**. Alle Übertragungen laufen im Hintergrund über den Action Scheduler von WooCommerce. Der Checkout wird dadurch nicht langsamer, und fehlgeschlagene Jobs bleiben sichtbar.

## Installation

1. Den Ordner `bexio-woocommerce-sync` nach `wp-content/plugins/` kopieren (oder als ZIP über *Plugins → Installieren → Plugin hochladen*).
2. Das Plugin aktivieren.
3. In bexio einen **API-Token** erstellen: *Einstellungen → Sicherheit → API-Tokens* (Personal Access Token). Der Token braucht Zugriff auf Kontakte, Artikel/Lager, Aufträge und Buchhaltung (Steuern, Konten, Währungen).
4. In WordPress *WooCommerce → bexio Sync* öffnen und den Token eintragen.
   Alternativ den Token in `wp-config.php` setzen (empfohlen, weil er dann nicht in der Datenbank liegt):
   ```php
   define( 'BEXIO_API_TOKEN', 'eyJ...' );
   ```
5. Danach die Zuordnungen wählen: **Einheit** (z. B. „Stk.“), **Lager**/**Lagerplatz**, optional Ertragskonto, Kontaktgruppe und Sprache.
6. **„Alle Artikel jetzt an bexio übertragen“** klicken, um den Artikelstamm einmalig abzugleichen.
7. Uhrzeit für den täglichen Lagerimport prüfen (Standard 03:00) und einmal **„Lagerstatus jetzt aus bexio holen“** klicken.

## Wie die Daten zugeordnet werden

### Artikel
- **SKU → bexio Artikel-Nr. (`intern_code`)**. Gibt es in bexio schon einen Artikel mit dieser Nummer, wird er verknüpft und aktualisiert, nicht doppelt angelegt. Produkte ohne SKU erhalten `WC-<ID>` (abschaltbar).
- Einfache Produkte und **jede Variante** werden je zu einem bexio-Artikel. Variable Elternprodukte, gruppierte und externe Produkte werden nicht übertragen.
- Übertragen werden: Name (bei Varianten mit Merkmalen), Kurzbeschreibung, Verkaufspreis (regulärer Preis), MWST-Satz, Gewicht (in g), Einheit, Konto sowie Lagerbestand, Lager und Lagerplatz.
- Virtuelle Produkte werden als Dienstleistung angelegt, alle anderen als physischer Artikel.
- Die Verknüpfung wird am Produkt gespeichert (Meta `_bws_article_id`).

**Varianten** brauchen eine eigene Artikelnummer. Nur wenn ein Variantenprodukt genau eine Variante hat, übernimmt sie die Nummer des Hauptprodukts. Haben sich früher mehrere Varianten einen bexio-Artikel geteilt, behält ihn die Variante mit der kleinsten ID. Die anderen werden beim nächsten Speichern über ihre eigene Nummer verknüpft oder neu angelegt.

**Preis:** In bexio steht der aktuelle Verkaufspreis. Während eine Aktion läuft, ist das der **Aktionspreis**, sonst der reguläre Preis. Geplante Aktionen berücksichtigt das Plugin mit Beginn und Ende, denn WooCommerce speichert das Produkt dabei per Cron, und das löst den Abgleich aus. In Aufträgen steht ohnehin der Preis, den der Kunde bezahlt hat.

### Neue Artikel in bexio
**Ab 1.13.1:** Ist der verknüpfte bexio-Artikel gelöscht (z. B. nach einer Doubletten-Bereinigung), sucht das Plugin zuerst einen anderen bexio-Artikel mit derselben Artikelnummer und verknüpft das Produkt damit. Erst wenn keiner existiert, legt es einen neuen an (vorher: Fehler 422 «Produktcode bereits in Gebrauch»).

Nur beim **Neuanlegen** eines Artikels setzt das Plugin zusätzlich:
- **„Ist ein Produkt mit Lager“** (Lagerbestand und Mindestbestand 0, Lagerort und Lagerplatz aus den bexio-Zuordnungen), abschaltbar mit „Neue Artikel als Lagerartikel“. Virtuelle Produkte werden ohne Lager angelegt.
- **Aufwandkonto**: automatisch Konto **4200 – Einkauf Handelsware** (oder das in den Einstellungen gewählte Konto).
- **MWST Vorsteuer**: automatisch **VM81 – Mat/DL (NS) 8.1 %** (oder die gewählte Vorsteuer).

Bestehende bexio-Artikel werden dabei nicht verändert.

### Bestehende Artikel nachrüsten
Werkzeug **„Bestehende Artikel nachrüsten (Lager, Aufwandkonto, Vorsteuer)“** (oder `wp bexio backfill`): Für alle bexio-Artikel, die mit einem Shop-Produkt verknüpft sind, werden **nur fehlende Werte** ergänzt – „Ist ein Produkt mit Lager“ (Bestand/Mindestbestand 0, Lagerort/-platz) bei Artikeln ohne Lagerführung, Aufwandkonto 4200 und Vorsteuer VM81, wo leer. Bestehende Lagerbestände, gesetzte Konten/Steuern und Artikel ohne Shop-Produkt (z. B. Waffen-Kopien mit Seriennummer) bleiben unverändert. Fortschritt auf der Einstellungsseite.

### Beschreibung als Stichpunkte
Die bexio-Produktbeschreibung enthält die wichtigsten Fakten als Aufzählung: zuerst die sichtbaren Merkmale („Hersteller: Streamlight“, „Packungsgrösse: 100“ …), dann die Aufzählungspunkte der Shop-Beschreibung (Kurz-, sonst Langbeschreibung); gibt es keine, die ersten drei Sätze der Kurzbeschreibung. Max. 10 Punkte, Duplikate entfernt. Abschaltbar („Beschreibung als Stichpunkte“). Bestehende Artikel erhalten die neue Beschreibung bei der nächsten Übertragung („Alle Artikel jetzt an bexio übertragen“).

### Waffen mit Seriennummer-Kopien
Für jede Waffe gibt es in bexio einen **Hauptartikel** (z. B. „19442“, Bestand immer 0) und **Kopien mit Seriennummer** (z. B. „096-77116“), deren **„Produktcode Lieferant“** die Artikelnummer des Hauptartikels trägt. Beim Lagerimport wird der Bestand aller Kopien zum Hauptartikel addiert:
- mindestens eine Kopie an Lager → Hauptartikel im Shop **Vorrätig** (bei Lagerverwaltung mit der Anzahl Waffen),
- keine Kopie an Lager → **Lieferrückstand**.

Gilt nur für Produkte der Kategorien **„Waffen“** und **„Waffenzubehör“** inkl. aller Unterkategorien (damit auch „Lampen / Laser“) – einstellbar unter „Kategorien mit Seriennummern“ –, damit normale Lieferanten-Artikelnummern nicht mitzählen. Shop-Bestellungen laufen weiterhin auf den Hauptartikel. Der Bestand in bexio wird nie verändert.

**Seriennummer in den Auftrag:** Wird eine solche Waffe bestellt, sucht das Plugin eine Kopie mit Seriennummer, die an Lager ist. Es nimmt die älteste zuerst und prüft den Bestand live in bexio. Diese Kopie kommt statt des Hauptartikels in den bexio-Auftrag, mit „Seriennummer: …“ im Positionstext und in der Bestellnotiz. Kopien, die schon einer anderen offenen Bestellung zugeordnet sind, werden übersprungen. Bei einem Storno wird die Kopie wieder frei. Ist keine Kopie verfügbar, kommt wie bisher der Hauptartikel in den Auftrag, mit einem Hinweis in der Notiz. Die Liste der Kopien kommt aus dem täglichen Lagerimport. Am Bestand in bexio ändert das Plugin nichts, er sinkt erst mit der Lieferung in bexio. Einstellung: *Seriennummer in den Auftrag*.

### Artikelgruppen (Produktkategorien)
- In den Einstellungen unter **Artikelgruppen** steht jede Hauptkategorie des Shops mit einem Feld für die **bexio Artikelgruppen-ID**.
- Die Artikelgruppen müssen zuerst **in bexio angelegt** werden. Die bexio-API bietet keine Schnittstelle zum Anlegen oder Auflisten von Artikelgruppen.
- Unterkategorien übernehmen die Gruppe ihrer Hauptkategorie. Kategorien ohne ID (z. B. „Hersteller“, „Sale %“) werden ignoriert. Varianten übernehmen die Kategorien des Hauptprodukts.
- Liegt ein Produkt in mehreren zugeordneten Kategorien, gewinnt die genaueste Zuordnung, bei Gleichstand die kleinere Kategorie-ID.
- Nach dem Eintragen der IDs einmal **„Alle Artikel jetzt an bexio übertragen“** ausführen, damit auch bestehende Artikel ihre Gruppe erhalten.

### Lagerbestand (bexio → WooCommerce, täglich)
bexio führt das Lager. Einmal täglich holt das Plugin alle Artikel aus bexio und sucht das passende Produkt im Shop, zuerst über **SKU = Artikel-Nr.**, sonst über einen bereits verknüpften Artikel:

| bexio | WooCommerce |
|---|---|
| Produkt im Shop nicht vorhanden | nichts |
| Bestand **> 0** | **Vorrätig** |
| Bestand **<= 0** | **Lieferrückstand** (Kunden können weiterhin bestellen) |

- Berücksichtigt werden nur bexio-**Lagerartikel**. Artikel ohne Lagerführung, z. B. Dienstleistungen, haben in bexio immer Bestand 0 und werden übersprungen.
- **Produkte mit aktivierter Lagerverwaltung in WooCommerce:** WooCommerce berechnet den Status dort selbst aus der Menge. Darum wird zusätzlich die **Menge aus bexio** übernommen und „Lieferrückstand erlauben (mit Hinweis)“ aktiviert, falls nötig. Ergebnis: gleiche Regel, und im Shop steht die bexio-Menge.
- **Produkte ohne Lagerverwaltung:** Nur der Status wird gesetzt.
- Bei Varianten wird der Status pro Variante gesetzt. Das variable Hauptprodukt berechnet WooCommerce daraus automatisch.
- Wahlweise zählt der physische Bestand (`stock_nr`) oder der verfügbare Bestand abzüglich Reservierungen (`stock_available_nr`).
- Der Import schickt nichts an bexio zurück. Bestände werden nie von WooCommerce nach bexio übertragen, solange „bexio führt das Lager“ eingestellt ist.
- Das Ergebnis des letzten Laufs und den nächsten Termin zeigt die Einstellungsseite an. Details stehen im Log.
- Alternativ lässt sich unter *Lagerbestand* „WooCommerce führt das Lager“ wählen. Dann wird der Woo-Bestand bei jeder Änderung an bexio gesendet. **Einschränkung laut bexio-API:** Der Bestand eines Artikels lässt sich nur setzen, solange in bexio noch keine Lagerbuchungen für ihn existieren. Für den Normalbetrieb ist deshalb „bexio führt das Lager“ die richtige Wahl.

### Besteller → Kontakt
1. Kontakt-ID am Kundenkonto (bei Stammkunden)
2. Suche in bexio per **E-Mail** (Haupt- und Zweitadresse)
3. Suche über **PLZ + Name**. Gross-/Kleinschreibung, Umlaute (Plüss = Pluess), Akzente und vertauschte Vor-/Nachnamen spielen keine Rolle. Alternativ zählen PLZ, Nachname und gleiche Telefonnummer. So entsteht keine Doublette, wenn der bestehende Kontakt noch keine E-Mail hat. Beim gefundenen Kontakt werden **nur leere Felder** ergänzt: E-Mail und Telefon, eine 07x-Nummer als Mobilnummer. Bei mehreren Treffern gilt der älteste Kontakt.
4. Sonst Neuanlage: Ist das Feld *Firma* ausgefüllt, als **Firma** (Ansprechperson in Zeile 2), sonst als **Person**.
- Die Adresse wird in Strasse und Hausnummer zerlegt (`Bahnhofstrasse 12a`, `12 Rue du Lac`), Land, Telefon und E-Mail werden übernommen.
- Bestehende bexio-Kontakte werden standardmässig **nicht** überschrieben (Option „Bestehende Kontakte aktualisieren“).

### Bestellung → Auftrag
- Titel `WooCommerce Bestellung #<Nr>`, Datum, Währung und `api_reference = woocommerce-<ID>`.
- **Positionen:** Produkte als Artikelposition (verknüpft mit dem bexio-Artikel), Gutscheine als Rabattposition, Versand und Gebühren als freie Positionen.
- **MWST:** Jede Position bekommt die bexio-Umsatzsteuer mit dem passenden Satz (8.1 %, 2.6 %, 3.8 %, 0 %). Die Zuordnung erfolgt automatisch über den Prozentsatz.
- **Preise brutto oder netto** (Einstellung). Brutto (inkl. MWST) ist der Standard für Schweizer B2C-Shops. Nach dem Anlegen vergleicht das Plugin das Total in bexio mit dem Bestelltotal und schreibt eine Bestellnotiz, falls sie abweichen.
- Zahlungsart, Transaktions-ID und Kundenbemerkung landen im Kopftext, eine abweichende Lieferadresse im Feld Lieferadresse.
- **Keine Duplikate:** Vor dem Anlegen sucht das Plugin in bexio nach einem Auftrag, dessen **Titel die Bestellnummer enthält** (z. B. „12345“ oder „12345 Max Muster“). Gibt es ihn schon, wird die Bestellung nur verknüpft. Es wird weder ein Auftrag noch ein Kontakt angelegt, eine Bestellnotiz hält das fest. Die Nummer muss als eigene Zahl vorkommen: „123456“ zählt nicht als Bestellung 12345. Schlägt die Suche fehl, wird sicherheitshalber nichts angelegt.
- Auftragstitel: Ist das Feld *Auftragstitel* leer, besteht der Titel nur aus der Bestellnummer.
- **Platzhalter-Bestellungen** werden nicht übertragen, zum Beispiel von TWINT Express vor der Zahlung („First Last“, „123 Main St“, „email@example.com“). Eine Bestellnotiz hält das fest. Kommen später echte Kundendaten, wird die Bestellung beim nächsten passenden Statuswechsel übertragen.
- Jede Bestellung wird **genau einmal** übertragen. Die Auftragsnummer erscheint in der Bestellnotiz und in der Box „bexio“ (mit Link zu bexio).
- Manuell senden: In der Bestellung die Aktion **„An bexio übertragen“** wählen oder in der Bestellübersicht die gleichnamige Sammelaktion verwenden.

### Bestellstatus aus bexio (stündlich)
Wenn in bexio aus dem Auftrag eine Rechnung erstellt und diese als bezahlt markiert wird, zieht die Bestellung nach:

| bexio | WooCommerce |
|---|---|
| Rechnung bezahlt | **In Bearbeitung** (bezahlt, Zahlungsdatum gesetzt) |
| Rechnung bezahlt **und** Auftrag „Erledigt“ | **Abgeschlossen** |

- Geprüft werden verknüpfte Bestellungen der letzten 180 Tage mit Status *Wartend*, *Zahlung ausstehend* oder *In Bearbeitung*. Abgeschlossene, stornierte und erstattete Bestellungen bleiben unverändert, ebenso alles in bexio.
- **Zuordnung der Rechnung:** Gesucht werden die Rechnungen des Auftrags-Kontakts. Passend ist eine Rechnung, deren Titel die Bestellnummer enthält, was bei aus dem Auftrag erstellten Rechnungen der Fall ist. Trifft das auf keine zu, zählt eine Rechnung mit gleichem Total, aber nur, wenn es genau eine solche gibt. Stornierte Rechnungen zählen nicht. Bei mehreren Rechnungen (Teilrechnungen) müssen alle bezahlt sein.
- Der Kunde erhält die üblichen WooCommerce-E-Mails („Bestellung in Bearbeitung“ bzw. „Bestellung abgeschlossen“).
- Sofort ausführen: Knopf **„Bestellstatus jetzt aus bexio holen“** oder `wp bexio import-status`. Abschalten: Einstellung *Bestellstatus aus bexio*.

### Sendungsnummer → bexio-Auftrag
Wird mit dem Plugin **Armatum Post Label** ein Label erstellt (nicht im Testmodus), schreibt das Plugin die Sendungsnummer samt Tracking-Link als **internen Kommentar** in den bexio-Auftrag. Der Kunde sieht den Kommentar nicht. Ein neu erstelltes Label führt zu einem weiteren Kommentar, dieselbe Nummer wird nicht doppelt eingetragen. Einstellung: *Sendungsnummer nach bexio*.

### Unbezahlte Vorkasse melden (täglich 07:45)
Banküberweisungs-Bestellungen (auch Scheck), die nach der eingestellten Frist (Standard 10 Tage) noch *Wartend* oder *Zahlung ausstehend* sind, kommen in eine Sammel-E-Mail an *Hinweise an*. Leer bedeutet die Admin-E-Mail. Jede Bestellung wird nur einmal gemeldet und erhält eine Bestellnotiz. 0 Tage = aus. Bezahlt gilt eine Bestellung, sobald der stündliche Statusabgleich die bezahlte bexio-Rechnung übernommen hat.

### Storno im Shop
Wird eine bereits übertragene Bestellung storniert, bekommt der bexio-Auftrag einen internen Kommentar („im Shop storniert“). Zusätzlich geht eine E-Mail an *Hinweise an*, den Auftrag und eine allfällige Rechnung in bexio zu stornieren. Die bexio-Schnittstelle kann Aufträge nicht stornieren, Rechnungen fasst das Plugin bewusst nicht an. Einstellung: *Storno melden*.

### Rückerstattung im Shop
Wird für eine übertragene Bestellung eine Rückerstattung erfasst (ganz oder teilweise, z. B. über TWINT), bekommt der bexio-Auftrag einen internen Kommentar mit Betrag, Datum, Grund und Art (über die Zahlungsart oder manuell). Dazu geht eine E-Mail an *Hinweise an*: bei einer Teilerstattung in bexio eine Gutschrift erstellen, bei einer vollständigen Erstattung Auftrag und Rechnung stornieren. Jede Rückerstattung wird nur einmal gemeldet. Einstellung: *Rückerstattung melden*.

### Zahlungserinnerung an den Kunden (täglich 07:45)
Kunden mit Banküberweisung, deren Bestellung nach der eingestellten Frist (Standard 7 Tage) noch *Wartend* ist, bekommen einmal eine freundliche E-Mail im Shop-Layout. Sie enthält die Bankdaten aus *WooCommerce → Einstellungen → Zahlungen → Direkte Banküberweisung*, den Betrag und die Mitteilung „Bestellung Nr.“. Erinnert werden nur Bestellungen ab dem Einschalten, nicht nachträglich alle alten. Ohne hinterlegte Bankverbindung wird nichts gesendet. Die Sammel-Mail an den Shop (nach 10 Tagen) zeigt, wann der Kunde erinnert wurde. 0 Tage = aus.

> In bexio fügt das Plugin bei diesen Funktionen nur Kommentare hinzu. Auftrag, Positionen, Status, Rechnungen und Lager bleiben unverändert.

### Warn-Mail bei Problemen (täglich 07:50)
Neu dabei: **neue Produkte ohne Gewicht, Artikelnummer oder Kategorie**. Gemeldet wird jedes Produkt nur einmal, mit Link zum Bearbeiten, und nur Produkte, die nach dem Update auf 1.12.0 veröffentlicht wurden.
Das Plugin prüft jeden Morgen und schickt **nur bei einem Befund** eine E-Mail an *Hinweise an*. Geprüft wird:
- fehlgeschlagene Hintergrundaufgaben seit der letzten Prüfung, mit Fehlertext
- Lagerabgleich mit Fehler beendet oder seit über 36 Stunden nicht abgeschlossen
- Statusabgleich (Bezahlt/Erledigt) seit über 3 Stunden nicht gelaufen
- bezahlte bzw. wartende Bestellungen der letzten 7 Tage ohne bexio-Auftrag (Platzhalter-Bestellungen zählen nicht)
- Produkte, die sich nicht nach bexio übertragen lassen

**Ab 1.13.2:** Die Prüfung läuft immer. Die Mail ist mit *Warn-Mail bei Problemen* separat abschaltbar (beim Update auf 1.13.2 einmalig ausgeschaltet, Wunsch Pascal 30.11.). Das Ergebnis der letzten Prüfung liefert `GET /wp-json/bws/v1/health` (nur Shop-Manager/Admins). Produkte ohne Artikelnummer erzeugen keinen fehlgeschlagenen Job mehr, sie erscheinen unter „neue Produkte unvollständig“.

**Ab 1.13.3:** Eigene Einstellung *Lagerfeld* (physisch oder verfügbar abzüglich reserviert). Ein neu eingegebener API-Token wird vor dem Speichern bei bexio geprüft; ist er zu kurz oder lehnt bexio ihn ab, bleibt der bisherige Token aktiv (Schutz vor Browser-Autofill, Vorfall 30.11.).

**Ab 1.13.4:** Occasionen (Kategorie mit «occasion»/«gebraucht» im Slug oder SKU auf -OCC) werden beim Lagerimport bei Bestand 0 auf «Nicht vorrätig» gesetzt, ohne Nachbestellung. Normale Artikel bleiben bei «Lieferrückstand».

**Ab 1.13.5:** Waffe auf Kundenbestellung: Ist eine Waffe (Erwerbsbedingung WES 617, Ausnahmebewilligung 649/10794/658, Vertrag/Strafregister 11242/271) beim Bestellen im Lieferrückstand, kommt der Hinweis zu den Umtriebskosten als Textposition unter die Positionen des bexio-Auftrags. Nicht bei Lagerwaffen, Munition (11629), nur Ausweiskopie (272) oder Occasionen. Text unter *Hinweis Waffe auf Kundenbestellung* änderbar, leer = aus. Der Fusstext der bexio-Vorlage bleibt unverändert.

**Ab 1.13.6:** Seriennummer-Kopien, deren Lieferantencode die führende Null verloren hat (z. B. 86099 statt 086099, Excel), werden dem Hauptartikel trotzdem zugeordnet.

**Ab 1.15.8:** Gelernte Warengruppen: Eine Gruppe muss die Kategorie beherrschen (über 60 % der zugeordneten Produkte dieser Kategorie), sonst gibt es keine Gruppe. Kaliber-Gruppen (90 % im gleichen Kaliber) lernen nie «Munition». Varianten zählen über die Kategorien des Elternprodukts. Von Hand: Kaliber-, Hersteller- und Aktionspfade sowie ungültige Werte werden abgelehnt und gemeldet.

**Ab 1.15.7:** bexio liefert über die Schnittstelle keine Liste der Warengruppen (live geprüft 18.12.2026, alle Pfade 404). Darum lernt der Sync die Zuordnung Kategorie → Warengruppe aus Artikeln, die in bexio schon eine Warengruppe haben: Der Nachtlauf speichert sie, und je Warengruppe gilt die genaueste Kategorie, die mindestens 60 % ihrer Shop-Produkte tragen. Zusätzlich kann die Zuordnung von Hand gesetzt werden: `POST bws/v1/article-groups` mit `map` = {"Kategorie > Unterkategorie": Warengruppen-ID}. Die Gruppenabfrage bricht bei Wartung oder Netzfehler sofort ab (Zeitlimit 8 s), eine leere Antwort gilt nicht als Liste.

**Ab 1.15.6:** Munition erhält immer die Warengruppe «Munition», auch wenn es in bexio eine Gruppe mit Kalibername gibt. Die Warengruppen-Abfrage läuft ohne Wiederholungen. Vorübergehende Fehler werden nur 10 Minuten gemerkt und geloggt. Ein einzelnes Objekt statt einer Liste zählt nicht als Warengruppen-Liste.

**Ab 1.15.5:** Neue bexio-Artikel erhalten die Warengruppe mit dem gleichen Namen wie ihre Produktkategorie (Pascal 17.12.2026). Massgebend ist die genaueste Kategorie, bei Munition die Hauptgruppe; Hersteller- und Aktionskategorien zählen nicht. Bestehende Artikel bleiben unverändert. Einstellung «Warengruppe wie Kategorie», Kontrolle über `GET bws/v1/article-groups` (`refresh=1` lädt die Liste neu). Lagerimport: Bündel mit Zeitbudget; ist der Speicher schon beim Start der Etappe knapp, wird nach 5 Versuchen abgebrochen und gemeldet.

**Ab 1.15.4:** Bestellungen «Beim Lieferanten bestellt» erhalten das Zahldatum auch, wenn das Status-Snippet den Status als bezahlt meldet. Log-Text ohne «In Bearbeitung». Lagerimport: Bei knappem Speicher läuft die nächste Etappe nach 1 Minute in einem neuen PHP-Prozess. Der Schlussteil (Seriennummer-Waffen) hält das Zeitbudget ein und macht in der nächsten Etappe weiter.

**Ab 1.15.3:** Lagerimport: Ist der Speicher nach der Artikelschleife knapp, laufen Seriennummer-Waffen und Bündel in einer frischen Etappe; dort wird der Laufzeit-Cache alle 50 Produkte geleert (14.12. noch Abbruch mit 1.15.0).

**Ab 1.15.2:** Bestellstatus «Beim Lieferanten bestellt» (`wc-lief-bestellt`, Snippet im Shop): wird nach bexio übertragen und stündlich abgeglichen wie «In Bearbeitung». Rechnung bezahlt = Zahldatum gesetzt, Status bleibt; Auftrag erledigt = Abgeschlossen. Weitere offene Status über Filter `bws_open_order_statuses`.

**Ab 1.15.1:** Lagerimport leert alle 100 Artikel den Laufzeit-Cache und beendet die Etappe bei mehr als 75 % des PHP-Speicherlimits (vorher Abbruch «Allowed memory size exhausted»).

**Ab 1.15.0:** Einkaufspreis in bexio korrigieren (nur Administratoren): `POST bws/v1/article-price` mit `items` = Liste aus `code` (Artikelnummer), `purchase_price`, optional `reason`; `dry_run=true` zeigt nur alt/neu. Bei fehlender oder doppelter Artikelnummer wird nichts geändert. Protokoll: `GET bws/v1/article-price?code=`.

**Ab 1.14.3:** Ändert sich die SKU eines Produkts, merkt sich das Plugin die alte Nummer (Meta `_bws_sku_aliases`, kommagetrennt, auch von Hand setzbar). Seriennummer-Kopien, deren Produktcode Lieferant noch die alte Nummer trägt (z. B. GL-39952), zählen weiter für den Hauptartikel.

**Ab 1.14.2:** «Verkaufsdaten neu aufbauen» (POST `bws/v1/sales/status` mit `rebuild=1`) holt wirklich alle Belege neu. Ändert eine Version die Aufbereitung, holt der nächste Nachtlauf alle Belege automatisch neu.

**Ab 1.14.1:** Ausnahmen im Lagerimport pro Produkt (Benutzerdefinierte Felder bzw. Produkt-Meta): `_bws_skip_stock_import` = `yes` übernimmt den bexio-Bestand nie. Bündel: `_bws_stock_from` = Artikelnummer des Basisartikels und `_bws_stock_factor` = Stück pro Bündel, Bestand = Basisbestand / Faktor (abgerundet). Verkaufsdaten: Kontaktnummer/-art werden bei Bedarf einzeln geholt, Beschriebe ohne HTML-Entities.

**Ab 1.14.0: Verkaufsdaten und Lager-Tagesstand.** Jede Nacht um 02:30 holt das Plugin nur lesend aus bexio:
- alle Lagerartikel als Tagesstand (Tabelle `wp_bws_stock_daily`: Bestand, verfügbarer Bestand, EK, VK, Hauptartikel). Die letzten 90 Tage bleiben vollständig, ältere Stände nur montags und am Monatsende.
- Rechnungen und Aufträge (optional Angebote) mit allen Positionen (Tabelle `wp_bws_sales`), beim ersten Lauf ab «ab Belegdatum» (Standard 01.01.2024), danach jede Nacht die letzten 62 Tage. Nur geänderte Belege werden neu geholt, in bexio gelöschte entfernt und stornierte markiert (`cancelled`). Rabattpositionen tragen die Dokumentnummer. Pro Position gibt es den Hauptartikel (`main_code`, Seriennummer-Kopien auf den Hauptartikel normalisiert) und den EK zum Zeitpunkt des ersten Imports. Kanal Shop/Laden ergibt sich aus der Shop-Referenz bzw. dem Auftragstitel. Von Kunden wird nur die Kontaktnummer gespeichert.
- REST nur für Administratoren, nicht cachebar: `GET bws/v1/sales?from=&to=&type=invoice|order|offer&channel=Shop|Laden&main_code=&page=&per_page=` (Standard 200), `GET bws/v1/stock?date=&main_code=&in_stock=1`, `GET bws/v1/sales/status`, `POST bws/v1/sales/status` (Lauf starten, `rebuild=1` = alles neu).
- Token-Berechtigungen: kb_invoice_show, kb_order_show, contact_show, article_show (Angebote: kb_offer_show). Fehlt eine, zeigt das die Einstellungsseite und die tägliche Prüfung.

Sofort prüfen: Knopf **„Jetzt prüfen (Warn-Mail)“** oder `wp bexio health`. Abschalten: Einstellung *Warn-Mail bei Problemen*.

### TWINT: Rechnung automatisch (ab 1.13.0)
Bei Bestellungen, die mit TWINT bezahlt sind, erstellt das Plugin in bexio direkt nach dem Auftrag die **Rechnung aus dem Auftrag** (alle Positionen) und **stellt sie aus** (Status „Offen“). Ab 1.16.0 verbucht das Plugin danach auch die Zahlung (siehe unten).
- Nur für Bestellungen, die ab dem Update übertragen werden. Ältere Bestellungen und von Hand verknüpfte Aufträge bleiben unverändert.
- **Keine Doppel-Rechnungen:** Gibt es zum Auftrag schon eine Rechnung (gleiche Suche wie beim Statusabgleich), wird sie nur verknüpft. Die Rechnungs-ID steht in der Bestellnotiz.
- Lässt sich die Rechnung nicht ausstellen, bleibt sie in bexio als Entwurf, und die Bestellnotiz sagt das. Scheitert das Erstellen, versucht es das Plugin bei bexio-Störungen später erneut. Sonst steht der Fehler in der Bestellnotiz, und die Warn-Mail meldet den fehlgeschlagenen Job.
- Einstellung: *TWINT: Rechnung automatisch*.
- **Fix 1.13.1:** bexio verlangt bei jeder Artikel- und Eigenposition die Menge (`amount`). 1.13.0 hat sie nicht mitgeschickt, deshalb scheiterte jede Rechnung mit Fehler 422 «amount Pflichtfeld». Jetzt wird die volle Menge aus dem Auftrag übernommen.

### TWINT: Zahlung und Kommission verbuchen (ab 1.16.0)
Entscheid Pascal 20.12.2026 (ersetzt «nur Rechnung» vom 23.11.).
- **Zahlung:** Nach dem Ausstellen der TWINT-Rechnung bucht das Plugin den Bestellbetrag (abzüglich Rückerstattungen) mit dem Zahldatum als Zahlung auf das bexio-Bankkonto mit «TWINT» im Namen. Die Rechnung steht dann auf «Bezahlt».
- **Sicherheit:** Gebucht wird nur, wenn die Rechnung offen ist und ihr Restbetrag zum Bestellbetrag passt (±0.05). Sonst keine Buchung, Notiz an der Bestellung und Befund in der täglichen Prüfung. Ist die Rechnung schon bezahlt, wird das nur vermerkt.
- **Kommission:** Täglich 10:30 pro TWINT-Gutschrift eine Buchung Aufwandkonto (`fee_account_id`, fest gesetzt) an TWINT-Konto (Betrag aus dem Protokoll des TWINT-Plugins), ab dem Startdatum `fees_since`.
- **Gutschrift auf der Bank:** kommt über den Bankimport in bexio und wird dort dem TWINT-Konto zugewiesen (Netto). Danach steht das TWINT-Konto auf 0.
- **REST** `bws/v1/twint-payments` (nur Admins): GET zeigt Konten, offene TWINT-Rechnungen und fällige/gebuchte Kommissionen. POST mit `bank_account_id`, `fee_account_id`, `fees_since`, `since` (offene Zahlungen ab Datum nachbuchen), `fees` (true = fällige Kommissionen buchen) und `dry_run` (Standard true, erst Probelauf).
- Einstellungen: *TWINT: Zahlung automatisch verbuchen*, *TWINT: Kommission buchen*. Beide sind standardmässig **aus** und werden erst nach der Kontrolle der Konten eingeschaltet (Admin-Seite oder REST `enable_payments` / `enable_fees`).
- **Keine Doppelbuchung (Ivo B1/B2/H1):** Zahlungen und Kommissionen gehen ohne automatische Wiederholung im Client an bexio. Eine Zahlung wird nur über den nächsten Job wiederholt, und der liest vorher den Stand der Rechnung. Ein Kommissionstag wird vor dem Buchen als «pending» vermerkt. Bleibt der Ausgang unklar (Timeout, 5xx), wird nicht neu gebucht. Stattdessen erscheint ein Befund «in bexio prüfen», der danach mit `fee_resolved` aufgelöst wird. Eine Sperre pro Bestellung verhindert parallele Zahlungen aus Job und REST. Beträge werden in Rappen verglichen.
- Ändert sich die Kommission eines schon gebuchten Tages nachträglich, zum Beispiel durch eine Rückerstattung, gibt es einen Befund mit der Differenz. Nach der Handbuchung der Differenz wird der Befund mit `fee_ack` (Liste der Tage) quittiert (ab 1.16.1).
- **Ab 1.16.1 (Ivo H11–H16):** Sperren sind atomar (eigene Zeile `bws_lock_*` in wp_options, abgelaufene werden übernommen). Der Kommissionslauf läuft nie doppelt (Tageslauf und REST), der Stand wird pro Tag frisch gelesen. Findet der Zahlungsjob eine fremde Sperre, plant er einen neuen Versuch in 6 Minuten. Fehlt bei der Zahlung die ID in der Antwort oder ist der Ausgang unklar, heisst die Notiz «Ausgang unklar, bitte in bexio prüfen». `fee_resolved` gilt nur für unklare Tage und nimmt nur ganze Zahlen ab 0. `fee_account_id` darf kein Bankkonto sein.
- **Ab 1.16.2 (Ivo B3, H17–H22):** Wiederholungen nach vorübergehenden Fehlern werden auch aus dem laufenden Job heraus eingeplant (nur wartende Aktionen zählen, `BWS_Retry::pending`; betrifft alle Jobs mit Wiederholung). `fee_resolved`/`fee_ack` laufen unter der Kommissionssperre (sonst 409) und lehnen falsches Format ab. Sperren gibt nur ihr Besitzer frei. Konten werden erst gespeichert, wenn beide gültig sind. Ein unklarer Zahlungsversuch steht schon beim ersten Mal als Notiz an der Bestellung; ein unklarer Kommissionstag erscheint nur einmal als Befund.
- **Ab 1.16.3 (Ivo B4, H23, H24):** Fehlen TWINT-Konto oder Aufwandkonto oder scheitert das Lesen der Konten, bleibt der Befund «TWINT-Kommission nicht gebucht» (unterdrückt wird er nur, wenn der Tag wirklich «pending» steht). Der POST prüft alle Angaben und holt die Sperre, bevor er etwas speichert. Die Notiz zum unklaren Zahlungsversuch kommt nur beim ersten Versuch.
- **Ab 1.16.4:** Kein Ersatz-Aufwandkonto 6800 mehr (im Kontenplan Armatum = Abschreibungen). `enable_fees` geht nur mit fest gesetztem `fee_account_id` (im selben oder einem früheren Aufruf). `since` bei ausgeschalteter Zahlungsbuchung wird vor dem Speichern abgelehnt (Ivo H27). Speichern und Einschalten laufen innerhalb try/finally der Sperre (Ivo H28).
- **Ab 1.16.5 (Ivo B5, H30–H32):** Aufwandkonto der Kommission nur noch fest gesetzt (`fee_account_id`), keine Ersatzsuche mehr. Ohne Konto bucht der Kommissionslauf nichts und meldet einen Befund; GET zeigt den Hinweis in `fee_account_error`. `enable_fees` (auch im Probelauf) und `fee_account_id: 0` bei eingeschalteter Kommission werden abgelehnt. `since` wird auch bei ausgeschalteter TWINT-Rechnung vor dem Speichern abgelehnt.
- **Ab 1.16.6:** Verknüpft der Sync ein Produkt zum ersten Mal über die Artikelnummer mit einem bestehenden bexio-Artikel, prüft er die Namen. Ohne gemeinsamen Namensbestandteil (ab 3 Zeichen) wird nicht verknüpft und nichts überschrieben, das Produkt bekommt einen Fehler (Anlass 25.12.2026: GPO-Ferngläser B240/B300 auf alte Hornady-Hülsen B240/B300). Freigabe bei gewollter Verknüpfung: Produkt-Meta `_bws_link_confirmed=yes`. Ab 1.16.7 (Ivo B1–B3) gilt die Prüfung auch bei Bestellungen (sonst freie Position) und beim Umhängen nach SKU-Änderung (422/404). Artikelnummer, Wörter mit Ziffern (Kaliber, Masse), Farben und Allerweltswörter zählen nicht; Umlaute werden gleich behandelt (ä = ae). Ab 1.16.8 (Ivo-Auflagen zu 1.16.7): Weicht der bexio-Verkaufspreis um mehr als Faktor 5 ab, wird auch bei passendem Namen nicht verknüpft. Stoppliste ergänzt (Hülsen, Patronen, Wby, Win, Rem, Sand). Bestellungen der letzten 14 Tage mit freier Position (kein Lagerabgang, keine Seriennummer in bexio) erscheinen in der Tagesprüfung (Meta `_bws_free_items`).

### Bestellung nach der Übertragung geändert (ab 1.16.0)
Der Sync passt Auftrag und Rechnung in bexio nach der Übertragung nicht mehr an. Ändert sich das Bestelltotal danach (z. B. Versand von Hand ergänzt), schreibt das Plugin eine Notiz an die Bestellung und meldet sie 14 Tage lang in der täglichen Prüfung.

### Statusabgleich ohne HPOS (1.16.0)
Der stündliche Abgleich fragt die offenen Bestellungen ohne `meta_query` ab. Der Beitrags-Datenspeicher unterstützt ihn nicht und schrieb stündlich eine Notice ins Log.

### TWINT-Abrechnung (Sammelgutschrift → Bestellungen)
**Ohne TWINT-Portal:** Das TWINT-Plugin protokolliert jede Zahlung samt der Kommission, die TWINT meldet. Daraus berechnet das Plugin die Sammelgutschriften selbst. TWINT überweist am nächsten Werktag, Wochenend-Zahlungen kommen am Montag. Rückerstattungen werden abgezogen, ihre Kommission wird zurückgerechnet.
- **Mail am Gutschriftstag** um 07:55 an *Hinweise an*: Bestellungen, Kunde, bexio-Auftrag, Betrag, Kommission und Netto-Gutschrift. Einstellung *TWINT-Gutschrift per Mail*.
- *WooCommerce → TWINT-Abrechnung*: Tabelle «Gutschriften laut Shop» der letzten fünf Wochen.
- **Bankgutschrift prüfen**: Den Betrag vom Bankeingang eingeben, und die Seite zeigt die enthaltenen Bestellungen. Das funktioniert auch, wenn TWINT wegen eines Feiertags mehrere Tage zusammenfasst.
- Geprüft gegen die echte Abrechnung vom 04./09.11.2026: Alle Beträge und Kommissionen stimmen auf den Rappen.

**Optional mit CSV:** *WooCommerce → TWINT-Abrechnung*: Lade die Abrechnungs-CSV aus dem TWINT-Portal hoch.
- **Pro Überweisung (Sammelgutschrift)** siehst du alle Zahlungen und Rückerstattungen mit Bestellung, Kunde, bexio-Auftrag, Betrag, Kommission und gutgeschriebenem Betrag, dazu die Totale. Das Netto-Total entspricht der Gutschrift auf der Bank.
- **Zuordnung** über die Händlertransaktions-ID: Zahlungen `<Bestell-ID>-xxxx`, Rückerstattungen `R-<TWINT-Order-ID>-xxxx`.
- **Rot markiert** sind Abweichungen: Bestellung nicht gefunden, Betrag weicht ab, im Shop keine Rückerstattung erfasst, doppelte Zeile.
- **Noch nicht abgerechnet:** TWINT-Zahlungen aus dem gleichen Zeitraum, die in keiner Zeile vorkommen.
- **Vermerk an der Bestellung:** Jede Bestellung bekommt eine Notiz «ausbezahlt mit Sammelgutschrift vom …» samt Kommission.
- **Export** als Excel-taugliche CSV für die Buchhaltung. In bexio wird nichts gebucht.
- Auch per `wp bexio twint <datei.csv>`.

## Fehler & Protokoll
Ist bexio vorübergehend nicht erreichbar (Wartung, Überlastung, Netzwerk), gibt das Plugin nicht auf, sondern versucht es automatisch erneut: nach 10 und 30 Minuten, dann nach 1, 2, 4 und 8 Stunden. Die Bestellung erhält dazu eine Notiz mit dem Zeitpunkt des nächsten Versuchs. Erst wenn alle Versuche scheitern, gilt der Job als fehlgeschlagen und erscheint in der Warn-Mail. Das gilt für Bestellungen, Artikel und Kommentare (Sendungsnummer, Storno, Rückerstattung). Fehler in den Daten (z. B. fehlende Artikelnummer) werden nicht wiederholt.

- Log: *WooCommerce → Status → Logs*, Quelle **bexio-sync**
- Hintergrund-Jobs: *WooCommerce → Status → Geplante Aktionen*, Gruppe **bexio-sync**. Fehlgeschlagene Jobs lassen sich dort erneut ausführen.
- Fehler bei Bestellungen erscheinen zusätzlich als Bestellnotiz und in der bexio-Box der Bestellung.
- Rate-Limits (HTTP 429) und Serverfehler von bexio werden automatisch bis zu 3× wiederholt.

## WP-CLI
```bash
wp bexio test                 # Verbindung prüfen
wp bexio products             # alle Artikel/Bestände synchron übertragen
wp bexio products --id=123    # einzelnes Produkt
wp bexio order 456            # einzelne Bestellung übertragen
wp bexio import-stock         # Lagerstatus sofort aus bexio übernehmen
wp bexio import-status        # Bezahlt/Erledigt sofort aus bexio übernehmen
wp bexio backfill             # bestehende Artikel nachrüsten
```

## Anpassen (Filter)
```php
// z.B. Einkaufspreis aus einem eigenen Feld mitschicken
add_filter( 'bws_article_payload', function ( $payload, $product ) {
	$payload['purchase_price'] = $product->get_meta( '_einkaufspreis' );
	return $payload;
}, 10, 2 );
```
Weitere Filter: `bws_contact_payload`, `bws_order_payload`, `bws_order_item_position`. Action nach erfolgreicher Übertragung: `bws_order_synced`.

## Vor dem Live-Betrieb testen
1. Mit einer Testbestellung prüfen, ob in bexio Total, MWST und Positionen stimmen (Brutto/Netto-Einstellung).
2. „Lagerstatus jetzt aus bexio holen“ ausführen und bei einigen Produkten mit Bestand > 0 bzw. 0 den Status im Shop kontrollieren.
3. Gibt es in bexio schon Artikel: Stimmen deren Artikel-Nr. mit den SKUs im Shop überein? Nur dann werden sie verknüpft statt doppelt angelegt.

## Tests
```bash
php tests/test-util.php                                                     # Unit-Tests (ohne WordPress)
wp eval-file wp-content/plugins/bexio-woocommerce-sync/tests/integration.php  # nur in einer Test-Installation!
```

## Anforderungen
WordPress ≥ 6.0, WooCommerce ≥ 7.0 (HPOS-kompatibel), PHP ≥ 7.4.


## 1.16.9

- `GET bws/v1/sales` und `GET bws/v1/stock` haben zwei Spalten mehr: `article_group_id` und `article_group`. Das ist die Warengruppe aus dem letzten Artikelabzug. bexio liefert keine Gruppennamen, deshalb steht als Name die oberste Shop-Kategorie, die der Sync dieser Gruppe zuordnet. Gruppen ohne gelernte Kategorie bleiben leer.
- Der EK je Verkaufsposition (`purchase_price`) wird schon seit 1.15 beim ersten Import gespeichert und danach nicht mehr überschrieben, auch nicht bei einem späteren Neu-Import des Belegs. Nur Belege, die beim allerersten Rückimport geholt wurden, tragen den EK von jenem Tag.
- Neu `GET bws/v1/purchase-orders?offset=&limit=`: Einkaufsbestellungen nur lesend, mit Positionen und Lieferant (bexio 3.0/purchase_orders). `raw=1` zeigt die erste Bestellung unverändert.
- Namensprüfung (Ivo 1.16.8): Bestehen beide Namen nur aus Allerwelts- und Zahlwörtern, gelten sie als gleich, wenn alle Wörter übereinstimmen («Hülsen .308 Win» = «HUELSEN 308 WIN»).

## 1.16.16

- Bestellungen immer nach bexio (Pascal 02.01.2027): «In Wartestellung» (Banküberweisung, Scheck, später Barzahlung bei Abholung) wird sofort als Auftrag übertragen, nicht erst ab «In Bearbeitung». In bexio und im Shop bleibt die Bestellung unbezahlt, bis die Zahlung eingeht; TWINT-Rechnung nur bei bezahlten TWINT-Bestellungen wie bisher. Beim Update wird «In Wartestellung» in den Einstellungen ergänzt und wartende Bestellungen der letzten 60 Tage ohne Auftrag werden nachgeholt. «Zahlung ausstehend» und «Fehlgeschlagen» (abgebrochene Zahlungen) bleiben bewusst aussen vor.
- Preise der Seriennummer-Kopien folgen dem Shop: nach jedem Produkt-Abgleich (auch bei Beginn und Ende einer Aktion, die WooCommerce als Speichern ausführt) erhalten alle Kopien den aktuellen Shop-Preis. Ausgenommen: Kopien mit eigenem Shop-Produkt (Kommission, Occasion), Artikelnummer auf -OCC, Produkt-Meta `_bws_copy_price_own=yes`, Option `bws_copy_price_keep` (Liste Artikelnummern), Filter `bws_copy_price_keep`.
- Barzahlung bei Abholung (`cod`, Pascal 02.01.2027): nicht abgeholte Bestellungen erscheinen nach der eingestellten Frist in der Sammelmail an den Shop. Keine Kundenmail mit Bankdaten.
- Ivo zu 1.16.16: Statusabgleich setzt nach bezahlter Rechnung immer «In Bearbeitung», auch bei Barzahlung (WooCommerce würde «cod» direkt abschliessen). Bestellungen «Dokumente fehlen» werden nie abgeschlossen (Filter `bws_no_complete_statuses`), auch kein Log-Eintrag mehr.
- Lagerimport: Ist das Shop-Produkt mit einem anderen vorhandenen bexio-Artikel verknüpft, zählt ein weiterer Artikel mit gleicher Nummer nicht (leeres Doppel, alte Doubletten). SKU mit «&amp;» findet auch den echten bexio-Code mit «&».
- Tests: Exit 1 bei Fehlern, TWINT-Testtabelle in MySQL-Syntax.
- Nächtlicher Preisabgleich im Lagerimport: Hauptartikel und Kopien werden mit dem Shop-Preis verglichen. Abweichungen (z. B. Preis direkt in bexio geändert) werden auf den Shop-Preis gesetzt und in der Tagesprüfung gemeldet (Option `bws_price_check`).

## 1.16.15

- SKU mit HTML-Zeichen (z. B. «&amp;amp;» statt «&amp;» nach einem Import) wird vor dem Abgleich dekodiert. Sonst legt der Sync ein leeres Doppel in bexio an (Brunox Lub&Cor 31.12.). Bestehende Produkte verknüpfen sich beim nächsten Speichern über 422 mit dem richtigen Artikel.
- Produktname ebenso dekodiert: bisher kam z. B. «B&amp;amp;T APC9 …» als Name nach bexio. Nach der Installation Produkte mit «&» im Namen einmal speichern.

- Tests: TWINT-Zuordnung mit wachsendem Fenster für die festen November-Testdaten (Test schlug ab 01.01. wegen des 60-Tage-Fensters fehl; Livebetrieb unverändert 60 Tage).

## 1.16.14 (Ivo zu 1.16.13)

- N1: Eine Waffe als Set-Teil (Seriennummer-Kategorie) gilt nie als «kein Lagerartikel». Sind alle Kopien verkauft, fällt das Set auf 0.
- N2: Set-Hinweise sind pro Produkt-ID gespeichert. Gelöschte, ausgeschlossene oder aufgelöste Sets werden beim Lagerimport und bei der Tagesprüfung entfernt.

## 1.16.13 (Ivo zu 1.16.12)

- R2: Menge nur nach Doppelpunkt, «×» oder Leerzeichen + «x»/«X» («SKU x2», «SKU:2»). SKUs wie «MX5» bleiben ganz.
- R1: Fehlt ein Set-Teil in bexio oder ist es kein Lagerartikel, erscheint ein Admin-Hinweis (WordPress-Dashboard) und ein Befund 10 in der Tagesprüfung (GET /bws/v1/health). Der Hinweis verschwindet beim nächsten Lagerimport, sobald das Set wieder berechnet werden kann.

## 1.16.12 (Ivo zu 1.16.11)

- M1: Set-Teile werden ohne Rücksicht auf Gross-/Kleinschreibung gefunden. Fehlt ein Teil als Lagerartikel in bexio, bleibt der Set-Bestand unverändert, mit Warnung im Log und Fehlerzählung (wie beim Bündel).
- M2: Setpreis wird in Rappen nach dem grössten Rest verteilt: keine negativen Positionen, Summe exakt, auch bei Teilen ohne Preis.
- M3: Menge auch mit grossem «X» («X2»).

## 1.16.11 (Konfigurator-Sets, Salome 30.12.)

- Neues Produktfeld `_bws_set_parts`, z. B. `SKU-A:1, SKU-B:2` (Trennzeichen Komma/Strichpunkt, Menge mit `:` oder `x`/`X`, ohne Menge = 1, Gross-/Kleinschreibung egal).
- Bestellung: die Set-Zeile wird in bexio in ihre Teile aufgelöst, jedes Teil als Artikelposition mit Text «aus Set: …». Der Setpreis wird im Verhältnis der Einzelpreise verteilt, die Summe ergibt genau den Setpreis. Waffen bekommen wie bei Einzelbestellungen die Kopie mit Seriennummer.
- Lagerimport: Bestand des Sets = so viele Sets, wie das knappste Teil hergibt.
- Ein Set wird nie als eigener bexio-Artikel angelegt. Fehlt ein Teil im Shop, geht es als freie Position mit Warnung (Tagesprüfung Befund 9).

## 1.16.10 (Ivo zu 1.16.9)

- purchase-orders: Lieferantenname nur innerhalb der Anfrage gemerkt (keine Transients, kein Leer-Cache nach Fehler). Zeitbudget 20 s je Anfrage, danach Teilergebnis mit `next_offset` und `complete=false`; Einzelabrufe mit höchstens 1 Wiederholung und 15 s Timeout; `limit` Standard 10, höchstens 25. `raw=1` ohne Bestellung = 404. Fehler mitten in der Seite: Teilergebnis mit `error`.
- stock ohne Tagesstand: auch dort die Spalten `article_group_id`, `article_group`.
