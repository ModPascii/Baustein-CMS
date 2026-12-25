# Baustein CMS

Ein schlankes, kostenloses Content-Management-System zum Selbsthosten. Es funktioniert ähnlich wie WordPress, ist aber kleiner und schneller.

**Website:** https://baustein-cms.com
**Projektseite und Downloads:** https://github.com/ModPascii/baustein-cms (die neueste Version findest du unter *Releases*)

**Inhalte**
- **Seiten und Beiträge** (Blog) mit Entwürfen, Veröffentlichungsdatum und SEO-Beschreibung
- **Unterseiten:** Seiten lassen sich verschachteln, z. B. `/angebot/torten`. Brotkrumen-Navigation und der Block „Unterseiten“ kommen automatisch mit.
- **Kategorien und Schlagwörter** für Beiträge, jeweils mit eigener Übersichtsseite
- **Block-Editor** mit 19 Bausteinen: Überschrift, Text, Bild, Bild+Text, Button, Spalten, Hero, Vorteile, Galerie, Video, Zitat, FAQ, Neueste Beiträge, Unterseiten, Kontaktformular, Gespeicherter Abschnitt, Abstand, Trennlinie, HTML. Dazu kommen Blöcke aus Plugins.
- **Wiederverwendbare Abschnitte:** Einmal gebaut, auf vielen Seiten eingebunden. Eine Änderung wirkt überall.
- **Versionsverlauf:** Jede Speicherung wird gesichert. Du kannst Versionen vergleichen und eine ältere wiederherstellen.
- **Papierkorb:** Gelöschtes lässt sich 30 Tage lang zurückholen.
- **Live-Vorschau** direkt im Editor, Speichern mit `Strg + S`
- **Hinweise im Editor:** Rechts steht, was noch fehlt, z. B. ein Bild ohne Beschreibung oder ein zu langer Titel.
- **Mehrere Personen:** Öffnet jemand eine Seite, die gerade eine andere Person bearbeitet, steht oben „Anna bearbeitet diese Seite gerade“.
- **Startvorlagen** bei der Installation: Bäckerei oder Café, Handwerksbetrieb, Verein, Gaming oder Clan, allgemeine Beispielseiten oder leer

**Website**
- **Kontaktformular** mit Spamschutz ohne Captcha. Nachrichten kommen per E-Mail und landen zusätzlich unter „Nachrichten“.
- **Mediathek** mit Drag & Drop. Bilder werden automatisch in mehreren Größen und als WebP gespeichert. Jeder Besucher lädt nur die Größe, die er braucht.
- **Seiten-Cache:** Fertige Seiten werden zwischengespeichert und blitzschnell ausgeliefert.
- **Weiterleitungen:** Ändert sich eine Adresse, wird die alte automatisch weitergeleitet. Eigene Weiterleitungen sind ebenfalls möglich.
- **Menüs** für Hauptnavigation und Fußzeile
- **Design** ohne Programmieren: Theme, Akzentfarbe, Schriften, Button-Form, Logo, Favicon, Fußzeilentext und eigenes CSS
- **Suche, RSS-Feed, sitemap.xml, robots.txt** und ein Wartungsmodus

**Verwaltung**
- **Besucherstatistik ohne Cookies** und ohne Cookie-Banner
- **Backup per Klick** und **Updates mit einem Klick**: Das CMS meldet neue Versionen selbst (abschaltbar). Updates per ZIP-Datei gehen weiterhin.
- **Plugin-Katalog:** Offizielle Plugins wie Formulare, Termine oder Karte installierst du mit einem Klick. Sie bekommen eigene Updates, digital unterschrieben und vor der Installation geprüft.
- **Themes und Plugins als ZIP hochladen**
- **Benutzer** mit den Rollen *Administrator* und *Redakteur*
- **Zwei-Faktor-Anmeldung** mit jeder Authenticator-App
- **Heller oder dunkler Verwaltungsbereich**, auf Wunsch automatisch wie dein Gerät
- **Passwort vergessen?** Ein Link per E-Mail genügt.
- **Datenschutzfreundlich:** keine externen Schriften und keine Cookies für Besucher. YouTube- und Vimeo-Videos laden erst nach einem Klick.

---

## Voraussetzungen

| | |
|---|---|
| PHP | **8.0 oder neuer** |
| Datenbank | **SQLite** (Standard, keine Einrichtung nötig) **oder MySQL/MariaDB** |
| Webserver | Apache (mit `mod_rewrite`), nginx, LiteSpeed oder ein anderer Server mit PHP |
| Empfohlene PHP-Erweiterungen | `pdo_sqlite` oder `pdo_mysql`, `dom`, `fileinfo`, `gd`, `mbstring`, `zip`, `openssl` |

Fast jeder günstige Webhosting-Tarif erfüllt diese Anforderungen. Das Installationsprogramm prüft sie automatisch.
Ohne `zip` funktionieren Backups und ZIP-Uploads nicht. Ohne `gd` werden Bilder nicht verkleinert und keine WebP-Dateien erzeugt.

---

## Installation

1. **Hochladen:** Lade den gesamten Inhalt dieses Ordners per FTP (z. B. mit FileZilla) auf deinen Webspace. Das Ziel kann das Hauptverzeichnis sein oder ein Unterordner wie `/cms`.
   Wichtig: Die versteckte Datei `.htaccess` muss mit hochgeladen werden. In FileZilla blendest du sie über *Server → Anzeigen versteckter Dateien erzwingen* ein.
2. **Installieren:** Rufe im Browser `https://deine-domain.de/install.php` auf.
3. **Formular ausfüllen:** Gib den Namen der Website und einen Administrator-Zugang an. Trag deine E-Mail-Adresse ein: Dorthin gehen Kontaktanfragen und Links zum Zurücksetzen des Passworts. Wähle als Datenbank
   - **SQLite**, wenn du nichts weiter einrichten willst (empfohlen für kleine und mittlere Websites), oder
   - **MySQL/MariaDB**, wenn dein Hoster eine Datenbank bereitstellt. Die Zugangsdaten findest du im Kundenbereich deines Hosters.

   Unter **Womit soll deine Website starten?** wählst du eine Startvorlage: **Bäckerei oder Café**, **Handwerksbetrieb**, **Verein**, **Gaming oder Clan**, allgemeine **Beispielseiten** oder eine **leere Website**. Die Vorlagen legen passende Seiten mit Beispieltexten, Kontaktformular, Menü, Impressum und Datenschutz an und setzen eine passende Farbe. Alles lässt sich danach ändern oder löschen.
4. **Fertig:** Die Verwaltung erreichst du unter `https://deine-domain.de/admin/`.
5. **Plugins (optional):** Das Paket enthält keine Plugins. Unter **Plugin-Katalog** installierst du die, die du brauchst, mit einem Klick.
5. Lösche danach zur Sicherheit die Datei `install.php` vom Server. Solange `config.php` existiert, ist sie zwar ohnehin gesperrt. Spätere Updates spielen sie nicht wieder auf.

Falls das Installationsprogramm meldet, dass ein Ordner nicht beschreibbar ist: Setze im FTP-Programm die Rechte für den Hauptordner sowie für `uploads/` und `data/` auf `755`. Wenn das nicht reicht, versuche `775`.

**Erste Schritte nach der Installation:** Die Übersicht im Verwaltungsbereich zeigt eine kurze Liste. Am wichtigsten sind der E-Mail-Versand (siehe unten) und die Zwei-Faktor-Anmeldung für dein Konto.

### Schöne Adressen (ohne `index.php`)

- **Apache / LiteSpeed:** Das funktioniert automatisch über die mitgelieferte `.htaccess`. Liegt das CMS in einem Unterordner, trägt das Installationsprogramm den passenden `RewriteBase` selbst ein.
- **nginx:** Ergänze den `server`-Block um diese Regeln:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ~ ^/(core|data)/ { deny all; }
location ~ ^/(themes|plugins)/.*\.php$ { deny all; }
location ~ ^/uploads/.*\.(php\d?|phtml|phar)$ { deny all; }
location ~ (config\.php|\.sqlite|\.md)$ { deny all; }
```

Ohne diese Regeln läuft das CMS trotzdem. Die Adressen sehen dann aber so aus: `index.php?r=blog`. Der Seiten-Cache greift nur bei schönen Adressen.

---

## Bedienung in Kürze

| Bereich | Was du dort machst |
|---|---|
| **Übersicht** | Schnellzugriff, Besucher der letzten 14 Tage, zuletzt bearbeitete Inhalte, Hinweise |
| **Seiten** | Seiten anlegen und als Baum ordnen (Unterseiten), mehrere auf einmal veröffentlichen oder löschen, Papierkorb |
| **Beiträge** | Blog-Beiträge schreiben, Kategorien und Schlagwörter vergeben |
| **Abschnitte** | Wiederverwendbare Inhalte, die du in viele Seiten einbaust |
| **Mediathek** | Bilder und Dateien hochladen, Bilder zuschneiden und drehen, Alternativtexte pflegen |
| **Nachrichten** | Alles, was über Kontaktformulare geschickt wurde |
| **Statistik** | Seitenaufrufe, Besucher, beliebte Seiten und Herkunft |
| **Menüs** | Links für Kopf- und Fußzeile anlegen und sortieren |
| **Design** | Theme wählen oder als ZIP hochladen, Farben, Schriften, Logo, Social Media und eigenes CSS |
| **Plugins** | Installierte Plugins aktivieren, deaktivieren und aktualisieren, eigene als ZIP hochladen |
| **Plugin-Katalog** | Offizielle Plugins mit einem Klick installieren |
| **Benutzer** | Weitere Personen einladen (Administrator oder Redakteur) |
| **Einstellungen** | *Allgemein* (Startseite, Blog, Cache, Statistik), *E-Mail*, *E-Mail-Gestaltung* und *Weiterleitungen* (mit Liste „Seite nicht gefunden“) |
| **Backup & Update** | Backups erstellen und herunterladen, automatische Backups, Updates einspielen, Server-Infos |
| **Mein Profil** | Name, Passwort, Darstellung (hell/dunkel) und Zwei-Faktor-Anmeldung |

**Rollen:** *Redakteure* dürfen Seiten, Beiträge, Abschnitte, Kategorien, Medien und Menüs bearbeiten. Design, Plugins, Benutzer, Einstellungen, Nachrichten, Statistik sowie Backup & Update sind für sie gesperrt. Auch den Block „HTML“ dürfen nur Administratoren einfügen oder ändern.

---

## Die neuen Funktionen im Detail

### Kontaktformular und E-Mail-Versand

Füge auf einer Seite den Block **Kontaktformular** ein. Wahlweise fragt er Telefon und Betreff ab und holt die Zustimmung zur Datenschutzerklärung ein.

- **Spamschutz ohne Captcha:** Ein unsichtbares Feld fängt Bots ab. Wer das Formular in weniger als 3 Sekunden absendet, wird ebenfalls aussortiert. Pro Besucher sind höchstens 5 Nachrichten in 10 Minuten möglich.
- **Jede Nachricht wird gespeichert** und erscheint unter *Nachrichten*, auch wenn der E-Mail-Versand einmal nicht klappt.
- **E-Mail-Versand einrichten:** *Einstellungen → E-Mail*. Ohne weitere Angaben nutzt das CMS die PHP-Funktion `mail()` des Servers. Zuverlässiger ist **SMTP**: Trag dort Server, Port, Verschlüsselung, Benutzer und Passwort deines E-Mail-Postfachs ein. Die Werte findest du bei deinem E-Mail-Anbieter, meist Port 587 mit TLS oder Port 465 mit SSL. Mit „Speichern und Test-E-Mail senden“ prüfst du die Einstellungen sofort.
- Schlägt ein Versand fehl, zeigt die Übersicht einen Hinweis mit der Fehlermeldung an.

### E-Mail-Gestaltung

Unter *Einstellungen → E-Mail-Gestaltung* bestimmst du, wie die E-Mails deiner Website aussehen. Das gilt für alle E-Mails: Kontaktformular, Formulare, Newsletter, Terminbuchung, Passwort vergessen und mehr.

- **Aussehen:** Logo (das Logo aus *Design*, ein eigenes Bild oder nur der Name der Website), Farbe für Linie, Knöpfe und Links, Schrift und eine Fußzeile, z. B. mit Adresse oder Öffnungszeiten. Ein SVG-Logo zeigen viele E-Mail-Programme nicht an. Nimm dafür besser PNG oder JPG.
- **Texte:** Für jede E-Mail änderst du Betreff und Text. Wörter in geschweiften Klammern wie `{name}` oder `{link}` sind Platzhalter. Dort stehen beim Versand die echten Angaben. Ein Klick auf einen Platzhalter fügt ihn ein. „Standardtext“ holt den ursprünglichen Text zurück.
- **Vorschau und Test-E-Mail:** Rechts siehst du sofort, wie die E-Mail aussieht. „Test-E-Mail an mich“ schickt sie mit Beispielangaben an deine eigene Adresse.
- Ausgeschaltet („Gestaltete E-Mails verschicken“) gehen alle E-Mails als reiner Text hinaus. E-Mail-Programme ohne Gestaltung bekommen immer auch den reinen Text.
- Plugins können eigene E-Mails dort anmelden (Filter `mail_templates`, Beispiel in `core/mail-design.php`).

### Passwort vergessen

Auf der Anmeldeseite gibt es den Link **Passwort vergessen?**. Das CMS schickt einen Link an die E-Mail-Adresse des Kontos. Der Link ist eine Stunde gültig und funktioniert nur einmal. Dafür muss der E-Mail-Versand funktionieren.
Kommt keine E-Mail an, kann ein anderer Administrator das Passwort unter *Benutzer* neu setzen.

### Zwei-Faktor-Anmeldung

Unter **Mein Profil → Zwei-Faktor-Anmeldung** richtest du sie in einer Minute ein:

1. QR-Code mit einer Authenticator-App scannen, z. B. Google Authenticator, Microsoft Authenticator, Aegis, 2FAS oder Bitwarden.
2. Den 6-stelligen Code aus der App eintippen.
3. Die **8 Notfall-Codes** ausdrucken oder sicher speichern. Jeder Code funktioniert genau einmal, falls das Handy weg ist.

Hast du dich ausgesperrt, kann ein anderer Administrator sie unter *Benutzer → (Person bearbeiten) → Zwei-Faktor-Anmeldung ausschalten* abschalten.

### Hinweis „Erstellt mit Baustein CMS“

Ganz unten auf jeder Seite deiner Website steht in kleiner Schrift *Erstellt mit Baustein CMS · © 2026 Pascii*. Der Hinweis steht auch unten in der Verwaltung und auf der Anmeldeseite. „Baustein CMS“ führt zur Projektseite auf GitHub, „Pascii“ zum GitHub-Profil des Entwicklers.

- Er passt sich dem Design an: Er erscheint am Ende der Fußzeile und übernimmt deren Farben.
- Er gehört fest zu Baustein CMS. Du kannst ihn im Verwaltungsbereich nicht ändern oder ausblenden, auch nicht mit einem anderen Theme oder mit „Eigenem CSS“.
- Deinen eigenen Text in der Fußzeile (*Design → Fußzeile*) stellst du weiterhin selbst ein. Der Hinweis steht darunter.

### Social Media in der Fußzeile

Unter *Design → Social Media* trägst du deine Profile ein: Instagram, Facebook, WhatsApp, YouTube, TikTok, LinkedIn, Xing, X und Pinterest. Für jedes ausgefüllte Feld erscheint ein rundes Symbol in der Fußzeile deiner Website. Ein Klick darauf öffnet dein Profil in einem neuen Tab.

- Du kannst die ganze Adresse eintragen (`https://www.instagram.com/baeckerei.sonne`), sie ohne `https://` schreiben oder nur `@name`.
- Bei WhatsApp reicht deine Handynummer, z. B. `0170 1234567`. Ohne Ländervorwahl wird Deutschland (+49) angenommen. Für Österreich schreibst du `+43 …`, für die Schweiz `+41 …`.
- Leere Felder erscheinen nicht. Ist kein Feld ausgefüllt, bleibt die Fußzeile wie bisher.
- Alle mitgelieferten Themes zeigen die Symbole. Sie übernehmen die Farben der Fußzeile.

### Dunkle Darstellung

Oben rechts im Verwaltungsbereich schaltet das **Mond-Symbol** auf dunkel um, die **Sonne** wieder auf hell. Die Wahl gilt nur für dich und wird gespeichert, auch für die Anmeldeseite.

Unter **Mein Profil → Darstellung der Verwaltung** gibt es zusätzlich **Wie mein Gerät**: Dann folgt die Verwaltung der Einstellung deines Computers oder Handys, zum Beispiel abends automatisch dunkel.

Deine Website ändert sich dadurch nicht. Auch die **Vorschau im Editor** zeigt die Seite weiterhin genau so, wie Besucher sie sehen. Bilder behalten im Editor und in der Mediathek ihren hellen Hintergrund, damit dunkle Logos gut sichtbar bleiben.

### Unterseiten

Wähle im Editor rechts unter **Übergeordnete Seite** eine andere Seite aus. Die Adresse wird dann z. B. zu `/angebot/torten`. Ändert sich eine Adresse, legt das CMS automatisch eine Weiterleitung von der alten Adresse an, auch für alle Unterseiten.
Der Block **Unterseiten** zeigt die Unterseiten einer Seite als Karten oder Liste.

### Kategorien und Schlagwörter

Beim Bearbeiten eines Beitrags wählst du rechts Kategorien aus oder legst neue an. Schlagwörter trägst du mit Komma getrennt ein. Verwalten kannst du beides unter *Beiträge → Kategorien & Schlagwörter*.
Die Übersichtsseiten haben die Adressen `/blog/kategorie/name` und `/blog/schlagwort/name`.

### Wiederverwendbare Abschnitte

Ein Abschnitt ist eine Gruppe von Blöcken, die du auf vielen Seiten einbaust, z. B. Öffnungszeiten oder einen Aufruf zur Kontaktaufnahme.

- **Neu anlegen:** im Editor bei einem Block auf ☆ klicken („Als wiederverwendbaren Abschnitt speichern“) oder unter *Abschnitte → Neuer Abschnitt*.
- **Einbauen:** Block **Gespeicherter Abschnitt** einfügen und den Abschnitt auswählen.
- **Einzeln anpassen:** Mit „Hier lösen“ werden die Blöcke auf dieser einen Seite zu normalen Blöcken. Der Abschnitt selbst bleibt unverändert.

### Hinweise im Editor

Rechts im Editor steht unter **Hinweise**, was du noch verbessern kannst. Die Liste aktualisiert sich beim Schreiben. Ein Klick auf „Zeigen“ springt zur passenden Stelle.

- Ein Bild hat keine Beschreibung (Alternativtext). Die Beschreibung hilft blinden Menschen und bei Google. Trägst du sie in der Mediathek nach, übernehmen alle Seiten sie automatisch, in denen das Bild noch keine Beschreibung hat.
- Der Titel fehlt oder ist länger als etwa 60 Zeichen (Google schneidet ihn dann ab).
- Die Beschreibung für Suchmaschinen fehlt oder ist länger als etwa 160 Zeichen.
- Ein Button hat keinen Link, eine Überschrift oder ein Textblock ist leer, ein Beitrag hat kein Beitragsbild.

Es sind nur Tipps. Speichern geht immer.

### Mehrere Personen bearbeiten gleichzeitig

Öffnet jemand eine Seite, einen Beitrag oder einen Abschnitt, den gerade eine andere Person im Editor offen hat, steht oben ein Hinweis wie **„Anna bearbeitet diese Seite gerade“**. Der Hinweis aktualisiert sich alle 30 Sekunden und verschwindet, wenn Anna den Editor schließt.

Speichert die andere Person, während du noch arbeitest, erscheint zusätzlich ein Hinweis mit dem Knopf **Neu laden**. Speicherst du trotzdem, gilt deine Fassung. Die Fassung der anderen Person findest du dann unter **Versionen**.

### Versionsverlauf

Jede Speicherung einer Seite oder eines Beitrags wird als Version gesichert, die letzten 30 pro Inhalt. Unter **Versionen** siehst du, was sich geändert hat, und kannst eine Vorschau öffnen. Ein Klick auf „Wiederherstellen“ holt eine ältere Version zurück. Der bisherige Stand bleibt als Version erhalten, du verlierst also nichts.

### Papierkorb

Gelöschte Seiten und Beiträge landen zuerst im Papierkorb. Dort kannst du sie wiederherstellen; sie kommen dann als Entwurf zurück. Nach **30 Tagen** werden sie endgültig gelöscht. Du kannst den Papierkorb auch vorher leeren.

### Mehrere Seiten auf einmal bearbeiten

In den Listen unter *Seiten*, *Beiträge* und *Abschnitte* hat jede Zeile vorne ein Kästchen. Hake die gewünschten Einträge an (das Kästchen oben in der Kopfzeile wählt alle aus), wähle über der Liste aus, was passieren soll, und klicke auf **Anwenden**:

- **Veröffentlichen** oder **Zum Entwurf machen** (dann ist der Eintrag für Besucher nicht mehr sichtbar)
- **In den Papierkorb**
- Im Papierkorb: **Wiederherstellen** oder **Endgültig löschen** (mit Sicherheitsabfrage)

### Weiterleitungen

*Einstellungen → Weiterleitungen* zeigt alle Weiterleitungen und wie oft sie benutzt wurden.

- **Automatisch:** wenn du die Adresse einer Seite, eines Beitrags oder einer Kategorie änderst oder eine Seite verschiebst
- **Von Hand:** z. B. von alten Adressen nach einem Umzug von WordPress (`/2019/05/mein-artikel` → `/blog/mein-artikel`) oder auf eine externe Seite
- Wahlweise **301** (dauerhaft, für Suchmaschinen) oder **302** (vorübergehend)

**Seite nicht gefunden:** Darunter steht eine Liste der Adressen, die Besucher aufgerufen haben, die es auf deiner Website aber nicht gibt, z. B. alte Links oder Tippfehler. Du siehst, wie oft und wann zuletzt das passiert ist und von welcher Seite der Link kam.

- Neben jeder Adresse schlägt das CMS eine passende Seite vor. Ein Klick auf **Weiterleiten** legt die Weiterleitung an, und die Adresse verschwindet aus der Liste. Du kannst das Ziel vorher ändern.
- **Entfernen** nimmt eine Adresse aus der Liste, **Liste leeren** alle.
- Typische Anfragen von Angreifern (z. B. nach `wp-login.php` oder `.env`) werden nicht gezählt, ebenso Bots. Ausnahme sind große Suchmaschinen wie Google und Bing, weil sie oft noch alte Links aufrufen. Einträge, die 90 Tage nicht mehr aufgerufen wurden, verschwinden von selbst. Es werden höchstens 300 Adressen gemerkt.

### Bilder in mehreren Größen und WebP

Beim Hochladen erzeugt das CMS automatisch kleinere Fassungen jedes Bildes, sofern der Server WebP unterstützt, auch als WebP. Der Browser lädt dann nur die Größe, die er wirklich braucht. Gerade auf dem Handy ist das deutlich schneller.
Für Bilder, die schon vor dem Update hochgeladen wurden, gibt es in der *Mediathek* den Knopf **Bildgrößen für alle Bilder neu erzeugen**.

### Bilder zuschneiden und drehen

Klicke in der *Mediathek* (auch im Fenster „Bild auswählen“ beim Bearbeiten einer Seite) auf ein Bild und dann auf **Zuschneiden & drehen**.

- **Links drehen** und **Rechts drehen** drehen um 90°, **Spiegeln** tauscht links und rechts.
- Den hellen Rahmen ziehst du an den Ecken und Kanten auf den gewünschten Ausschnitt. Mit der Maus in der Mitte (oder den Pfeiltasten) verschiebst du ihn.
- Unter **Format** gibst du ein festes Seitenverhältnis vor, z. B. **1:1** für ein quadratisches Bild oder **16:9** für ein breites Titelbild.
- **Speichern** ändert das Bild selbst. Es erscheint sofort überall bearbeitet, wo es schon verwendet wird.
- **Als Kopie speichern** legt ein neues Bild an (Name mit „-bearbeitet“) und lässt das Original unverändert.

Das funktioniert mit JPG, PNG und WebP. Der Server braucht dafür die PHP-Erweiterungen GD und (für JPG) EXIF. Die haben fast alle Webhoster. Fehlt eine, erscheint der Knopf nicht.

### Seiten-Cache

Ist der Cache eingeschaltet (*Einstellungen → Allgemein*), wird jede Seite beim ersten Aufruf als fertige HTML-Datei in `data/cache/` gespeichert. Danach liefert der Server sie ohne Datenbankabfrage aus.

- Der Cache wird automatisch geleert, sobald du im Verwaltungsbereich etwas speicherst.
- Angemeldete Benutzer, Formulare, Suchergebnisse und Adressen mit `?` werden nie zwischengespeichert.
- Die Lebensdauer stellst du in Stunden ein. „Jetzt leeren“ löscht den Cache sofort.
- Ob eine Seite aus dem Cache kam, verrät der HTTP-Header `X-Cache: HIT`.

### Besucherstatistik ohne Cookies

Die Statistik zählt Seitenaufrufe, Besucher, die beliebtesten Seiten und woher die Besucher kommen.

- **Keine Cookies, kein Banner nötig:** Besucher werden über eine Prüfsumme aus IP-Adresse, Browser und einem täglich wechselnden Geheimwert gezählt. Die IP-Adresse selbst wird nie gespeichert, und am nächsten Tag lässt sich niemand wiedererkennen.
- Bots, Suchmaschinen und angemeldete Benutzer werden nicht mitgezählt.
- Gespeichert werden nur Tagessummen. Nach 400 Tagen werden alte Daten gelöscht.
- Abschalten kannst du sie unter *Einstellungen → Allgemein*.

Bei aktivem Seiten-Cache zählt die Statistik trotzdem mit.

### Backup per Klick

*Backup & Update → Backup jetzt erstellen* packt alles Wichtige in eine ZIP-Datei: Datenbank, `config.php`, `.htaccess`, Themes, Plugins und auf Wunsch die hochgeladenen Dateien. Die Datei lädst du direkt herunter. Auf dem Server bleiben die letzten 5 Backups in `data/backups/` liegen, geschützt vor Zugriff von außen.
Die Übersicht erinnert dich, wenn das letzte Backup länger als 30 Tage her ist.

**Wiederherstellen:**
1. Baustein CMS in derselben oder einer neueren Version hochladen, aber **nicht** installieren.
2. Den Inhalt der Backup-ZIP darüber kopieren (`config.php`, `data/`, `uploads/`, `themes/`, `plugins/`).
3. Bei MySQL zusätzlich die Datei `datenbank.sql` mit phpMyAdmin (Reiter „Importieren“) in die Datenbank aus `config.php` einspielen. Bei SQLite ist nichts weiter zu tun.

Eine Anleitung liegt auch als `BACKUP-LIESMICH.txt` in jedem Backup.

### Automatische Backups

Unter *Backup & Update → Automatische Backups* legst du fest, wie oft das CMS von selbst ein Backup anlegt: **täglich**, **wöchentlich** (voreingestellt), **monatlich** oder **nie**. Mit dem Häkchen „Mit Bildern und Dateien“ kommen auch die hochgeladenen Dateien hinein.

- Das Backup entsteht im Hintergrund, wenn jemand die Website oder die Verwaltung aufruft. Niemand muss darauf warten.
- Die letzten 3 automatischen Backups bleiben in `data/backups/` liegen, ältere werden gelöscht. Sie sind in der Liste mit „automatisch“ markiert. Deine Backups per Klick (die letzten 5) zählen getrennt.
- Ist auf dem Server zu wenig Platz, wird kein Backup angelegt. Das CMS versucht es nach 6 Stunden noch einmal, und unter *Backup & Update* erscheint ein Hinweis.
- Ein automatisches Backup liegt nur auf deinem Server. Lade ab und zu eines herunter und bewahre es woanders auf, z. B. auf deinem Computer.

### Updates

**Mit einem Klick:** Öffnet ein Administrator die Übersicht, fragt das CMS höchstens einmal am Tag nach, ob es eine neue Version gibt. Gibt es eine, steht in der Übersicht ein Hinweis, und *Backup & Update* zeigt, was neu ist. Ein Klick auf „Jetzt aktualisieren“ lädt das Update herunter, vergleicht die Prüfsumme und installiert es. Mit „Jetzt nach Updates suchen“ fragst du sofort nach.

**Per ZIP-Datei:** Unter *Backup & Update* die ZIP-Datei der neuen Version auswählen und auf „Update installieren“ klicken.

In beiden Fällen gilt: Das CMS

1. legt vorher automatisch eine Sicherung der Programmdateien an (`data/backups/vor-update-….zip`),
2. ersetzt `admin/`, `assets/`, `core/`, `index.php` und die mitgelieferten Themes (Plugins sind nicht mehr im Paket, sie bekommen eigene Updates, siehe unten),
3. lässt `config.php`, `data/`, `uploads/`, eigene Themes und Plugins unverändert (eine gelöschte `install.php` bleibt gelöscht),
4. passt die Datenbank beim nächsten Aufruf automatisch an.

**Sicherheit:** Seit Version 1.2.5 ist jede offizielle Version digital unterschrieben. Ein Update mit „Jetzt aktualisieren“ wird nur installiert, wenn die Unterschrift stimmt (dafür braucht der Server die PHP-Erweiterung `sodium`). Eine ZIP-Datei, die du selbst hochlädst, prüft das CMS nicht. Lade Updates deshalb nur von der offiziellen Projektseite herunter.

**Datenschutz:** Bei der Suche erfährt die Update-Quelle nur die Adresse deines Servers und die installierte Versionsnummer. Daten deiner Besucher oder Inhalte werden nicht übertragen. Die automatische Suche schaltest du unter *Backup & Update → Einstellungen* ab. Dann fragt das CMS nur noch, wenn du auf „Jetzt nach Updates suchen“ klickst.

**Baustein CMS unterstützen:** Unten in der Übersicht steht für Administratoren eine kleine Box mit einem Spendenlink. Mit „Ausblenden“ verschwindet sie für die ganze Website, ein kleiner Link „Unterstützen“ bleibt bei den Angaben zur Version. Der Link kommt mit der Update-Info der offiziellen Quelle, es wird dafür nichts zusätzlich übertragen.

**Andere Update-Quelle:** Unter *Backup & Update → Einstellungen → Andere Update-Quelle verwenden* kannst du statt der offiziellen Quelle eine andere eintragen (nur HTTPS, auch Weiterleitungen müssen auf HTTPS zeigen):

- die Adresse eines Projekts auf **GitHub** oder **Codeberg**, z. B. `https://github.com/name/projekt`. Verwendet wird die neueste Veröffentlichung (Release) und die daran angehängte ZIP-Datei. Als „Pre-release“ markierte Veröffentlichungen werden übersprungen.
- oder eine eigene Adresse, die eine JSON-Datei liefert (`sha256` ist optional):

```json
{ "version": "1.3.0", "url": "https://example.com/baustein-cms-1.3.0.zip", "notes": "Was neu ist", "sha256": "…" }
```

### Plugin-Updates

Die offiziellen Plugins kommen nicht mit dem CMS-Paket. Du installierst sie unter *Plugin-Katalog* mit einem Klick (danach sind sie ausgeschaltet, bis du sie aktivierst). Sie bekommen eigene Updates, auch zwischen zwei CMS-Versionen. Einmal am Tag (zusammen mit der Suche nach CMS-Updates) fragt das CMS nach, ob es für deine installierten Plugins neuere Versionen gibt. Gibt es welche, steht in der Übersicht ein Hinweis, und unter *Plugins* erscheint beim jeweiligen Plugin der Knopf „Aktualisieren“. Mit „Jetzt suchen“ fragst du sofort nach.

- Ein aktives Plugin bleibt nach dem Update aktiv, seine Einstellungen bleiben erhalten.
- Beim Update steht dabei, was neu ist. Vorher sichert das CMS die bisherige Version (die letzten 3 pro Plugin in `data/plugin-backups/`). Mit „Zurück zu v…“ unter *Plugins* gehst du zur gesicherten Version zurück.
- Aktualisiert werden nur Plugins, die schon installiert sind. Eigene Plugins bleiben unberührt, auch wenn sie gleich heißen, denn der Autor muss übereinstimmen.
- **Sicherheit:** Die Liste der Plugin-Updates ist digital unterschrieben. Das CMS prüft die Unterschrift und die Prüfsumme jeder Datei, bevor es etwas installiert. Dafür braucht der Server die PHP-Erweiterung `sodium`, die bei PHP 8 fast immer dabei ist. Fehlt sie, steht unter *Plugins* ein Hinweis, und Plugins aktualisierst du per ZIP-Datei.
- Katalog und Plugin-Updates kommen von GitHub ([Release „plugins“](https://github.com/ModPascii/baustein-cms/releases/tag/plugins)). Dabei erfährt GitHub nur die Adresse deines Servers und die CMS-Version. Dort kannst du jedes Plugin auch als ZIP herunterladen und unter *Plugins* hochladen, z. B. wenn dein Server keine Verbindung nach außen aufbauen darf.
- Plugins, die schon auf deiner Website liegen, bleiben bei einem CMS-Update erhalten. Bis Version 1.2.3 kamen die Plugins mit dem CMS-Paket mit.

**Von Hand** geht es natürlich weiterhin: `admin/`, `assets/`, `core/`, `index.php` und `themes/standard/` per FTP ersetzen. Die Datenbank wird beim nächsten Aufruf automatisch aktualisiert.

### Themes und Plugins als ZIP hochladen

Unter *Design* bzw. *Plugins* kannst du eine ZIP-Datei hochladen. Ein Theme braucht eine `theme.json`, ein Plugin eine `plugin.php`. Liegt alles in einem Unterordner der ZIP, ist das auch in Ordnung. Mit „Vorhandene Version ersetzen“ aktualisierst du ein bereits installiertes Theme oder Plugin. Nicht aktive Themes und Plugins lassen sich dort auch löschen.

**Sicherheitsschalter:** Wer Datei-Änderungen über die Verwaltung grundsätzlich verbieten will (Uploads von Themes und Plugins, Löschen, Updates), trägt in `config.php` diese Zeile ein:

```php
define('DISALLOW_FILE_MODS', true);
```

---

## Ordnerstruktur

```
admin/        Verwaltungsbereich (Seiten, Editor, Mediathek …)
assets/       CSS und JavaScript der Blöcke für die Website
core/         Kern des CMS (Datenbank, Blöcke, Themes, Sicherheit) – nicht öffentlich
data/         SQLite-Datenbank, Cache (cache/) und Backups (backups/) – nicht öffentlich
plugins/      Erweiterungen, ein Ordner pro Plugin
themes/       Designs, ein Ordner pro Theme
uploads/      Hochgeladene Dateien (nach Jahr/Monat sortiert)
config.php    Wird bei der Installation erstellt (Datenbank-Zugang)
index.php     Liefert alle Seiten der Website aus
install.php   Installationsprogramm
```

---

## Mitgelieferte Themes

Du wechselst das Design unter **Design → Aktivieren**. Akzentfarbe, Schriften, Buttonform und Kopfzeile stellst du darunter bei **Anpassen** ein. Diese Einstellungen gelten für jedes Theme.

| Theme | Aussehen |
|---|---|
| **Standard** | Hell, klar und modern. Passt für fast jede Website. |
| **Nacht** | Dunkles Design mit leuchtenden Akzenten. |
| **Glas** | Liquid Glass im Apple-Stil: Das Menü schwebt als Glas-Kapsel über der Seite. Karten, Abschnitte mit Hintergrund und die Fußzeile sind durchscheinendes Glas über einem weichen Farbverlauf in deiner Akzentfarbe. Mit der Maus wandert ein Lichtreflex über das Glas. |
| **Glas Dunkel** | Wie „Glas“, aber als dunkles Rauchglas über leuchtenden Farben. Braucht das Theme „Glas“. |
| **Kontur** | Kräftige schwarze Linien und harte Schatten. Buttons „rasten ein“, wenn man daraufklickt. Für Werkstätten, Cafés, Agenturen. |
| **Fjord** | Ruhig und hell in Grün-Grau, ohne Schatten, mit sanft geschwungenen Ecken. Für Praxen, Beratung und Coaching. Solange bei *Anpassen* die Systemschrift eingestellt ist, nutzt Fjord eine freundliche Humanist-Schrift. |

**Gut zu wissen:**

- **Glas** wirkt am schönsten mit Bildern und Abschnitten mit Hintergrund („Hell“, „Dunkel“, „Akzentfarbe“). Diese Abschnitte werden zu schwebenden Glasflächen. Ein Hero-Block ganz oben liegt randlos unter der Glas-Kapsel.
- Wer in seinem Betriebssystem „Transparenz reduzieren“ eingestellt hat, sieht beim Glas-Theme feste statt durchscheinende Flächen.
- Bei einer Installation ohne diese Themes lädst du die ZIP-Datei unter **Design** hoch. Für **Glas Dunkel** lädst du vorher **Glas** hoch. Beim nächsten Update per ZIP kommen die mitgelieferten Themes auch automatisch dazu.

---

## Eigenes Theme erstellen

Ein Theme ist ein Ordner unter `themes/` mit mindestens einer `theme.json`:

```json
{
  "name": "Mein Theme",
  "description": "Kurze Beschreibung für die Design-Seite",
  "author": "Dein Name",
  "version": "1.0",
  "parent": "standard",
  "preview": ["#ffffff", "#1f2937", "#e11d48"]
}
```

- `parent` bedeutet: Alles, was dein Theme nicht selbst mitbringt, kommt vom Eltern-Theme. Am einfachsten startest du mit einer eigenen `style.css`, wie im Beispiel-Theme `themes/nacht/`. Ein Eltern-Theme kann selbst wieder ein Eltern-Theme haben: `themes/glas-dunkel/` baut auf `glas` auf, das auf `standard` aufbaut. Ein Beispiel für `functions.php` findest du in `themes/fjord/`.
- `preview` legt die drei Farben fest, die auf der Design-Seite angezeigt werden (Hintergrund, Text, Akzent).

**Mögliche Dateien** (alle optional):

| Datei | Zweck |
|---|---|
| `style.css` | Wird *nach* dem CSS des Eltern-Themes geladen |
| `script.js` | Eigenes JavaScript |
| `functions.php` | PHP-Code, der bei jedem Aufruf geladen wird (Hooks, eigene Blöcke) |
| `layout.php` | Grundgerüst mit Kopfzeile, `$content` und Fußzeile |
| `page.php`, `post.php` | Einzelne Seite bzw. einzelner Beitrag (`$post`, fertiger Inhalt in `$blocks_html`, bei Seiten außerdem `$breadcrumbs`) |
| `blog.php`, `search.php` | Beitragsübersicht und Suche. `blog.php` zeigt auch Kategorien und Schlagwörter (`$term`, `$description`). |
| `404.php`, `maintenance.php` | Fehlerseite und Wartungsmodus |

**CSS-Variablen** aus den Design-Einstellungen: `--accent`, `--accent-contrast`, `--font-body`, `--font-heading`, `--btn-radius`, `--radius`. Das Standard-Theme definiert außerdem `--bg`, `--surface`, `--text`, `--muted`, `--border` und weitere Variablen. Ein dunkles Theme muss deshalb oft nur diese Werte überschreiben.

**Hinweis auf Baustein CMS:** Der Kern setzt *Erstellt mit Baustein CMS · © Pascii* automatisch in jede Seite ein: ans Ende von `<footer class="site-footer">`, ohne eine solche Fußzeile direkt vor `</body>`. Dein Theme muss dafür nichts tun und kann den Hinweis nicht entfernen.

**Social Media:** `social_links_html()` gibt die Symbole aus *Design → Social Media* als Liste aus (`<ul class="social-links">`), leer, wenn nichts eingetragen ist. Das Standard-Theme zeigt sie in der Fußzeile. Ein Theme mit eigener `layout.php` muss den Aufruf selbst einbauen. Einzelne Symbole bekommst du mit `social_icon('instagram')`, die eingetragenen Adressen mit `social_links()`.

**Nützliche Funktionen in Templates:** `head()`, `admin_bar()`, `footer_scripts()`, `nav_menu('main')`, `site_name()`, `site_logo_html()`, `url('pfad')`, `responsive_img($bild, $alt, $sizes)`, `post_terms_html($postId)`, `social_links_html()` und `e($text)` (sicher ausgeben).

---

## Offizielle Plugins

Diese Plugins installierst du unter **Plugin-Katalog** mit einem Klick und aktivierst sie dann. Ihre Blöcke findest du anschließend im Editor unter **Erweiterungen**.

| Plugin | Was es macht |
|---|---|
| **Ankündigung** | Hinweisleiste oben auf jeder Seite, z. B. für Aktionen oder geänderte Öffnungszeiten. |
| **Tabelle** | Tabellen ohne HTML: Zeilen eintippen (Spalten mit `\|` trennen) oder direkt aus Excel bzw. Google Tabellen einfügen. Zahlen werden automatisch rechtsbündig ausgerichtet. |
| **Preistabelle** | Pakete oder Tarife nebeneinander, mit Preis, Leistungsliste, Button und hervorgehobener Empfehlung. Eine Leistung mit `-` davor erscheint durchgestrichen als „nicht enthalten“. |
| **Kundenstimmen** | Bewertungen mit Sternen, Name und Foto (oder Initialen). Auf Wunsch mit Durchschnitt. |
| **Öffnungszeiten** | Wochenplan mit „Jetzt geöffnet / geschlossen“, Markierung für heute und abweichenden Tagen (Feiertage, Urlaub). Der Status wird im Browser berechnet und stimmt deshalb auch bei zwischengespeicherten Seiten. |
| **Karte** | Standort auf einer OpenStreetMap-Karte, ohne API-Schlüssel. Die Karte lädt erst nach einem Klick, damit vorher keine Daten an OpenStreetMap gehen. Adressen werden einmalig über OpenStreetMap gesucht und gespeichert. Alternativ funktioniert auch ein Link aus Google Maps oder OpenStreetMap. |
| **Formular-Baukasten** | Block „Formular“ mit frei wählbaren Feldern (Text, E-Mail, Telefon, Zahl, Datum, Auswahlliste, Ankreuzen, Datei-Upload, Zwischenüberschrift …), z. B. für Anmeldungen oder Bestellungen. Auf Wunsch mit Höchstzahl an Plätzen („ausgebucht“). Einträge erscheinen unter **Nachrichten** und unter **Formulare**, dort auch als Excel-Liste (CSV). Hochgeladene Dateien liegen geschützt in `data/formulare/` und lassen sich nur nach Anmeldung herunterladen. |
| **Tabs & Slider** | Block „Reiter“: Inhalte in Tabs, jeder Tab kann beliebige Blöcke enthalten (ohne JavaScript werden alle Inhalte untereinander gezeigt). Block „Slider“: Bilder mit Titel, Text und Button zum Durchblättern, auf Wunsch automatisch – per Tastatur bedienbar und mit Pause-Knopf. |
| **Termine** | Veranstaltungen unter **Termine** pflegen und mit dem Block „Termine“ als Liste, Karten oder kompakt zeigen (auf Wunsch nach Stichwort gefiltert). Vergangene Termine verschwinden automatisch. Besucher können einzelne Termine oder alle als Kalender-Abo (`/termine.ics`) übernehmen. |
| **Geschützter Bereich** | Einzelne Seiten (auf Wunsch mit Unterseiten) mit einem gemeinsamen Passwort schützen oder nur für Mitglieder mit eigenem Zugang freigeben. Geschützte Inhalte erscheinen nicht in der Suche, der Sitemap oder im Seiten-Cache. Mitglieder legst du unter **Geschützter Bereich → Mitglieder** an. |
| **Kommentare** | Kommentare unter Blog-Beiträgen, mit Freigabe durch dich, Spam-Schutz ohne Captcha, E-Mail-Benachrichtigung und Antworten direkt aus der Verwaltung. |
| **WordPress-Import** | Übernimmt Seiten, Beiträge, Bilder, Kategorien, Schlagwörter und Kommentare aus einer WordPress-Exportdatei (*Werkzeuge → Daten exportieren*) und wandelt die Inhalte in Blöcke um. Legt Weiterleitungen von den alten Adressen an. Mehrfaches Importieren erzeugt nichts doppelt. Seiten-Baukästen wie Elementor oder Divi werden nur teilweise übernommen. |
| **Speisekarte** | Block „Speisekarte“: Gerichte oder Produkte in Kategorien mit Preis, Beschreibung, Allergenen, Kennzeichnung (vegetarisch, vegan, scharf) und Sprungleiste. |
| **Online-Terminbuchung** | Kunden buchen Termine direkt auf deiner Website: Leistung wählen, freien Tag und freie Uhrzeit aussuchen. Mit deinen Öffnungszeiten, Bestätigung per E-Mail, Erinnerung am Vortag, Absage-Link und Kalender-Abo. |
| **Newsletter** | Block „Newsletter-Anmeldung“ mit Bestätigung per E-Mail (Double-Opt-in). Rundschreiben schreibst du in der Verwaltung und verschickst sie an alle Abonnenten, mit Abmelde-Link in jeder E-Mail. |
| **Forum** | Eigenes Forum unter `/forum`: Besucher registrieren sich mit E-Mail-Bestätigung, starten Themen und antworten. Mit Bereichen, Benachrichtigung bei Antworten, „Gefällt mir“, Suche, Profilen, Melde-Funktion und Moderation. |
| **Gaming** | Für Clans und Spielserver. Block „Server-Status“: online oder offline, Spielerzahl, Karte, Version und „IP kopieren“ für Minecraft (Java und Bedrock), FiveM, RedM und Steam-Spiele wie Counter-Strike 2, Rust und ARK. Dazu die Blöcke „Discord“ (wie viele online sind, Knopf zum Beitreten), „Clan / Team“ (Rang, Spiel, Rolle, Links) und „Twitch & YouTube live“ (wer gerade auf Twitch oder YouTube live ist). Sperrt dein Webhoster direkte Abfragen, springt für Minecraft mcstatus.io ein und für Steam-Spiele Steam selbst (mit kostenlosem Schlüssel). |
| **Bewerbungen** | Offene Stellen mit eigenen Fragen, z. B. für Moderatoren oder neue Mitglieder. Bewerbungen nimmst du in der Verwaltung an oder lehnst sie ab. Bewerber bekommen eine E-Mail und sehen den Stand über einen persönlichen Link. Auf Wunsch werden alte Bewerbungen automatisch gelöscht. |
| **Turniere** | Turniere unter `/turniere`: Spieler oder Teams melden sich selbst an, mit Warteliste. Turnierbaum (K.-o.) oder Tabelle (jeder gegen jeden) entstehen mit einem Klick, Sieger rücken automatisch vor. Block „Matches“ für die nächsten Spiele und Ergebnisse deines Clans. |

---

## Eigenes Plugin schreiben

Lege einen Ordner unter `plugins/` an, z. B. `plugins/mein-plugin/`, und darin eine Datei `plugin.php`:

```php
<?php
/**
 * Plugin Name: Mein Plugin
 * Description: Was das Plugin macht
 * Version: 1.0
 * Author: Dein Name
 */
defined('CMS') or exit;

// Etwas in den <head> jeder Seite schreiben
add_action('head', function () {
    echo '<meta name="author" content="Bäckerei Muster">';
});

// Einen eigenen Block für den Editor
register_block('zitat_des_tages', [
    'label'    => 'Zitat des Tages',
    'category' => 'plugins',
    'fields'   => [
        ['name' => 'text',  'type' => 'textarea', 'label' => 'Zitat'],
        ['name' => 'autor', 'type' => 'text',     'label' => 'Von', 'half' => true],
    ],
    'render' => function (array $d) {
        return '<blockquote>' . e(bd($d, 'text')) . '<cite>' . e(bd($d, 'autor')) . '</cite></blockquote>';
    },
]);

// Eine eigene Seite im Verwaltungsbereich
add_admin_page('mein-plugin', 'Mein Plugin', function () {
    echo '<div class="card">Hallo aus meinem Plugin!</div>';
});
```

Danach aktivierst du es unter **Plugins**, oder du packst den Ordner als ZIP und lädst ihn dort hoch. Mit der optionalen Zeile `Requires CMS: 1.2.4` im Kopf gibst du an, welche Version von Baustein CMS das Plugin mindestens braucht. Ein vollständiges Beispiel mit Einstellungsseite und eigenem Block findest du in `plugins/ankuendigung/plugin.php`.

**Feldtypen für Blöcke:** `text`, `url`, `textarea`, `code`, `number`, `range`, `select`, `checkbox`, `color`, `richtext`, `image`, `images`, `file`, `repeater`.
Optionen pro Feld: `label`, `default`, `half` (halbe Breite), `options` (bei `select`), `help`.

**Verfügbare Hooks** (Auswahl):

| Aktionen (`add_action`) | Filter (`add_filter`) |
|---|---|
| `init`, `before_route` | `route`, `custom_route` |
| `head`, `body_open`, `footer` | `document_title`, `body_class` |
| `post_saved`, `post_deleted` | `save_post_data`, `render_block` |
| `media_uploaded`, `media_edited`, `media_deleted` | `post_types`, `page_templates`, `post_url` |
| `login`, `settings_saved` | `menu_locations`, `menu_items` |
| `contact_form_sent`, `cache_cleared` | `media_allowed_types`, `media_size_widths` |
| `admin_init`, `admin_head`, `admin_footer` | `admin_nav`, `editor_caps`, `block_categories` |
| `plugin_activated_<ordnername>` | |

Eigene Einstellungen speicherst du mit `set_setting('name', 'wert')` und liest sie mit `setting('name', 'standard')`.

---

## Sicherheit

- Passwörter werden mit `password_hash` (bcrypt/Argon2) gespeichert. Nach 5 Fehlversuchen wird die Anmeldung 15 Minuten gesperrt.
- **Zwei-Faktor-Anmeldung** (TOTP nach RFC 6238) mit Notfall-Codes. Jeder Code ist nur einmal gültig.
- Links zum Zurücksetzen des Passworts sind eine Stunde gültig, nur einmal verwendbar und werden nur als Prüfsumme gespeichert. Die Seite verrät nicht, ob es ein Konto gibt. Die Adresse im Link stammt aus der Adresse, unter der du die Verwaltung benutzt, und nicht aus der Anfrage. So kann niemand einen Link auf eine fremde Domain unterschieben.
- Alle Formulare sind gegen CSRF geschützt. Kontaktformulare haben zusätzlich Spam- und Mengenschutz.
- Text aus dem Editor wird bereinigt, damit kein schädliches HTML oder JavaScript eingeschleust werden kann.
- Uploads werden auf Dateiendung *und* tatsächlichen Dateityp geprüft. Im Ordner `uploads/` wird kein PHP ausgeführt.
- ZIP-Pakete werden in einen eigenen Ordner entpackt und auf unzulässige Pfade geprüft, bevor etwas installiert wird.
- `core/`, `data/` (inklusive Backups und Cache), `config.php` und Templates sind von außen nicht abrufbar. Die SQLite-Datei hat außerdem einen zufälligen Namen.
- Nutze nach Möglichkeit **HTTPS**. Die meisten Hoster bieten kostenlose Let's-Encrypt-Zertifikate an.

---

## Neue Version veröffentlichen (für Entwickler)

Dieser Abschnitt betrifft nur das Projekt auf GitHub, nicht deine Website.

Veröffentlicht wird automatisch durch GitHub:

1. Versionsnummer in `core/bootstrap.php` **und** `install.php` erhöhen (z. B. `1.3.0`).
2. In `CHANGELOG.md` einen Abschnitt `## 1.3.0` mit den Neuerungen anlegen. Dieser Text erscheint als Update-Hinweis auf jeder Website.
3. Die Änderungen nach `main` bringen, am besten über einen Pull Request.

Bei jedem Pull Request prüft GitHub die Tests (`php tools/tests.php`) und alle PHP-Dateien (`.github/workflows/pruefen.yml`). Sobald auf `main` eine Versionsnummer landet, zu der es noch kein Release gibt, baut GitHub die ZIP und veröffentlicht das Release `v1.3.0` (`.github/workflows/veroeffentlichen.yml`). Ohne neue Versionsnummer wird nichts veröffentlicht.

Alle Installationen mit eingeschalteter Update-Suche sehen die neue Version innerhalb eines Tages. Eine Versionsnummer mit Zusatz, z. B. `1.3.0-beta1`, wird als **Pre-release** veröffentlicht und nicht verteilt. So kannst du eine Version vorher testen.

Zum Ausprobieren baut `php tools/build-release.php` die ZIP auch auf dem eigenen Computer.

Die offizielle Update-Quelle steht als `CMS_UPDATE_SOURCE` in `core/bootstrap.php`.

**Plugins veröffentlichen:** Die offiziellen Plugins liegen im Ordner `plugins/` dieses Projekts, kommen aber nicht in die CMS-ZIP. Sobald sich auf `main` etwas in `plugins/` ändert, packt GitHub alle Plugins, schreibt die Liste `plugins.json` und unterschreibt sie (`.github/workflows/plugins.yml`, Secret `PLUGIN_SIGNING_KEY`). Alles landet im Release `plugins`. An die Websites verteilt wird ein Plugin nur, wenn in seiner `plugin.php` die Zeile `Version:` höher ist als vorher. Braucht es eine neuere CMS-Version, kommt `Requires CMS: X.Y.Z` dazu. Was neu ist, steht in `CHANGELOG.md` im Plugin-Ordner unter `## X.Y`. Das Bild im Katalog ist `icon.svg` im Plugin-Ordner (höchstens 12 KB).

Auch jede CMS-Version wird beim Veröffentlichen mit demselben Secret unterschrieben (`baustein-cms-X.Y.Z.zip.sig`). Ohne das Secret bricht die Veröffentlichung ab.

---

## Lizenz

Baustein CMS ist freie Software unter der **GNU General Public License, Version 3** (GPL-3.0). Du darfst es frei verwenden, verändern und weitergeben, auch für kommerzielle Websites. Gibst du eine veränderte Fassung weiter, muss sie ebenfalls unter der GPL-3.0 stehen. Der vollständige Lizenztext steht in der Datei `LICENSE`.
