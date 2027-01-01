#!/usr/bin/env python3
"""Naechtlicher Katalog-Export fuer alle Teams (Viktor 01.01.2027).

Holt alle Produkte der Store API ueber das Pflicht-Skript live_abruf.py
(10 s Abstand, Abbruch beim ersten 5xx/429) und legt sie ab unter
/mnt/project-files/shop/katalog-export/katalog-JJJJ-MM-TT.json und katalog-aktuell.json.
Bei Abbruch bleibt katalog-aktuell.json unveraendert (kein halber Stand).
Aufruf: python3 -I instagram/shop/katalog_export.py
"""
import datetime, json, os, sys
sys.path.insert(0, "/mnt/project-files/it/live-abruf")
from live_abruf import Lauf, Abbruch

API = "https://armatum.ch/wp-json/wc/store/v1/products?per_page=100&page={}"
ZIEL = "/mnt/project-files/shop/katalog-export"


def main():
    os.makedirs(ZIEL, exist_ok=True)
    produkte, page, pages = [], 1, 1
    try:
        with Lauf(team="irene", zweck="Naechtlicher Katalog-Export") as lauf:
            while page <= pages:
                status, body = lauf.get(API.format(page), timeout=60)
                if status != 200:
                    raise Abbruch(f"Status {status} auf Seite {page}")
                daten = json.loads(body)
                produkte += daten
                pages = page + 1 if len(daten) == 100 else page
                page += 1
    except Abbruch as e:
        print("ABBRUCH:", e, file=sys.stderr)
        sys.exit(2)
    stand = {"erstellt": datetime.datetime.now().isoformat(timespec="seconds"),
             "seiten": page - 1, "anzahl": len(produkte), "produkte": produkte}
    tag = os.path.join(ZIEL, f"katalog-{datetime.date.today():%Y-%m-%d}.json")
    with open(tag, "w") as f:
        json.dump(stand, f, ensure_ascii=False)
    tmp = os.path.join(ZIEL, "katalog-aktuell.json.tmp")
    with open(tmp, "w") as f:
        json.dump(stand, f, ensure_ascii=False)
    os.replace(tmp, os.path.join(ZIEL, "katalog-aktuell.json"))
    print(f"Export fertig: {len(produkte)} Produkte, {page - 1} Seiten -> {tag}")


if __name__ == "__main__":
    main()
