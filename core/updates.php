<?php
/**
 * Baustein CMS – Prüfung auf neue Versionen
 *
 * Quelle ist standardmäßig das offizielle Projekt (CMS_UPDATE_SOURCE in core/bootstrap.php).
 * Unter „Backup & Update“ lässt sich eine andere Quelle eintragen:
 *   - eine Projektseite auf GitHub oder Codeberg, z. B. https://github.com/name/projekt
 *     (dann wird die neueste Veröffentlichung samt angehängter ZIP-Datei verwendet)
 *   - oder eine eigene JSON-Adresse: {"version": "1.2.0", "url": "https://…zip", "notes": "…", "sha256": "…", "donate": "https://…"}
 *
 * Spendenlink: Die Update-Info kann einen Link für die Box „Baustein CMS unterstützen“ mitliefern.
 * Bei GitHub/Codeberg steht er als unsichtbarer Kommentar im Text der Veröffentlichung:
 *   <!-- spenden: https://… -->      (oder <!-- spenden: aus --> zum Ausblenden)
 * So lässt er sich ändern, ohne eine neue Version zu veröffentlichen.
 *
 * Die Prüfung läuft nur im Verwaltungsbereich, höchstens einmal am Tag, und überträgt
 * außer der installierten Versionsnummer (im User-Agent) keine Daten.
 * Wird nur im Verwaltungsbereich geladen.
 */
defined('CMS') or exit;

/** Adresse, bei der nach Updates gefragt wird ('' = keine) */
function update_source(): string
{
    $own = trim((string) setting('update_url', ''));
    return $own !== '' ? $own : (defined('CMS_UPDATE_SOURCE') ? (string) CMS_UPDATE_SOURCE : '');
}

/** Ist die eingestellte Quelle die voreingestellte des Projekts? */
function update_source_is_default(): bool
{
    return trim((string) setting('update_url', '')) === '';
}

/** Projektseite auf GitHub oder Codeberg in die Adresse der Schnittstelle umwandeln, alles andere bleibt, wie es ist */
function update_endpoint(string $src): string
{
    $src = trim($src);
    if (preg_match('~^https://github\.com/([\w.\-]+)/([\w.\-]+?)(?:\.git)?(?:[/?#].*)?$~i', $src, $m)) {
        return 'https://api.github.com/repos/' . $m[1] . '/' . $m[2] . '/releases/latest';
    }
    if (preg_match('~^https://codeberg\.org/(?!api/)([\w.\-]+)/([\w.\-]+?)(?:\.git)?(?:[/?#].*)?$~i', $src, $m)) {
        return 'https://codeberg.org/api/v1/repos/' . $m[1] . '/' . $m[2] . '/releases/latest';
    }
    return $src;
}

/** Kurzform einer Quelle für die Anzeige, z. B. „github.com/name/projekt“ */
function update_source_label(string $src): string
{
    $src = preg_replace('~^https://~i', '', trim($src));
    return rtrim((string) preg_replace('~\.git$~i', '', (string) $src), '/');
}

/**
 * Antwort der Update-Quelle auswerten.
 * Versteht das Format von GitHub/Codeberg/Gitea (tag_name, body, assets) und das eigene JSON-Format.
 *
 * @return array{version:string,url:string,sha256:string,notes:string,page:string}
 */
function update_parse(array $data): array
{
    if (isset($data['tag_name'])) {
        $version = ltrim(trim((string) $data['tag_name']), 'vV');
        $url = '';
        $digest = '';
        $sigs = [];
        foreach ((array) ($data['assets'] ?? []) as $a) {
            if (is_array($a) && preg_match('~\.zip\.sig$~i', (string) ($a['name'] ?? '')) && preg_match('~^https://~i', (string) ($a['browser_download_url'] ?? ''))) {
                $sigs[strtolower(substr((string) $a['name'], 0, -4))] = (string) $a['browser_download_url'];
            }
        }
        $zipName = '';
        foreach ((array) ($data['assets'] ?? []) as $a) {
            if (!is_array($a)) {
                continue;
            }
            $name = (string) ($a['name'] ?? '');
            $dl = (string) ($a['browser_download_url'] ?? '');
            if (!preg_match('~\.zip$~i', $name) || !preg_match('~^https://~i', $dl)) {
                continue;
            }
            // Eine ZIP, deren Name mit „baustein“ beginnt, hat Vorrang vor anderen Anhängen
            if ($url === '' || preg_match('~^baustein~i', $name)) {
                $url = $dl;
                $zipName = strtolower($name);
                $digest = (string) ($a['digest'] ?? '');
                if (preg_match('~^baustein~i', $name)) {
                    break;
                }
            }
        }
        $notes = (string) ($data['body'] ?? '');
        $page = (string) ($data['html_url'] ?? '');
        $donate = preg_match('~<!--\s*spenden:\s*(\S+?)\s*-->~i', $notes, $dm) ? $dm[1] : '';
        $sha = preg_match('~^sha256:([a-f0-9]{64})$~i', $digest, $m) ? strtolower($m[1]) : '';
        // Digitale Unterschrift der ZIP (baustein-cms-X.Y.Z.zip.sig), seit 1.2.5
        $sigUrl = $sigs[$zipName] ?? '';
    } else {
        $version = trim((string) ($data['version'] ?? ''));
        $url = (string) ($data['url'] ?? '');
        $notes = (string) ($data['notes'] ?? '');
        $page = (string) ($data['page'] ?? '');
        $donate = is_string($data['donate'] ?? null) ? trim($data['donate']) : '';
        $sha = preg_match('~^[a-f0-9]{64}$~i', (string) ($data['sha256'] ?? '')) ? strtolower((string) $data['sha256']) : '';
        $sigUrl = (string) ($data['sig'] ?? '');
    }
    if (!preg_match('~^\d+(\.\d+){1,3}([.\-+]?[a-z0-9]+)*$~i', $version)) {
        throw new RuntimeException('Die Update-Quelle liefert keine gültige Versionsnummer.');
    }
    return [
        'version' => $version,
        'url' => preg_match('~^https://~i', $url) ? $url : '',
        'sha256' => $sha,
        'notes' => function_exists('mb_substr') ? mb_substr($notes, 0, 4000) : substr($notes, 0, 4000),
        'page' => preg_match('~^https://~i', $page) ? $page : '',
        'donate' => donate_clean($donate),
        'sig' => preg_match('~^https://~i', $sigUrl) ? $sigUrl : '',
    ];
}

/**
 * Digitale Unterschrift eines heruntergeladenen CMS-Updates prüfen.
 * Gilt nur für die offizielle Update-Quelle: Dort wird jede Version mit dem geheimen Schlüssel des Projekts
 * unterschrieben (.github/workflows/veroeffentlichen.yml) und hier mit CMS_PLUGIN_KEY geprüft.
 * So kann auch jemand, der das GitHub-Projekt übernimmt, kein falsches Update an die Websites verteilen.
 * $sig ist der Inhalt der .sig-Datei (Base64). Wirft eine Ausnahme, wenn die Unterschrift fehlt oder nicht passt.
 */
function update_verify_signature(string $zipFile, string $sig, string $key): void
{
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        throw new RuntimeException('Die PHP-Erweiterung „sodium“ fehlt.');
    }
    $sigBin = base64_decode(trim($sig), true);
    $keyBin = base64_decode(trim($key), true);
    if ($sigBin === false || $keyBin === false || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($keyBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        throw new RuntimeException('Das Update ist nicht richtig unterschrieben. Aus Sicherheitsgründen wurde es nicht installiert.');
    }
    $data = (string) file_get_contents($zipFile);
    if (!sodium_crypto_sign_verify_detached($sigBin, $data, $keyBin)) {
        throw new RuntimeException('Die Unterschrift des Updates stimmt nicht. Aus Sicherheitsgründen wurde es nicht installiert.');
    }
}

/** Muss das Update unterschrieben sein? Nur bei der offiziellen Quelle und wenn der Server Unterschriften prüfen kann. */
function update_signature_required(): bool
{
    return update_source_is_default()
        && defined('CMS_PLUGIN_KEY') && CMS_PLUGIN_KEY !== ''
        && function_exists('sodium_crypto_sign_verify_detached');
}

/** Spendenlink aus der Update-Info prüfen: eine https-Adresse, „aus“ oder '' (nichts angegeben) */
function donate_clean(string $url): string
{
    $url = trim($url);
    if (strcasecmp($url, 'aus') === 0) {
        return 'aus';
    }
    return (preg_match('~^https://[^\s"\'<>]+$~i', $url) && strlen($url) <= 500) ? $url : '';
}

/**
 * Spendenlink für die Box im Dashboard ('' = Box nicht zeigen).
 * Liefert die voreingestellte Update-Quelle einen Link, gilt dieser. Sonst der feste Link aus core/credit.php.
 * Eine selbst eingetragene Update-Quelle kann den Link nicht ändern.
 */
function donate_url(): string
{
    if (update_source_is_default()) {
        $c = update_cached();
        $d = (string) ($c['donate'] ?? '');
        if ($d === 'aus') {
            return '';
        }
        if ($d !== '') {
            return $d;
        }
    }
    return defined('CMS_DONATE_URL') ? (string) CMS_DONATE_URL : '';
}

function update_is_newer(array $info): bool
{
    return !empty($info['version']) && version_compare((string) $info['version'], CMS_VERSION, '>');
}

/** Gespeichertes Ergebnis der letzten Prüfung (oder null, wenn es keins gibt oder die Quelle inzwischen eine andere ist) */
function update_cached(): ?array
{
    $c = json_decode((string) setting('update_cache', ''), true);
    if (!is_array($c) || ($c['source'] ?? null) !== update_source()) {
        return null;
    }
    $c['newer'] = update_is_newer($c);
    return $c;
}

function update_cache_save(array $c): void
{
    unset($c['newer']);
    set_setting('update_cache', json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Bekannte neuere Version (aus der letzten Prüfung) oder null */
function update_available(): ?array
{
    $c = update_cached();
    return ($c && $c['newer']) ? $c : null;
}

/**
 * Jetzt bei der Update-Quelle nachfragen und das Ergebnis speichern.
 * Gibt null zurück, wenn keine Quelle eingestellt ist. Wirft bei Fehlern eine Ausnahme
 * (das Ergebnis mit der Fehlermeldung wird trotzdem gespeichert).
 */
function update_check(bool $quick = false): ?array
{
    $src = update_source();
    if ($src === '') {
        return null;
    }
    if (!preg_match('~^https://~i', $src)) {
        throw new RuntimeException('Die Update-Adresse muss mit https:// beginnen.');
    }
    require_once __DIR__ . '/system.php';
    $old = update_cached() ?? [];
    $now = time();
    $prevTimeout = ini_get('default_socket_timeout');
    if ($quick) {
        // Beim automatischen Prüfen nicht lange auf einen langsamen Server warten
        @ini_set('default_socket_timeout', '6');
    }
    try {
        try {
            $json = http_get(update_endpoint($src), $quick ? 6 : 15);
        } catch (RuntimeException $e) {
            if ($e->getCode() === 404) {
                throw new RuntimeException('Unter der Update-Adresse wurde noch keine Version veröffentlicht.');
            }
            if ($e->getCode() === 403 || $e->getCode() === 429) {
                throw new RuntimeException('Die Update-Quelle hat zu viele Anfragen erhalten. Versuche es in einer Stunde noch einmal.');
            }
            throw $e;
        }
        $data = json_decode((string) $json, true);
        if (!is_array($data)) {
            throw new RuntimeException('Die Update-Adresse liefert keine gültigen Angaben.');
        }
        $info = update_parse($data);
        $newer = update_is_newer($info);
        update_cache_save($info + [
            'source' => $src,
            'checked' => $now,
            // Ist eine neue Version angekündigt, aber noch keine ZIP-Datei angehängt, bald noch einmal nachsehen
            'next' => $now + (($newer && $info['url'] === '') ? 3600 : 86400),
            'error' => '',
        ]);
        return $info + ['newer' => $newer];
    } catch (Throwable $e) {
        update_cache_save(array_merge($old, [
            'source' => $src,
            'checked' => $now,
            'next' => $now + 3 * 3600,
            'error' => $e->getMessage(),
        ]));
        throw $e;
    } finally {
        if ($quick && $prevTimeout !== false) {
            @ini_set('default_socket_timeout', (string) $prevTimeout);
        }
    }
}

/** Automatische Prüfung: höchstens einmal am Tag, Fehler werden nur gespeichert, nicht angezeigt */
function update_auto_check(): void
{
    if (setting('update_auto', '1') !== '1' || update_source() === '' || !ini_get('allow_url_fopen')) {
        return;
    }
    $c = update_cached();
    if ($c && time() < (int) ($c['next'] ?? 0)) {
        return;
    }
    // Erst den nächsten Termin vormerken, damit bei Problemen nicht jeder Aufruf erneut fragt
    update_cache_save(array_merge($c ?? [], ['source' => update_source(), 'next' => time() + 3 * 3600]));
    try {
        update_check(true);
    } catch (Throwable $e) {
        // wird unter „Backup & Update“ angezeigt
    }
}

/** Versionshinweise (meist Markdown) als einfachen, sicheren HTML-Text ausgeben */
function update_notes_html(string $notes, int $max = 1500): string
{
    $t = str_replace(["\r\n", "\r"], "\n", trim($notes));
    $t = preg_replace('~<!--.*?-->~s', '', $t);
    $t = preg_replace('~^#{1,6}\s*~m', '', (string) $t);
    $t = preg_replace('~^\s*[-*+]\s+~m', '• ', (string) $t);
    $t = preg_replace('~\*\*(.+?)\*\*|__(.+?)__~', '$1$2', (string) $t);
    $t = preg_replace('~\[([^\]]+)\]\((https?://[^)\s]+)\)~', '$1', (string) $t);
    $t = preg_replace('~`([^`\n]+)`~', '$1', (string) $t);
    $t = trim((string) preg_replace("~\n{3,}~", "\n\n", (string) $t));
    $len = function_exists('mb_strlen') ? mb_strlen($t) : strlen($t);
    if ($len > $max) {
        $t = rtrim(function_exists('mb_substr') ? mb_substr($t, 0, $max) : substr($t, 0, $max)) . ' …';
    }
    return nl2br(e($t));
}
