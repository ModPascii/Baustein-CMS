<?php
/**
 * Baustein CMS – Release-ZIP bauen
 *
 * Aufruf (im Ordner des CMS):   php tools/build-release.php [Zielordner]
 * Ohne Zielordner landet die ZIP im Ordner über dem CMS-Ordner.
 *
 * Das Skript
 *  1. liest die Versionsnummer aus core/bootstrap.php und prüft, ob install.php dieselbe hat,
 *  2. prüft alle PHP-Dateien auf Syntaxfehler,
 *  3. packt alles in baustein-cms-<version>.zip (oberster Ordner „baustein-cms“) – ohne
 *     Zugangsdaten, Datenbanken, Backups, hochgeladene Dateien, Entwickler-Dateien und Plugins
 *     (die gibt es einzeln im Plugin-Katalog),
 *  4. gibt die SHA-256-Prüfsumme aus.
 *
 * Auf GitHub erledigt das .github/workflows/veroeffentlichen.yml automatisch, sobald eine neue
 * Versionsnummer auf „main“ landet. Von Hand ist das Skript nur noch zum Ausprobieren nötig.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Die PHP-Erweiterung „zip“ fehlt.\n");
    exit(1);
}

$root = dirname(__DIR__);
$outDir = rtrim($argv[1] ?? dirname($root), '/\\');

// 1. Version
$read = function (string $file) use ($root): string {
    $src = (string) @file_get_contents($root . '/' . $file);
    return preg_match("/define\\('CMS_VERSION',\\s*'([^']+)'\\)/", $src, $m) ? $m[1] : '';
};
$version = $read('core/bootstrap.php');
if ($version === '' || $version !== $read('install.php')) {
    fwrite(STDERR, "Die Versionsnummer in core/bootstrap.php ({$version}) und install.php ({$read('install.php')}) muss gleich sein.\n");
    exit(1);
}

// Was nicht in die ZIP gehört
$skip = function (string $rel): bool {
    if (preg_match('~^(\.git|\.github|\.claude|\.idea|\.vscode|tools|dist|node_modules)(/|$)~', $rel)) {
        return true;
    }
    if (in_array($rel, ['config.php', '.gitignore', '.gitattributes', '.editorconfig', 'CLAUDE.md'], true)) {
        return true;
    }
    if (preg_match('~(^|/)(\.DS_Store|Thumbs\.db|desktop\.ini)$~i', $rel) || preg_match('~\.(sqlite|sqlite3|db|zip|log)$~i', $rel)) {
        return true;
    }
    // Plugins kommen nicht mehr mit, sie werden einzeln über den Plugin-Katalog verteilt (tools/build-plugins.php).
    // Der leere Ordner plugins/ bleibt im Paket.
    if (preg_match('~^plugins/.+~', $rel)) {
        return true;
    }
    // data/ und uploads/ nur mit ihren Schutzdateien
    if (preg_match('~^(data|uploads)/(.+)$~', $rel, $m)) {
        return !in_array($m[2], ['.htaccess', 'index.html'], true);
    }
    return false;
};

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $root)) + 1);
    if ($skip($rel)) {
        continue;
    }
    $files[$rel] = $f;
}
ksort($files);

// 2. Syntax prüfen
$errors = 0;
foreach ($files as $rel => $f) {
    if ($f->isFile() && preg_match('~\.php$~i', $rel)) {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f->getPathname()) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, implode("\n", $out) . "\n");
            $errors++;
        }
    }
}
if ($errors) {
    fwrite(STDERR, "$errors Datei(en) mit Syntaxfehlern – keine ZIP gebaut.\n");
    exit(1);
}

// 3. ZIP
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}
$zipPath = $outDir . DIRECTORY_SEPARATOR . 'baustein-cms-' . $version . '.zip';
$z = new ZipArchive();
if ($z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Die ZIP-Datei konnte nicht angelegt werden: $zipPath\n");
    exit(1);
}
$n = 0;
foreach ($files as $rel => $f) {
    if ($f->isDir()) {
        $z->addEmptyDir('baustein-cms/' . $rel);
    } else {
        $z->addFile($f->getPathname(), 'baustein-cms/' . $rel);
        $n++;
    }
}
$z->close();

// 4. Ergebnis
if (!is_file($root . '/LICENSE')) {
    echo "HINWEIS: Die Datei LICENSE fehlt noch. Sie gehört mit in jede Veröffentlichung.\n";
}
echo "Baustein CMS $version\n";
echo "ZIP:        $zipPath\n";
echo "Inhalt:     $n Dateien, " . round(filesize($zipPath) / 1024) . " KB\n";
echo "SHA-256:    " . hash_file('sha256', $zipPath) . "\n";
echo "GitHub-Tag: v$version\n";
