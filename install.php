<?php
/**
 * Baustein CMS – Installations-Assistent
 * Einfach im Browser aufrufen: https://deine-domain.de/install.php
 */
define('CMS', true);
define('CMS_VERSION', '1.2.5');
define('CMS_ROOT', __DIR__);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require __DIR__ . '/core/functions.php';
require __DIR__ . '/core/db.php';
require __DIR__ . '/core/hooks.php';
require __DIR__ . '/core/migrate.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');

$installed = is_file(CMS_ROOT . '/config.php');

/* Voraussetzungen prüfen --------------------------------------------------- */
$hasSqlite = extension_loaded('pdo_sqlite');
$hasMysql = extension_loaded('pdo_mysql');
$checks = [
    ['PHP-Version ' . PHP_VERSION . ' (mind. 8.0)', version_compare(PHP_VERSION, '8.0.0', '>='), true],
    ['PDO-Datenbankschnittstelle', extension_loaded('pdo'), true],
    ['SQLite oder MySQL verfügbar', $hasSqlite || $hasMysql, true],
    ['Hauptordner beschreibbar (für config.php)', is_writable(CMS_ROOT), true],
    ['Ordner „uploads“ beschreibbar', is_dir(CMS_ROOT . '/uploads') ? is_writable(CMS_ROOT . '/uploads') : is_writable(CMS_ROOT), true],
    ['Ordner „data“ beschreibbar', is_dir(CMS_ROOT . '/data') ? is_writable(CMS_ROOT . '/data') : is_writable(CMS_ROOT), true],
    ['DOM-Erweiterung (Text-Bereinigung)', class_exists('DOMDocument'), false],
    ['Fileinfo-Erweiterung (Upload-Prüfung)', function_exists('finfo_open'), false],
    ['GD-Erweiterung (Bilder verkleinern)', function_exists('imagecreatetruecolor'), false],
    ['mbstring-Erweiterung', function_exists('mb_strlen'), false],
];
$requirementsOk = true;
foreach ($checks as $c) {
    if ($c[2] && !$c[1]) {
        $requirementsOk = false;
    }
}

$software = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
$prettyDefault = PHP_SAPI === 'cli-server' || strpos($software, 'apache') !== false || strpos($software, 'litespeed') !== false;

$v = [
    'site_title' => '',
    'tagline' => '',
    'username' => 'admin',
    'email' => '',
    'driver' => $hasSqlite ? 'sqlite' : 'mysql',
    'db_host' => 'localhost',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',
    'db_prefix' => 'bs_',
    'pretty_urls' => $prettyDefault ? '1' : '0',
    'sample' => '1',
];
$errors = [];
$done = false;

if (!$installed && $requirementsOk && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    foreach ($v as $k => $_) {
        if (in_array($k, ['pretty_urls', 'sample'], true)) {
            $v[$k] = isset($_POST[$k]) ? '1' : '0';
        } else {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
    }
    $pw = (string) ($_POST['password'] ?? '');
    $pw2 = (string) ($_POST['password2'] ?? '');

    if ($v['site_title'] === '') {
        $errors[] = 'Bitte gib einen Namen für deine Website ein.';
    }
    if (!preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $v['username'])) {
        $errors[] = 'Der Benutzername muss 3–60 Zeichen lang sein (Buchstaben, Zahlen, Punkt, Minus, Unterstrich).';
    }
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Die E-Mail-Adresse ist ungültig.';
    }
    if (strlen($pw) < 8) {
        $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    } elseif ($pw !== $pw2) {
        $errors[] = 'Die beiden Passwörter stimmen nicht überein.';
    }
    if (!in_array($v['driver'], ['sqlite', 'mysql'], true)) {
        $v['driver'] = 'sqlite';
    }
    if ($v['driver'] === 'sqlite' && !$hasSqlite) {
        $errors[] = 'SQLite ist auf diesem Server nicht verfügbar. Bitte wähle MySQL.';
    }
    if ($v['driver'] === 'mysql') {
        if (!$hasMysql) {
            $errors[] = 'MySQL (pdo_mysql) ist auf diesem Server nicht verfügbar.';
        }
        if ($v['db_name'] === '' || $v['db_user'] === '') {
            $errors[] = 'Bitte gib Datenbankname und Benutzer an.';
        }
    }
    if (!preg_match('/^[A-Za-z0-9_]{0,20}$/', $v['db_prefix'])) {
        $errors[] = 'Das Tabellen-Präfix darf nur Buchstaben, Zahlen und _ enthalten.';
    }

    if (!$errors) {
        $sqliteFile = '';
        try {
            if ($v['driver'] === 'sqlite') {
                $dataDir = CMS_ROOT . '/data';
                if (!is_dir($dataDir) && !@mkdir($dataDir, 0755, true)) {
                    throw new RuntimeException('Der Ordner „data“ konnte nicht angelegt werden.');
                }
                protect_dir($dataDir);
                $sqliteFile = 'baustein-' . bin2hex(random_bytes(8)) . '.sqlite';
                $cfg = ['driver' => 'sqlite', 'path' => $dataDir . '/' . $sqliteFile, 'prefix' => $v['db_prefix']];
            } else {
                $cfg = ['driver' => 'mysql', 'host' => $v['db_host'], 'name' => $v['db_name'], 'user' => $v['db_user'],
                    'pass' => (string) ($_POST['db_pass'] ?? ''), 'prefix' => $v['db_prefix']];
            }
            $GLOBALS['DB_CFG'] = $cfg;
            db(db_connect($cfg));

            $exists = true;
            try {
                q('SELECT 1 FROM {posts} LIMIT 1');
            } catch (Throwable $e) {
                $exists = false;
            }
            if ($exists) {
                throw new RuntimeException('In dieser Datenbank gibt es bereits eine Installation mit dem Präfix „' . $v['db_prefix'] . '“. Bitte wähle ein anderes Präfix.');
            }

            foreach (schema_statements($cfg['driver']) as $stmt) {
                db()->exec(sql($stmt));
            }

            $now = now();
            $uid = db_insert('users', [
                'username' => $v['username'],
                'email' => $v['email'],
                'display_name' => $v['username'],
                'password' => password_hash($pw, PASSWORD_DEFAULT),
                'role' => 'admin',
                'created_at' => $now,
            ]);

            $settings = [
                'site_title' => $v['site_title'],
                'tagline' => $v['tagline'],
                'theme' => 'standard',
                'accent_color' => '#2563eb',
                'font_body' => 'system',
                'font_heading' => 'system',
                'button_shape' => 'soft',
                'header_style' => 'light',
                'footer_text' => '© {jahr} {name}',
                'posts_per_page' => '9',
                'pretty_urls' => $v['pretty_urls'],
                'noindex' => '0',
                'maintenance' => '0',
                'timezone' => 'Europe/Berlin',
                'active_plugins' => '[]',
                'home_page' => '0',
                'contact_email' => $v['email'],
                'mail_from_name' => $v['site_title'],
                // Adresse der Website für Links in E-Mails (siehe remember_site_origin())
                'site_origin' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')),
            ];
            foreach ($settings as $name => $val) {
                q('INSERT INTO {settings} (name, val) VALUES (?, ?)', [$name, $val]);
            }

            // Tabellen und Spalten der neueren Versionen anlegen (setzt auch db_version)
            run_migrations(1);

            if ($v['sample'] === '1') {
                install_sample_content($uid, $v['site_title']);
            }

            update_htaccess_base();

            $config = "<?php\n"
                . "/**\n * Baustein CMS – Konfiguration (erstellt am " . date('d.m.Y H:i') . ")\n"
                . " * Diese Datei enthält Zugangsdaten. Nicht weitergeben!\n */\n"
                . "define('DB_DRIVER', " . var_export($cfg['driver'], true) . ");\n";
            if ($cfg['driver'] === 'sqlite') {
                $config .= "define('DB_PATH', __DIR__ . " . var_export('/data/' . $sqliteFile, true) . ");\n";
            } else {
                $config .= "define('DB_HOST', " . var_export($cfg['host'], true) . ");\n"
                    . "define('DB_NAME', " . var_export($cfg['name'], true) . ");\n"
                    . "define('DB_USER', " . var_export($cfg['user'], true) . ");\n"
                    . "define('DB_PASS', " . var_export($cfg['pass'], true) . ");\n";
            }
            $config .= "define('DB_PREFIX', " . var_export($cfg['prefix'], true) . ");\n"
                . "define('SECRET_KEY', " . var_export(bin2hex(random_bytes(32)), true) . ");\n"
                . "\n// Auf true setzen, um Fehlermeldungen anzuzeigen (nur zur Fehlersuche!)\n"
                . "define('DEBUG', false);\n";

            if (file_put_contents(CMS_ROOT . '/config.php', $config, LOCK_EX) === false) {
                throw new RuntimeException('config.php konnte nicht geschrieben werden. Bitte prüfe die Schreibrechte des Hauptordners.');
            }
            @chmod(CMS_ROOT . '/config.php', 0640);
            if (!is_dir(CMS_ROOT . '/uploads')) {
                @mkdir(CMS_ROOT . '/uploads', 0755, true);
            }
            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'Installation fehlgeschlagen: ' . $e->getMessage();
            if ($sqliteFile !== '' && is_file(CMS_ROOT . '/data/' . $sqliteFile)) {
                $GLOBALS['DB_CFG'] = null;
                @unlink(CMS_ROOT . '/data/' . $sqliteFile);
            }
        }
    }
}

/* Hilfsfunktionen ----------------------------------------------------------- */

function protect_dir(string $dir): void
{
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
}

function update_htaccess_base(): void
{
    $file = CMS_ROOT . '/.htaccess';
    if (!is_file($file) || !is_writable($file)) {
        return;
    }
    $c = (string) file_get_contents($file);
    $c = preg_replace('/^(\s*)RewriteBase\s+\S+/m', '$1RewriteBase ' . base_path() . '/', $c, 1);
    @file_put_contents($file, $c);
}

function blk(string $type, array $data): array
{
    return ['id' => 'b' . bin2hex(random_bytes(4)), 'type' => $type, 'data' => $data];
}

function add_post(string $type, string $title, string $slug, array $blocks, int $uid, array $extra = []): int
{
    $now = now();
    return db_insert('posts', $extra + [
        'type' => $type,
        'title' => $title,
        'slug' => $slug,
        'content' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'excerpt' => '',
        'meta_description' => '',
        'featured_image' => '',
        'template' => 'default',
        'status' => 'published',
        'author_id' => $uid,
        'created_at' => $now,
        'updated_at' => $now,
        'published_at' => $now,
    ]);
}

function install_sample_content(int $uid, string $site): void
{
    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => 'Willkommen bei ' . $site,
            'text' => "Diese Startseite wurde mit Baustein CMS gebaut.\nÄndere sie im Verwaltungsbereich – Block für Block, ganz ohne Code.",
            'button_text' => 'Mehr über uns', 'button_url' => '/ueber-uns',
            'button2_text' => 'Zum Blog', 'button2_url' => '/blog',
            'height' => 'l', 'align' => 'center', 'overlay' => 45, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('heading', ['text' => 'Was du hier bekommst', 'level' => 'h2', 'align' => 'center']),
        blk('text', ['content' => '<p>Ein eigenes Content-Management-System – kostenlos, schlank und komplett unter deiner Kontrolle.</p>', 'size' => 'large', 'align' => 'center']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🧱', 'title' => 'Bauen mit Blöcken', 'text' => 'Überschriften, Texte, Bilder, Spalten, Galerien, Videos und mehr – einfach zusammenklicken.', 'link' => ''],
                ['icon' => '🎨', 'title' => 'Eigenes Design', 'text' => 'Farben, Schriften, Logo und Menüs stellst du im Bereich „Design“ ein.', 'link' => ''],
                ['icon' => '🔒', 'title' => 'Gehört dir', 'text' => 'Keine Abos, keine Werbung, keine externen Dienste. Deine Daten bleiben auf deinem Server.', 'link' => ''],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Aus dem Blog', 'level' => 'h2', 'align' => 'left', '_width' => 'wide']),
        blk('latest_posts', ['count' => 3, 'cols' => '3', 'show_image' => true, 'show_excerpt' => true, 'show_date' => true]),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Lust auf mehr?', 'text' => 'Schreib uns – wir freuen uns auf deine Nachricht.',
            'button_text' => 'Kontakt aufnehmen', 'button_url' => '/kontakt',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => 'Willkommen auf unserer Website.']);

    $about = add_post('page', 'Über uns', 'ueber-uns', [
        blk('text', ['content' => '<p>Hier kannst du dich und dein Projekt vorstellen. Klicke im Verwaltungsbereich auf <strong>Seiten → Über uns</strong>, um diesen Text zu ändern.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Unsere Geschichte', 'level' => 'h2']),
        blk('text', ['content' => '<p>Erzähle, wie alles angefangen hat, was dich antreibt und was Besucher bei dir erwartet.</p><ul><li>Was macht dich besonders?</li><li>Für wen ist dein Angebot?</li><li>Wie kann man dich erreichen?</li></ul>']),
        blk('quote', ['text' => 'Einfachheit ist die höchste Stufe der Vollendung.', 'author' => 'Leonardo da Vinci', 'style' => 'large']),
        blk('heading', ['text' => 'Häufige Fragen', 'level' => 'h2']),
        blk('faq', ['schema' => true, 'items' => [
            ['question' => 'Wie bearbeite ich diese Seite?', 'answer' => 'Melde dich unter /admin an, öffne „Seiten“ und klicke auf „Über uns“.'],
            ['question' => 'Kann ich eigene Blöcke hinzufügen?', 'answer' => 'Ja – über Plugins. Offizielle Plugins installierst du unter „Plugins“ mit einem Klick.'],
        ]]),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        blk('text', ['content' => '<p>Schreib uns einfach über das Formular – wir melden uns so schnell wie möglich.</p>', 'size' => 'large']),
        blk('columns', ['count' => '2', 'ratio' => 'equal', 'valign' => 'top', 'columns' => [
            ['blocks' => [
                blk('heading', ['text' => 'Adresse', 'level' => 'h3']),
                blk('text', ['content' => '<p>Musterfirma<br>Musterstraße 1<br>12345 Musterstadt</p>']),
            ]],
            ['blocks' => [
                blk('heading', ['text' => 'Telefon', 'level' => 'h3']),
                blk('text', ['content' => '<p>01234 / 567890<br>Mo–Fr 9–17 Uhr</p>']),
            ]],
        ]]),
        blk('contact', [
            'title' => 'Nachricht schreiben',
            'button_text' => 'Nachricht senden',
            'subject' => 'Neue Nachricht über die Website',
            'show_phone' => true,
            'show_subject' => false,
            'privacy' => true,
            'privacy_url' => '/datenschutz',
            'success' => 'Vielen Dank! Deine Nachricht ist angekommen. Wir melden uns so schnell wie möglich.',
            'recipient' => '',
        ]),
    ], $uid);

    $imprint = add_post('page', 'Impressum', 'impressum', [
        blk('text', ['content' => '<p><strong>Hinweis:</strong> Bitte ersetze diesen Platzhalter durch dein vollständiges Impressum. Für Websites in Deutschland ist ein Impressum in der Regel Pflicht.</p><p>Name<br>Straße Hausnummer<br>PLZ Ort</p><p>E-Mail: …<br>Telefon: …</p>']),
    ], $uid);

    $privacy = add_post('page', 'Datenschutz', 'datenschutz', [
        blk('text', ['content' => '<p><strong>Hinweis:</strong> Bitte ersetze diesen Platzhalter durch deine Datenschutzerklärung.</p><p>Gut zu wissen: Baustein CMS setzt für normale Besucher keine Cookies und lädt keine Schriften oder Skripte von fremden Servern. Videos von YouTube oder Vimeo werden erst nach einem Klick geladen.</p>']),
    ], $uid);

    $hello = add_post('post', 'Hallo Welt – dein erster Beitrag', 'hallo-welt', [
        blk('text', ['content' => '<p>Das ist dein erster Blog-Beitrag. Du kannst ihn bearbeiten oder löschen – und dann mit dem Schreiben loslegen!</p>', 'size' => 'large']),
        blk('heading', ['text' => 'So funktioniert der Editor', 'level' => 'h2']),
        blk('text', ['content' => '<p>Jeder Inhalt besteht aus <strong>Blöcken</strong>. Mit dem Plus-Symbol fügst du neue Blöcke hinzu, mit den Pfeilen änderst du die Reihenfolge, und über „Vorschau“ siehst du sofort, wie alles aussieht.</p><ol><li>Block hinzufügen</li><li>Inhalt eingeben</li><li>Speichern – fertig.</li></ol>']),
    ], $uid, ['excerpt' => 'Dein erster Beitrag – hier erfährst du, wie der Block-Editor funktioniert.']);

    // Eine Beispiel-Kategorie und ein Schlagwort für den ersten Beitrag
    $cat = db_insert('terms', ['taxonomy' => 'category', 'name' => 'Neuigkeiten', 'slug' => 'neuigkeiten', 'description' => '']);
    $tag = db_insert('terms', ['taxonomy' => 'tag', 'name' => 'Erste Schritte', 'slug' => 'erste-schritte', 'description' => '']);
    foreach ([$cat, $tag] as $tid) {
        q('INSERT INTO {post_terms} (post_id, term_id) VALUES (?, ?)', [$hello, $tid]);
    }

    q("UPDATE {settings} SET val = ? WHERE name = 'home_page'", [(string) $home]);

    $order = 0;
    foreach ([[$home, ''], [$about, ''], [0, '/blog', 'Blog'], [$contact, '']] as $item) {
        db_insert('menu_items', ['menu' => 'main', 'label' => $item[2] ?? '', 'url' => $item[1], 'post_id' => $item[0] ?: null, 'new_tab' => 0, 'sort_order' => $order++]);
    }
    $order = 0;
    foreach ([$imprint, $privacy] as $pid) {
        db_insert('menu_items', ['menu' => 'footer', 'label' => '', 'url' => '', 'post_id' => $pid, 'new_tab' => 0, 'sort_order' => $order++]);
    }
}

/* Ausgabe -------------------------------------------------------------------- */
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Baustein CMS installieren</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f3f4f7;color:#1f2430}
.wrap{max-width:640px;margin:48px auto;padding:0 20px}
.logo{display:flex;align-items:center;gap:10px;font-weight:700;font-size:20px;margin-bottom:24px}
.logo span{display:grid;place-items:center;width:38px;height:38px;border-radius:10px;background:#2563eb;color:#fff;font-size:20px}
.logo svg{width:100%;height:100%;display:block}
.card{background:#fff;border:1px solid #e4e6ec;border-radius:14px;padding:28px;margin-bottom:20px;box-shadow:0 1px 2px rgba(16,24,40,.04)}
h1{font-size:24px;margin:0 0 6px}h2{font-size:16px;margin:0 0 14px}
p{margin:0 0 14px;color:#4b5263}
label{display:block;font-weight:600;font-size:14px;margin:14px 0 6px}
input[type=text],input[type=email],input[type=password],select{width:100%;padding:10px 12px;border:1px solid #cfd3dc;border-radius:8px;font:inherit;background:#fff}
input:focus,select:focus{outline:2px solid #2563eb33;border-color:#2563eb}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.hint{font-size:13px;color:#6b7280;margin-top:4px}
.check{display:flex;gap:8px;align-items:flex-start;font-weight:400;margin-top:12px}
.check input{margin-top:4px}
button,.btn{display:inline-block;background:#2563eb;color:#fff;border:0;border-radius:8px;padding:12px 20px;font:600 15px system-ui,sans-serif;cursor:pointer;text-decoration:none}
button:hover,.btn:hover{background:#1d4ed8}
.req{list-style:none;padding:0;margin:0}
.req li{display:flex;gap:10px;padding:6px 0;border-bottom:1px solid #f0f1f4;font-size:14px}
.ok{color:#15803d}.bad{color:#b91c1c}.warn{color:#b45309}
.errors{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:12px 16px;margin-bottom:20px}
.errors p{color:inherit;margin:4px 0}
.success{text-align:center}
.success .big{font-size:48px}
fieldset{border:0;padding:0;margin:0}
.mysql{display:none}
.show-mysql .mysql{display:block}
code{background:#f1f2f6;padding:2px 6px;border-radius:5px;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <div class="logo"><span><svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" d="M8 7h4.6v18H8zM14.2 7H18a3.6 3.6 0 0 1 3.6 3.6v1a3.6 3.6 0 0 1-3.6 3.6h-3.8zM14.2 16.8h5.2a4 4 0 0 1 4 4v.2a4 4 0 0 1-4 4h-5.2z"/></svg></span> Baustein CMS</div>

<?php if ($installed && !$done): ?>
  <div class="card">
    <h1>Bereits installiert</h1>
    <p>Baustein CMS ist auf diesem Server schon eingerichtet. Wenn du neu installieren möchtest, lösche zuerst die Datei <code>config.php</code>.</p>
    <a class="btn" href="<?= e(base_path()) ?>/admin/">Zur Anmeldung</a>
  </div>

<?php elseif ($done): ?>
  <div class="card success">
    <div class="big">🎉</div>
    <h1>Fertig! Deine Website ist eingerichtet.</h1>
    <p>Du kannst dich jetzt mit dem Benutzernamen <strong><?= e($v['username']) ?></strong> anmelden.</p>
    <p><a class="btn" href="<?= e(base_path()) ?>/admin/">Zum Verwaltungsbereich</a></p>
    <p class="hint">Tipp: Lösche die Datei <code>install.php</code> vom Server. Sie ist zwar gesperrt, solange <code>config.php</code> existiert – aber sicher ist sicher.</p>
  </div>

<?php else: ?>
  <div class="card">
    <h1>Willkommen!</h1>
    <p>In wenigen Schritten richtest du deine eigene Website ein. Alles, was du brauchst, ist ein Name für die Seite und ein Passwort.</p>
    <h2>Server-Prüfung</h2>
    <ul class="req">
    <?php foreach ($checks as [$label, $ok, $required]): ?>
      <li><span class="<?= $ok ? 'ok' : ($required ? 'bad' : 'warn') ?>"><?= $ok ? '✔' : ($required ? '✖' : '!') ?></span>
        <span><?= e($label) ?><?= (!$ok && !$required) ? ' <span class="hint">(optional, empfohlen)</span>' : '' ?></span></li>
    <?php endforeach; ?>
    </ul>
    <?php if (!$requirementsOk): ?>
      <p class="bad" style="margin-top:14px">Bitte behebe die rot markierten Punkte (z. B. Schreibrechte per FTP auf 755 setzen) und lade die Seite neu.</p>
    <?php endif; ?>
  </div>

  <?php if ($requirementsOk): ?>
  <?php if ($errors): ?>
    <div class="errors"><?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?></div>
  <?php endif; ?>
  <form method="post" class="card<?= $v['driver'] === 'mysql' ? ' show-mysql' : '' ?>" id="f" autocomplete="off">
    <h2>1. Deine Website</h2>
    <label for="site_title">Name der Website</label>
    <input type="text" id="site_title" name="site_title" value="<?= e($v['site_title']) ?>" required placeholder="z. B. Bäckerei Sonnenschein">
    <label for="tagline">Untertitel (optional)</label>
    <input type="text" id="tagline" name="tagline" value="<?= e($v['tagline']) ?>" placeholder="z. B. Frisches Brot seit 1985">

    <h2 style="margin-top:26px">2. Dein Administrator-Zugang</h2>
    <div class="row">
      <div><label for="username">Benutzername</label>
        <input type="text" id="username" name="username" value="<?= e($v['username']) ?>" required autocomplete="username"></div>
      <div><label for="email">E-Mail (optional)</label>
        <input type="email" id="email" name="email" value="<?= e($v['email']) ?>"></div>
    </div>
    <div class="row">
      <div><label for="password">Passwort</label>
        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"></div>
      <div><label for="password2">Passwort wiederholen</label>
        <input type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password"></div>
    </div>
    <p class="hint">Mindestens 8 Zeichen. Je länger, desto sicherer.</p>

    <h2 style="margin-top:26px">3. Datenbank</h2>
    <label for="driver">Datenbank-Typ</label>
    <select id="driver" name="driver" onchange="document.getElementById('f').classList.toggle('show-mysql', this.value==='mysql')">
      <?php if ($hasSqlite): ?><option value="sqlite"<?= $v['driver'] === 'sqlite' ? ' selected' : '' ?>>SQLite – keine Einrichtung nötig (empfohlen)</option><?php endif; ?>
      <?php if ($hasMysql): ?><option value="mysql"<?= $v['driver'] === 'mysql' ? ' selected' : '' ?>>MySQL / MariaDB – Zugangsdaten vom Webhoster</option><?php endif; ?>
    </select>
    <fieldset class="mysql">
      <div class="row">
        <div><label for="db_host">Server</label><input type="text" id="db_host" name="db_host" value="<?= e($v['db_host']) ?>"></div>
        <div><label for="db_name">Datenbankname</label><input type="text" id="db_name" name="db_name" value="<?= e($v['db_name']) ?>"></div>
      </div>
      <div class="row">
        <div><label for="db_user">Benutzer</label><input type="text" id="db_user" name="db_user" value="<?= e($v['db_user']) ?>"></div>
        <div><label for="db_pass">Passwort</label><input type="password" id="db_pass" name="db_pass" value=""></div>
      </div>
      <label for="db_prefix">Tabellen-Präfix</label>
      <input type="text" id="db_prefix" name="db_prefix" value="<?= e($v['db_prefix']) ?>">
      <p class="hint">Nur ändern, wenn mehrere Websites dieselbe Datenbank nutzen.</p>
    </fieldset>

    <h2 style="margin-top:26px">4. Optionen</h2>
    <label class="check"><input type="checkbox" name="pretty_urls" value="1"<?= $v['pretty_urls'] === '1' ? ' checked' : '' ?>>
      <span>Schöne Adressen verwenden (z. B. <code>/kontakt</code> statt <code>/index.php?r=kontakt</code>)<br>
      <span class="hint">Funktioniert auf Apache/LiteSpeed automatisch. Bei nginx siehe README. Lässt sich später ändern.</span></span></label>
    <label class="check"><input type="checkbox" name="sample" value="1"<?= $v['sample'] === '1' ? ' checked' : '' ?>>
      <span>Beispielseiten anlegen (Startseite, Über uns, Kontakt mit Formular, Impressum, Datenschutz, ein Blog-Beitrag)</span></label>

    <p style="margin-top:26px"><button type="submit">Jetzt installieren</button></p>
  </form>
  <?php endif; ?>
<?php endif; ?>
</div>
<?= cms_credit_html() ?>
</body>
</html>
