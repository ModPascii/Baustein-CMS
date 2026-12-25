<?php
/**
 * Baustein CMS – automatische Tests (ohne Datenbank und ohne Netzwerk)
 *
 * Aufruf im Ordner des CMS:   php tools/tests.php
 * Läuft auch bei jedem Änderungsvorschlag (Pull Request) auf GitHub.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

// Kleine Platzhalter für Funktionen, die sonst aus dem CMS-Kern kommen
define('CMS', true);
define('CMS_VERSION', '1.2.0');
define('CMS_UPDATE_SOURCE', '');
define('CMS_ROOT', sys_get_temp_dir() . '/baustein-tests-' . getmypid());
function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
$GLOBALS['TEST_SETTINGS'] = [];
function setting(string $n, $d = '')
{
    return $GLOBALS['TEST_SETTINGS'][$n] ?? $d;
}
function set_setting(string $n, $v): void
{
    $GLOBALS['TEST_SETTINGS'][$n] = (string) $v;
}

function base_path(): string
{
    return '';
}

$root = dirname(__DIR__);
require $root . '/core/updates.php';
require $root . '/core/credit.php';
require $root . '/core/social.php';
require $root . '/core/redirects.php';
require $root . '/core/media.php';
require $root . '/core/plugins.php';
require $root . '/core/plugin-updates.php';

$ok = 0;
$fail = 0;
function check(string $name, bool $cond): void
{
    global $ok, $fail;
    if ($cond) {
        $ok++;
    } else {
        $fail++;
        echo "FEHLER: $name\n";
    }
}

/* Versionsnummern in core/bootstrap.php und install.php ------------------- */
$ver = function (string $file) use ($root): string {
    return preg_match("/define\\('CMS_VERSION',\\s*'([^']+)'\\)/", (string) file_get_contents($root . '/' . $file), $m) ? $m[1] : '';
};
check('Version in core/bootstrap.php und install.php gleich', $ver('core/bootstrap.php') !== '' && $ver('core/bootstrap.php') === $ver('install.php'));

/* Update-Quelle in eine Schnittstellen-Adresse umwandeln ---------------------- */
check('github', update_endpoint('https://github.com/max/baustein-cms') === 'https://api.github.com/repos/max/baustein-cms/releases/latest');
check('github mit Schrägstrich', update_endpoint('https://github.com/max/baustein-cms/') === 'https://api.github.com/repos/max/baustein-cms/releases/latest');
check('github .git', update_endpoint('https://github.com/max/baustein-cms.git') === 'https://api.github.com/repos/max/baustein-cms/releases/latest');
check('github /releases', update_endpoint('https://github.com/max/baustein-cms/releases') === 'https://api.github.com/repos/max/baustein-cms/releases/latest');
check('codeberg', update_endpoint('https://codeberg.org/max/baustein') === 'https://codeberg.org/api/v1/repos/max/baustein/releases/latest');
check('codeberg-API bleibt', update_endpoint('https://codeberg.org/api/v1/repos/max/baustein/releases/latest') === 'https://codeberg.org/api/v1/repos/max/baustein/releases/latest');
check('eigene JSON-Adresse bleibt', update_endpoint('https://example.com/latest.json') === 'https://example.com/latest.json');
check('Kurzform', update_source_label('https://github.com/max/baustein-cms.git') === 'github.com/max/baustein-cms');

/* Antwort von GitHub auswerten ---------------------------------------------- */
$gh = [
    'tag_name' => 'v1.3.0',
    'html_url' => 'https://github.com/max/baustein-cms/releases/tag/v1.3.0',
    'body' => "## Neu\n- **Fett**, `code` und [Link](https://x.de)\n<!-- kommentar -->",
    'assets' => [
        ['name' => 'quellcode.zip', 'browser_download_url' => 'https://github.com/a/quellcode.zip', 'digest' => 'sha256:' . str_repeat('a', 64)],
        ['name' => 'baustein-cms-1.3.0.zip', 'browser_download_url' => 'https://github.com/max/baustein-cms/releases/download/v1.3.0/baustein-cms-1.3.0.zip', 'digest' => 'sha256:' . str_repeat('B', 64)],
        ['name' => 'notes.txt', 'browser_download_url' => 'https://github.com/a/notes.txt'],
    ],
];
$i = update_parse($gh);
check('Version ohne v', $i['version'] === '1.3.0');
check('ZIP mit „baustein“ im Namen hat Vorrang', substr($i['url'], -22) === 'baustein-cms-1.3.0.zip');
check('Prüfsumme', $i['sha256'] === str_repeat('b', 64));
check('Seite', $i['page'] === $gh['html_url']);
check('neuer', update_is_newer($i));
$h = update_notes_html($i['notes']);
check('Markdown wird zu Text', strpos($h, 'Neu<br />') === 0 && strpos($h, '• Fett, code und Link') !== false && strpos($h, 'kommentar') === false);
check('HTML wird maskiert', strpos(update_notes_html('<script>alert(1)</script>'), '<script>') === false);

$i = update_parse(['tag_name' => '1.2.0', 'assets' => [['name' => 'x.zip', 'browser_download_url' => 'http://unsicher/x.zip']], 'html_url' => 'http://x']);
check('Links ohne HTTPS werden verworfen', $i['url'] === '' && $i['page'] === '' && $i['sha256'] === '');
check('gleiche Version ist nicht neuer', !update_is_newer($i));
check('ältere Version ist nicht neuer', !update_is_newer(update_parse(['tag_name' => 'v1.1.9'])));
check('Patch ist neuer', update_is_newer(update_parse(['tag_name' => 'v1.2.1'])));
check('Beta ist älter als fertige Version', !update_is_newer(update_parse(['tag_name' => 'v1.2.0-beta1'])));

/* Spendenlink aus der Update-Info ------------------------------------------ */
check('Spendenlink aus Kommentar', update_parse(['tag_name' => 'v1.3.0', 'body' => "Neu\n<!-- spenden: https://buy.stripe.com/abc -->"])['donate'] === 'https://buy.stripe.com/abc');
check('Spendenlink „aus“', update_parse(['tag_name' => 'v1.3.0', 'body' => '<!--spenden: aus-->'])['donate'] === 'aus');
check('Spendenlink ohne HTTPS wird verworfen', update_parse(['tag_name' => 'v1.3.0', 'body' => '<!-- spenden: http://x.de -->'])['donate'] === '');
check('Spendenlink mit Anführungszeichen wird verworfen', donate_clean('https://x.de/"><script>') === '');
check('ohne Spendenlink leer', update_parse(['tag_name' => 'v1.3.0', 'body' => 'Neu'])['donate'] === '');
check('Spendenlink im eigenen JSON', update_parse(['version' => '2.0.0', 'donate' => 'https://example.com/spenden'])['donate'] === 'https://example.com/spenden');
check('Kommentar erscheint nicht in den Neuerungen', strpos(update_notes_html("Neu\n<!-- spenden: https://x.de -->"), 'spenden') === false);
$GLOBALS['TEST_SETTINGS'] = [];
check('ohne Prüfung gilt der feste Link', donate_url() === CMS_DONATE_URL);
set_setting('update_cache', json_encode(['source' => '', 'version' => '1.3.0', 'donate' => 'https://example.com/neu']));
check('Link aus der Update-Info hat Vorrang', donate_url() === 'https://example.com/neu');
set_setting('update_cache', json_encode(['source' => '', 'version' => '1.3.0', 'donate' => 'aus']));
check('„aus“ blendet die Box aus', donate_url() === '');
set_setting('update_url', 'https://example.com/fremd.json');
set_setting('update_cache', json_encode(['source' => 'https://example.com/fremd.json', 'version' => '1.3.0', 'donate' => 'https://fremd.example/']));
check('fremde Update-Quelle ändert den Link nicht', donate_url() === CMS_DONATE_URL);
$GLOBALS['TEST_SETTINGS'] = [];

/* Eigenes JSON-Format -------------------------------------------------------- */
$i = update_parse(['version' => '2.0.0', 'url' => 'https://example.com/b.zip', 'notes' => 'Hallo', 'sha256' => str_repeat('c', 64)]);
check('JSON-Format', $i['version'] === '2.0.0' && $i['url'] === 'https://example.com/b.zip' && $i['sha256'] === str_repeat('c', 64));
check('ungültige Prüfsumme wird ignoriert', update_parse(['version' => '2.0.0', 'sha256' => 'xyz'])['sha256'] === '');

foreach (['', 'latest', 'v', '<b>1.3</b>', '1', 'nightly-2026'] as $bad) {
    try {
        update_parse(['tag_name' => $bad]);
        check("ungültige Version '$bad' wird abgelehnt", false);
    } catch (RuntimeException $e) {
        check("ungültige Version '$bad' wird abgelehnt", true);
    }
}
foreach (['1.3', 'v1.3.0-beta.2', '1.3.0-rc1', '2.0.0+build5'] as $good) {
    try {
        update_parse(['tag_name' => $good]);
        check("gültige Version '$good'", true);
    } catch (RuntimeException $e) {
        check("gültige Version '$good'", false);
    }
}

/* Zwischenspeicher der letzten Prüfung --------------------------------------- */
set_setting('update_url', 'https://github.com/max/baustein-cms');
check('eigene Quelle', update_source() === 'https://github.com/max/baustein-cms' && !update_source_is_default());
update_cache_save(['source' => 'https://github.com/max/baustein-cms', 'version' => '1.3.0', 'url' => 'https://x/y.zip', 'newer' => true]);
check('„newer“ wird nicht gespeichert', strpos(setting('update_cache'), 'newer') === false);
check('Update verfügbar', (update_available()['version'] ?? '') === '1.3.0');
set_setting('update_url', 'https://github.com/andere/quelle');
check('andere Quelle verwirft alte Ergebnisse', update_cached() === null && update_available() === null);
set_setting('update_url', '');
check('keine Quelle', update_source() === '');
set_setting('update_auto', '1');
update_auto_check(); // darf ohne Quelle nichts tun (und nichts ins Netz schicken)
check('automatische Prüfung ohne Quelle', setting('update_cache') !== '' && update_cached() === null);

/* Hinweis „Erstellt mit Baustein CMS · © Pascii“ ---------------------------------- */
$credit = cms_credit_html();
check('Hinweis nennt Baustein CMS und Pascii', strpos($credit, 'Baustein CMS') !== false && strpos($credit, 'Pascii') !== false && strpos($credit, '©') !== false);
check('Pascii verlinkt auf das GitHub-Profil', strpos($credit, '<a href="https://github.com/ModPascii" ') !== false && strpos($credit, '>Pascii</a>') !== false);
check('Baustein CMS verlinkt auf die Projektseite', strpos($credit, '<a href="https://github.com/ModPascii/baustein-cms" ') !== false);
check('Copyright-Jahr 2026', cms_credit_years(2026) === '2026');
check('Copyright-Zeitraum ab 2027', cms_credit_years(2028) === '2026–2028');
$page = '<html><body><main><article><footer>Autor</footer></article></main>'
    . '<footer class="site-footer dunkel"><div class="footer-bottom">© 2026 Bäckerei</div></footer><script></script></body></html>';
check('Hinweis am Ende der Fußzeile des Themes', insert_cms_credit($page) === str_replace('</div></footer>', '</div>' . $credit . '</footer>', $page));
$page = '<html><body><p>Ohne Fußzeile</p></BODY></html>';
check('Hinweis vor </body>, wenn das Theme keine Fußzeile hat', insert_cms_credit($page) === '<html><body><p>Ohne Fußzeile</p>' . $credit . '</BODY></html>');
check('Hinweis auch ohne </body>', insert_cms_credit('<p>Nur Text</p>') === '<p>Nur Text</p>' . $credit);
check('Hinweis genau einmal', substr_count(insert_cms_credit('<body><footer class="site-footer"></footer></body>'), 'bs-credit') === 1);

/* Social Media: Eingaben in vollständige Adressen umwandeln ------------------------ */
check('Instagram mit @name', social_link_normalize('instagram', '@baeckerei.sonne') === 'https://www.instagram.com/baeckerei.sonne');
check('Adresse ohne https://', social_link_normalize('facebook', 'facebook.com/baeckerei') === 'https://facebook.com/baeckerei');
check('vollständige Adresse bleibt', social_link_normalize('youtube', 'https://www.youtube.com/@kanal') === 'https://www.youtube.com/@kanal');
check('WhatsApp-Nummer ohne Ländervorwahl', social_link_normalize('whatsapp', '0170 123 45 67') === 'https://wa.me/491701234567');
check('WhatsApp-Nummer mit +41', social_link_normalize('whatsapp', '+41 79 123 45 67') === 'https://wa.me/41791234567');
check('WhatsApp-Nummer mit 0043', social_link_normalize('whatsapp', '0043 664 1234567') === 'https://wa.me/436641234567');
check('Unsinn wird abgelehnt', social_link_normalize('instagram', 'nur text') === '');
check('javascript: wird abgelehnt', social_link_normalize('instagram', 'javascript:alert(1)') === '');
check('Anführungszeichen werden abgelehnt', social_link_normalize('x', 'https://x.com/a"onmouseover=1') === '');
check('unbekanntes Netzwerk', social_link_normalize('myspace', 'https://myspace.com/a') === '');
check('leeres Feld', social_link_normalize('instagram', '  ') === '');
check('Symbol ist SVG', strpos(social_icon('instagram'), '<svg') === 0 && social_icon('gibtsnicht') === '');

/* Seite nicht gefunden ----------------------------------------------------------- */
check('normale Adresse wird gezählt', !not_found_ignored('ueber-uns-alt'));
check('WordPress-Suche wird ignoriert', not_found_ignored('wp-login.php') && not_found_ignored('blog/wp-admin/install.php'));
check('.env und PHP werden ignoriert', not_found_ignored('.env') && not_found_ignored('alt/index.php') && not_found_ignored('backup.zip'));
check('Bilder werden gezählt', !not_found_ignored('uploads/2025/01/foto.jpg'));
check('Herkunft: eigene Seite als Pfad', not_found_referrer('https://www.baeckerei.de/kontakt?x=1', 'www.baeckerei.de:443') === '/kontakt');
check('Herkunft: fremde Seite nur mit Namen', not_found_referrer('https://www.google.de/search?q=geheim', 'baeckerei.de') === 'google.de');
check('Herkunft: leer', not_found_referrer('', 'baeckerei.de') === '');
$routes = ['ueber-uns', 'kontakt', 'blog/hallo-welt', 'impressum'];
check('Vorschlag bei Tippfehler', suggest_redirect_target('ueber-un', $routes) === '/ueber-uns');
check('Vorschlag bei alter Endung', suggest_redirect_target('kontakt.html', $routes) === '/kontakt');
check('Vorschlag für alten Blog-Pfad', suggest_redirect_target('2019/05/hallo-welt', $routes) === '/blog/hallo-welt');
check('kein Vorschlag ohne Ähnlichkeit', suggest_redirect_target('preisliste', $routes) === '');

/* Bearbeitete Bilder bekommen eine neue Adresse ----------------------------------- */
set_setting('media_versions', json_encode(['uploads/2026/12/a.jpg' => 123]));
unset($GLOBALS['BS_MEDIA_VERSIONS']);
check('Version des Bildes', media_version('uploads/2026/12/a.jpg') === '123');
check('Version auch für kleinere Fassungen', media_version('uploads/2026/12/sizes/a.jpg-480.webp') === '123');
check('unbearbeitetes Bild ohne Version', media_version('uploads/2026/12/b.jpg') === '' && media_version('uploads/2026/12/sizes/b.jpg-480.webp') === '');
media_version_set('uploads/2026/12/b.jpg', 456);
media_version_set('uploads/2026/12/a.jpg', null);
unset($GLOBALS['BS_MEDIA_VERSIONS']);
check('Version setzen und entfernen', media_version('uploads/2026/12/b.jpg') === '456' && media_version('uploads/2026/12/a.jpg') === '');
for ($i = 0; $i < 510; $i++) {
    media_version_set('uploads/x/' . $i . '.jpg', $i);
}
check('höchstens 500 Versionen', count(media_versions()) === 500 && media_version('uploads/x/509.jpg') === '509' && media_version('uploads/x/0.jpg') === '');
check('GIF und SVG lassen sich nicht bearbeiten', !media_can_edit(['path' => 'uploads/a.gif']) && !media_can_edit(['path' => 'uploads/a.svg']));

/* Plugin-Updates -------------------------------------------------------------------- */
foreach (glob($root . '/plugins/*/plugin.php') ?: [] as $pf) {
    $ph = plugin_header($pf);
    check('Plugin ' . basename(dirname($pf)) . ' hat Name, Version und Autor', $ph['name'] !== '' && $ph['author'] !== '' && preg_match('~^\d+(\.\d+)*~', $ph['version']) === 1);
}
$mine = ['version' => '1.0', 'author' => 'Baustein CMS'];
check('höhere Version ist ein Update', plugin_is_update(['version' => '1.1', 'author' => 'Baustein CMS'], $mine));
check('gleiche Version ist kein Update', !plugin_is_update(['version' => '1.0', 'author' => 'Baustein CMS'], $mine));
check('ältere Version ist kein Update', !plugin_is_update(['version' => '0.9', 'author' => 'Baustein CMS'], $mine));
check('anderer Autor ist kein Update', !plugin_is_update(['version' => '2.0', 'author' => 'Jemand'], $mine));
check('eigenes Plugin ohne Version wird nie ersetzt', !plugin_is_update(['version' => '2.0', 'author' => 'Baustein CMS'], ['version' => '', 'author' => 'Baustein CMS']));
check('Autor ohne Groß-/Kleinschreibung', plugin_is_update(['version' => '1.0.1', 'author' => 'baustein cms'], $mine));

$kp = sodium_crypto_sign_keypair();
$pub = base64_encode(sodium_crypto_sign_publickey($kp));
$listJson = json_encode(['format' => 1, 'plugins' => [
    'karte' => ['name' => 'Karte', 'version' => '1.1', 'author' => 'Baustein CMS', 'url' => 'https://example.org/karte-1.1.zip', 'sha256' => str_repeat('a', 64)],
    'termine' => ['name' => 'Termine', 'version' => '2.0', 'author' => 'Baustein CMS', 'requires' => '9.0', 'url' => 'https://example.org/t.zip', 'sha256' => str_repeat('b', 64)],
    'ohne-summe' => ['version' => '5.0', 'author' => 'Baustein CMS', 'url' => 'https://example.org/x.zip'],
    'nur-http' => ['version' => '5.0', 'author' => 'Baustein CMS', 'url' => 'http://example.org/x.zip', 'sha256' => str_repeat('c', 64)],
    '../boese' => ['version' => '5.0', 'author' => 'Baustein CMS', 'url' => 'https://example.org/x.zip', 'sha256' => str_repeat('c', 64)],
]]);
$sig = base64_encode(sodium_crypto_sign_detached($listJson, sodium_crypto_sign_secretkey($kp)));
$parsed = plugin_updates_parse($listJson, $sig, $pub);
check('unterschriebene Liste wird gelesen', isset($parsed['karte'], $parsed['termine']) && $parsed['karte']['version'] === '1.1');
check('Einträge ohne Prüfsumme, ohne HTTPS oder mit falschem Namen werden verworfen', count($parsed) === 2);
$threw = function (callable $f): bool {
    try {
        $f();
    } catch (RuntimeException $e) {
        return true;
    }
    return false;
};
check('veränderte Liste wird abgelehnt', $threw(function () use ($listJson, $sig, $pub) {
    plugin_updates_parse(str_replace('1.1', '9.9', $listJson), $sig, $pub);
}));
check('fremder Schlüssel wird abgelehnt', $threw(function () use ($listJson, $sig) {
    plugin_updates_parse($listJson, $sig, base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
}));
check('fehlende Unterschrift wird abgelehnt', $threw(function () use ($listJson, $pub) {
    plugin_updates_parse($listJson, '', $pub);
}));
$inst = [
    'karte' => ['version' => '1.0', 'author' => 'Baustein CMS'],
    'termine' => ['version' => '1.0', 'author' => 'Baustein CMS'],
];
$m = plugin_updates_match($inst, $parsed, '1.2.4');
check('Update nur für installierte Plugins mit passender CMS-Version', array_keys($m) === ['karte']);
check('nicht installierte Plugins werden nicht angeboten', plugin_updates_match([], $parsed, '1.2.4') === []);
check('eigenes Plugin mit gleichem Ordnernamen wird nicht ersetzt', plugin_updates_match(['karte' => ['version' => '1.0', 'author' => 'Ich']], $parsed, '1.2.4') === []);
check('Katalog zeigt nur nicht installierte, passende Plugins', array_keys(plugin_catalog_match(['karte' => $inst['karte']], $parsed, '1.2.4')) === [] && array_keys(plugin_catalog_match([], $parsed, '9.0')) === ['karte', 'termine']);
check('Katalog ohne Plugins mit zu neuer CMS-Anforderung', array_keys(plugin_catalog_match([], $parsed, '1.2.4')) === ['karte']);
check('Beschreibung wird gelesen', array_key_exists('description', $parsed['karte']));
/* Unterschriebene CMS-Updates -------------------------------------------------------- */
$rel = update_parse(['tag_name' => 'v1.2.6', 'body' => '', 'html_url' => 'https://github.com/x/y', 'assets' => [
    ['name' => 'baustein-cms-1.2.6.zip', 'browser_download_url' => 'https://github.com/x/y/baustein-cms-1.2.6.zip', 'digest' => 'sha256:' . str_repeat('a', 64)],
    ['name' => 'baustein-cms-1.2.6.zip.sig', 'browser_download_url' => 'https://github.com/x/y/baustein-cms-1.2.6.zip.sig'],
]]);
check('Unterschrift im Release wird gefunden', $rel['sig'] === 'https://github.com/x/y/baustein-cms-1.2.6.zip.sig');
$rel = update_parse(['tag_name' => 'v1.2.4', 'assets' => [['name' => 'baustein-cms-1.2.4.zip', 'browser_download_url' => 'https://github.com/x/y/a.zip']]]);
check('altes Release ohne Unterschrift', $rel['sig'] === '');
$zf = tempnam(sys_get_temp_dir(), 'bsz');
file_put_contents($zf, 'Inhalt der ZIP');
$zsig = base64_encode(sodium_crypto_sign_detached('Inhalt der ZIP', sodium_crypto_sign_secretkey($kp)));
check('passende Unterschrift wird angenommen', !$threw(function () use ($zf, $zsig, $pub) {
    update_verify_signature($zf, $zsig, $pub);
}));
file_put_contents($zf, 'Inhalt der ZIP, verändert');
check('veränderte ZIP wird abgelehnt', $threw(function () use ($zf, $zsig, $pub) {
    update_verify_signature($zf, $zsig, $pub);
}));
check('fehlende Unterschrift wird abgelehnt', $threw(function () use ($zf, $pub) {
    update_verify_signature($zf, '', $pub);
}));
@unlink($zf);

/* Vorschaubilder ---------------------------------------------------------------------- */
check('SVG-Bild als data:-Adresse', plugin_icon_clean('data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=') !== '');
check('anderes Bildformat wird verworfen', plugin_icon_clean('data:text/html;base64,PHNjcmlwdD4=') === '' && plugin_icon_clean('https://x/y.svg') === '');
check('Anführungszeichen im Bild werden verworfen', plugin_icon_clean('data:image/svg+xml;base64,AAA" onerror="x') === '');
foreach (glob($root . '/plugins/*/icon.svg') ?: [] as $ic) {
    check('Bild ' . basename(dirname($ic)) . ' ist ein kleines SVG', filesize($ic) <= 12000 && strpos((string) file_get_contents($ic), '<svg') !== false);
}

/* Sicherung und Zurücksetzen eines Plugins ------------------------------------------- */
if (class_exists('ZipArchive')) {
    require_once $root . '/core/system.php';
    @mkdir(CMS_ROOT . '/plugins/test-plugin', 0755, true);
    @mkdir(CMS_ROOT . '/data', 0755, true);
    file_put_contents(CMS_ROOT . '/plugins/test-plugin/plugin.php', "<?php\n/**\n * Plugin Name: Test\n * Version: 1.0\n * Author: Baustein CMS\n */\n");
    plugin_backup('test-plugin');
    $bk = plugin_backups('test-plugin');
    check('Sicherung vor dem Update', count($bk) === 1 && $bk[0]['version'] === '1.0');
    file_put_contents(CMS_ROOT . '/plugins/test-plugin/plugin.php', "<?php\n/**\n * Plugin Name: Test\n * Version: 1.1\n * Author: Baustein CMS\n */\n");
    check('Zurücksetzen auf die gesicherte Version', plugin_rollback('test-plugin') === '1.0'
        && plugin_header(CMS_ROOT . '/plugins/test-plugin/plugin.php')['version'] === '1.0' && plugin_backups('test-plugin') === []);
    for ($i = 1; $i <= 5; $i++) {
        file_put_contents(plugin_backup_dir() . '/test-plugin--0.' . $i . '--2026-01-0' . $i . '-120000.zip', 'x');
    }
    plugin_backup('test-plugin');
    check('höchstens 3 Sicherungen pro Plugin, die neueste bleibt', count(plugin_backups('test-plugin')) === 3 && plugin_backups('test-plugin')[0]['version'] === '1.0');
    rrmdir(CMS_ROOT);
}

/* E-Mail-Gestaltung --------------------------------------------------------------- */
function site_name(): string
{
    return 'Bäckerei <Sonne>';
}
function apply_filters(string $h, $v)
{
    return $v;
}
function valid_color(?string $c, string $fallback): string
{
    return preg_match('/^#[0-9a-f]{6}$/i', trim((string) $c)) ? trim((string) $c) : $fallback;
}
function url(string $r = ''): string
{
    return '/';
}
function absolute_url(string $p = ''): string
{
    return 'https://example.com' . $p;
}
require $root . '/core/mail-design.php';
check('Platzhalter werden ersetzt', mail_fill('Hallo {name}, {x}', ['name' => 'Anna']) === 'Hallo Anna, {x}');
check('leerer Name: „Hallo,“', mail_fill('Hallo {name},', ['name' => '']) === 'Hallo,');
check('leerer Platzhalter allein in einer Zeile fällt weg', mail_fill("A\n\n{nachricht}\n\nB", ['nachricht' => '']) === "A\n\nB");
[$ms, $mb] = mail_template('passwort', ['name' => 'Anna', 'benutzername' => 'anna', 'link' => 'https://x.test/r']);
check('Vorlage Passwort mit Link', $ms === 'Neues Passwort für Bäckerei <Sonne>' && strpos($mb, "https://x.test/r") !== false && strpos($mb, 'Hallo Anna,') === 0);
$GLOBALS['TEST_SETTINGS']['mail_tpl_passwort'] = json_encode(['subject' => 'Hi {name}', 'body' => 'ohne Link']);
[$ms, $mb] = mail_template('passwort', ['name' => 'Anna', 'benutzername' => 'anna', 'link' => 'https://x.test/r']);
check('eigener Betreff wird benutzt', $ms === 'Hi Anna');
check('eigener Text ohne Pflicht-Link fällt auf den Standard zurück', strpos($mb, 'https://x.test/r') !== false);
unset($GLOBALS['TEST_SETTINGS']['mail_tpl_passwort']);
$h = mail_text_to_html("Hallo <b>,\n\nKlick:\nhttps://x.test/a?b=1&c=2\n\n-- \nFuß", '#ff0000');
check('HTML: Text wird maskiert', strpos($h, '&lt;b&gt;') !== false && strpos($h, '<b>') === false);
check('HTML: Link allein in der Zeile wird zum Knopf', strpos($h, 'Link öffnen') !== false && strpos($h, 'href="https://x.test/a?b=1&amp;c=2"') !== false);
check('HTML: Signatur klein darunter', strpos($h, 'font-size:13px') !== false && strpos($h, 'Fuß') !== false);
$full = mail_render_html('Betreff', 'Text', mail_design(['color' => '#00aa00', 'logo_mode' => 'name']));
check('HTML: Farbe und Name der Website (maskiert)', strpos($full, '#00aa00') !== false && strpos($full, 'Bäckerei &lt;Sonne&gt;') !== false);
check('HTML: ungültige Farbe fällt zurück', mail_design(['color' => 'red;x'])['color'] === '#2563eb');
check('HTML: SVG-Logo wird in E-Mails nicht benutzt', mail_logo_url(mail_design(['logo_mode' => 'own', 'logo' => 'uploads/logo.svg'])) === '');
check('Kontrastfarbe auf hell/dunkel', mail_contrast_color('#ffee00') === '#111111' && mail_contrast_color('#1e3a8a') === '#ffffff');

check('Bootstrap enthält einen gültigen öffentlichen Schlüssel', preg_match("/define\\('CMS_PLUGIN_KEY',\\s*'([^']+)'\\)/", (string) file_get_contents($root . '/core/bootstrap.php'), $km) === 1 && strlen((string) base64_decode($km[1], true)) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);

// Plugin „Gaming“: Adressen und Antworten der Spielserver
require_once $root . '/plugins/gaming/inc/query.php';
$a = bs_gm_parse_address('Play.Example.com:25570', 'minecraft');
check('Gaming: Adresse mit Port', $a === ['host' => 'play.example.com', 'port' => 25570, 'cfx' => '']);
check('Gaming: IPv6 in Klammern', (bs_gm_parse_address('[2001:db8::1]:19132', 'bedrock')['host'] ?? '') === '2001:db8::1');
check('Gaming: cfx.re-Link', (bs_gm_parse_address('https://cfx.re/join/AB12cd', 'fivem')['cfx'] ?? '') === 'ab12cd');
check('Gaming: ungültige Adressen', bs_gm_parse_address('a b.de', 'minecraft') === null && bs_gm_parse_address('x.de:99999', 'minecraft') === null && bs_gm_parse_address('x.de/pfad?x', 'minecraft') === null);
$r = bs_gm_java_parse('{"version":{"name":"Paper 1.21"},"players":{"online":3,"max":20,"sample":[{"name":"Alex"},{"name":"§aKauf jetzt!"}]},"description":{"text":"§6Hallo ","extra":[{"text":"Welt"}]},"favicon":"javascript:x"}');
check('Gaming: Minecraft Java', $r && $r['players'] === 3 && $r['max'] === 20 && $r['motd'] === 'Hallo Welt' && $r['names'] === ['Alex'] && $r['icon'] === '');
check('Gaming: kaputte Antwort wird verworfen', bs_gm_java_parse('{"x":1}') === null && bs_gm_a2s_parse("\xff\xff\xff\xffI\x11Name") === null && bs_gm_bedrock_parse("\x1c") === null);
$f = 'MCPE;Unser Server;800;1.21.50;4;20;123;Welt;Survival';
$r = bs_gm_bedrock_parse("\x1c" . str_repeat("\0", 16) . BS_GM_RAKNET . pack('n', strlen($f)) . $f);
check('Gaming: Minecraft Bedrock', $r && $r['players'] === 4 && $r['version'] === '1.21.50' && $r['map'] === 'Welt');
$r = bs_gm_a2s_parse("\xff\xff\xff\xffI\x11Mein CS2\0de_dust2\0csgo\0CS2\0" . pack('v', 730) . chr(12) . chr(24) . chr(2) . "dl\0\1" . "1.40\0");
check('Gaming: Steam ohne Bots', $r && $r['players'] === 10 && $r['max'] === 24 && $r['map'] === 'de_dust2' && $r['version'] === '1.40');

// Plugin „Turniere“: Turnierbaum und Tabelle
require_once $root . '/plugins/turniere/inc/bracket.php';
check('Turniere: Setzliste', bs_tu_seed_order(8) === [1, 8, 4, 5, 2, 7, 3, 6]);
$allOk = true;
for ($n = 2; $n <= 33; $n++) { // jede Teilnehmerzahl einmal ganz durchspielen: Platz 1 der Setzliste gewinnt immer
    $m = bs_tu_build_ko(range(1, $n), true);
    $played = 0;
    for ($i = 0; $i < 200 && !bs_tu_finished($m, true); $i++) {
        foreach ($m as $k => $x) {
            if (!$x['winner'] && $x['t1'] && $x['t2']) {
                $m = bs_tu_result($m, $k, $x['t1'] < $x['t2'] ? 2 : 1, $x['t1'] < $x['t2'] ? 1 : 2, true);
                $played++;
                break;
            }
        }
    }
    $last = bs_tu_rounds($m);
    $allOk = $allOk && bs_tu_finished($m, true) && $m["main-$last-0"]['winner'] === 1 && $played === $n - 1 + ($n >= 4 ? 1 : 0);
}
check('Turniere: K.-o. mit 2 bis 33 Teilnehmern', $allOk);
$m = bs_tu_build_ko([1, 2, 3, 4], false);
$m = bs_tu_result(bs_tu_result(bs_tu_result($m, 'main-1-0', 2, 0, true), 'main-1-1', 2, 0, true), 'main-2-0', 3, 1, true);
$m = bs_tu_result($m, 'main-1-0', 0, 2, true);
check('Turniere: Korrektur im Halbfinale löscht das alte Finale', $m['main-2-0']['t1'] === 4 && $m['main-2-0']['s1'] === null && $m['main-2-0']['winner'] === 0);
try {
    bs_tu_result($m, 'main-2-0', 1, 1, true);
    check('Turniere: kein Unentschieden im K.-o.', false);
} catch (InvalidArgumentException $e) {
    check('Turniere: kein Unentschieden im K.-o.', true);
}
$allOk = true;
for ($n = 2; $n <= 20; $n++) {
    $pairs = $days = [];
    foreach (bs_tu_build_league(range(1, $n)) as $x) {
        $pairs[min($x['t1'], $x['t2']) . '-' . max($x['t1'], $x['t2'])] = 1;
        $days[] = $x['round'] . ':' . $x['t1'];
        $days[] = $x['round'] . ':' . $x['t2'];
    }
    $allOk = $allOk && count($pairs) === $n * ($n - 1) / 2 && count($days) === $n * ($n - 1) && count(array_unique($days)) === count($days);
}
check('Turniere: Liga, jeder einmal gegen jeden und nie doppelt am selben Spieltag', $allOk);
$m = ['a' => ['s1' => 2, 's2' => 2] + bs_tu_match('main', 1, 0, 1, 2), 'b' => ['s1' => 1, 's2' => 0] + bs_tu_match('main', 2, 0, 3, 1)];
$t = bs_tu_table([1, 2, 3], $m);
check('Turniere: Tabelle', array_column($t, 'id') === [3, 2, 1] && array_column($t, 'points') === [3, 1, 1]);

echo "$ok Tests bestanden, $fail fehlgeschlagen\n";
exit($fail > 0 ? 1 : 0);
