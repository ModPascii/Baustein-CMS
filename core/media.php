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
    media_version_set((string) $m['path'], null);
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

/* ---------------------------------------------------------------------------
 * Bilder bearbeiten: drehen, spiegeln, zuschneiden
 * ------------------------------------------------------------------------- */

/** Kann dieses Bild auf diesem Server bearbeitet werden? (JPEG, PNG, WebP mit der GD-Erweiterung) */
function media_can_edit(array $m): bool
{
    $ext = strtolower(pathinfo((string) $m['path'], PATHINFO_EXTENSION));
    $fn = ['jpg' => ['imagecreatefromjpeg', 'imagejpeg'], 'jpeg' => ['imagecreatefromjpeg', 'imagejpeg'],
        'png' => ['imagecreatefrompng', 'imagepng'], 'webp' => ['imagecreatefromwebp', 'imagewebp']][$ext] ?? null;
    if (!$fn || !function_exists('imagecreatetruecolor') || !function_exists('imageflip')
        || !function_exists($fn[0]) || !function_exists($fn[1])) {
        return false;
    }
    // Ohne EXIF wären Handyfotos beim Bearbeiten falsch herum
    return !in_array($ext, ['jpg', 'jpeg'], true) || function_exists('exif_read_data');
}

/** Versionen bearbeiteter Bilder (Pfad => Zeitpunkt). Hängt ?v=… an die Adresse, damit Browser das neue Bild laden. */
function media_versions(): array
{
    if (!isset($GLOBALS['BS_MEDIA_VERSIONS'])) {
        $v = function_exists('setting') ? json_decode((string) setting('media_versions', ''), true) : null;
        $GLOBALS['BS_MEDIA_VERSIONS'] = is_array($v) ? $v : [];
    }
    return $GLOBALS['BS_MEDIA_VERSIONS'];
}

/** Version für eine Adresse, auch für die kleineren Fassungen (uploads/…/sizes/bild.jpg-480.webp) */
function media_version(string $rel): string
{
    $all = media_versions();
    if (!$all || strpos($rel, 'uploads/') !== 0) {
        return '';
    }
    $key = (string) preg_replace('~/sizes/([^/]+)-\d+\.(webp|jpe?g|png)$~i', '/$1', $rel);
    return isset($all[$key]) ? (string) $all[$key] : '';
}

/** Version setzen (null = entfernen). Es werden höchstens 500 Einträge gemerkt. */
function media_version_set(string $rel, ?int $time): void
{
    $all = media_versions();
    if ($time === null && !isset($all[$rel])) {
        return;
    }
    unset($all[$rel]);
    if ($time !== null) {
        $all[$rel] = $time;
        if (count($all) > 500) {
            $all = array_slice($all, -500, null, true);
        }
    }
    $GLOBALS['BS_MEDIA_VERSIONS'] = $all;
    set_setting('media_versions', $all ? (string) json_encode($all, JSON_UNESCAPED_SLASHES) : '');
}

/**
 * Bild drehen, spiegeln und zuschneiden.
 * $rotate: 0, 90, 180 oder 270 Grad im Uhrzeigersinn. Danach wird gespiegelt ($flip), dann zugeschnitten.
 * $crop: x, y, w, h als Anteile von 0 bis 1 am gedrehten Bild.
 * $asCopy: true = als neues Bild in der Mediathek speichern, false = das Bild selbst ersetzen
 *          (es behält seine Adresse und ändert sich damit überall, wo es verwendet wird).
 * Gibt den Eintrag aus der Mediathek zurück oder eine Fehlermeldung (string).
 */
function media_edit_image(int $id, int $rotate, bool $flip, array $crop, bool $asCopy)
{
    $m = q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
    if (!$m) {
        return 'Das Bild wurde nicht gefunden.';
    }
    $rel = (string) $m['path'];
    $abs = CMS_ROOT . '/' . $rel;
    if (strpos($rel, 'uploads/') !== 0 || strpos($rel, '..') !== false || !is_file($abs)) {
        return 'Die Bilddatei wurde nicht gefunden.';
    }
    if (!media_can_edit($m)) {
        return 'Dieses Bild lässt sich auf deinem Server nicht bearbeiten (es fehlt die PHP-Erweiterung GD oder EXIF).';
    }
    $rotate = (($rotate % 360) + 360) % 360;
    if (!in_array($rotate, [0, 90, 180, 270], true)) {
        return 'Ungültige Drehung.';
    }
    $cx = max(0.0, min(1.0, (float) ($crop['x'] ?? 0)));
    $cy = max(0.0, min(1.0, (float) ($crop['y'] ?? 0)));
    $cw = max(0.0, min(1.0 - $cx, (float) ($crop['w'] ?? 1)));
    $ch = max(0.0, min(1.0 - $cy, (float) ($crop['h'] ?? 1)));
    $fullCrop = $cx < 0.001 && $cy < 0.001 && $cw > 0.999 && $ch > 0.999;
    if ($rotate === 0 && !$flip && $fullCrop) {
        return 'Du hast nichts verändert.';
    }

    @set_time_limit(60);
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $img = media_load_image($abs, $ext);
    if (!$img) {
        return 'Das Bild konnte nicht geöffnet werden.';
    }
    if (!imageistruecolor($img)) {
        imagepalettetotruecolor($img);
    }
    $alpha = $ext !== 'jpg' && $ext !== 'jpeg';
    if ($rotate !== 0) {
        $rotated = imagerotate($img, 360 - $rotate, $alpha ? (int) imagecolorallocatealpha($img, 0, 0, 0, 127) : 0);
        imagedestroy($img);
        if (!$rotated) {
            return 'Das Bild konnte nicht gedreht werden.';
        }
        $img = $rotated;
    }
    if ($flip) {
        imageflip($img, IMG_FLIP_HORIZONTAL);
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if (!$fullCrop) {
        $x = (int) round($cx * $w);
        $y = (int) round($cy * $h);
        $nw = max(1, min($w - $x, (int) round($cw * $w)));
        $nh = max(1, min($h - $y, (int) round($ch * $h)));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($alpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopy($dst, $img, 0, 0, $x, $y, $nw, $nh);
        imagedestroy($img);
        $img = $dst;
        $w = $nw;
        $h = $nh;
    }
    if ($alpha) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
    }

    // Zieldatei: das Bild selbst oder ein neuer Name im selben Ordner
    $targetRel = $rel;
    if ($asCopy) {
        $dir = dirname($rel);
        $base = (string) preg_replace('~-bearbeitet(-\d+)?$~', '', pathinfo($rel, PATHINFO_FILENAME));
        $name = $base . '-bearbeitet';
        $i = 2;
        while (file_exists(CMS_ROOT . '/' . $dir . '/' . $name . '.' . $ext)) {
            $name = $base . '-bearbeitet-' . $i++;
        }
        $targetRel = $dir . '/' . $name . '.' . $ext;
    }
    $targetAbs = CMS_ROOT . '/' . $targetRel;
    $tmp = $targetAbs . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if ($ext === 'png') {
        $ok = imagepng($img, $tmp, 6);
    } elseif ($ext === 'webp') {
        $ok = imagewebp($img, $tmp, 85);
    } else {
        $ok = imagejpeg($img, $tmp, 88);
    }
    imagedestroy($img);
    if (!$ok || !@rename($tmp, $targetAbs)) {
        @unlink($tmp);
        return 'Das bearbeitete Bild konnte nicht gespeichert werden. Bitte prüfe die Schreibrechte von „uploads/“.';
    }
    @chmod($targetAbs, 0644);
    clearstatcache(true, $targetAbs);
    media_make_sizes($targetRel);

    $size = (int) filesize($targetAbs);
    if ($asCopy) {
        $orig = (string) $m['original_name'];
        $row = [
            'path' => $targetRel,
            'original_name' => mb_safe_substr(pathinfo($orig, PATHINFO_FILENAME) . ' (bearbeitet).' . $ext, 255),
            'mime' => $m['mime'],
            'size' => $size,
            'width' => $w,
            'height' => $h,
            'alt' => $m['alt'],
            'uploaded_by' => current_user()['id'] ?? null,
            'created_at' => now(),
        ];
        $row['id'] = db_insert('media', $row);
        do_action('media_uploaded', $row);
        return $row;
    }
    q('UPDATE {media} SET size = ?, width = ?, height = ? WHERE id = ?', [$size, $w, $h, $id]);
    media_version_set($rel, time());
    media_update_dimensions($rel, $w, $h);
    do_action('media_edited', $m);
    return q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
}

/** Breite und Höhe eines Bildes in den Inhalten anpassen (Bilder in Blöcken merken sich ihre Größe) */
function media_update_dimensions(string $rel, int $w, int $h): void
{
    $walk = function ($v, bool &$changed) use (&$walk, $rel, $w, $h) {
        if (!is_array($v)) {
            return $v;
        }
        if (($v['src'] ?? null) === $rel && array_key_exists('w', $v) && array_key_exists('h', $v)
            && ((int) $v['w'] !== $w || (int) $v['h'] !== $h)) {
            $v['w'] = $w;
            $v['h'] = $h;
            $changed = true;
        }
        foreach ($v as $k => $child) {
            if (is_array($child)) {
                $v[$k] = $walk($child, $changed);
            }
        }
        return $v;
    };
    $rows = q_all('SELECT id, content FROM {posts} WHERE content LIKE ? OR content LIKE ?',
        ['%' . $rel . '%', '%' . str_replace('/', '\\/', $rel) . '%']);
    foreach ($rows as $p) {
        $data = json_decode((string) $p['content'], true);
        if (!is_array($data)) {
            continue;
        }
        $changed = false;
        $data = $walk($data, $changed);
        if ($changed) {
            q('UPDATE {posts} SET content = ? WHERE id = ?', [json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $p['id']]);
        }
    }
}

/**
 * Neuen Alternativtext aus der Mediathek in die Inhalte übernehmen.
 * Geändert werden nur Bilder, die bisher keinen oder den alten Text der Mediathek hatten.
 * Ein eigener Text, der im Block eingetragen wurde, bleibt erhalten.
 */
function media_update_alt(string $rel, string $oldAlt, string $newAlt): void
{
    $walk = function ($v, bool &$changed) use (&$walk, $rel, $oldAlt, $newAlt) {
        if (!is_array($v)) {
            return $v;
        }
        if (($v['src'] ?? null) === $rel && array_key_exists('alt', $v) && in_array((string) $v['alt'], ['', $oldAlt], true)
            && (string) $v['alt'] !== $newAlt) {
            $v['alt'] = $newAlt;
            $changed = true;
        }
        foreach ($v as $k => $child) {
            if (is_array($child)) {
                $v[$k] = $walk($child, $changed);
            }
        }
        return $v;
    };
    $rows = q_all('SELECT id, content FROM {posts} WHERE content LIKE ? OR content LIKE ?',
        ['%' . $rel . '%', '%' . str_replace('/', '\\/', $rel) . '%']);
    foreach ($rows as $p) {
        $data = json_decode((string) $p['content'], true);
        if (!is_array($data)) {
            continue;
        }
        $changed = false;
        $data = $walk($data, $changed);
        if ($changed) {
            q('UPDATE {posts} SET content = ? WHERE id = ?', [json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $p['id']]);
        }
    }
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
        'editable' => media_is_image($m) && media_can_edit($m),
        'date' => format_date($m['created_at']),
    ];
}
