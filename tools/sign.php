<?php
/**
 * Baustein CMS – Datei digital unterschreiben
 *
 * Aufruf:   PLUGIN_SIGNING_KEY=… php tools/sign.php <Datei>
 * Schreibt <Datei>.sig (Base64). Websites prüfen die Unterschrift mit CMS_PLUGIN_KEY aus core/bootstrap.php.
 * Auf GitHub erledigt das .github/workflows/veroeffentlichen.yml für jede neue Version.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Aufruf: php tools/sign.php <Datei>\n");
    exit(1);
}
$secret = base64_decode(trim((string) getenv('PLUGIN_SIGNING_KEY')), true);
if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "PLUGIN_SIGNING_KEY fehlt oder ist kein gültiger geheimer Schlüssel.\n");
    exit(1);
}
$boot = (string) file_get_contents(dirname(__DIR__) . '/core/bootstrap.php');
$public = preg_match("/define\\('CMS_PLUGIN_KEY',\\s*'([^']*)'\\)/", $boot, $m) ? $m[1] : '';
if ($public !== base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret))) {
    fwrite(STDERR, "Der geheime Schlüssel passt nicht zu CMS_PLUGIN_KEY in core/bootstrap.php.\n");
    exit(1);
}
file_put_contents($file . '.sig', base64_encode(sodium_crypto_sign_detached((string) file_get_contents($file), $secret)) . "\n");
echo "Unterschrieben: $file.sig\n";
