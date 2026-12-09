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

$root = dirname(__DIR__);
require $root . '/core/updates.php';
require $root . '/core/credit.php';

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

echo "$ok Tests bestanden, $fail fehlgeschlagen\n";
exit($fail > 0 ? 1 : 0);
