<?php
/**
 * Baustein CMS – neuen Schlüssel für Plugin-Updates erzeugen
 *
 * Aufruf:   php tools/plugin-key.php
 *
 * Nur nötig, wenn der geheime Schlüssel verloren gegangen ist oder jemand anderes ihn kennt.
 *  1. Den öffentlichen Schlüssel in core/bootstrap.php bei CMS_PLUGIN_KEY eintragen.
 *  2. Den geheimen Schlüssel auf GitHub unter Settings → Secrets and variables → Actions
 *     als „PLUGIN_SIGNING_KEY“ speichern. Er gehört nie ins Repository.
 * Websites mit dem alten öffentlichen Schlüssel bekommen Plugin-Updates erst wieder,
 * nachdem sie auf eine CMS-Version mit dem neuen Schlüssel aktualisiert wurden.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$k = sodium_crypto_sign_keypair();
echo "Öffentlicher Schlüssel (CMS_PLUGIN_KEY):\n" . base64_encode(sodium_crypto_sign_publickey($k)) . "\n\n";
echo "Geheimer Schlüssel (GitHub-Secret PLUGIN_SIGNING_KEY):\n" . base64_encode(sodium_crypto_sign_secretkey($k)) . "\n";
