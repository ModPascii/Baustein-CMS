<?php
/**
 * Baustein CMS – Mediathek (Uploads)
 */
defined('CMS') or exit;

/** Erlaubte Dateiendungen und dazu passende MIME-Typen */
function media_allowed_types(): array
{
    return apply_filters('media_allowed_types', [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif'],
        'ico' => ['image/vnd.microsoft.icon', 'image/x-icon'],
        'pdf' => ['application/pdf'],
        'mp4' => ['video/mp4'],
        'webm' => ['video/webm'],
        'mp3' => ['audio/mpeg'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'txt' => ['text/plain'],
    ]);
}

function upload_limit_bytes(): int
{
    $toBytes = function ($v) {
        $v = trim((string) $v);
        if ($v === '') {
            return 0;
        }
        $n = (int) $v;
        switch (strtolower(substr($v, -1))) {
            case 'g': $n *= 1024;
            // no break
            case 'm': $n *= 1024;
            // no break
            case 'k': $n *= 1024;
        }
        return $n;
    };
    $a = $toBytes(ini_get('upload_max_filesize'));
    $b = $toBytes(ini_get('post_max_size'));
    $lim = $a > 0 && $b > 0 ? min($a, $b) : max($a, $b);
    return $lim > 0 ? $lim : 2 * 1024 * 1024;
}

function upload_error_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Die Datei ist zu groß (max. ' . human_filesize(upload_limit_bytes()) . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'Die Datei wurde nur teilweise hochgeladen.';
        case UPLOAD_ERR_NO_FILE:
            return 'Es wurde keine Datei ausgewählt.';
        default:
            return 'Upload fehlgeschlagen (Fehler ' . $code . ').';
    }
}

/**
 * Datei aus $_FILES speichern. Gibt den Datenbank-Eintrag zurück oder eine Fehlermeldung (string).
 */
function media_handle_upload(array $file)
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return 'Ungültiger Upload.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return upload_error_text((int) $file['error']);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return 'Ungültiger Upload.';
    }
    $original = basename(str_replace('\\', '/', (string) $file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $types = media_allowed_types();
    if (!isset($types[$ext])) {
        return 'Dateityp „.' . $ext . '“ ist nicht erlaubt. Erlaubt: ' . implode(', ', array_keys($types)) . '.';
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($fi, $file['tmp_name']);
        finfo_close($fi);
        if (!in_array($mime, $types[$ext], true)) {
            return 'Der Dateiinhalt passt nicht zur Endung „.' . $ext . '“ (' . $mime . ').';
        }
    } else {
        $mime = $types[$ext][0];
    }
    $width = $height = 0;
    $isImage = strpos($types[$ext][0], 'image/') === 0;
    if ($isImage && $ext !== 'ico') {
        $info = @getimagesize($file['tmp_name']);
        if (!$info) {
            return 'Die Datei ist kein gültiges Bild.';
        }
        [$width, $height] = $info;
    }

    $dirRel = 'uploads/' . date('Y') . '/' . date('m');
    $dirAbs = CMS_ROOT . '/' . $dirRel;
    if (!is_dir($dirAbs) && !@mkdir($dirAbs, 0755, true)) {
        return 'Der Upload-Ordner konnte nicht angelegt werden. Bitte prüfe die Schreibrechte von „uploads/“.';
    }
    $name = slugify(pathinfo($original, PATHINFO_FILENAME));
    if ($name === '') {
        $name = 'datei';
    }
    $name = substr($name, 0, 80);
    $target = $name . '.' . $ext;
    $i = 2;
    while (file_exists($dirAbs . '/' . $target)) {
        $target = $name . '-' . $i++ . '.' . $ext;
    }
    if (!move_uploaded_file($file['tmp_name'], $dirAbs . '/' . $target)) {
        return 'Die Datei konnte nicht gespeichert werden. Bitte prüfe die Schreibrechte von „uploads/“.';
    }
    @chmod($dirAbs . '/' . $target, 0644);

    // Sehr große Fotos verkleinern, damit die Website schnell bleibt
    if ($isImage && $width > 2400) {
        $resized = media_downscale($dirAbs . '/' . $target, $ext, 2400);
        if ($resized) {
            [$width, $height] = $resized;
        }
    }
    // Kleinere Bildgrößen für Handys und Tablets erzeugen
    if ($isImage) {
        media_make_sizes($dirRel . '/' . $target);
    }

    $row = [
        'path' => $dirRel . '/' . $target,
        'original_name' => mb_safe_substr($original, 255),
        'mime' => $mime,
        'size' => (int) filesize($dirAbs . '/' . $target),
        'width' => (int) $width,
        'height' => (int) $height,
        'alt' => '',
        'uploaded_by' => current_user()['id'] ?? null,
        'created_at' => now(),
    ];
    $row['id'] = db_insert('media', $row);
    do_action('media_uploaded', $row);
    return $row;
}

function mb_safe_substr(string $s, int $len): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $len) : substr($s, 0, $len);
}

/** Bild mit GD laden und Handy-Drehung (EXIF) berücksichtigen. Gibt null zurück, wenn das nicht geht. */
function media_load_image(string $path, string $ext)
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $isJpeg = in_array($ext, ['jpg', 'jpeg'], true);
    // Ohne EXIF-Unterstützung würden gedrehte Handyfotos falsch herum angezeigt
    if ($isJpeg && !function_exists('exif_read_data')) {
        return null;
    }
    $loaders = ['jpg' => 'imagecreatefromjpeg', 'jpeg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'];
    if (!isset($loaders[$ext]) || !function_exists($loaders[$ext])) {
        return null;
    }
    $src = @$loaders[$ext]($path);
    if (!$src) {
        return null;
    }
    if ($isJpeg) {
        $exif = @exif_read_data($path);
        $o = (int) ($exif['Orientation'] ?? 1);
        if ($o === 3) {
            $src = imagerotate($src, 180, 0);
        } elseif ($o === 6) {
            $src = imagerotate($src, -90, 0);
        } elseif ($o === 8) {
            $src = imagerotate($src, 90, 0);
        }
    }
    return $src;
}

/** Bild verkleinern (benötigt die GD-Erweiterung). Gibt [Breite, Höhe] zurück oder null. */
function media_downscale(string $path, string $ext, int $maxWidth): ?array
{
    $isJpeg = in_array($ext, ['jpg', 'jpeg'], true);
    $src = media_load_image($path, $ext);
    if (!$src) {
        return null;
    }
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w <= $maxWidth) {
        imagedestroy($src);
        return null;
    }
    $nw = $maxWidth;
    $nh = (int) round($h * $maxWidth / $w);
    $dst = imagecreatetruecolor($nw, $nh);
    if ($ext === 'png' || $ext === 'webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = false;
    if ($isJpeg) {
        $ok = imagejpeg($dst, $path, 85);
    } elseif ($ext === 'png') {
        $ok = imagepng($dst, $path, 6);
    } elseif ($ext === 'webp') {
        $ok = imagewebp($dst, $path, 85);
    }
    imagedestroy($src);
    imagedestroy($dst);
    return $ok ? [$nw, $nh] : null;
}

function media_delete(int $id): bool
{
    $m = q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
    if (!$m) {
        return false;
    }
    $abs = realpath(CMS_ROOT . '/' . $m['path']);
    $uploads = realpath(CMS_ROOT . '/uploads');
    if ($abs && $uploads && strpos($abs, $uploads) === 0 && is_file($abs)) {
        @unlink($abs);
        foreach (glob(dirname($abs) . '/sizes/' . basename($abs) . '-*') ?: [] as $variant) {
            @unlink($variant);
        }
    }
    q('DELETE FROM {media} WHERE id = ?', [$id]);
    do_action('media_deleted', $m);
    return true;
}

/* ---------------------------------------------------------------------------
 * Bildgrößen: kleinere Fassungen für Handys und Tablets (optional als WebP)
 * ------------------------------------------------------------------------- */

function media_size_widths(): array
{
    return apply_filters('media_size_widths', [480, 960, 1600]);
}

/** Dateiformat der kleineren Fassungen */
function media_variant_format(string $ext): ?string
{
    if (setting('media_webp', '1') === '1' && function_exists('imagewebp')) {
        return 'webp';
    }
    if (in_array($ext, ['jpg', 'jpeg'], true)) {
        return 'jpg';
    }
    if (in_array($ext, ['png', 'webp'], true)) {
        return $ext;
    }
    return null;
}

function media_variant_rel(string $rel, int $w, string $fmt): string
{
    return dirname($rel) . '/sizes/' . basename($rel) . '-' . $w . '.' . $fmt;
}

/**
 * Kleinere Fassungen eines hochgeladenen Bildes anlegen.
 * Gibt die Anzahl der erzeugten Dateien zurück.
 */
function media_make_sizes(string $rel): int
{
    $rel = ltrim($rel, '/');
    if (strpos($rel, 'uploads/') !== 0 || strpos($rel, '..') !== false) {
        return 0;
    }
    $abs = CMS_ROOT . '/' . $rel;
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $fmt = media_variant_format($ext);
    if (!$fmt || !is_file($abs) || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return 0;
    }
    $src = media_load_image($abs, $ext);
    if (!$src) {
        return 0;
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $dir = dirname($abs) . '/sizes';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        imagedestroy($src);
        return 0;
    }
    // Alte Fassungen (z. B. in anderem Format) entfernen
    foreach (glob($dir . '/' . basename($abs) . '-*') ?: [] as $old) {
        @unlink($old);
    }
    $made = 0;
    foreach (media_size_widths() as $tw) {
        if ($tw >= $w) {
            continue;
        }
        $th = (int) round($h * $tw / $w);
        $dst = imagecreatetruecolor($tw, $th);
        if ($fmt !== 'jpg') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        $out = CMS_ROOT . '/' . media_variant_rel($rel, $tw, $fmt);
        $ok = $fmt === 'webp' ? imagewebp($dst, $out, 80) : ($fmt === 'png' ? imagepng($dst, $out, 7) : imagejpeg($dst, $out, 82));
        imagedestroy($dst);
        if ($ok) {
            @chmod($out, 0644);
            $made++;
        }
    }
    imagedestroy($src);
    return $made;
}

/** Vorhandene kleinere Fassungen eines Bildes: [Breite => URL] */
function media_variants(string $rel): array
{
    static $cache = [];
    $rel = ltrim($rel, '/');
    if (isset($cache[$rel])) {
        return $cache[$rel];
    }
    $out = [];
    if (strpos($rel, 'uploads/') === 0 && strpos($rel, '..') === false) {
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        foreach (media_size_widths() as $w) {
            foreach (array_unique(['webp', $ext === 'jpeg' ? 'jpg' : $ext]) as $fmt) {
                $v = media_variant_rel($rel, $w, $fmt);
                if (is_file(CMS_ROOT . '/' . $v)) {
                    $out[$w] = media_url($v);
                    break;
                }
            }
        }
    }
    return $cache[$rel] = $out;
}

/** srcset-Attribut für ein Bild (leer, wenn es keine kleineren Fassungen gibt) */
function media_srcset(string $rel, int $width = 0): string
{
    $variants = media_variants($rel);
    if (!$variants) {
        return '';
    }
    $parts = [];
    foreach ($variants as $w => $u) {
        $parts[] = $u . ' ' . $w . 'w';
    }
    if ($width > 0) {
        $parts[] = media_url($rel) . ' ' . $width . 'w';
    }
    return implode(', ', $parts);
}

/** Abmessungen eines Bildes aus der Mediathek */
function media_dimensions(string $rel): array
{
    static $cache = [];
    if (!isset($cache[$rel])) {
        $m = $rel !== '' ? q_one('SELECT width, height FROM {media} WHERE path = ?', [ltrim($rel, '/')]) : null;
        $cache[$rel] = [(int) ($m['width'] ?? 0), (int) ($m['height'] ?? 0)];
    }
    return $cache[$rel];
}

/** Bild-Tag mit passenden Größen für ein Bild aus der Mediathek (z. B. Beitragsbild) */
function responsive_img(string $src, string $alt = '', string $sizes = '100vw', string $class = '', bool $lazy = true): string
{
    if ($src === '') {
        return '';
    }
    [$w, $h] = preg_match('~^https?://~i', $src) ? [0, 0] : media_dimensions($src);
    return img_tag(['src' => $src, 'alt' => $alt, 'w' => $w, 'h' => $h], $class, $alt, $lazy, $sizes);
}

function media_is_image(array $m): bool
{
    return strpos((string) $m['mime'], 'image/') === 0;
}

function media_for_js(array $m): array
{
    return [
        'id' => (int) $m['id'],
        'src' => $m['path'],
        'url' => media_url($m['path']),
        'name' => $m['original_name'],
        'mime' => $m['mime'],
        'size' => human_filesize((int) $m['size']),
        'w' => (int) $m['width'],
        'h' => (int) $m['height'],
        'alt' => $m['alt'],
        'image' => media_is_image($m),
        'date' => format_date($m['created_at']),
    ];
}
