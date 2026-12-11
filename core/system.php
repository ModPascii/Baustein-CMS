<?php
/**
 * Baustein CMS – Backup, Installation von Paketen (ZIP) und Updates
 *
 * Wird nur im Verwaltungsbereich geladen.
 * Sicherheitsschalter: Mit define('DISALLOW_FILE_MODS', true); in config.php lassen sich
 * das Hochladen von Plugins/Themes und Updates über die Verwaltung komplett abschalten.
 */
defined('CMS') or exit;

function file_mods_allowed(): bool
{
    return !(defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS);
}

function zip_available(): bool
{
    return class_exists('ZipArchive');
}

/** Ordner rekursiv löschen (nur innerhalb des CMS-Ordners) */
function rrmdir(string $dir): void
{
    $root = realpath(CMS_ROOT);
    $real = realpath($dir);
    if (!$real || !$root || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0 || !is_dir($real)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($real);
}

/** Ordner rekursiv kopieren */
function rcopy(string $src, string $dst): void
{
    if (!is_dir($dst)) {
        @mkdir($dst, 0755, true);
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $target = $dst . '/' . substr($f->getPathname(), strlen($src) + 1);
        if ($f->isDir()) {
            if (!is_dir($target)) {
                @mkdir($target, 0755, true);
            }
        } else {
            if (!@copy($f->getPathname(), $target)) {
                throw new RuntimeException('Datei konnte nicht geschrieben werden: ' . substr($target, strlen(CMS_ROOT) + 1) . ' – bitte Schreibrechte prüfen.');
            }
        }
    }
}

function tmp_dir(string $prefix): string
{
    $dir = CMS_ROOT . '/data/tmp-' . $prefix . '-' . bin2hex(random_bytes(6));
    if (!@mkdir($dir, 0755, true)) {
        throw new RuntimeException('Im Ordner „data“ kann nicht geschrieben werden.');
    }
    return $dir;
}

/* ---------------------------------------------------------------------------
 * Backup
 * ------------------------------------------------------------------------- */

/** Datenbank als SQL-Datei (MySQL) */
function mysql_dump(): string
{
    $prefix = $GLOBALS['DB_CFG']['prefix'] ?? 'bs_';
    $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix) . '%';
    $out = "-- Baustein CMS " . CMS_VERSION . " – Datenbank-Sicherung vom " . date('d.m.Y H:i') . "\nSET NAMES utf8mb4;\nSET foreign_key_checks = 0;\n\n";
    foreach (db()->query('SHOW TABLES LIKE ' . db()->quote($like))->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $create = db()->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetch(PDO::FETCH_NUM);
        $out .= 'DROP TABLE IF EXISTS `' . $table . "`;\n" . $create[1] . ";\n\n";
        $st = db()->query('SELECT * FROM `' . str_replace('`', '', $table) . '`');
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(function ($v) {
                return $v === null ? 'NULL' : db()->quote((string) $v);
            }, array_values($row));
            $out .= 'INSERT INTO `' . $table . '` (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', $vals) . ");\n";
        }
        $out .= "\n";
    }
    return $out . "SET foreign_key_checks = 1;\n";
}

/** Ordner rekursiv zu einem ZIP hinzufügen */
function zip_add_dir(ZipArchive $zip, string $dir, string $prefix, array $skip = []): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
        foreach ($skip as $s) {
            if (strpos($rel, $s) === 0) {
                continue 2;
            }
        }
        if ($f->isDir()) {
            $zip->addEmptyDir($prefix . $rel);
        } elseif ($f->isFile()) {
            $zip->addFile($f->getPathname(), $prefix . $rel);
        }
    }
}

/**
 * Komplettes Backup als ZIP-Datei erstellen. Gibt den Dateipfad zurück.
 * Enthält: Datenbank, hochgeladene Dateien, Themes, Plugins, config.php und .htaccess.
 * $prefix: „backup-“ für Backups per Klick, „auto-backup-“ für automatische
 */
function backup_create(bool $withUploads = true, string $prefix = 'backup-'): string
{
    if (!zip_available()) {
        throw new RuntimeException('Auf diesem Server fehlt die PHP-Erweiterung „zip“.');
    }
    @set_time_limit(0);
    $dir = CMS_ROOT . '/data/backups';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException('Der Ordner „data/backups“ konnte nicht angelegt werden.');
    }
    $file = $dir . '/' . ($prefix === 'auto-backup-' ? $prefix : 'backup-') . (slugify(site_name()) ?: 'website') . '-' . date('Y-m-d-His') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Die Backup-Datei konnte nicht erstellt werden.');
    }
    $tmpDb = '';
    if (db_driver() === 'mysql') {
        $zip->addFromString('datenbank.sql', mysql_dump());
    } else {
        $tmpDb = $dir . '/tmp-' . bin2hex(random_bytes(6)) . '.sqlite';
        try {
            db()->exec('VACUUM INTO ' . db()->quote($tmpDb));
        } catch (Throwable $e) {
            @copy($GLOBALS['DB_CFG']['path'], $tmpDb);
        }
        $zip->addFile($tmpDb, 'data/' . basename($GLOBALS['DB_CFG']['path']));
    }
    foreach (['config.php', '.htaccess'] as $f) {
        if (is_file(CMS_ROOT . '/' . $f)) {
            $zip->addFile(CMS_ROOT . '/' . $f, $f);
        }
    }
    zip_add_dir($zip, CMS_ROOT . '/themes', 'themes/');
    zip_add_dir($zip, CMS_ROOT . '/plugins', 'plugins/');
    if ($withUploads) {
        zip_add_dir($zip, CMS_ROOT . '/uploads', 'uploads/');
    }
    $zip->addFromString('BACKUP-LIESMICH.txt', "Backup von " . site_name() . " (Baustein CMS " . CMS_VERSION . ") vom " . date('d.m.Y H:i') . " Uhr\n\n"
        . "Wiederherstellen:\n"
        . "1. Baustein CMS " . CMS_VERSION . " (oder neuer) auf den Webspace hochladen, aber NICHT installieren.\n"
        . "2. Den Inhalt dieses ZIP-Archivs darüber kopieren (config.php, data/, uploads/, themes/, plugins/).\n"
        . (db_driver() === 'mysql'
            ? "3. Die Datei datenbank.sql mit phpMyAdmin (Reiter „Importieren“) in die Datenbank aus config.php einspielen.\n"
            : "3. Fertig – die Datenbank liegt im Ordner data/.\n")
        . "Mehr dazu in der README.md von Baustein CMS.\n");
    $ok = $zip->close();
    if ($tmpDb !== '') {
        @unlink($tmpDb);
    }
    if (!$ok) {
        throw new RuntimeException('Das Backup konnte nicht abgeschlossen werden (zu wenig Speicherplatz?).');
    }
    backup_prune();
    return $file;
}

function backup_list(): array
{
    $files = glob(CMS_ROOT . '/data/backups/*.zip') ?: [];
    rsort($files);
    return array_map(function ($f) {
        return ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f)];
    }, $files);
}

/** Nur die letzten 5 Backups per Klick, 3 automatische und 3 Update-Sicherungen auf dem Server behalten */
function backup_prune(): void
{
    foreach (['backup-' => 5, 'auto-backup-' => 3, 'vor-update-' => 3] as $prefix => $keep) {
        $files = glob(CMS_ROOT . '/data/backups/' . $prefix . '*.zip') ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $f) {
            @unlink($f);
        }
    }
}

/* ---------------------------------------------------------------------------
 * Automatische Backups
 *
 * Ohne Zeitplaner auf dem Server: Wird ein Backup fällig, legt Baustein CMS es beim nächsten
 * Aufruf der Verwaltung im Hintergrund an (admin_footer() stößt es an). Auf Servern mit PHP-FPM
 * geht das zusätzlich nach einem Besucher-Aufruf, wenn die Seite schon ausgeliefert ist.
 * ------------------------------------------------------------------------- */

/** Wählbare Abstände: Einstellung => [Bezeichnung, Tage] */
function backup_auto_intervals(): array
{
    return [
        'off' => ['Aus', 0],
        'daily' => ['Täglich', 1],
        'weekly' => ['Wöchentlich', 7],
        'monthly' => ['Monatlich', 30],
    ];
}

/** Abstand in Sekunden, 0 = abgeschaltet */
function backup_auto_interval(): int
{
    $all = backup_auto_intervals();
    $key = (string) setting('backup_auto', 'weekly');
    return ($all[$key] ?? $all['weekly'])[1] * 86400;
}

/** Ergebnis des letzten Versuchs: ['time' => …, 'ok' => bool, 'file' => …, 'error' => …] oder null */
function backup_auto_status(): ?array
{
    $s = json_decode((string) setting('backup_auto_status', ''), true);
    return is_array($s) && isset($s['time']) ? $s : null;
}

/** Wann das nächste automatische Backup fällig ist (Zeitstempel), 0 = nie */
function backup_auto_next(): int
{
    $interval = backup_auto_interval();
    if ($interval === 0) {
        return 0;
    }
    // Eine halbe Stunde Spielraum, damit sich „täglich“ nicht jeden Tag ein Stück verschiebt
    return (int) setting('backup_auto_last', '0') + $interval - 1800;
}

function backup_auto_due(): bool
{
    $next = backup_auto_next();
    return $next !== 0 && time() >= $next && zip_available();
}

/** Automatisches Backup anlegen, falls fällig. Läuft nie doppelt gleichzeitig. */
function backup_auto_run(): void
{
    if (!backup_auto_due()) {
        return;
    }
    $dir = CMS_ROOT . '/data/backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $lock = @fopen($dir . '/.auto-backup.lock', 'c');
    if (!$lock) {
        return;
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return;
    }
    try {
        settings_all(true); // Ein anderer Aufruf könnte gerade fertig geworden sein
        if (!backup_auto_due()) {
            return;
        }
        // Gleich vormerken. Schlägt es fehl, wird es erst in 6 Stunden noch einmal versucht.
        set_setting('backup_auto_last', (string) (time() - backup_auto_interval() + 6 * 3600));
        @set_time_limit(0);
        @ignore_user_abort(true);
        try {
            backup_auto_check_space();
            $file = backup_create(setting('backup_auto_uploads', '1') === '1', 'auto-backup-');
            set_setting('backup_auto_last', (string) time());
            set_setting('backup_auto_status', (string) json_encode(['time' => time(), 'ok' => true, 'file' => basename($file)]));
        } catch (Throwable $e) {
            set_setting('backup_auto_status', (string) json_encode(['time' => time(), 'ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Nicht den Speicherplatz des Servers vollschreiben: Platz für das doppelte größte Backup, mindestens 50 MB */
function backup_auto_check_space(): void
{
    $free = function_exists('disk_free_space') ? @disk_free_space(CMS_ROOT . '/data') : false;
    if ($free === false) {
        return;
    }
    $last = 0;
    foreach (backup_list() as $b) {
        $last = max($last, $b['size']);
    }
    if ($free < max(50 * 1024 * 1024, 2 * $last)) {
        throw new RuntimeException('Auf dem Server ist zu wenig Speicherplatz frei (' . human_filesize((int) $free) . '). Lösche alte Backups oder Dateien.');
    }
}

/* ---------------------------------------------------------------------------
 * ZIP-Pakete (Plugins, Themes, Updates)
 * ------------------------------------------------------------------------- */

/**
 * ZIP sicher in einen leeren Ordner entpacken. Ein gemeinsamer oberster Ordner wird entfernt.
 * Gibt [Zielordner, Name des obersten Ordners] zurück.
 */
function zip_extract_safe(string $zipFile, string $prefix): array
{
    if (!zip_available()) {
        throw new RuntimeException('Auf diesem Server fehlt die PHP-Erweiterung „zip“.');
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('Die Datei ist kein gültiges ZIP-Archiv.');
    }
    $names = [];
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        $name = str_replace('\\', '/', (string) $st['name']);
        if ($name === '' || strpos($name, '__MACOSX/') === 0 || basename($name) === '.DS_Store') {
            continue;
        }
        if ($name[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[a-z]:~i', $name)) {
            $zip->close();
            throw new RuntimeException('Das Archiv enthält unzulässige Dateipfade.');
        }
        $total += (int) $st['size'];
        $names[$i] = $name;
    }
    if (!$names) {
        $zip->close();
        throw new RuntimeException('Das Archiv ist leer.');
    }
    if ($total > 200 * 1024 * 1024) {
        $zip->close();
        throw new RuntimeException('Das Archiv ist entpackt größer als 200 MB.');
    }
    // Gemeinsamen obersten Ordner erkennen
    $top = null;
    foreach ($names as $n) {
        $first = explode('/', $n)[0];
        if (strpos($n, '/') === false) {
            $top = '';
            break;
        }
        if ($top === null) {
            $top = $first;
        } elseif ($top !== $first) {
            $top = '';
            break;
        }
    }
    $top = (string) $top;
    $dest = tmp_dir($prefix);
    foreach ($names as $i => $n) {
        $rel = $top !== '' ? substr($n, strlen($top) + 1) : $n;
        if ($rel === '' || $rel === false) {
            continue;
        }
        $target = $dest . '/' . $rel;
        if (substr($n, -1) === '/') {
            @mkdir($target, 0755, true);
            continue;
        }
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0755, true);
        }
        $content = $zip->getFromIndex($i);
        if ($content === false || file_put_contents($target, $content) === false) {
            $zip->close();
            rrmdir($dest);
            throw new RuntimeException('Datei konnte nicht entpackt werden: ' . $rel);
        }
    }
    $zip->close();
    return [$dest, $top];
}

function package_slug(string $top, string $fallback): string
{
    $slug = strtolower(preg_replace('/[^a-z0-9_\-]+/i', '-', $top !== '' ? $top : pathinfo($fallback, PATHINFO_FILENAME)));
    $slug = trim(preg_replace('/-(main|master|v?\d+(\.\d+)*)$/', '', $slug), '-');
    return $slug;
}

/**
 * Plugin oder Theme aus einer hochgeladenen ZIP-Datei installieren.
 * $kind: 'plugin' oder 'theme'. Gibt den Ordnernamen zurück.
 */
function install_package(string $zipFile, string $originalName, string $kind, bool $overwrite): string
{
    if (!file_mods_allowed()) {
        throw new RuntimeException('Das Installieren über die Verwaltung ist in config.php abgeschaltet.');
    }
    [$dir, $top] = zip_extract_safe($zipFile, $kind);
    try {
        $marker = $kind === 'plugin' ? 'plugin.php' : 'theme.json';
        if (!is_file($dir . '/' . $marker)) {
            throw new RuntimeException($kind === 'plugin'
                ? 'Das ist kein Baustein-Plugin: Die Datei „plugin.php“ fehlt.'
                : 'Das ist kein Baustein-Theme: Die Datei „theme.json“ fehlt.');
        }
        if ($kind === 'theme' && !is_array(json_decode((string) file_get_contents($dir . '/theme.json'), true))) {
            throw new RuntimeException('Die Datei „theme.json“ ist fehlerhaft.');
        }
        $slug = package_slug($top, $originalName);
        if ($slug === '' || !preg_match('/^[a-z0-9_\-]+$/', $slug)) {
            throw new RuntimeException('Aus dem Dateinamen konnte kein gültiger Ordnername gebildet werden.');
        }
        $base = CMS_ROOT . '/' . ($kind === 'plugin' ? 'plugins' : 'themes');
        $target = $base . '/' . $slug;
        if (is_dir($target)) {
            if (!$overwrite) {
                throw new RuntimeException('„' . $slug . '“ ist schon installiert. Setze das Häkchen „Vorhandene Version ersetzen“, um es zu aktualisieren.');
            }
            if ($kind === 'theme' && $slug === 'standard') {
                throw new RuntimeException('Das Standard-Theme wird nur mit einem CMS-Update ersetzt.');
            }
            replace_dir($dir, $target);
        } else {
            rcopy($dir, $target);
        }
        return $slug;
    } finally {
        rrmdir($dir);
    }
}

/** Ordner $target durch den Inhalt von $src ersetzen. Klappt das nicht, wird der alte Stand wiederhergestellt. */
function replace_dir(string $src, string $target): void
{
    $old = tmp_dir('alt');
    rcopy($target, $old . '/x');
    rrmdir($target);
    try {
        rcopy($src, $target);
    } catch (Throwable $e) {
        rrmdir($target);
        rcopy($old . '/x', $target);
        rrmdir($old);
        throw $e;
    }
    rrmdir($old);
}

/**
 * Ist das Plugin im Ordner $new eine neuere Version des installierten Plugins in $installed?
 * Nur für Plugins desselben Autors, damit ein eigenes Plugin mit gleichem Ordnernamen nie überschrieben wird.
 */
function plugin_dir_is_newer(string $new, string $installed): bool
{
    if (!is_file($new . '/plugin.php') || !is_file($installed . '/plugin.php')) {
        return false;
    }
    $a = plugin_header($new . '/plugin.php');
    $b = plugin_header($installed . '/plugin.php');
    return plugin_is_update($a, $b);
}

/** Plugin- oder Theme-Ordner löschen */
function delete_package(string $kind, string $slug): void
{
    if (!file_mods_allowed()) {
        throw new RuntimeException('Das Löschen über die Verwaltung ist in config.php abgeschaltet.');
    }
    if (!preg_match('/^[a-z0-9_\-]+$/i', $slug) || ($kind === 'theme' && $slug === 'standard')) {
        throw new RuntimeException('Dieser Ordner kann nicht gelöscht werden.');
    }
    $dir = CMS_ROOT . '/' . ($kind === 'plugin' ? 'plugins' : 'themes') . '/' . $slug;
    if (!is_dir($dir)) {
        throw new RuntimeException('Nicht gefunden.');
    }
    rrmdir($dir);
}

/* ---------------------------------------------------------------------------
 * CMS-Update
 * ------------------------------------------------------------------------- */

/** Version aus einem entpackten Update-Paket lesen */
function package_cms_version(string $dir): ?string
{
    $f = $dir . '/core/bootstrap.php';
    if (!is_file($f) || !is_file($dir . '/index.php') || !is_dir($dir . '/admin')) {
        return null;
    }
    return preg_match("/define\\('CMS_VERSION',\\s*'([0-9][0-9a-z.\\-]*)'\\)/i", (string) file_get_contents($f), $m) ? $m[1] : null;
}

/**
 * CMS aus einer ZIP-Datei aktualisieren.
 * Vorher wird automatisch eine Sicherung der Programmdateien angelegt (data/backups/vor-update-…zip).
 * config.php, data/, uploads/, eigene Themes und Plugins bleiben unverändert.
 * Mitgelieferte Plugins werden ersetzt, wenn das Paket eine höhere Versionsnummer enthält.
 * Eine gelöschte install.php wird nicht wiederhergestellt.
 */
function install_update(string $zipFile): string
{
    if (!file_mods_allowed()) {
        throw new RuntimeException('Updates über die Verwaltung sind in config.php abgeschaltet.');
    }
    @set_time_limit(0);
    [$dir] = zip_extract_safe($zipFile, 'update');
    try {
        $newVersion = package_cms_version($dir);
        if ($newVersion === null) {
            throw new RuntimeException('Das ist kein Baustein-CMS-Paket (core/bootstrap.php fehlt).');
        }
        if (version_compare($newVersion, CMS_VERSION, '<')) {
            throw new RuntimeException('Das Paket enthält Version ' . $newVersion . ', installiert ist aber schon ' . CMS_VERSION . '. Ein Zurückstufen ist nicht vorgesehen.');
        }

        // Mitgelieferte Plugins, die in einer neueren Version im Paket stecken
        $pluginUpdates = [];
        foreach (glob($dir . '/plugins/*', GLOB_ONLYDIR) ?: [] as $p) {
            if (plugin_dir_is_newer($p, CMS_ROOT . '/plugins/' . basename($p))) {
                $pluginUpdates[] = basename($p);
            }
        }

        // 1. Sicherung der aktuellen Programmdateien
        if (zip_available()) {
            $bdir = CMS_ROOT . '/data/backups';
            if (!is_dir($bdir)) {
                @mkdir($bdir, 0755, true);
            }
            $zip = new ZipArchive();
            if ($zip->open($bdir . '/vor-update-' . CMS_VERSION . '-' . date('Y-m-d-His') . '.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                foreach (['admin', 'assets', 'core'] as $d) {
                    zip_add_dir($zip, CMS_ROOT . '/' . $d, $d . '/');
                }
                foreach (['index.php', 'install.php', '.htaccess', 'README.md', 'CHANGELOG.md'] as $f) {
                    if (is_file(CMS_ROOT . '/' . $f)) {
                        $zip->addFile(CMS_ROOT . '/' . $f, $f);
                    }
                }
                foreach (glob($dir . '/themes/*', GLOB_ONLYDIR) ?: [] as $t) {
                    zip_add_dir($zip, CMS_ROOT . '/themes/' . basename($t), 'themes/' . basename($t) . '/');
                }
                foreach ($pluginUpdates as $slug) {
                    zip_add_dir($zip, CMS_ROOT . '/plugins/' . $slug, 'plugins/' . $slug . '/');
                }
                $zip->close();
            }
            backup_prune();
        }

        // 2. Programmordner ersetzen (nicht mehr vorhandene Dateien werden entfernt)
        foreach (['admin', 'assets', 'core'] as $d) {
            if (!is_dir($dir . '/' . $d)) {
                continue;
            }
            $staging = CMS_ROOT . '/' . $d . '.neu';
            rrmdir($staging);
            rcopy($dir . '/' . $d, $staging);
            $old = CMS_ROOT . '/' . $d . '.alt';
            rrmdir($old);
            if (!@rename(CMS_ROOT . '/' . $d, $old) || !@rename($staging, CMS_ROOT . '/' . $d)) {
                // Umbenennen nicht erlaubt: Dateien direkt überschreiben
                if (!is_dir(CMS_ROOT . '/' . $d) && is_dir($old)) {
                    @rename($old, CMS_ROOT . '/' . $d);
                }
                rcopy($dir . '/' . $d, CMS_ROOT . '/' . $d);
                rrmdir($staging);
            }
            rrmdir($old);
        }

        // 3. Einzelne Dateien. install.php nur ersetzen, wenn sie noch auf dem Server liegt –
        // wer sie nach der Installation gelöscht hat, soll sie nicht durch ein Update zurückbekommen.
        foreach (['index.php', 'install.php', 'README.md', 'CHANGELOG.md'] as $f) {
            if ($f === 'install.php' && !is_file(CMS_ROOT . '/' . $f)) {
                continue;
            }
            if (is_file($dir . '/' . $f) && !@copy($dir . '/' . $f, CMS_ROOT . '/' . $f)) {
                throw new RuntimeException('„' . $f . '“ konnte nicht ersetzt werden.');
            }
        }
        // .htaccess übernehmen, aber den RewriteBase der Installation behalten
        if (is_file($dir . '/.htaccess') && is_writable(CMS_ROOT . '/.htaccess')) {
            $cur = (string) file_get_contents(CMS_ROOT . '/.htaccess');
            $new = (string) file_get_contents($dir . '/.htaccess');
            if (preg_match('/^\s*RewriteBase\s+(\S+)/m', $cur, $m)) {
                $new = preg_replace('/^(\s*)RewriteBase\s+\S+/m', '${1}RewriteBase ' . $m[1], $new, 1);
            }
            @file_put_contents(CMS_ROOT . '/.htaccess', $new);
        }

        // 4. Mitgelieferte Themes aktualisieren. Mitgelieferte Plugins werden ergänzt, wenn sie fehlen,
        // und ersetzt, wenn das Paket eine neuere Version enthält (eigene Plugins bleiben unberührt).
        foreach (glob($dir . '/themes/*', GLOB_ONLYDIR) ?: [] as $t) {
            rcopy($t, CMS_ROOT . '/themes/' . basename($t));
        }
        foreach (glob($dir . '/plugins/*', GLOB_ONLYDIR) ?: [] as $p) {
            $target = CMS_ROOT . '/plugins/' . basename($p);
            if (!is_dir($target)) {
                rcopy($p, $target);
            } elseif (in_array(basename($p), $pluginUpdates, true)) {
                try {
                    replace_dir($p, $target);
                } catch (Throwable $e) {
                    // Das CMS ist schon aktualisiert. Das Plugin bleibt dann in der alten Version.
                    error_log('Baustein CMS: Plugin "' . basename($p) . '" konnte nicht aktualisiert werden: ' . $e->getMessage());
                }
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        return $newVersion;
    } finally {
        rrmdir($dir);
    }
}

/* Die Prüfung auf neue Versionen steht in core/updates.php. */

/**
 * Datei per HTTPS laden (ohne Daten über die Website mitzuschicken).
 * Weiterleitungen werden selbst verfolgt, damit auch das Ziel jeder Weiterleitung HTTPS sein muss.
 */
function http_get(string $url, int $timeout = 30, ?string $saveTo = null): ?string
{
    for ($hop = 0; $hop <= 5; $hop++) {
        if (!preg_match('~^https://[^/?#]+~i', $url)) {
            throw new RuntimeException('Nur HTTPS-Adressen sind erlaubt.');
        }
        $ctx = stream_context_create(['http' => [
            'timeout' => $timeout,
            'follow_location' => 0,
            'ignore_errors' => true,
            'header' => "User-Agent: BausteinCMS/" . CMS_VERSION . "\r\n",
        ]]);
        $data = @file_get_contents($url, false, $ctx);
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        if ($data === false || !$headers) {
            throw new RuntimeException('Die Adresse konnte nicht geladen werden.');
        }
        // Bei Weiterleitungen stehen die Kopfzeilen aller Antworten hintereinander – die letzte Statuszeile zählt
        $status = 0;
        $location = '';
        foreach ($headers as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) {
                $status = (int) $m[1];
                $location = '';
            } elseif (stripos($h, 'Location:') === 0) {
                $location = trim(substr($h, 9));
            }
        }
        if ($status >= 300 && $status < 400 && $location !== '') {
            if (strpos($location, '//') === 0) {
                $location = 'https:' . $location;
            } elseif ($location[0] === '/') {
                $p = parse_url($url);
                $location = 'https://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $location;
            }
            $url = $location;
            continue;
        }
        if ($status !== 200) {
            throw new RuntimeException('Die Adresse antwortet mit Fehler ' . $status . '.', $status);
        }
        if ($saveTo !== null) {
            file_put_contents($saveTo, $data);
            return null;
        }
        return $data;
    }
    throw new RuntimeException('Zu viele Weiterleitungen.');
}
