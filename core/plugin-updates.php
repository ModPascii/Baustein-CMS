<?php
/**
 * Baustein CMS – Updates für einzelne Plugins
 *
 * Die offiziellen Plugins kommen nicht mehr mit dem CMS-Paket. Sie werden einzeln verteilt:
 * Unter „Plugins“ gibt es einen Katalog zum Installieren, und installierte Plugins bekommen Updates.
 * Dafür veröffentlicht GitHub (.github/workflows/plugins.yml) eine Liste „plugins.json“
 * mit Versionsnummer, Download-Adresse und Prüfsumme jedes Plugins, dazu eine digitale
 * Unterschrift „plugins.json.sig“.
 *
 * Die Liste wird nur verwendet, wenn die Unterschrift zum öffentlichen Schlüssel
 * CMS_PLUGIN_KEY passt. Wer die Download-Seite oder die Dateien austauscht, kann also
 * keine fremden Plugins verteilen: Dafür bräuchte er den geheimen Schlüssel, der nur
 * als „Secret“ im GitHub-Projekt liegt.
 *
 * Installiert wird aus dem Katalog nur nach einem Klick. Aktualisiert wird ein Plugin nur, wenn
 *   - es auf der Website installiert ist,
 *   - der Autor in plugin.php mit dem Autor in der Liste übereinstimmt,
 *   - die Version in der Liste höher ist und
 *   - die installierte CMS-Version mindestens „Requires CMS“ des Plugins ist.
 *
 * Wird nur im Verwaltungsbereich geladen.
 */
defined('CMS') or exit;

/** Adresse der Plugin-Liste ('' = keine Plugin-Updates) */
function plugin_updates_source(): string
{
    return defined('CMS_PLUGIN_SOURCE') ? trim((string) CMS_PLUGIN_SOURCE) : '';
}

/** Kann diese Website Plugin-Updates prüfen? Gibt '' zurück oder den Grund, warum nicht. */
function plugin_updates_unavailable(): string
{
    if (plugin_updates_source() === '' || !defined('CMS_PLUGIN_KEY') || CMS_PLUGIN_KEY === '') {
        return 'Für Plugins ist keine Update-Quelle eingestellt.';
    }
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        return 'Auf diesem Server fehlt die PHP-Erweiterung „sodium“. Ohne sie kann die Echtheit von Plugin-Updates nicht geprüft werden.';
    }
    if (!ini_get('allow_url_fopen')) {
        return 'Der Server erlaubt keine Verbindungen nach außen (allow_url_fopen ist aus).';
    }
    return '';
}

/**
 * Plugin-Liste prüfen und auswerten.
 * $sig ist die Unterschrift (Base64), $key der öffentliche Schlüssel (Base64).
 *
 * @return array<string,array{name:string,version:string,author:string,description:string,requires:string,url:string,sha256:string,notes:string}>
 */
function plugin_updates_parse(string $json, string $sig, string $key): array
{
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        throw new RuntimeException('Die PHP-Erweiterung „sodium“ fehlt.');
    }
    $sigBin = base64_decode(trim($sig), true);
    $keyBin = base64_decode(trim($key), true);
    if ($sigBin === false || $keyBin === false || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($keyBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        throw new RuntimeException('Die Plugin-Liste ist nicht richtig unterschrieben.');
    }
    if (!sodium_crypto_sign_verify_detached($sigBin, $json, $keyBin)) {
        throw new RuntimeException('Die Unterschrift der Plugin-Liste stimmt nicht. Aus Sicherheitsgründen wird nichts aktualisiert.');
    }
    $data = json_decode($json, true);
    if (!is_array($data) || !is_array($data['plugins'] ?? null)) {
        throw new RuntimeException('Die Plugin-Liste ist fehlerhaft.');
    }
    $out = [];
    foreach ($data['plugins'] as $slug => $p) {
        if (!is_string($slug) || !preg_match('/^[a-z0-9_\-]+$/', $slug) || !is_array($p)) {
            continue;
        }
        $item = [
            'name' => (string) ($p['name'] ?? $slug),
            'version' => trim((string) ($p['version'] ?? '')),
            'author' => trim((string) ($p['author'] ?? '')),
            'description' => function_exists('mb_substr') ? mb_substr((string) ($p['description'] ?? ''), 0, 500) : substr((string) ($p['description'] ?? ''), 0, 500),
            'requires' => trim((string) ($p['requires'] ?? '')),
            'url' => (string) ($p['url'] ?? ''),
            'sha256' => strtolower((string) ($p['sha256'] ?? '')),
            'notes' => function_exists('mb_substr') ? mb_substr((string) ($p['notes'] ?? ''), 0, 1000) : substr((string) ($p['notes'] ?? ''), 0, 1000),
        ];
        // Ohne Prüfsumme und HTTPS-Adresse wird nichts installiert
        if ($item['version'] === '' || !preg_match('~^https://~i', $item['url']) || !preg_match('~^[a-f0-9]{64}$~', $item['sha256'])) {
            continue;
        }
        $out[$slug] = $item;
    }
    return $out;
}

/**
 * Welche installierten Plugins haben laut Liste ein Update?
 *
 * @param array $installed Ergebnis von list_plugins()
 * @param array $list      Ergebnis von plugin_updates_parse()
 * @return array<string,array> Ordnername => Eintrag aus der Liste
 */
function plugin_updates_match(array $installed, array $list, string $cmsVersion): array
{
    $out = [];
    foreach ($list as $slug => $item) {
        if (!isset($installed[$slug])) {
            continue;
        }
        if ($item['requires'] !== '' && version_compare($cmsVersion, $item['requires'], '<')) {
            continue;
        }
        if (plugin_is_update($item, $installed[$slug])) {
            $out[$slug] = $item;
        }
    }
    return $out;
}

/**
 * Plugins aus der Liste, die noch nicht installiert sind und zur CMS-Version passen (Katalog).
 *
 * @return array<string,array> Ordnername => Eintrag aus der Liste
 */
function plugin_catalog_match(array $installed, array $list, string $cmsVersion): array
{
    $out = [];
    foreach ($list as $slug => $item) {
        if (isset($installed[$slug]) || is_dir(CMS_ROOT . '/plugins/' . $slug)) {
            continue;
        }
        if ($item['requires'] !== '' && version_compare($cmsVersion, $item['requires'], '<')) {
            continue;
        }
        $out[$slug] = $item;
    }
    uasort($out, function ($a, $b) {
        return strnatcasecmp((string) $a['name'], (string) $b['name']);
    });
    return $out;
}

/** Katalog aus der letzten Prüfung */
function plugin_catalog(): array
{
    $c = plugin_updates_cached();
    if (!is_array($c['list'] ?? null) || plugin_updates_unavailable() !== '') {
        return [];
    }
    return plugin_catalog_match(list_plugins(), $c['list'], CMS_VERSION);
}

/** Gespeichertes Ergebnis der letzten Prüfung */
function plugin_updates_cached(): array
{
    $c = json_decode((string) setting('plugin_update_cache', ''), true);
    return is_array($c) ? $c : [];
}

/** Installierte Plugins mit verfügbarem Update (aus der letzten Prüfung) */
function plugin_updates_available(): array
{
    $c = plugin_updates_cached();
    if (!is_array($c['list'] ?? null) || plugin_updates_unavailable() !== '') {
        return [];
    }
    return plugin_updates_match(list_plugins(), $c['list'], CMS_VERSION);
}

/** Jetzt die Plugin-Liste laden, prüfen und speichern. Wirft bei Fehlern eine Ausnahme. */
function plugin_updates_check(bool $quick = false): array
{
    $why = plugin_updates_unavailable();
    if ($why !== '') {
        throw new RuntimeException($why);
    }
    require_once __DIR__ . '/system.php';
    $now = time();
    $old = plugin_updates_cached();
    try {
        $src = plugin_updates_source();
        $json = (string) http_get($src, $quick ? 6 : 15);
        $sig = (string) http_get($src . '.sig', $quick ? 6 : 15);
        $list = plugin_updates_parse($json, $sig, CMS_PLUGIN_KEY);
        set_setting('plugin_update_cache', json_encode(['list' => $list, 'checked' => $now, 'next' => $now + 86400, 'error' => ''], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return plugin_updates_match(list_plugins(), $list, CMS_VERSION);
    } catch (Throwable $e) {
        $msg = $e->getCode() === 404 ? 'Es wurden noch keine Plugin-Updates veröffentlicht.' : $e->getMessage();
        set_setting('plugin_update_cache', json_encode(array_merge($old, ['checked' => $now, 'next' => $now + 3 * 3600, 'error' => $msg]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        throw new RuntimeException($msg);
    }
}

/** Automatische Prüfung: höchstens einmal am Tag, zusammen mit der Prüfung auf CMS-Updates */
function plugin_updates_auto_check(): void
{
    if (setting('update_auto', '1') !== '1' || plugin_updates_unavailable() !== '') {
        return;
    }
    $c = plugin_updates_cached();
    if (time() < (int) ($c['next'] ?? 0)) {
        return;
    }
    // Erst den nächsten Termin vormerken, damit bei Problemen nicht jeder Aufruf erneut fragt
    set_setting('plugin_update_cache', json_encode(array_merge($c, ['next' => time() + 3 * 3600]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    try {
        plugin_updates_check(true);
    } catch (Throwable $e) {
        // wird unter „Plugins“ angezeigt
    }
}

/** Ein Plugin aktualisieren. Gibt die neue Version zurück. */
function plugin_update_install(string $slug): string
{
    require_once __DIR__ . '/system.php';
    if (!file_mods_allowed()) {
        throw new RuntimeException('Updates über die Verwaltung sind in config.php abgeschaltet.');
    }
    $updates = plugin_updates_available();
    if (!isset($updates[$slug])) {
        throw new RuntimeException('Für dieses Plugin ist kein Update verfügbar.');
    }
    $item = $updates[$slug];
    plugin_download($item, function (string $dir) use ($slug) {
        if (!plugin_dir_is_newer($dir, CMS_ROOT . '/plugins/' . $slug)) {
            throw new RuntimeException('Das heruntergeladene Paket passt nicht zum installierten Plugin.');
        }
        replace_dir($dir, CMS_ROOT . '/plugins/' . $slug);
    });
    return $item['version'];
}

/** Ein Plugin aus dem Katalog installieren (danach ist es ausgeschaltet). Gibt den Namen zurück. */
function plugin_catalog_install(string $slug): string
{
    require_once __DIR__ . '/system.php';
    if (!file_mods_allowed()) {
        throw new RuntimeException('Das Installieren über die Verwaltung ist in config.php abgeschaltet.');
    }
    $catalog = plugin_catalog();
    if (!isset($catalog[$slug])) {
        throw new RuntimeException('Dieses Plugin ist nicht im Katalog oder schon installiert.');
    }
    $item = $catalog[$slug];
    plugin_download($item, function (string $dir) use ($slug, $item) {
        $h = is_file($dir . '/plugin.php') ? plugin_header($dir . '/plugin.php') : [];
        if (($h['version'] ?? '') !== $item['version'] || strcasecmp((string) ($h['author'] ?? ''), $item['author']) !== 0) {
            throw new RuntimeException('Das heruntergeladene Paket passt nicht zur Plugin-Liste.');
        }
        $target = CMS_ROOT . '/plugins/' . $slug;
        if (is_dir($target)) {
            throw new RuntimeException('Das Plugin ist schon installiert.');
        }
        try {
            rcopy($dir, $target);
        } catch (Throwable $e) {
            rrmdir($target);
            throw $e;
        }
    });
    return $item['name'];
}

/**
 * Plugin-Paket laden, Prüfsumme vergleichen, entpacken und $use mit dem entpackten Ordner aufrufen.
 * Danach wird alles Vorübergehende wieder gelöscht.
 */
function plugin_download(array $item, callable $use): void
{
    $zipFile = CMS_ROOT . '/data/plugin-' . bin2hex(random_bytes(6)) . '.zip';
    try {
        http_get($item['url'], 60, $zipFile);
        if (!hash_equals($item['sha256'], (string) hash_file('sha256', $zipFile))) {
            throw new RuntimeException('Die heruntergeladene Datei stimmt nicht mit der Plugin-Liste überein. Es wurde nichts installiert.');
        }
        [$dir] = zip_extract_safe($zipFile, 'plugin');
        try {
            $use($dir);
        } finally {
            rrmdir($dir);
        }
    } finally {
        @unlink($zipFile);
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
}
