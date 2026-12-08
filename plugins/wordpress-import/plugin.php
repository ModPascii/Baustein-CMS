<?php
/**
 * Plugin Name: WordPress-Import
 * Description: Übernimmt Seiten, Beiträge, Bilder, Kategorien, Schlagwörter und Kommentare aus einer WordPress-Exportdatei. Alte Adressen werden automatisch auf die neuen weitergeleitet, damit Links und Google-Treffer weiter funktionieren.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/* ---------------------------------------------------------------------------
 * Zwischenspeicher für den Import (data/wp-import, nicht öffentlich)
 * ------------------------------------------------------------------------- */
function bs_wpi_dir(): string
{
    $dir = CMS_ROOT . '/data/wp-import';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

function bs_wpi_state(): array
{
    $f = bs_wpi_dir() . '/state.json';
    return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
}

function bs_wpi_save(array $s): void
{
    file_put_contents(bs_wpi_dir() . '/state.json', json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function bs_wpi_reset(): void
{
    $s = bs_wpi_state();
    if (!empty($s['file'])) {
        @unlink(bs_wpi_dir() . '/' . basename((string) $s['file']));
    }
    @unlink(bs_wpi_dir() . '/state.json');
}

/** Bereits importierte WordPress-IDs je Website (damit ein zweiter Import nichts doppelt anlegt) */
function bs_wpi_imported(): array
{
    $f = bs_wpi_dir() . '/imported.json';
    return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
}

function bs_wpi_host(string $url): string
{
    return strtolower((string) preg_replace('~^www\.~i', '', (string) parse_url($url, PHP_URL_HOST)));
}

/* ---------------------------------------------------------------------------
 * Exportdatei (WXR) lesen
 * ------------------------------------------------------------------------- */
function bs_wpi_parse(string $path): array
{
    if (!function_exists('simplexml_load_file') || !class_exists('DOMDocument')) {
        throw new RuntimeException('Auf deinem Webserver fehlen die PHP-Erweiterungen „SimpleXML“ bzw. „DOM“. Bitte frage deinen Hoster.');
    }
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_file($path, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET | LIBXML_PARSEHUGE | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$xml || !isset($xml->channel)) {
        throw new RuntimeException('Diese Datei ist keine WordPress-Exportdatei – oder sie ist unvollständig. Bitte exportiere sie in WordPress noch einmal unter „Werkzeuge → Daten exportieren“.');
    }
    $ns = $xml->getDocNamespaces(true);
    $wpNs = (string) ($ns['wp'] ?? '');
    if ($wpNs === '') {
        throw new RuntimeException('Diese Datei ist keine WordPress-Exportdatei. Bitte exportiere sie in WordPress unter „Werkzeuge → Daten exportieren“.');
    }
    $contentNs = (string) ($ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/');
    $excerptNs = (string) ($ns['excerpt'] ?? '');
    $ch = $xml->channel;
    $cwp = $ch->children($wpNs);
    $base = rtrim(trim((string) ($cwp->base_blog_url ?: ($cwp->base_site_url ?: $ch->link))), '/');
    $out = ['site' => trim(html_entity_decode((string) $ch->title, ENT_QUOTES, 'UTF-8')), 'base' => $base, 'items' => [], 'attachments' => [],
        'other' => [], 'builders' => [], 'comments' => 0];
    $skipTypes = ['nav_menu_item', 'revision', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'custom_css',
        'customize_changeset', 'oembed_cache', 'user_request', 'wp_font_family', 'wp_font_face', 'elementor_library', 'wpcf7_contact_form'];
    foreach ($ch->item as $item) {
        $wp = $item->children($wpNs);
        $type = (string) $wp->post_type;
        $id = (int) $wp->post_id;
        $meta = [];
        foreach ($wp->postmeta as $pm) {
            $meta[(string) $pm->meta_key] = (string) $pm->meta_value;
        }
        if ($type === 'attachment') {
            $out['attachments'][$id] = ['url' => trim((string) $wp->attachment_url), 'alt' => trim($meta['_wp_attachment_image_alt'] ?? ''), 'parent' => (int) $wp->post_parent];
            continue;
        }
        if ($type !== 'page' && $type !== 'post') {
            if (!in_array($type, $skipTypes, true) && $type !== '') {
                $out['other'][$type] = ($out['other'][$type] ?? 0) + 1;
            }
            continue;
        }
        $status = (string) $wp->status;
        if (!in_array($status, ['publish', 'future', 'draft', 'pending', 'private'], true)) {
            continue;
        }
        $cats = [];
        $tags = [];
        foreach ($item->category as $c) {
            $entry = ['name' => trim(html_entity_decode((string) $c, ENT_QUOTES, 'UTF-8')), 'slug' => rawurldecode((string) $c['nicename'])];
            if ((string) $c['domain'] === 'category') {
                $cats[] = $entry;
            } elseif ((string) $c['domain'] === 'post_tag') {
                $tags[] = $entry;
            }
        }
        $comments = [];
        foreach ($wp->comment as $cm) {
            if ((string) $cm->comment_approved !== '1' || !in_array((string) $cm->comment_type, ['', 'comment'], true)) {
                continue;
            }
            $comments[] = ['name' => trim((string) $cm->comment_author), 'email' => trim((string) $cm->comment_author_email),
                'date' => (string) $cm->comment_date, 'text' => (string) $cm->comment_content, 'owner' => (int) $cm->comment_user_id > 0];
        }
        $out['comments'] += count($comments);
        $content = (string) $item->children($contentNs)->encoded;
        $builder = '';
        if (($meta['_elementor_edit_mode'] ?? '') === 'builder') {
            $builder = 'Elementor';
        } elseif (strpos($content, '[et_pb_') !== false) {
            $builder = 'Divi';
        } elseif (strpos($content, '[vc_') !== false) {
            $builder = 'WPBakery';
        } elseif (strpos($content, '[fusion_') !== false) {
            $builder = 'Avada';
        }
        if ($builder !== '') {
            $out['builders'][$builder] = ($out['builders'][$builder] ?? 0) + 1;
        }
        $out['items'][] = [
            'wp_id' => $id,
            'type' => $type,
            'title' => trim(html_entity_decode((string) $item->title, ENT_QUOTES, 'UTF-8')),
            'slug' => rawurldecode((string) $wp->post_name),
            'status' => $status,
            'date' => (string) $wp->post_date,
            'modified' => (string) $wp->post_modified,
            'parent' => (int) $wp->post_parent,
            'link' => trim((string) $item->link),
            'content' => $content,
            'excerpt' => $excerptNs !== '' ? (string) $item->children($excerptNs)->encoded : '',
            'cats' => $cats,
            'tags' => $tags,
            'thumb' => (int) ($meta['_thumbnail_id'] ?? 0),
            'meta_desc' => trim($meta['_yoast_wpseo_metadesc'] ?? ($meta['rank_math_description'] ?? '')),
            'comments' => $comments,
        ];
    }
    return $out;
}

/** Pfad einer alten Adresse ohne Domain und Schrägstriche (leer bei ?p=123-Adressen oder der Startseite) */
function bs_wpi_old_path(string $link): string
{
    $path = (string) parse_url($link, PHP_URL_PATH);
    return strtolower(trim(rawurldecode($path), '/'));
}

/* ---------------------------------------------------------------------------
 * Bild-Adressen: verkleinerte WordPress-Fassungen auf das Original zurückführen
 * ------------------------------------------------------------------------- */
function bs_wpi_url_key(string $url): string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES, 'UTF-8');
    if (preg_match('~^https?://i\d\.wp\.com/([^?]+)~i', $url, $m)) {
        $url = 'https://' . $m[1];
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    $path = (string) preg_replace('~-\d{2,5}x\d{2,5}(?=\.[a-z0-9]{2,5}$)~i', '', $path);
    $path = (string) preg_replace('~-(scaled|rotated|e\d{10,})(?=\.[a-z0-9]{2,5}$)~i', '', $path);
    return strtolower(rawurldecode($path));
}

function bs_wpi_original(string $src, array $ctx): string
{
    $src = html_entity_decode(trim($src), ENT_QUOTES, 'UTF-8');
    if (strpos($src, '//') === 0) {
        $src = 'https:' . $src;
    } elseif ($src !== '' && $src[0] === '/') {
        $src = $ctx['origin'] . $src;
    }
    if (preg_match('~^https?://i\d\.wp\.com/([^?]+)~i', $src, $m)) {
        $src = 'https://' . $m[1];
    }
    return $ctx['att_index'][bs_wpi_url_key($src)] ?? $src;
}

function bs_wpi_register(string $url, string $alt, array &$ctx): void
{
    if (empty($ctx['download']) || isset($ctx['files'][$url]) || !preg_match('~^https?://~i', $url)) {
        return;
    }
    $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    if (!isset($ctx['hosts'][bs_wpi_host($url)]) || !in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf', 'docx', 'xlsx', 'pptx', 'mp3', 'txt'], true)) {
        return;
    }
    $ctx['files'][$url] = ['status' => 'pending', 'alt' => $alt !== '' ? $alt : ($ctx['att_alt'][$url] ?? '')];
}

/* ---------------------------------------------------------------------------
 * WordPress-Inhalt in Blöcke umwandeln
 * ------------------------------------------------------------------------- */
function bs_wpi_video_url(string $s): string
{
    $s = trim(html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)[A-Za-z0-9_-]{11}\S*$~i', $s)
        || preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?\d+\S*$~i', $s)) {
        return $s;
    }
    return '';
}

/** Kurzcodes ([caption], [gallery], [embed] …) auflösen oder entfernen */
function bs_wpi_shortcodes(string $html, array &$ctx): string
{
    $html = (string) preg_replace_callback('~\[caption([^\]]*)\](.*?)\[/caption\]~s', function ($m) {
        $align = preg_match('~align="(align\w+)"~', $m[1], $a) ? $a[1] : '';
        if (preg_match('~^(.*<img[^>]*>(?:\s*</a>)?)(.*)$~s', trim($m[2]), $mm)) {
            return "\n\n" . '<figure class="wp-caption ' . $align . '">' . $mm[1] . '<figcaption>' . trim($mm[2]) . '</figcaption></figure>' . "\n\n";
        }
        return $m[2];
    }, $html);
    $html = (string) preg_replace_callback('~\[gallery([^\]]*)\]~', function ($m) use (&$ctx) {
        $ids = preg_match('~ids="([\d,\s]+)"~', $m[1], $a) ? array_map('intval', explode(',', $a[1])) : [];
        if (!$ids) {
            foreach ($ctx['attachments'] as $id => $att) {
                if ((int) $att['parent'] === (int) ($ctx['post_wp_id'] ?? 0) && preg_match('~\.(jpe?g|png|gif|webp)$~i', $att['url'])) {
                    $ids[] = (int) $id;
                }
            }
        }
        $cols = preg_match('~columns="(\d)"~', $m[1], $c) ? (int) $c[1] : 3;
        $h = '';
        foreach ($ids as $id) {
            if (!empty($ctx['attachments'][$id]['url'])) {
                $h .= '<img src="' . e($ctx['attachments'][$id]['url']) . '" alt="' . e((string) $ctx['attachments'][$id]['alt']) . '">';
            }
        }
        return $h !== '' ? "\n\n" . '<div class="gallery columns-' . $cols . '">' . $h . '</div>' . "\n\n" : '';
    }, $html);
    $html = (string) preg_replace('~\[embed[^\]]*\](.*?)\[/embed\]~s', "\n\n$1\n\n", $html);
    $html = (string) preg_replace_callback('~\[(video|audio)([^\]]*)\](?:\s*\[/\1\])?~', function ($m) {
        if (preg_match('~(?:src|mp4|webm|mp3|m4a|ogg)="([^"]+)"~', $m[2], $a)) {
            return "\n\n" . ($m[1] === 'video' ? '<video src="' . $a[1] . '"></video>' : '<audio src="' . $a[1] . '"></audio>') . "\n\n";
        }
        return '';
    }, $html);
    // Übrige Kurzcodes entfernen (der Text dazwischen bleibt erhalten)
    $closing = [];
    if (preg_match_all('~\[/([a-zA-Z][\w\-]*)\]~', $html, $mm)) {
        $closing = array_flip(array_map('strtolower', $mm[1]));
    }
    $removed = [];
    $html = (string) preg_replace_callback('~\[(/?)([a-zA-Z][\w\-]*)((?:\s[^\]]*)?)\]~', function ($m) use ($closing, &$removed) {
        $name = strtolower($m[2]);
        if ($m[1] === '/' || isset($closing[$name]) || strpos($m[3], '=') !== false || preg_match('~[_\-]~', $name)) {
            $removed[$name] = true;
            return '';
        }
        return $m[0];
    }, $html);
    if ($removed) {
        $title = (string) ($ctx['post_title'] ?? '');
        $ctx['warn']['shortcodes'][$title] = true;
        foreach (array_keys($removed) as $n) {
            if (preg_match('~contact|form|wpforms|ninja|gravity~', $n)) {
                $ctx['warn']['forms'][$title] = true;
            }
        }
    }
    return $html;
}

/** Klassischer Editor: Leerzeilen werden zu Absätzen (wie WordPress’ wpautop, vereinfacht) */
function bs_wpi_autop(string $html): string
{
    $html = trim(str_replace(["\r\n", "\r"], "\n", $html));
    if ($html === '') {
        return '';
    }
    $blockTags = 'address|article|aside|blockquote|details|div|dl|figcaption|figure|footer|form|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|ul|iframe|video|audio|style|script|center';
    $out = [];
    foreach (preg_split('/\n\s*\n/', $html) ?: [] as $chunk) {
        $t = trim($chunk);
        if ($t === '') {
            continue;
        }
        if (preg_match('~^<(' . $blockTags . ')[\s>/]~i', $t) || preg_match('~</(' . $blockTags . ')>$~i', $t)) {
            $out[] = $t;
        } else {
            $out[] = '<p>' . preg_replace('~\n~', "<br>\n", $t) . '</p>';
        }
    }
    return implode("\n", $out);
}

function bs_wpi_convert(string $html, array &$ctx): array
{
    $html = (string) preg_replace('~<!--\s*/?wp:.*?-->~s', '', $html);
    $html = (string) preg_replace('~<!--(more|nextpage|noteaser)(.*?)-->~s', '', $html);
    $html = bs_wpi_shortcodes($html, $ctx);
    $html = bs_wpi_autop($html);
    if (trim($html) === '') {
        return [];
    }
    // Verlinkte Dateien der alten Website (z. B. PDF-Preislisten) ebenfalls übernehmen
    if (preg_match_all('~\bhref=["\']([^"\']+)["\']~i', $html, $mm)) {
        foreach ($mm[1] as $href) {
            bs_wpi_register(bs_wpi_original($href, $ctx), '', $ctx);
        }
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementsByTagName('div')->item(0);
    if (!$root) {
        return [];
    }
    $c = new BsWpiConverter($ctx, $doc, false);
    $c->walk($root);
    return normalize_blocks($c->result());
}

final class BsWpiConverter
{
    private const INLINE = ['a', 'abbr', 'b', 'strong', 'i', 'em', 'u', 's', 'del', 'ins', 'span', 'small', 'sub', 'sup', 'code', 'mark', 'br', 'label', 'time', 'cite', 'q', 'font', 'kbd', 'var'];
    private const SKIP = ['script', 'style', 'noscript', 'form', 'input', 'select', 'textarea', 'button', 'svg', 'link', 'meta', 'template', 'map', 'object', 'embed'];

    /** @var array */
    private $ctx;
    private $doc;
    private $nested;
    private $blocks = [];
    private $buf = '';
    private $inline = '';

    public function __construct(array &$ctx, DOMDocument $doc, bool $nested)
    {
        $this->ctx = &$ctx;
        $this->doc = $doc;
        $this->nested = $nested;
    }

    public function result(): array
    {
        $this->flush();
        return $this->blocks;
    }

    private function html(DOMNode $n): string
    {
        return (string) $this->doc->saveHTML($n);
    }

    private function cls(DOMElement $n): string
    {
        return ' ' . strtolower($n->getAttribute('class')) . ' ';
    }

    private function flushInline(): void
    {
        if (trim(html_entity_decode(strip_tags($this->inline), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") !== '') {
            $this->buf .= '<p>' . trim($this->inline) . '</p>';
        }
        $this->inline = '';
    }

    private function flush(): void
    {
        $this->flushInline();
        if (trim($this->buf) !== '') {
            $html = sanitize_html($this->buf);
            $html = (string) preg_replace('~<p>(?:\s|&nbsp;|\xC2\xA0|<br\s*/?>)*</p>~u', '', $html);
            if (trim(strip_tags($html)) !== '') {
                $this->blocks[] = ['type' => 'text', 'data' => ['content' => trim($html), 'size' => 'normal', 'align' => 'left']];
            }
        }
        $this->buf = '';
    }

    private function add(?array $block): void
    {
        if ($block) {
            $this->flush();
            $this->blocks[] = $block;
        }
    }

    private function first(DOMElement $n, string $tag): ?DOMElement
    {
        $l = $n->getElementsByTagName($tag);
        return $l->length ? $l->item(0) : null;
    }

    private function hasMedia(DOMElement $n): bool
    {
        foreach (['img', 'iframe', 'video', 'figure', 'table', 'audio'] as $t) {
            if ($n->getElementsByTagName($t)->length) {
                return true;
            }
        }
        return false;
    }

    private function onlyImage(DOMElement $a): ?DOMElement
    {
        $img = null;
        foreach ($a->childNodes as $c) {
            if ($c instanceof DOMText && trim($c->textContent) === '') {
                continue;
            }
            if ($c instanceof DOMElement && strtolower($c->nodeName) === 'img' && !$img) {
                $img = $c;
                continue;
            }
            return null;
        }
        return $img;
    }

    private function imageBlock(DOMElement $img, string $caption = '', ?DOMElement $alignFrom = null): ?array
    {
        $src = '';
        foreach (['src', 'data-lazy-src', 'data-src', 'data-orig-file'] as $attr) {
            $v = trim($img->getAttribute($attr));
            if ($v !== '' && stripos($v, 'data:') !== 0) {
                $src = $v;
                break;
            }
        }
        if ($src === '') {
            return null;
        }
        $url = bs_wpi_original($src, $this->ctx);
        $alt = trim($img->getAttribute('alt'));
        bs_wpi_register($url, $alt, $this->ctx);
        $cls = $this->cls($img) . ($alignFrom ? $this->cls($alignFrom) : '');
        $align = strpos($cls, 'alignleft') !== false ? 'left' : (strpos($cls, 'alignright') !== false ? 'right' : 'center');
        $w = (int) $img->getAttribute('width');
        $size = strpos($cls, 'size-thumbnail') !== false || ($w > 0 && $w < 400) ? 'small' : (($w > 0 && $w < 700) || strpos($cls, 'size-medium ') !== false ? 'medium' : 'full');
        $link = '';
        $p = $img->parentNode;
        if ($p instanceof DOMElement && strtolower($p->nodeName) === 'a') {
            $href = trim($p->getAttribute('href'));
            if ($href !== '' && !preg_match('~\.(jpe?g|png|gif|webp|avif)(\?.*)?$~i', $href) && stripos($href, 'attachment') === false) {
                $link = html_entity_decode($href, ENT_QUOTES, 'UTF-8');
            }
        }
        return ['type' => 'image', 'data' => ['image' => ['src' => $url, 'alt' => $alt, 'w' => 0, 'h' => 0], 'alt' => '',
            'caption' => $caption, 'size' => $size, 'align' => $align, 'link' => $link, 'rounded' => true, 'shadow' => false]];
    }

    private function galleryBlock(DOMElement $n): ?array
    {
        $imgs = [];
        foreach (iterator_to_array($n->getElementsByTagName('img')) as $img) {
            $b = $this->imageBlock($img);
            if ($b) {
                $imgs[] = $b['data']['image'];
            }
        }
        if (count($imgs) === 1) {
            return $this->imageBlock($n->getElementsByTagName('img')->item(0));
        }
        if (!$imgs) {
            return null;
        }
        $cols = preg_match('~columns-(\d)~', $this->cls($n), $m) ? max(2, min(5, (int) $m[1])) : (count($imgs) % 4 === 0 ? 4 : 3);
        return ['type' => 'gallery', 'data' => ['images' => $imgs, 'cols' => (string) $cols, 'crop' => true, 'lightbox' => true]];
    }

    private function videoBlock(string $url, string $caption = ''): ?array
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8'));
        if ($url === '') {
            return null;
        }
        // Eingebettete Player-Adressen in normale Links umwandeln
        if (preg_match('~youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{11})~', $url, $m)) {
            $url = 'https://www.youtube.com/watch?v=' . $m[1];
        } elseif (preg_match('~player\.vimeo\.com/video/(\d+)~', $url, $m)) {
            $url = 'https://vimeo.com/' . $m[1];
        } elseif (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        return ['type' => 'video', 'data' => ['url' => $url, 'caption' => $caption, 'consent' => true]];
    }

    private function htmlBlock(string $code, string $warn): array
    {
        $this->ctx['warn'][$warn][(string) ($this->ctx['post_title'] ?? '')] = true;
        return ['type' => 'html', 'data' => ['code' => $code]];
    }

    /** Tabelle: einfache Tabellen werden zum Block „Tabelle“ (Plugin), sonst „Eigenes HTML“ */
    private function table(DOMElement $t, string $caption = ''): array
    {
        return $this->tableBlock($t, $caption) ?? $this->htmlBlock($this->tableHtml($t), 'tables');
    }

    private function tableBlock(DOMElement $t, string $caption): ?array
    {
        if (!isset($GLOBALS['BS_BLOCKS']['tabelle'])) {
            return null;
        }
        // Verschachtelte Tabellen, Bilder oder Listen passen nicht in den einfachen Tabellen-Block
        foreach (['table', 'img', 'iframe', 'video', 'ul', 'ol'] as $tag) {
            if ($t->getElementsByTagName($tag)->length > 0) {
                return null;
            }
        }
        $rows = [];
        $header = false;
        foreach (iterator_to_array($t->getElementsByTagName('tr')) as $i => $tr) {
            $cells = [];
            $allTh = true;
            foreach (iterator_to_array($tr->childNodes) as $cell) {
                if (!$cell instanceof DOMElement || !in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    continue;
                }
                if ($cell->hasAttribute('colspan') && (int) $cell->getAttribute('colspan') > 1
                    || $cell->hasAttribute('rowspan') && (int) $cell->getAttribute('rowspan') > 1) {
                    return null;
                }
                $allTh = $allTh && strtolower($cell->nodeName) === 'th';
                $txt = '';
                foreach (iterator_to_array($cell->childNodes) as $c) {
                    $name = $c instanceof DOMElement ? strtolower($c->nodeName) : '';
                    $inner = trim(preg_replace('/\s+/u', ' ', $c->textContent));
                    if ($name === 'a' && $inner !== '' && preg_match('~^(https?:|/|mailto:|tel:)~i', trim($c->getAttribute('href')))) {
                        $txt .= '[' . str_replace([']', '['], '', $inner) . '](' . str_replace([' ', ')'], ['%20', '%29'], trim($c->getAttribute('href'))) . ')';
                    } elseif (($name === 'strong' || $name === 'b') && $inner !== '') {
                        $txt .= '**' . $inner . '**';
                    } elseif ($name === 'br' || $name === 'p' || $name === 'div') {
                        $txt .= ' ' . $inner . ' ';
                    } else {
                        $txt .= preg_replace('/\s+/u', ' ', $c->textContent);
                    }
                }
                $txt = trim((string) preg_replace('/\s+/u', ' ', $txt));
                if (strpos($txt, '|') !== false) {
                    return null; // Senkrechter Strich würde die Spalten durcheinanderbringen
                }
                $cells[] = $txt;
            }
            if (!$cells) {
                continue;
            }
            if ($i === 0) {
                $header = $allTh || ($tr->parentNode instanceof DOMElement && strtolower($tr->parentNode->nodeName) === 'thead');
            }
            $rows[] = implode(' | ', $cells);
        }
        if (!$rows || count($rows) > 500) {
            return null;
        }
        return ['type' => 'tabelle', 'data' => ['content' => implode("\n", $rows), 'header' => $header && count($rows) > 1, 'first_col' => false,
            'style' => 'striped', 'compact' => false, 'caption' => $caption]];
    }

    private function tableHtml(DOMElement $t): string
    {
        $clone = $t->cloneNode(true);
        $all = [$clone];
        foreach ($clone->getElementsByTagName('*') as $el) {
            $all[] = $el;
        }
        foreach ($all as $el) {
            if (!$el instanceof DOMElement) {
                continue;
            }
            foreach (iterator_to_array($el->attributes) as $attr) {
                if (!in_array(strtolower($attr->name), ['colspan', 'rowspan', 'scope', 'href'], true)) {
                    $el->removeAttribute($attr->name);
                }
            }
            if ($el->hasAttribute('href') && !preg_match('~^(https?:|/|#|mailto:|tel:)~i', $el->getAttribute('href'))) {
                $el->removeAttribute('href');
            }
        }
        foreach (['script', 'style', 'iframe'] as $bad) {
            foreach (iterator_to_array($clone->getElementsByTagName($bad)) as $b) {
                $b->parentNode->removeChild($b);
            }
        }
        return '<div class="rt" style="overflow-x:auto">' . $this->html($clone) . '</div>';
    }

    private function caption(DOMElement $n): string
    {
        foreach (['figcaption'] as $t) {
            $c = $this->first($n, $t);
            if ($c) {
                return trim(preg_replace('/\s+/u', ' ', $c->textContent));
            }
        }
        foreach (iterator_to_array($n->getElementsByTagName('*')) as $el) {
            if (strpos($this->cls($el), 'wp-caption-text') !== false) {
                return trim(preg_replace('/\s+/u', ' ', $el->textContent));
            }
        }
        return '';
    }

    private function quoteBlock(DOMElement $q, bool $large = false): ?array
    {
        $author = '';
        foreach (['cite', 'footer'] as $t) {
            $c = $this->first($q, $t);
            if ($c) {
                $author = trim($c->textContent);
                $c->parentNode->removeChild($c);
                break;
            }
        }
        $lines = [];
        $ps = $q->getElementsByTagName('p');
        if ($ps->length) {
            foreach ($ps as $p) {
                $t = trim(preg_replace('/[ \t]+/u', ' ', $p->textContent));
                if ($t !== '') {
                    $lines[] = $t;
                }
            }
        } else {
            $lines[] = trim($q->textContent);
        }
        $text = trim(implode("\n", $lines));
        if ($text === '') {
            return null;
        }
        return ['type' => 'quote', 'data' => ['text' => $text, 'author' => ltrim($author, "—–- \u{00A0}"), 'style' => $large ? 'large' : 'default']];
    }

    private function buttonBlock(DOMElement $a, string $align = 'left'): ?array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $a->textContent));
        $href = html_entity_decode(trim($a->getAttribute('href')), ENT_QUOTES, 'UTF-8');
        if ($text === '' || $href === '') {
            return null;
        }
        $outline = strpos($this->cls($a) . ($a->parentNode instanceof DOMElement ? $this->cls($a->parentNode) : ''), 'is-style-outline') !== false;
        return ['type' => 'button', 'data' => ['text' => $text, 'url' => $href, 'style' => $outline ? 'outline' : 'primary', 'size' => 'normal',
            'align' => $align, 'new_tab' => $a->getAttribute('target') === '_blank']];
    }

    public function walk(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                $this->inline .= e($node->textContent);
                continue;
            }
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            $cls = $this->cls($node);
            if (in_array($tag, self::SKIP, true)) {
                continue;
            }
            // Bild, auch verlinkt
            if ($tag === 'img') {
                $this->add($this->imageBlock($node));
                continue;
            }
            if ($tag === 'a' && ($img = $this->onlyImage($node))) {
                $this->add($this->imageBlock($img));
                continue;
            }
            if ($tag === 'a' && preg_match('~\b(wp-block-button__link|button|btn)\b~', $cls) && !$this->hasMedia($node)) {
                $this->add($this->buttonBlock($node));
                continue;
            }
            if (in_array($tag, self::INLINE, true)) {
                if ($this->hasMedia($node)) {
                    $this->walk($node);
                } else {
                    $this->inline .= $this->html($node);
                }
                continue;
            }
            $this->flushInline();

            if ($tag === 'p') {
                $this->paragraph($node);
                continue;
            }
            if (preg_match('~^h([1-6])$~', $tag, $m)) {
                foreach (iterator_to_array($node->getElementsByTagName('img')) as $img) {
                    $this->add($this->imageBlock($img));
                }
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if ($text !== '') {
                    $lvl = ['1' => 'h2', '2' => 'h2', '3' => 'h3', '4' => 'h4', '5' => 'h4', '6' => 'h4'][$m[1]];
                    $align = strpos($cls, 'has-text-align-center') !== false ? 'center' : (strpos($cls, 'has-text-align-right') !== false ? 'right' : 'left');
                    $this->add(['type' => 'heading', 'data' => ['text' => $text, 'level' => $lvl, 'align' => $align]]);
                }
                continue;
            }
            if ($tag === 'hr') {
                $this->add(['type' => 'divider', 'data' => ['style' => 'line']]);
                continue;
            }
            if ($tag === 'figure') {
                $this->figure($node);
                continue;
            }
            if (($tag === 'ul' || $tag === 'ol') && preg_match('~blocks-gallery-grid|wp-block-gallery~', $cls)) {
                $this->add($this->galleryBlock($node));
                continue;
            }
            if ($tag === 'ul' || $tag === 'ol' || $tag === 'dl' || $tag === 'details') {
                if ($node->getElementsByTagName('img')->length) {
                    foreach (iterator_to_array($node->getElementsByTagName('img')) as $img) {
                        $this->add($this->imageBlock($img));
                        $img->parentNode->removeChild($img);
                    }
                }
                $this->buf .= $this->html($node);
                continue;
            }
            if ($tag === 'blockquote') {
                $simple = true;
                foreach ($node->getElementsByTagName('*') as $el) {
                    if (!in_array(strtolower($el->nodeName), ['p', 'cite', 'footer', 'br', 'strong', 'em', 'b', 'i', 'a', 'span'], true)) {
                        $simple = false;
                        break;
                    }
                }
                if ($simple && !preg_match('~twitter-tweet|instagram-media|tiktok~', $cls)) {
                    $this->add($this->quoteBlock($node));
                } else {
                    $this->buf .= $this->html($node);
                }
                continue;
            }
            if ($tag === 'pre') {
                $this->buf .= '<p><code>' . nl2br(e(rtrim($node->textContent))) . '</code></p>';
                continue;
            }
            if ($tag === 'table') {
                $this->add($this->table($node));
                continue;
            }
            if ($tag === 'iframe') {
                $src = $node->getAttribute('src') ?: $node->getAttribute('data-src');
                if (bs_wpi_video_url(preg_replace('~^//~', 'https://', $src)) !== '' || preg_match('~(youtube(-nocookie)?\.com/embed|player\.vimeo\.com)~', $src)) {
                    $this->add($this->videoBlock($src));
                } elseif (preg_match('~^(https:)?//~i', $src)) {
                    $this->add($this->htmlBlock('<iframe src="' . e(preg_replace('~^//~', 'https://', $src)) . '" width="100%" height="450" style="border:0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>', 'iframes'));
                }
                continue;
            }
            if ($tag === 'video') {
                $src = $node->getAttribute('src');
                if ($src === '' && ($s = $this->first($node, 'source'))) {
                    $src = $s->getAttribute('src');
                }
                $this->add($this->videoBlock($src));
                continue;
            }
            if ($tag === 'audio') {
                $src = $node->getAttribute('src');
                if ($src === '' && ($s = $this->first($node, 'source'))) {
                    $src = $s->getAttribute('src');
                }
                if ($src !== '') {
                    $url = bs_wpi_original($src, $this->ctx);
                    bs_wpi_register($url, '', $this->ctx);
                    $this->buf .= '<p><a href="' . e($url) . '">🔊 Audio anhören</a></p>';
                }
                continue;
            }
            // Container (div, section …): bekannte WordPress-Blöcke erkennen, sonst hineinschauen
            $this->container($node, $cls);
        }
    }

    private function paragraph(DOMElement $p): void
    {
        $imgs = iterator_to_array($p->getElementsByTagName('img'));
        if (!$imgs) {
            $text = trim($p->textContent);
            if ($text !== '' && $p->getElementsByTagName('*')->length <= 1 && bs_wpi_video_url($text) !== '') {
                $this->add($this->videoBlock($text));
                return;
            }
            $this->buf .= $this->html($p);
            return;
        }
        // Absatz mit Bildern: Bilder als eigene Blöcke, der Text bleibt ein Absatz
        $firstMeaningful = null;
        foreach ($p->childNodes as $c) {
            if ($c instanceof DOMText && trim($c->textContent) === '') {
                continue;
            }
            $firstMeaningful = $c;
            break;
        }
        $imageFirst = $firstMeaningful instanceof DOMElement && (strtolower($firstMeaningful->nodeName) === 'img'
            || (strtolower($firstMeaningful->nodeName) === 'a' && $this->onlyImage($firstMeaningful)));
        $blocks = [];
        foreach ($imgs as $img) {
            $blocks[] = $this->imageBlock($img, '', $p);
            $wrap = $img->parentNode;
            if ($wrap instanceof DOMElement && strtolower($wrap->nodeName) === 'a' && $this->onlyImage($wrap)) {
                $wrap->parentNode->removeChild($wrap);
            } else {
                $img->parentNode->removeChild($img);
            }
        }
        $hasText = trim(html_entity_decode(strip_tags($this->html($p)), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") !== '';
        if ($hasText && !$imageFirst) {
            $this->buf .= $this->html($p);
        }
        foreach ($blocks as $b) {
            $this->add($b);
        }
        if ($hasText && $imageFirst) {
            $this->buf .= $this->html($p);
        }
    }

    private function figure(DOMElement $f): void
    {
        $cls = $this->cls($f);
        $cap = $this->caption($f);
        $iframe = $this->first($f, 'iframe');
        if (strpos($cls, 'wp-block-embed') !== false || $iframe) {
            $url = '';
            foreach (iterator_to_array($f->getElementsByTagName('div')) as $d) {
                if (strpos($this->cls($d), 'wp-block-embed__wrapper') !== false) {
                    $url = trim($d->textContent);
                }
            }
            if ($url === '' && $iframe) {
                $url = $iframe->getAttribute('src');
            }
            if (bs_wpi_video_url($url) !== '' || preg_match('~(youtube|vimeo)~i', $url)) {
                $this->add($this->videoBlock($url, $cap));
            } elseif ($url !== '' && preg_match('~^https?://~i', $url)) {
                $this->buf .= '<p><a href="' . e($url) . '">' . e($cap !== '' ? $cap : $url) . '</a></p>';
            }
            return;
        }
        if (strpos($cls, 'wp-block-video') !== false && ($v = $this->first($f, 'video'))) {
            $this->add($this->videoBlock($v->getAttribute('src'), $cap));
            return;
        }
        $imgCount = $f->getElementsByTagName('img')->length;
        if (strpos($cls, 'wp-block-gallery') !== false || $imgCount > 1) {
            $this->add($this->galleryBlock($f));
            return;
        }
        if ($imgCount === 1) {
            $this->add($this->imageBlock($f->getElementsByTagName('img')->item(0), $cap, $f));
            return;
        }
        if ($q = $this->first($f, 'blockquote')) {
            $this->add($this->quoteBlock($q, strpos($cls, 'pullquote') !== false));
            return;
        }
        if ($t = $this->first($f, 'table')) {
            $this->add($this->table($t, $cap));
            return;
        }
        $this->walk($f);
    }

    private function container(DOMElement $n, string $cls): void
    {
        if (strpos($cls, 'wp-block-columns') !== false && !$this->nested) {
            $cols = [];
            foreach ($n->childNodes as $c) {
                if ($c instanceof DOMElement && strpos($this->cls($c), 'wp-block-column') !== false) {
                    $cols[] = $c;
                }
            }
            if (count($cols) >= 2 && count($cols) <= 4) {
                $data = ['count' => (string) count($cols), 'ratio' => 'equal', 'valign' => 'top', 'columns' => []];
                foreach ($cols as $c) {
                    $sub = new BsWpiConverter($this->ctx, $this->doc, true);
                    $sub->walk($c);
                    $data['columns'][] = ['blocks' => $sub->result()];
                }
                $this->add(['type' => 'columns', 'data' => $data]);
                return;
            }
        }
        if (strpos($cls, 'wp-block-buttons') !== false || strpos($cls, 'wp-block-button ') !== false) {
            $align = strpos($cls, 'justification-center') !== false ? 'center' : (strpos($cls, 'justification-right') !== false ? 'right' : 'left');
            foreach (iterator_to_array($n->getElementsByTagName('a')) as $a) {
                $this->add($this->buttonBlock($a, $align));
            }
            return;
        }
        if (strpos($cls, 'wp-block-spacer') !== false) {
            if (!$this->nested) {
                $this->add(['type' => 'spacer', 'data' => ['height' => 'm']]);
            }
            return;
        }
        if (preg_match('~ (gallery|wp-block-gallery|tiled-gallery) ~', $cls)) {
            $this->add($this->galleryBlock($n));
            return;
        }
        if (strpos($cls, 'wp-caption') !== false && ($img = $this->first($n, 'img'))) {
            $this->add($this->imageBlock($img, $this->caption($n), $n));
            return;
        }
        if (strpos($cls, 'wp-block-cover') !== false && !$this->nested) {
            $this->cover($n);
            return;
        }
        if (strpos($cls, 'wp-block-media-text') !== false && !$this->nested) {
            $this->mediaText($n, $cls);
            return;
        }
        if (strpos($cls, 'wp-block-embed') !== false) {
            $this->figure($n);
            return;
        }
        $this->walk($n);
    }

    private function cover(DOMElement $n): void
    {
        $img = '';
        foreach (iterator_to_array($n->getElementsByTagName('img')) as $i) {
            $img = bs_wpi_original($i->getAttribute('src'), $this->ctx);
            break;
        }
        if ($img === '' && preg_match('~background-image:\s*url\(([\'"]?)([^\'")]+)\1\)~i', $n->getAttribute('style') . ' ' . $this->html($n), $m)) {
            $img = bs_wpi_original($m[2], $this->ctx);
        }
        if ($img !== '') {
            bs_wpi_register($img, '', $this->ctx);
        }
        $title = '';
        $text = '';
        foreach (iterator_to_array($n->getElementsByTagName('*')) as $el) {
            $t = strtolower($el->nodeName);
            $val = trim(preg_replace('/\s+/u', ' ', $el->textContent));
            if ($val === '') {
                continue;
            }
            if ($title === '' && preg_match('~^h[1-6]$~', $t)) {
                $title = $val;
            } elseif ($t === 'p' && $text === '' && strpos($this->cls($el), 'wp-block-button') === false) {
                if ($title === '') {
                    $title = $val;
                } else {
                    $text = $val;
                }
            }
        }
        $btn = null;
        foreach (iterator_to_array($n->getElementsByTagName('a')) as $a) {
            if (strpos($this->cls($a), 'wp-block-button__link') !== false) {
                $btn = $a;
                break;
            }
        }
        $this->add(['type' => 'hero', 'data' => [
            'title' => $title, 'text' => $text, 'image' => $img !== '' ? ['src' => $img, 'alt' => '', 'w' => 0, 'h' => 0] : null,
            'button_text' => $btn ? trim($btn->textContent) : '', 'button_url' => $btn ? html_entity_decode($btn->getAttribute('href'), ENT_QUOTES, 'UTF-8') : '',
            'button2_text' => '', 'button2_url' => '', 'height' => 'm', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]]);
    }

    private function mediaText(DOMElement $n, string $cls): void
    {
        $imgEl = $this->first($n, 'img');
        $image = null;
        if ($imgEl) {
            $b = $this->imageBlock($imgEl);
            $image = $b ? $b['data']['image'] : null;
        }
        $content = null;
        foreach (iterator_to_array($n->getElementsByTagName('div')) as $d) {
            if (strpos($this->cls($d), 'wp-block-media-text__content') !== false) {
                $content = $d;
                break;
            }
        }
        $title = '';
        $btnText = '';
        $btnUrl = '';
        $html = '';
        if ($content) {
            foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $h) {
                if ($el = $this->first($content, $h)) {
                    $title = trim($el->textContent);
                    $el->parentNode->removeChild($el);
                    break;
                }
            }
            foreach (iterator_to_array($content->getElementsByTagName('a')) as $a) {
                if (strpos($this->cls($a), 'wp-block-button__link') !== false) {
                    $btnText = trim($a->textContent);
                    $btnUrl = html_entity_decode($a->getAttribute('href'), ENT_QUOTES, 'UTF-8');
                    // Mit den Hüllen entfernen, die nur diesen Button enthalten (wp-block-button, wp-block-buttons)
                    $wrap = $a;
                    while ($wrap->parentNode instanceof DOMElement && $wrap->parentNode !== $content
                        && trim($wrap->parentNode->textContent) === trim($a->textContent) && !$this->hasMedia($wrap->parentNode)) {
                        $wrap = $wrap->parentNode;
                    }
                    $wrap->parentNode->removeChild($wrap);
                    break;
                }
            }
            foreach (iterator_to_array($content->getElementsByTagName('img')) as $i) {
                $i->parentNode->removeChild($i);
            }
            foreach ($content->childNodes as $c) {
                $html .= $this->html($c);
            }
        }
        $html = (string) preg_replace('~<(div|p|span)>(?:\s|&nbsp;|\xC2\xA0)*</\1>~u', '', sanitize_html($html));
        $this->add(['type' => 'mediatext', 'data' => [
            'image' => $image, 'title' => $title, 'content' => trim($html), 'button_text' => $btnText, 'button_url' => $btnUrl,
            'side' => strpos($cls, 'has-media-on-the-right') !== false ? 'right' : 'left', 'valign' => 'center',
        ]]);
    }
}

/* ---------------------------------------------------------------------------
 * Herunterladen und in die Mediathek übernehmen
 * ------------------------------------------------------------------------- */
function bs_wpi_fetch(string $url, int $max = 26214400): array
{
    if (!preg_match('~^https?://~i', $url)) {
        return [null, 'Ungültige Adresse'];
    }
    $ua = 'BausteinCMS/' . (defined('CMS_VERSION') ? CMS_VERSION : '1') . ' (WordPress-Import)';
    $url = str_replace(' ', '%20', $url);
    if (function_exists('curl_init')) {
        $data = '';
        $tooBig = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => $ua,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$data, &$tooBig, $max) {
                $data .= $chunk;
                if (strlen($data) > $max) {
                    $tooBig = true;
                    return 0;
                }
                return strlen($chunk);
            },
        ]);
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($tooBig) {
            return [null, 'Datei größer als ' . human_filesize($max)];
        }
        if ($ok === false || $code !== 200) {
            return [null, $code ? 'Fehler ' . $code : ($err !== '' ? $err : 'nicht erreichbar')];
        }
        return [$data, ''];
    }
    if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        return [null, 'Der Webserver darf keine Dateien aus dem Internet laden (curl fehlt)'];
    }
    $ctx = stream_context_create(['http' => ['timeout' => 15, 'user_agent' => $ua, 'follow_location' => 1, 'max_redirects' => 3, 'ignore_errors' => true]]);
    $fh = @fopen($url, 'rb', false, $ctx);
    if (!$fh) {
        return [null, 'nicht erreichbar'];
    }
    $meta = stream_get_meta_data($fh);
    $status = 0;
    foreach ((array) ($meta['wrapper_data'] ?? []) as $hd) {
        if (preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $hd, $m)) {
            $status = (int) $m[1];
        }
    }
    $data = (string) stream_get_contents($fh, $max + 1);
    fclose($fh);
    if ($status !== 200) {
        return [null, 'Fehler ' . ($status ?: '?')];
    }
    if (strlen($data) > $max) {
        return [null, 'Datei größer als ' . human_filesize($max)];
    }
    return [$data, ''];
}

/** Heruntergeladene Datei prüfen und wie einen Upload in die Mediathek legen */
function bs_wpi_store_media(string $data, string $url, string $alt)
{
    $original = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $types = media_allowed_types();
    if (!isset($types[$ext])) {
        return 'Dateityp „.' . $ext . '“ ist nicht erlaubt';
    }
    $tmp = bs_wpi_dir() . '/dl-' . bin2hex(random_bytes(6)) . '.tmp';
    if (@file_put_contents($tmp, $data) === false) {
        return 'Zwischenspeichern fehlgeschlagen';
    }
    $mime = $types[$ext][0];
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($fi, $tmp);
        finfo_close($fi);
        if (!in_array($mime, $types[$ext], true)) {
            @unlink($tmp);
            return 'Inhalt passt nicht zur Endung (' . $mime . ')';
        }
    }
    $width = $height = 0;
    $isImage = strpos($types[$ext][0], 'image/') === 0;
    if ($isImage && $ext !== 'ico') {
        $info = @getimagesize($tmp);
        if (!$info) {
            @unlink($tmp);
            return 'Kein gültiges Bild';
        }
        [$width, $height] = $info;
    }
    $dirRel = 'uploads/' . date('Y') . '/' . date('m');
    $dirAbs = CMS_ROOT . '/' . $dirRel;
    if (!is_dir($dirAbs) && !@mkdir($dirAbs, 0755, true)) {
        @unlink($tmp);
        return 'Upload-Ordner nicht beschreibbar';
    }
    $name = substr(slugify((string) preg_replace('~-(scaled|rotated)$~', '', pathinfo($original, PATHINFO_FILENAME))) ?: 'datei', 0, 80);
    $target = $name . '.' . $ext;
    $i = 2;
    while (file_exists($dirAbs . '/' . $target)) {
        $target = $name . '-' . $i++ . '.' . $ext;
    }
    if (!@rename($tmp, $dirAbs . '/' . $target)) {
        @unlink($tmp);
        return 'Speichern fehlgeschlagen';
    }
    @chmod($dirAbs . '/' . $target, 0644);
    if ($isImage && $width > 2400) {
        $resized = media_downscale($dirAbs . '/' . $target, $ext, 2400);
        if ($resized) {
            [$width, $height] = $resized;
        }
    }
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
        'alt' => mb_safe_substr($alt, 250),
        'uploaded_by' => current_user()['id'] ?? null,
        'created_at' => now(),
    ];
    $row['id'] = db_insert('media', $row);
    do_action('media_uploaded', $row);
    return ['path' => $row['path'], 'w' => (int) $width, 'h' => (int) $height];
}

/* ---------------------------------------------------------------------------
 * Links und Bilder in den importierten Inhalten auf die neuen Adressen umstellen
 * ------------------------------------------------------------------------- */
function bs_wpi_map_link(string $href, array $ctx): ?string
{
    $h = html_entity_decode(trim($href), ENT_QUOTES, 'UTF-8');
    if ($h === '' || $h[0] === '#') {
        return null;
    }
    $abs = preg_match('~^(https?:)?//~i', $h);
    if (!$abs && $h[0] !== '/') {
        return null;
    }
    $orig = bs_wpi_original($h, $ctx);
    if (isset($ctx['done'][$orig])) {
        return '/' . $ctx['done'][$orig]['path'];
    }
    if ($abs && !isset($ctx['site_hosts'][bs_wpi_host(strpos($h, '//') === 0 ? 'https:' . $h : $h)])) {
        return null;
    }
    $parts = parse_url(strpos($h, '//') === 0 ? 'https:' . $h : $h);
    $frag = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
    $q = [];
    parse_str((string) ($parts['query'] ?? ''), $q);
    foreach (['p', 'page_id'] as $k) {
        if (!empty($q[$k]) && isset($ctx['linkmap']['id:' . (int) $q[$k]])) {
            return '/' . $ctx['linkmap']['id:' . (int) $q[$k]] . $frag;
        }
    }
    $path = strtolower(trim(rawurldecode((string) ($parts['path'] ?? '')), '/'));
    if (isset($ctx['linkmap']['path:' . $path])) {
        return '/' . $ctx['linkmap']['path:' . $path] . $frag;
    }
    return null;
}

function bs_wpi_rewrite_value($v, string $key, array $ctx, bool &$changed)
{
    if (is_array($v)) {
        if (isset($v['src']) && is_string($v['src']) && isset($ctx['done'][$v['src']])) {
            $d = $ctx['done'][$v['src']];
            $v['src'] = $d['path'];
            $v['w'] = (int) $d['w'];
            $v['h'] = (int) $d['h'];
            if (($v['alt'] ?? '') === '' && ($d['alt'] ?? '') !== '') {
                $v['alt'] = $d['alt'];
            }
            $changed = true;
            return $v;
        }
        foreach ($v as $k => $sub) {
            $v[$k] = bs_wpi_rewrite_value($sub, is_string($k) ? $k : $key, $ctx, $changed);
        }
        return $v;
    }
    if (!is_string($v) || $v === '') {
        return $v;
    }
    if ($key === 'content' || $key === 'code') {
        $new = (string) preg_replace_callback('~\b(href|src)="([^"]*)"~i', function ($m) use ($ctx) {
            $r = bs_wpi_map_link($m[2], $ctx);
            return $r !== null ? $m[1] . '="' . e($r) . '"' : $m[0];
        }, $v);
        // Links im Block „Tabelle“: [Text](adresse)
        $new = (string) preg_replace_callback('~\]\(([^)\s]+)\)~', function ($m) use ($ctx) {
            $r = bs_wpi_map_link(str_replace(['%20', '%29'], [' ', ')'], $m[1]), $ctx);
            return $r !== null ? '](' . str_replace([' ', ')'], ['%20', '%29'], $r) . ')' : $m[0];
        }, $new);
        if ($new !== $v) {
            $changed = true;
        }
        return $new;
    }
    if (in_array($key, ['url', 'link', 'button_url', 'button2_url'], true)) {
        $r = bs_wpi_map_link($v, $ctx);
        if ($r !== null) {
            $changed = true;
            return $r;
        }
    }
    return $v;
}

function bs_wpi_rewrite_posts(array $state): void
{
    $ctx = [
        'origin' => $state['origin'], 'att_index' => $state['att_index'], 'site_hosts' => $state['site_hosts'],
        'linkmap' => $state['linkmap'], 'done' => [],
    ];
    foreach ($state['files'] ?? [] as $url => $f) {
        if (($f['status'] ?? '') === 'done') {
            $ctx['done'][$url] = ['path' => $f['path'], 'w' => $f['w'] ?? 0, 'h' => $f['h'] ?? 0, 'alt' => $f['alt'] ?? ''];
        }
    }
    foreach ($state['posts'] ?? [] as $id) {
        $p = get_post_by_id((int) $id);
        if (!$p) {
            continue;
        }
        $changed = false;
        $blocks = bs_wpi_rewrite_value(post_blocks($p), '', $ctx, $changed);
        $upd = [];
        if ($changed) {
            $upd['content'] = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $fi = (string) $p['featured_image'];
        if ($fi !== '' && isset($ctx['done'][$fi])) {
            $upd['featured_image'] = $ctx['done'][$fi]['path'];
        }
        if ($upd) {
            db_update('posts', $upd, 'id = ?', [(int) $id]);
        }
    }
}

/* ---------------------------------------------------------------------------
 * Der eigentliche Import
 * ------------------------------------------------------------------------- */
function bs_wpi_run(array $state, array $opt): array
{
    @set_time_limit(300);
    $data = bs_wpi_parse(bs_wpi_dir() . '/' . basename((string) $state['file']));
    $base = $data['base'];
    $origin = (string) preg_replace('~^(https?://[^/]+).*$~i', '$1', $base);
    $siteHosts = [];
    if (($h = bs_wpi_host($base)) !== '') {
        $siteHosts[$h] = true;
    }
    $hosts = $siteHosts;
    $attIndex = [];
    $attAlt = [];
    foreach ($data['attachments'] as $a) {
        if ($a['url'] === '') {
            continue;
        }
        $attIndex[bs_wpi_url_key($a['url'])] = $a['url'];
        $attAlt[$a['url']] = $a['alt'];
        if (($h = bs_wpi_host($a['url'])) !== '') {
            $hosts[$h] = true;
        }
    }
    $ctx = ['origin' => $origin, 'hosts' => $hosts, 'att_index' => $attIndex, 'att_alt' => $attAlt, 'attachments' => $data['attachments'],
        'download' => !empty($opt['images']), 'files' => [], 'warn' => []];

    $importedAll = bs_wpi_imported();
    $mapKey = md5(strtolower($base));
    $already = $importedAll[$mapKey] ?? [];
    $uid = (int) (current_user()['id'] ?? 0);
    $wpmap = [];
    $newIds = [];
    $count = ['page' => 0, 'post' => 0, 'skipped' => 0, 'comments' => 0, 'redirects' => 0, 'drafts' => 0];
    $termSlugs = ['category' => [], 'tag' => []];
    $canComments = !empty($opt['comments']) && function_exists('bs_cm_install');
    if ($canComments) {
        bs_cm_install();
    }

    $items = array_values(array_filter($data['items'], function ($it) use ($opt) {
        return ($it['type'] === 'page' && !empty($opt['pages'])) || ($it['type'] === 'post' && !empty($opt['posts']));
    }));
    foreach ($items as $it) {
        $exId = (int) ($already[$it['wp_id']] ?? 0);
        if ($exId && ($ex = get_post_by_id($exId)) && $ex['status'] !== 'trash') {
            $wpmap[$it['wp_id']] = $exId;
            $count['skipped']++;
            continue;
        }
        $ctx['post_wp_id'] = $it['wp_id'];
        $ctx['post_title'] = $it['title'] !== '' ? $it['title'] : '(ohne Titel)';
        $blocks = bs_wpi_convert($it['content'], $ctx);
        $date = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $it['date']) && $it['date'] !== '0000-00-00 00:00:00' ? $it['date'] : now();
        $modified = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $it['modified']) && $it['modified'] !== '0000-00-00 00:00:00' ? $it['modified'] : $date;
        $published = in_array($it['status'], ['publish', 'future'], true) && empty($opt['all_drafts']);
        if (!$published) {
            $count['drafts']++;
        }
        $featured = '';
        if ($it['thumb'] && !empty($data['attachments'][$it['thumb']]['url'])) {
            $featured = $data['attachments'][$it['thumb']]['url'];
            bs_wpi_register($featured, (string) $data['attachments'][$it['thumb']]['alt'], $ctx);
        }
        $excerpt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($it['excerpt']), ENT_QUOTES, 'UTF-8')));
        $id = db_insert('posts', [
            'type' => $it['type'],
            'title' => mb_safe_substr($ctx['post_title'], 250),
            'slug' => unique_slug($it['type'], $it['slug'] !== '' ? $it['slug'] : $ctx['post_title']),
            'content' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'excerpt' => mb_safe_substr($excerpt, 500),
            'meta_description' => mb_safe_substr(trim(strip_tags($it['meta_desc'])), 300),
            'featured_image' => $featured,
            'template' => 'default',
            'status' => $published ? 'published' : 'draft',
            'author_id' => $uid ?: null,
            'created_at' => $date,
            'updated_at' => $modified,
            'published_at' => $published ? $date : null,
            'parent_id' => 0,
        ]);
        $wpmap[$it['wp_id']] = $id;
        $already[$it['wp_id']] = $id;
        $newIds[] = $id;
        $count[$it['type']]++;
        if ($it['type'] === 'post') {
            foreach (['category' => 'cats', 'tag' => 'tags'] as $tax => $key) {
                $ids = [];
                foreach ($it[$key] as $t) {
                    if ($t['name'] === '' || ($tax === 'category' && $t['slug'] === 'uncategorized')) {
                        continue;
                    }
                    $tid = ensure_term($tax, $t['name']);
                    if ($tid) {
                        $ids[] = $tid;
                        $termSlugs[$tax][$t['slug']] = $tid;
                    }
                }
                if ($ids) {
                    set_post_terms($id, $tax, array_values(array_unique($ids)));
                }
            }
        }
        if ($canComments) {
            foreach ($it['comments'] as $c) {
                $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '</p>'], "\n", $c['text'])), ENT_QUOTES, 'UTF-8'));
                if ($text === '') {
                    continue;
                }
                db_insert('comments', ['post_id' => $id, 'name' => mb_safe_substr($c['name'] !== '' ? $c['name'] : 'Gast', 80),
                    'email' => mb_safe_substr(strtolower($c['email']), 190), 'text' => mb_safe_substr($text, 5000), 'status' => 'approved',
                    'is_owner' => $c['owner'] ? 1 : 0, 'created_at' => preg_match('/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $c['date']) ? $c['date'] : now()]);
                $count['comments']++;
            }
        }
    }
    $importedAll[$mapKey] = $already;
    file_put_contents(bs_wpi_dir() . '/imported.json', json_encode($importedAll), LOCK_EX);

    // Seiten wieder unter ihre Eltern-Seiten hängen
    foreach ($items as $it) {
        if ($it['type'] === 'page' && $it['parent'] && isset($wpmap[$it['parent']], $wpmap[$it['wp_id']]) && in_array($wpmap[$it['wp_id']], $newIds, true)) {
            db_update('posts', ['parent_id' => $wpmap[$it['parent']]], 'id = ?', [$wpmap[$it['wp_id']]]);
        }
    }
    page_map(true);

    // Startseite
    if (!empty($opt['home']) && !empty($state['front_wp_id']) && isset($wpmap[$state['front_wp_id']])) {
        set_setting('home_page', (string) $wpmap[$state['front_wp_id']]);
    }

    // Alte Adressen → neue Adressen
    $linkmap = [];
    foreach ($items as $it) {
        $p = isset($wpmap[$it['wp_id']]) ? get_post_by_id($wpmap[$it['wp_id']]) : null;
        if (!$p) {
            continue;
        }
        $new = (string) public_route_of($p);
        $old = bs_wpi_old_path($it['link']);
        $linkmap['id:' . $it['wp_id']] = $new;
        if (!preg_match('~[?&](p|page_id)=~', $it['link'])) {
            $linkmap['path:' . $old] = $new;
        }
        if (!empty($opt['redirects']) && $old !== '' && $old !== strtolower($new) && !preg_match('~[?&](p|page_id)=~', $it['link'])
            && in_array((int) $p['id'], $newIds, true) && add_redirect('/' . $old, '/' . $new)) {
            $count['redirects']++;
        }
    }
    if (!empty($opt['redirects'])) {
        foreach (['category' => 'category', 'tag' => 'tag'] as $tax => $wpBase) {
            foreach ($termSlugs[$tax] as $oldSlug => $tid) {
                $t = get_term((int) $tid);
                if ($t && add_redirect('/' . $wpBase . '/' . $oldSlug, '/blog/' . taxonomies()[$tax]['route'] . '/' . $t['slug'])) {
                    $count['redirects']++;
                }
                $linkmap['path:' . $wpBase . '/' . strtolower($oldSlug)] = 'blog/' . taxonomies()[$tax]['route'] . ($t ? '/' . $t['slug'] : '');
            }
        }
    }

    $state['phase'] = $ctx['files'] ? 'files' : 'done';
    $state['posts'] = $newIds;
    $state['count'] = $count;
    $state['files'] = $ctx['files'];
    $state['warn'] = array_map('array_keys', $ctx['warn']);
    $state['linkmap'] = $linkmap;
    $state['origin'] = $origin;
    $state['att_index'] = $attIndex;
    $state['site_hosts'] = $siteHosts;
    $state['remote_images'] = empty($opt['images']);
    // Interne Links sofort umstellen (Bilder folgen nach dem Herunterladen)
    bs_wpi_rewrite_posts($state);
    return $state;
}

/** Einige Dateien herunterladen (bis die Zeit um ist) */
function bs_wpi_files_step(array $state, float $budget): array
{
    @set_time_limit(90);
    $start = microtime(true);
    foreach ($state['files'] as $url => $f) {
        if ($f['status'] !== 'pending') {
            continue;
        }
        if (microtime(true) - $start > $budget) {
            break;
        }
        [$data, $err] = bs_wpi_fetch((string) $url);
        if ($data === null) {
            $state['files'][$url]['status'] = 'error';
            $state['files'][$url]['msg'] = $err;
        } else {
            $r = bs_wpi_store_media($data, (string) $url, (string) ($f['alt'] ?? ''));
            if (is_string($r)) {
                $state['files'][$url]['status'] = 'error';
                $state['files'][$url]['msg'] = $r;
            } else {
                $state['files'][$url] = ['status' => 'done', 'alt' => (string) ($f['alt'] ?? ''), 'path' => $r['path'], 'w' => $r['w'], 'h' => $r['h']];
            }
        }
        bs_wpi_save($state);
    }
    $pending = 0;
    foreach ($state['files'] as $f) {
        if ($f['status'] === 'pending') {
            $pending++;
        }
    }
    if ($pending === 0) {
        bs_wpi_rewrite_posts($state);
        $state['phase'] = 'done';
        bs_wpi_save($state);
    }
    return $state;
}

function bs_wpi_file_counts(array $state): array
{
    $c = ['total' => 0, 'done' => 0, 'error' => 0, 'pending' => 0];
    foreach ($state['files'] ?? [] as $f) {
        $c['total']++;
        $c[$f['status']] = ($c[$f['status']] ?? 0) + 1;
    }
    $c['processed'] = $c['done'] + $c['error'];
    return $c;
}

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
add_admin_page('wordpress-import', 'WordPress-Import', function () {
    $here = admin_url('plugin', ['slug' => 'wordpress-import']);
    $state = bs_wpi_state();

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'reset') {
            bs_wpi_reset();
            redirect($here);
        }
        if ($action === 'upload') {
            $f = $_FILES['wxr'] ?? null;
            if (!is_array($f) || is_array($f['error'] ?? null) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                flash('error', upload_error_text((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE)));
                redirect($here);
            }
            if (!is_uploaded_file((string) $f['tmp_name']) || strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'xml') {
                flash('error', 'Bitte wähle die XML-Datei aus, die WordPress beim Export erstellt hat.');
                redirect($here);
            }
            bs_wpi_reset();
            $file = 'export-' . bin2hex(random_bytes(8)) . '.xml';
            move_uploaded_file((string) $f['tmp_name'], bs_wpi_dir() . '/' . $file);
            try {
                $data = bs_wpi_parse(bs_wpi_dir() . '/' . $file);
            } catch (Throwable $e) {
                @unlink(bs_wpi_dir() . '/' . $file);
                flash('error', $e->getMessage());
                redirect($here);
            }
            $sum = ['page' => 0, 'post' => 0, 'page_drafts' => 0, 'post_drafts' => 0];
            $front = 0;
            $frontTitle = '';
            $basePath = bs_wpi_old_path($data['base']);
            foreach ($data['items'] as $it) {
                $sum[$it['type']]++;
                if (!in_array($it['status'], ['publish', 'future'], true)) {
                    $sum[$it['type'] . '_drafts']++;
                }
                if ($it['type'] === 'page' && $it['status'] === 'publish' && bs_wpi_old_path($it['link']) === $basePath && !preg_match('~[?&]page_id=~', $it['link'])) {
                    $front = $it['wp_id'];
                    $frontTitle = $it['title'];
                }
            }
            $imported = bs_wpi_imported()[md5(strtolower($data['base']))] ?? [];
            bs_wpi_save([
                'phase' => 'analyzed', 'file' => $file, 'name' => basename((string) $f['name']), 'site' => $data['site'], 'base' => $data['base'],
                'sum' => $sum, 'attachments' => count($data['attachments']), 'comments' => $data['comments'], 'other' => $data['other'],
                'builders' => $data['builders'], 'front_wp_id' => $front, 'front_title' => $frontTitle, 'already' => count($imported),
            ]);
            redirect($here);
        }
        if ($action === 'run' && ($state['phase'] ?? '') === 'analyzed') {
            $opt = [];
            foreach (['pages', 'posts', 'images', 'comments', 'redirects', 'all_drafts', 'home'] as $k) {
                $opt[$k] = !empty($_POST[$k]);
            }
            if (!$opt['pages'] && !$opt['posts']) {
                flash('error', 'Bitte wähle aus, ob Seiten oder Beiträge übernommen werden sollen.');
                redirect($here);
            }
            try {
                $state = bs_wpi_run($state, $opt);
            } catch (Throwable $e) {
                flash('error', 'Der Import ist leider abgebrochen: ' . $e->getMessage());
                redirect($here);
            }
            bs_wpi_save($state);
            redirect($here);
        }
        if ($action === 'files' && ($state['phase'] ?? '') === 'files') {
            $state = bs_wpi_files_step($state, 8.0);
            $c = bs_wpi_file_counts($state);
            if (($_POST['js'] ?? '') === '1') {
                json_response(['total' => $c['total'], 'processed' => $c['processed'], 'errors' => $c['error'], 'finished' => $state['phase'] === 'done']);
            }
            redirect($here);
        }
        redirect($here);
    }

    $phase = (string) ($state['phase'] ?? '');
    ?>
    <style>
      .wpi-steps{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px;padding:0;list-style:none;counter-reset:s}
      .wpi-steps li{counter-increment:s;display:flex;align-items:center;gap:8px;color:var(--muted);font-weight:600;font-size:13px}
      .wpi-steps li::before{content:counter(s);display:grid;place-items:center;width:24px;height:24px;border-radius:50%;background:var(--surface-2);border:1px solid var(--border)}
      .wpi-steps li.is-active{color:var(--text)}.wpi-steps li.is-active::before{background:var(--primary-fill,var(--primary));border-color:var(--primary-fill,var(--primary));color:var(--on-primary,#fff)}
      .wpi-steps li.is-done::before{content:"✓";background:var(--success-soft);color:var(--success);border-color:var(--success-soft)}
      .wpi-steps li + li::after{content:none}
      .wpi-facts{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin:14px 0 6px}
      .wpi-facts div{border:1px solid var(--border);border-radius:10px;padding:10px 12px}.wpi-facts b{display:block;font-size:20px}
      .wpi-bar{height:12px;border-radius:6px;background:var(--surface-2);overflow:hidden;border:1px solid var(--border);margin:14px 0 8px}
      .wpi-bar span{display:block;height:100%;width:0;background:var(--primary);transition:width .3s}
      .wpi-list{margin:6px 0 0;padding-left:20px}.wpi-list li{margin:3px 0}
      .wpi-upload input[type=file]{font:inherit;font-size:14px;max-width:100%;padding:14px;border:1px dashed var(--border-strong);border-radius:10px;width:100%;background:var(--field,#fff)}
    </style>
    <ol class="wpi-steps">
      <li class="<?= $phase === '' ? 'is-active' : 'is-done' ?>">Datei hochladen</li>
      <li class="<?= $phase === 'analyzed' ? 'is-active' : (in_array($phase, ['files', 'done'], true) ? 'is-done' : '') ?>">Auswählen</li>
      <li class="<?= $phase === 'files' ? 'is-active' : ($phase === 'done' ? 'is-done' : '') ?>">Bilder übernehmen</li>
      <li class="<?= $phase === 'done' ? 'is-active' : '' ?>">Fertig</li>
    </ol>
    <?php

    if ($phase === '') {
        ?>
        <div class="card narrow-card">
          <h2 class="card-title">Inhalte aus WordPress übernehmen</h2>
          <p><strong>So bekommst du die Exportdatei:</strong></p>
          <ol class="wpi-list">
            <li>Melde dich in deinem WordPress an.</li>
            <li>Gehe zu <strong>Werkzeuge → Daten exportieren</strong>.</li>
            <li>Wähle <strong>Alle Inhalte</strong> und klicke auf <strong>Export-Datei herunterladen</strong>.</li>
            <li>Lade die heruntergeladene <strong>.xml-Datei</strong> hier hoch.</li>
          </ol>
          <form method="post" enctype="multipart/form-data" class="wpi-upload" style="margin-top:16px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <div class="field"><label for="wpi-file">WordPress-Exportdatei (.xml)</label>
              <input type="file" id="wpi-file" name="wxr" accept=".xml,text/xml,application/xml" required>
              <small>Höchstens <?= e(human_filesize(upload_limit_bytes())) ?> (Grenze deines Webservers). Ist die Datei größer, exportiere in WordPress Seiten und Beiträge einzeln.</small></div>
            <div class="form-actions"><button class="btn btn-primary">Datei prüfen</button></div>
          </form>
        </div>
        <div class="card narrow-card">
          <h2 class="card-title">Was wird übernommen?</h2>
          <ul class="wpi-list">
            <li>Seiten (mit Unterseiten) und Beiträge – Text, Überschriften, Bilder, Galerien, Videos, Zitate, Buttons und Spalten werden zu Blöcken</li>
            <li>Bilder und Dateien werden heruntergeladen und in deine Mediathek gelegt</li>
            <li>Kategorien, Schlagwörter, Beitragsbilder und SEO-Beschreibungen (Yoast, Rank Math)</li>
            <li>Freigegebene Kommentare (wenn das Plugin „Kommentare“ aktiv ist)</li>
            <li>Weiterleitungen von den alten WordPress-Adressen auf die neuen</li>
          </ul>
          <p class="muted small" style="margin-bottom:0">Nicht übernommen werden Menüs, Widgets, Design und Plugin-Funktionen (z. B. Kontaktformulare oder Shops). Deine vorhandenen Inhalte bleiben unverändert.</p>
        </div>
        <?php
        return;
    }

    if ($phase === 'analyzed') {
        $sum = $state['sum'];
        $hasComments = function_exists('bs_cm_install');
        ?>
        <div class="card">
          <h2 class="card-title">„<?= e($state['site'] !== '' ? $state['site'] : $state['name']) ?>“</h2>
          <p class="muted" style="margin:0"><?= e($state['base']) ?> · Datei <?= e($state['name']) ?></p>
          <div class="wpi-facts">
            <div><b><?= (int) $sum['page'] ?></b>Seiten<?= $sum['page_drafts'] ? ' <span class="muted small">(' . (int) $sum['page_drafts'] . ' Entwürfe)</span>' : '' ?></div>
            <div><b><?= (int) $sum['post'] ?></b>Beiträge<?= $sum['post_drafts'] ? ' <span class="muted small">(' . (int) $sum['post_drafts'] . ' Entwürfe)</span>' : '' ?></div>
            <div><b><?= (int) $state['attachments'] ?></b>Dateien in der Mediathek</div>
            <div><b><?= (int) $state['comments'] ?></b>Kommentare</div>
          </div>
        </div>
        <?php if (!empty($state['builders'])): ?>
          <div class="notice notice-warning"><strong>Hinweis:</strong>
            <?php foreach ($state['builders'] as $b => $n): ?><?= (int) $n ?> <?= $n === 1 ? 'Eintrag wurde' : 'Einträge wurden' ?> mit <strong><?= e($b) ?></strong> gestaltet. <?php endforeach; ?>
            Texte und Bilder werden übernommen, das Layout aber nur teilweise. Bitte sieh dir diese Seiten danach an.</div>
        <?php endif; ?>
        <?php if (!empty($state['other'])): ?>
          <div class="notice notice-info">Nicht übernommen werden: <?= e(implode(', ', array_map(fn ($t, $n) => $n . ' × „' . $t . '“', array_keys($state['other']), $state['other']))) ?> (z. B. Produkte oder Einträge anderer Plugins).</div>
        <?php endif; ?>
        <?php if (!empty($state['already'])): ?>
          <div class="notice notice-info">Aus dieser WordPress-Website hast du schon <?= (int) $state['already'] ?> Einträge übernommen. Die werden übersprungen – es entsteht nichts doppelt.</div>
        <?php endif; ?>
        <form method="post" class="card narrow-card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="run">
          <h2 class="card-title">Was soll übernommen werden?</h2>
          <label class="check"><input type="checkbox" name="pages" value="1"<?= $sum['page'] ? ' checked' : ' disabled' ?>><span><strong>Seiten</strong> (<?= (int) $sum['page'] ?>)</span></label>
          <label class="check"><input type="checkbox" name="posts" value="1"<?= $sum['post'] ? ' checked' : ' disabled' ?>><span><strong>Beiträge</strong> (<?= (int) $sum['post'] ?>) mit Kategorien und Schlagwörtern</span></label>
          <label class="check"><input type="checkbox" name="images" value="1" checked><span><strong>Bilder und Dateien herunterladen</strong> und in die Mediathek übernehmen<br><span class="muted">Empfohlen. Sonst werden die Bilder weiter von der alten Website geladen – und fehlen, sobald die abgeschaltet ist.</span></span></label>
          <?php if ($state['comments']): ?>
            <label class="check"><input type="checkbox" name="comments" value="1"<?= $hasComments ? ' checked' : ' disabled' ?>><span><strong>Kommentare</strong> (<?= (int) $state['comments'] ?>)<?= $hasComments ? '' : '<br><span class="muted">Aktiviere dafür zuerst das Plugin „Kommentare“.</span>' ?></span></label>
          <?php endif; ?>
          <label class="check"><input type="checkbox" name="redirects" value="1" checked><span><strong>Weiterleitungen anlegen</strong><br><span class="muted">Wer eine alte Adresse aufruft (z. B. aus Google), landet automatisch auf der neuen. Wichtig, wenn diese Website die WordPress-Seite unter derselben Domain ersetzt.</span></span></label>
          <?php if (!empty($state['front_wp_id'])): ?>
            <label class="check"><input type="checkbox" name="home" value="1"><span>„<?= e($state['front_title']) ?>“ war in WordPress die Startseite – <strong>auch hier als Startseite verwenden</strong></span></label>
          <?php endif; ?>
          <label class="check"><input type="checkbox" name="all_drafts" value="1"><span>Alles erst als <strong>Entwurf</strong> anlegen<br><span class="muted">Dann ist noch nichts öffentlich und du veröffentlichst nach dem Durchsehen selbst. Entwürfe aus WordPress bleiben immer Entwürfe.</span></span></label>
          <div class="form-actions">
            <button class="btn btn-primary">Import starten</button>
          </div>
        </form>
        <form method="post"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" name="action" value="reset">Andere Datei wählen</button></form>
        <?php
        return;
    }

    if ($phase === 'files') {
        $c = bs_wpi_file_counts($state);
        $pct = $c['total'] ? (int) round($c['processed'] * 100 / $c['total']) : 100;
        ?>
        <div class="card narrow-card">
          <h2 class="card-title">Bilder und Dateien werden übernommen …</h2>
          <p class="muted">Die Seiten und Beiträge sind schon angelegt. Jetzt lädt das CMS die Bilder von deiner alten Website herunter. Bitte lass diese Seite geöffnet – das kann ein paar Minuten dauern.</p>
          <div class="wpi-bar"><span id="wpi-bar" style="width:<?= $pct ?>%"></span></div>
          <p id="wpi-status" class="small"><?= (int) $c['processed'] ?> von <?= (int) $c['total'] ?> Dateien</p>
          <p id="wpi-err" class="notice notice-error" hidden>Die Verbindung ist unterbrochen. <a href="<?= e($here) ?>">Seite neu laden und weitermachen</a></p>
          <noscript><form method="post"><?= csrf_field() ?><button class="btn btn-primary" name="action" value="files">Nächste Dateien laden</button></form></noscript>
        </div>
        <script>(function(){var bar=document.getElementById("wpi-bar"),st=document.getElementById("wpi-status"),err=document.getElementById("wpi-err"),fails=0;function step(){var fd=new FormData();fd.append("_csrf",<?= json_encode(csrf_token()) ?>);fd.append("action","files");fd.append("js","1");fetch(location.href,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){if(!r.ok)throw new Error(r.status);return r.json()}).then(function(d){fails=0;var p=d.total?Math.round(d.processed*100/d.total):100;bar.style.width=p+"%";st.textContent=d.processed+" von "+d.total+" Dateien"+(d.errors?" ("+d.errors+" nicht erreichbar)":"");if(d.finished){location.reload()}else{setTimeout(step,100)}}).catch(function(){fails++;if(fails<4){setTimeout(step,2500)}else{err.hidden=false}})}step()})();</script>
        <?php
        return;
    }

    // Fertig
    $count = $state['count'] ?? [];
    $c = bs_wpi_file_counts($state);
    $warn = $state['warn'] ?? [];
    $failed = array_filter($state['files'] ?? [], fn ($f) => ($f['status'] ?? '') === 'error');
    ?>
    <div class="notice notice-success"><strong>Der Import ist fertig.</strong>
      <?= (int) ($count['page'] ?? 0) ?> Seiten und <?= (int) ($count['post'] ?? 0) ?> Beiträge wurden angelegt<?= !empty($count['drafts']) ? ', davon ' . (int) $count['drafts'] . ' als Entwurf' : '' ?>.</div>
    <div class="card">
      <h2 class="card-title">Ergebnis</h2>
      <div class="wpi-facts">
        <div><b><?= (int) ($count['page'] ?? 0) ?></b>Seiten</div>
        <div><b><?= (int) ($count['post'] ?? 0) ?></b>Beiträge</div>
        <div><b><?= (int) $c['done'] ?></b>Bilder &amp; Dateien</div>
        <div><b><?= (int) ($count['comments'] ?? 0) ?></b>Kommentare</div>
        <div><b><?= (int) ($count['redirects'] ?? 0) ?></b>Weiterleitungen</div>
        <?php if (!empty($count['skipped'])): ?><div><b><?= (int) $count['skipped'] ?></b>schon vorhanden</div><?php endif; ?>
      </div>
      <p style="margin-bottom:0">
        <a class="btn btn-secondary btn-sm" href="<?= e(admin_url('content', ['type' => 'page'])) ?>">Seiten ansehen</a>
        <a class="btn btn-secondary btn-sm" href="<?= e(admin_url('content', ['type' => 'post'])) ?>">Beiträge ansehen</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(admin_url('media')) ?>">Mediathek</a>
      </p>
    </div>
    <?php if ($failed || !empty($state['remote_images']) || !empty($warn)): ?>
      <div class="card">
        <h2 class="card-title">Bitte prüfen</h2>
        <ul class="wpi-list">
          <?php if (!empty($state['remote_images'])): ?><li>Die Bilder wurden nicht heruntergeladen und werden weiter von der alten Website geladen.</li><?php endif; ?>
          <?php if ($failed): ?><li><?= count($failed) ?> <?= count($failed) === 1 ? 'Datei konnte' : 'Dateien konnten' ?> nicht geladen werden – sie werden weiter von der alten Adresse angezeigt:
            <ul class="wpi-list"><?php foreach (array_slice($failed, 0, 15, true) as $u => $f): ?><li class="small"><?= e(str_limit((string) $u, 90)) ?> – <?= e((string) ($f['msg'] ?? '')) ?></li><?php endforeach; ?><?= count($failed) > 15 ? '<li class="small">…</li>' : '' ?></ul></li><?php endif; ?>
          <?php if (!empty($warn['forms'])): ?><li>Kontaktformulare aus WordPress-Plugins wurden entfernt in: <strong><?= e(implode('“, „', $warn['forms'])) ?></strong>. Füge dort den Block „Kontaktformular“ oder „Formular“ ein.</li><?php endif; ?>
          <?php if (!empty($warn['shortcodes'])): ?><li>Kurzcodes von WordPress-Plugins (z. B. <code>[…]</code>) wurden entfernt in: <?= e(implode(', ', array_map(fn ($t) => '„' . $t . '“', array_slice($warn['shortcodes'], 0, 12)))) ?><?= count($warn['shortcodes']) > 12 ? ' und ' . (count($warn['shortcodes']) - 12) . ' weiteren' : '' ?>.</li><?php endif; ?>
          <?php if (!empty($warn['tables'])): ?><li>Tabellen wurden als Block „Eigenes HTML“ übernommen in: <?= e(implode(', ', array_map(fn ($t) => '„' . $t . '“', array_slice($warn['tables'], 0, 12)))) ?>.</li><?php endif; ?>
          <?php if (!empty($warn['iframes'])): ?><li>Eingebettete Inhalte (z. B. Karten) wurden als Block „Eigenes HTML“ übernommen in: <?= e(implode(', ', array_map(fn ($t) => '„' . $t . '“', array_slice($warn['iframes'], 0, 12)))) ?>. Für Karten gibt es auch das Plugin „Karte“.</li><?php endif; ?>
        </ul>
      </div>
    <?php endif; ?>
    <div class="card narrow-card">
      <h2 class="card-title">Nächste Schritte</h2>
      <ol class="wpi-list">
        <li>Sieh dir die übernommenen Seiten an und passe sie bei Bedarf im Editor an.</li>
        <li>Lege unter <a href="<?= e(admin_url('menus')) ?>">Menüs</a> dein Hauptmenü an – Menüs werden nicht übernommen.</li>
        <li>Lege unter <a href="<?= e(admin_url('settings')) ?>">Einstellungen</a> die Startseite fest, falls noch nicht geschehen.</li>
      </ol>
      <form method="post" style="margin-top:14px"><?= csrf_field() ?><button class="btn btn-primary btn-sm" name="action" value="reset">Import abschließen</button>
        <span class="muted small">Löscht die hochgeladene Exportdatei vom Server. Deine importierten Inhalte bleiben.</span></form>
    </div>
    <?php
});
