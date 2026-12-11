# Hinweise für Claude

## Wer das Projekt betreut
- Der Inhaber spricht Deutsch. Sprich ihn mit „du“ an.
- Er ist kein Entwickler. Erkläre einfach und Schritt für Schritt, ohne Fachbegriffe, oder erkläre sie kurz.
- Texte im CMS sind deutsch, freundlich und klar. Siehe bestehende Meldungen in `admin/views/`.

## Das Projekt
- Baustein CMS: schlankes CMS in reinem PHP (ab 8.0), ohne Composer und ohne Abhängigkeiten. Datenbank SQLite oder MySQL.
- `core/`: Kern, `admin/`: Verwaltung, `themes/`: Designs (Kind-Themes über `parent` in `theme.json`), `plugins/`: Erweiterungen.
- Die Anleitung für Nutzer steht in `README.md`. Halte sie aktuell, wenn sich etwas Sichtbares ändert.
- Neue Datenbank-Felder oder -Tabellen gehören in `core/migrate.php`.
- Updates werden vom Code der **alten** Version installiert (`install_update()` in `core/system.php`). Eine Änderung am Updater wirkt also erst beim übernächsten Update.

## Prüfen
- `php tools/tests.php`: automatische Tests (ohne Datenbank und Netzwerk)
- `php tools/build-release.php /tmp/probe`: prüft alle PHP-Dateien auf Syntaxfehler und baut eine Probe-ZIP
- Beides läuft auch auf GitHub bei jedem Pull Request (`.github/workflows/pruefen.yml`).

## Arbeitsweise
- Arbeite auf einem eigenen Branch und öffne einen Pull Request. Pushe nie direkt auf `main`: Ein Merge nach `main` kann eine neue Version an alle Websites verteilen.
- Lege nie selbst Tags oder Releases an. Das erledigt GitHub automatisch.
- `config.php`, `data/` und `uploads/` einer Installation gehören nie ins Repository.

## Neue Version veröffentlichen
1. Versionsnummer in `core/bootstrap.php` **und** `install.php` erhöhen (gleiche Nummer).
2. In `CHANGELOG.md` den Abschnitt „Nächste Version“ in `## X.Y.Z` umbenennen oder einen neuen Abschnitt `## X.Y.Z` oben anlegen. Der Text erscheint als Update-Hinweis auf jeder Website. Schreib ihn deshalb für Website-Betreiber, nicht für Entwickler.
3. Pull Request öffnen. Nach dem Merge baut `.github/workflows/veroeffentlichen.yml` die ZIP und veröffentlicht das Release `vX.Y.Z` mit den Neuerungen aus `CHANGELOG.md`.
- Eine Testversion bekommt einen Zusatz, z. B. `1.3.0-beta1`. Sie wird als „Pre-release“ veröffentlicht und nicht an die Websites verteilt.
- Ohne neue Versionsnummer wird nichts veröffentlicht. Kleine Änderungen können also gesammelt werden.

## Plugin-Updates
- Die offiziellen Plugins liegen im Repo unter `plugins/`, kommen aber **nicht** in die CMS-ZIP (`tools/build-release.php` lässt sie aus). Websites installieren sie über den Katalog unter *Plugins*.
- Verteilt werden sie so: `.github/workflows/plugins.yml` packt bei jeder Änderung an `plugins/` auf `main` alle Plugins, schreibt `plugins.json` und unterschreibt sie mit dem Secret `PLUGIN_SIGNING_KEY`. Alles liegt im Release `plugins` (Pre-release, damit das CMS-Release „Latest“ bleibt). Fasse dieses Release nicht von Hand an.
- Ein Plugin-Update wird nur verteilt, wenn du in `plugin.php` die Zeile `Version:` erhöhst. Braucht das Plugin dafür neue Funktionen aus dem Kern, setze `Requires CMS: X.Y.Z`.
- Websites prüfen die Unterschrift mit `CMS_PLUGIN_KEY` in `core/bootstrap.php` (Code: `core/plugin-updates.php`). Neuer Schlüssel: `php tools/plugin-key.php`.
- Der Autor in `plugin.php` muss gleich bleiben („Baustein CMS“), sonst wird das Plugin nicht aktualisiert.
- „Was ist neu“: `plugins/<name>/CHANGELOG.md`, Abschnitt `## <Version>`. Bild im Katalog: `plugins/<name>/icon.svg` (≤ 12 KB, kein Script).
- Seit 1.2.5 wird auch jede CMS-ZIP unterschrieben (`tools/sign.php` in `veroeffentlichen.yml`). Websites ab 1.2.5 lehnen Updates der offiziellen Quelle ohne gültige Unterschrift ab. Ohne Secret schlägt die Veröffentlichung fehl.

## Spendenlink (Box im Dashboard)
- Fester Link: `CMS_DONATE_URL` in `core/credit.php`. Leer = Box unsichtbar.
- Ohne neue Version ändern: im Text des neuesten Releases auf GitHub `<!-- spenden: https://… -->` ergänzen (oder `<!-- spenden: aus -->`). Websites übernehmen das bei der nächsten täglichen Update-Prüfung. Gilt nur für die offizielle Update-Quelle.
- Ein neues Release ohne diese Zeile fällt auf `CMS_DONATE_URL` zurück. Die Zeile also in den CHANGELOG-Abschnitt schreiben oder `CMS_DONATE_URL` aktuell halten.
