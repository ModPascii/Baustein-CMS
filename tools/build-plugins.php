<?php
/**
 * Baustein CMS – Plugin-Pakete und Plugin-Liste bauen
 *
 * Aufruf (im Ordner des CMS):   php tools/build-plugins.php <Zielordner> [Download-Adresse]
 *
 * Das Skript
 *  1. prüft jedes Plugin in plugins/ (plugin.php mit Name, Version und Autor, keine Syntaxfehler),
 *  2. packt jedes Plugin in <ordner>-<version>.zip (oberster Ordner = Ordnername des Plugins),
 *  3. schreibt plugins.json mit Version, Download-Adresse und SHA-256-Prüfsumme jedes Plugins,
 *     dazu „Was ist neu“ aus CHANGELOG.md (Abschnitt „## <Version>“) und das Bild icon.svg,
 *  4. unterschreibt plugins.json, wenn die Umgebungsvariable PLUGIN_SIGNING_KEY den geheimen
 *     Schlüssel enthält (plugins.json.sig). Ohne Schlüssel wird nur geprüft und gebaut.
 *
 * Auf GitHub erledigt das .github/workflows/plugins.yml automatisch.
 * Einen neuen Schlüssel erzeugt:   php tools/plugin-key.php
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Die PHP-Erweiterung „zip“ fehlt.\n");
    exit(1);
}
if (!isset($argv[1])) {
    fwrite(STDERR, "Aufruf: php tools/build-plugins.php <Zielordner> [Download-Adresse]\n");
    exit(1);
}

define('CMS', true);
$root = dirname(__DIR__);
require $root . '/core/plugins.php';

$outDir = rtrim($argv[1], '/\\');
$baseUrl = rtrim($argv[2] ?? 'https://github.com/ModPascii/baustein-cms/releases/download/plugins', '/');
if (!is_dir($outDir) && !mkdir($outDir, 0755, true)) {
    fwrite(STDERR, "Zielordner kann nicht angelegt werden: $outDir\n");
    exit(1);
}

// Feste Zeit in den ZIP-Dateien: Gleicher Inhalt ergibt immer die gleiche Prüfsumme
$fixedTime = mktime(0, 0, 0, 1, 1, 2026);

$list = [];
$errors = 0;
foreach (glob($root . '/plugins/*/plugin.php') ?: [] as $file) {
    $dir = dirname($file);
    $slug = basename($dir);
    if (!preg_match('/^[a-z0-9_\-]+$/', $slug)) {
        fwrite(STDERR, "Ungültiger Ordnername: plugins/$slug\n");
        $errors++;
        continue;
    }
    $h = plugin_header($file);
    if ($h['name'] === '' || $h['author'] === '' || !preg_match('~^\d+(\.\d+){0,3}([.\-+]?[a-z0-9]+)*$~i', $h['version'])) {
        fwrite(STDERR, "plugins/$slug/plugin.php: „Plugin Name“, „Version“ (z. B. 1.0) und „Author“ müssen angegeben sein.\n");
        $errors++;
        continue;
    }

    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $dir)) + 1);
        if (preg_match('~(^|/)(\.DS_Store|Thumbs\.db|desktop\.ini)$~i', $rel)) {
            continue;
        }
        if (preg_match('~\.php$~i', $rel)) {
            $out = [];
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f->getPathname()) . ' 2>&1', $out, $code);
            if ($code !== 0) {
                fwrite(STDERR, implode("\n", $out) . "\n");
                $errors++;
            }
        }
        $files[$rel] = $f->getPathname();
    }
    ksort($files);

    $zipName = $slug . '-' . $h['version'] . '.zip';
    $zipPath = $outDir . '/' . $zipName;
    @unlink($zipPath);
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
        fwrite(STDERR, "ZIP kann nicht angelegt werden: $zipPath\n");
        exit(1);
    }
    foreach ($files as $rel => $path) {
        $name = $slug . '/' . $rel;
        $zip->addFile($path, $name);
        $zip->setMtimeName($name, $fixedTime);
        $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    }
    $zip->close();

    $entry = [
        'name' => $h['name'],
        'version' => $h['version'],
        'author' => $h['author'],
        'description' => $h['description'],
        'url' => $baseUrl . '/' . rawurlencode($zipName),
        'sha256' => hash_file('sha256', $zipPath),
    ];
    if ($h['requires'] !== '') {
        $entry['requires'] = $h['requires'];
    }
    // „Was ist neu“: Abschnitt „## <Version>“ aus CHANGELOG.md im Plugin-Ordner
    if (is_file($dir . '/CHANGELOG.md')) {
        $notes = '';
        $found = false;
        foreach (preg_split('/\R/', (string) file_get_contents($dir . '/CHANGELOG.md')) as $line) {
            if (preg_match('/^##\s+(.+?)\s*$/', $line, $mm)) {
                if ($found) {
                    break;
                }
                $found = $mm[1] === $h['version'];
                continue;
            }
            if ($found) {
                $notes .= $line . "\n";
            }
        }
        if (trim($notes) !== '') {
            $entry['notes'] = trim($notes);
        }
    }
    // Vorschaubild: icon.svg im Plugin-Ordner (höchstens 12 KB)
    if (is_file($dir . '/icon.svg')) {
        if (filesize($dir . '/icon.svg') > 12000 || stripos((string) file_get_contents($dir . '/icon.svg'), '<svg') === false) {
            fwrite(STDERR, "plugins/$slug/icon.svg ist zu groß (höchstens 12 KB) oder kein SVG.\n");
            $errors++;
        } else {
            $entry['icon'] = 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($dir . '/icon.svg'));
        }
    }
    $list[$slug] = $entry;
    echo str_pad($slug, 24) . ' ' . $h['version'] . "\n";
}

if ($errors > 0) {
    fwrite(STDERR, "$errors Fehler gefunden. Es wurde keine Plugin-Liste geschrieben.\n");
    exit(1);
}

ksort($list);
$json = json_encode(['format' => 1, 'plugins' => $list], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
file_put_contents($outDir . '/plugins.json', $json);
echo count($list) . " Plugins in $outDir/plugins.json\n";

$key = trim((string) getenv('PLUGIN_SIGNING_KEY'));
if ($key === '') {
    echo "Kein Schlüssel (PLUGIN_SIGNING_KEY) angegeben: plugins.json wurde nicht unterschrieben.\n";
    exit(0);
}
$secret = base64_decode($key, true);
if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "PLUGIN_SIGNING_KEY ist kein gültiger geheimer Schlüssel (Base64, " . SODIUM_CRYPTO_SIGN_SECRETKEYBYTES . " Byte).\n");
    exit(1);
}
// Passt der geheime Schlüssel zum öffentlichen Schlüssel im CMS?
$boot = (string) file_get_contents($root . '/core/bootstrap.php');
$public = preg_match("/define\\('CMS_PLUGIN_KEY',\\s*'([^']*)'\\)/", $boot, $m) ? $m[1] : '';
if ($public !== base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret))) {
    fwrite(STDERR, "Der geheime Schlüssel passt nicht zu CMS_PLUGIN_KEY in core/bootstrap.php.\n");
    exit(1);
}
file_put_contents($outDir . '/plugins.json.sig', base64_encode(sodium_crypto_sign_detached($json, $secret)) . "\n");
echo "plugins.json wurde unterschrieben.\n";
