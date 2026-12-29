# ECC (Auswahl)

Quelle: https://github.com/affaan-m/ecc, Commit `b5aa19e15c8fd370319ea22f8d1104d42aa0af34` (Version 2.2.3), MIT-Lizenz (siehe `LICENSE`). Übernommen am 29.12.2026.

## Installiert

Skills (`.claude/skills/`): `verification-loop`, `browser-qa`, `click-path-audit`, `e2e-testing`, `web-perimeter-owasp-2025-audit`, `metric-reconciliation`

Agenten (`.claude/agents/`): `php-reviewer`, `security-reviewer`, `silent-failure-hunter`

## Bewusst nicht installiert

- Hooks: laufen bei jedem Werkzeugaufruf, blockieren teils Befehle und Dateiänderungen, protokollieren Sitzungen lokal und starten teils zusätzliche Claude-Aufrufe.
- MCP-Server `chrome-devtools`: lädt Code per npx, Browser-Werkzeuge sind schon vorhanden.
- Übrige Skills, Agenten und Befehle: über 300 Beschreibungen würden die Armatum-Skills in der Auswahl verdrängen.

## Änderung gegenüber dem Original

In den drei Agenten ist das Wort «weapon» aus der Liste verbotener Inhalte entfernt, damit sie Code für den Waffenshop prüfen. Sonst unverändert.

## Regeln

Die Regeln des Projekts und `teams/organisation.md` gehen vor. Auf armatum.ch nur lesend prüfen, keine Testbestellungen.

## Entfernen

Die oben genannten Ordner und Dateien sowie `.claude/ecc/` löschen.
