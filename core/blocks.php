<?php
/**
 * Baustein CMS – Block-System
 *
 * Seiteninhalte bestehen aus Blöcken (Überschrift, Text, Bild, Spalten …).
 * Jeder Block-Typ definiert seine Eingabefelder (für den Editor) und eine Render-Funktion (für die Website).
 * Plugins können mit register_block() eigene Blöcke hinzufügen.
 */
defined('CMS') or exit;

$GLOBALS['BS_BLOCKS'] = [];

/**
 * Block-Typ registrieren.
 *
 * @param string $type  eindeutiger Name, z. B. "heading"
 * @param array  $def   label, icon (SVG oder Zeichen), category, width (narrow|wide|full),
 *                      fields (Feld-Definitionen), render (callable: fn(array $data, array $block, bool $nested): string),
 *                      admin_only (nur Administratoren), nestable (in Spalten erlaubt)
 */
function register_block(string $type, array $def): void
{
    $def['type'] = $type;
    $GLOBALS['BS_BLOCKS'][$type] = $def + [
        'label' => $type,
        'icon' => '',
        'category' => 'text',
        'width' => 'narrow',
        'fields' => [],
        'admin_only' => false,
        'nestable' => true,
        'description' => '',
    ];
}

function block_types(): array
{
    return $GLOBALS['BS_BLOCKS'];
}

function block_categories(): array
{
    return apply_filters('block_categories', [
        'text' => 'Text',
        'media' => 'Medien',
        'layout' => 'Layout',
        'dynamic' => 'Dynamisch',
        'plugins' => 'Erweiterungen',
    ]);
}

/** Block-Definitionen für den Editor (ohne PHP-Funktionen) */
function block_types_for_editor(): array
{
    $out = [];
    foreach (block_types() as $type => $def) {
        $out[] = [
            'type' => $type,
            'label' => $def['label'],
            'icon' => $def['icon'],
            'category' => $def['category'],
            'description' => $def['description'],
            'width' => $def['width'],
            'nestable' => (bool) $def['nestable'],
            'locked' => $def['admin_only'] && !user_can('unfiltered_html'),
            'raw' => !empty($def['raw']),
            'fields' => _fields_for_editor($def['fields']),
        ];
    }
    return $out;
}

function _fields_for_editor(array $fields): array
{
    $out = [];
    foreach ($fields as $f) {
        // Auswahllisten können auch erst beim Öffnen des Editors erzeugt werden (z. B. Kategorien)
        if (isset($f['options']) && $f['options'] instanceof Closure) {
            $f['options'] = (array) call_user_func($f['options']);
        }
        if (isset($f['options']) && is_array($f['options'])) {
            $pairs = [];
            foreach ($f['options'] as $value => $label) {
                $pairs[] = [(string) $value, (string) $label];
            }
            $f['options'] = $pairs;
        }
        if (isset($f['fields']) && is_array($f['fields'])) {
            $f['fields'] = _fields_for_editor($f['fields']);
        }
        $out[] = $f;
    }
    return $out;
}

function render_blocks($blocks, bool $nested = false): string
{
    if (!is_array($blocks)) {
        return '';
    }
    $html = '';
    foreach ($blocks as $b) {
        if (is_array($b)) {
            $html .= render_block($b, $nested);
        }
    }
    return $html;
}

function render_block(array $b, bool $nested = false): string
{
    $type = (string) ($b['type'] ?? '');
    $def = $GLOBALS['BS_BLOCKS'][$type] ?? null;
    if (!$def || !is_callable($def['render'] ?? null)) {
        return '';
    }
    $d = is_array($b['data'] ?? null) ? $b['data'] : [];
    try {
        $html = (string) call_user_func($def['render'], $d, $b, $nested);
    } catch (Throwable $e) {
        $html = (defined('DEBUG') && DEBUG) ? '<p><strong>Fehler im Block „' . e($type) . '“:</strong> ' . e($e->getMessage()) . '</p>' : '';
    }
    $html = apply_filters('render_block', $html, $b, $nested);
    if ($html === '') {
        return '';
    }
    // Blöcke, die selbst fertige Abschnitte liefern (z. B. gespeicherte Abschnitte), nicht noch einmal einrahmen
    if (!empty($def['raw'])) {
        return $html;
    }
    $classes = ['blk', 'blk-' . $type];
    $bg = (string) ($d['_bg'] ?? '');
    if (in_array($bg, ['light', 'accent', 'dark'], true)) {
        $classes[] = 'bg-' . $bg;
    }
    $pad = (string) ($d['_pad'] ?? '');
    if (in_array($pad, ['none', 's', 'm', 'l'], true)) {
        $classes[] = 'pad-' . $pad;
    }
    foreach (preg_split('/\s+/', trim((string) ($d['_class'] ?? ''))) as $c) {
        if (preg_match('/^[A-Za-z][\w-]*$/', $c)) {
            $classes[] = $c;
        }
    }
    $id = '';
    if (!empty($d['_anchor'])) {
        $anchor = slugify((string) $d['_anchor']);
        if ($anchor !== '') {
            $id = ' id="' . e($anchor) . '"';
        }
    }
    if ($nested) {
        return '<div class="' . implode(' ', $classes) . '"' . $id . '>' . $html . '</div>';
    }
    $width = (string) ($d['_width'] ?? '');
    if (!in_array($width, ['narrow', 'wide', 'full'], true)) {
        $width = $def['width'];
    }
    return '<section class="' . implode(' ', $classes) . '"' . $id . '><div class="blk-inner w-' . $width . '">' . $html . '</div></section>' . "\n";
}

/**
 * Blöcke aus dem Editor prüfen und bereinigen, bevor sie gespeichert werden.
 */
function normalize_blocks($blocks, int $depth = 0): array
{
    if (!is_array($blocks) || $depth > 3) {
        return [];
    }
    $out = [];
    foreach ($blocks as $b) {
        if (!is_array($b) || empty($b['type']) || !is_string($b['type'])) {
            continue;
        }
        $type = preg_replace('/[^a-z0-9_\-]/i', '', $b['type']);
        $data = is_array($b['data'] ?? null) ? $b['data'] : [];
        if (isset($data['columns']) && is_array($data['columns'])) {
            $cols = [];
            foreach ($data['columns'] as $col) {
                $cols[] = ['blocks' => normalize_blocks(is_array($col) ? ($col['blocks'] ?? []) : [], $depth + 1)];
            }
            $data['columns'] = $cols;
        }
        $id = isset($b['id']) && is_string($b['id']) ? preg_replace('/[^a-z0-9]/i', '', $b['id']) : '';
        if ($id === '') {
            $id = 'b' . bin2hex(random_bytes(4));
        }
        $out[] = ['id' => $id, 'type' => $type, 'data' => $data];
    }
    return $out;
}

/**
 * Redakteure dürfen keine „Eigenes HTML“-Blöcke anlegen oder ändern.
 * Vorhandene Blöcke eines Administrators bleiben unverändert erhalten.
 */
function keep_html_blocks(array $blocks, array $existing): array
{
    $out = [];
    foreach ($blocks as $b) {
        $def = $GLOBALS['BS_BLOCKS'][$b['type'] ?? ''] ?? null;
        if ($def && !empty($def['admin_only'])) {
            if (isset($existing[$b['id']])) {
                $b['data'] = $existing[$b['id']];
                $out[] = $b;
            }
            continue;
        }
        if (isset($b['data']['columns']) && is_array($b['data']['columns'])) {
            foreach ($b['data']['columns'] as $i => $col) {
                $b['data']['columns'][$i]['blocks'] = keep_html_blocks($col['blocks'] ?? [], $existing);
            }
        }
        $out[] = $b;
    }
    return $out;
}

/** Vorhandene „Nur-Admin“-Blöcke eines Eintrags (nach Block-ID) */
function existing_html_blocks(?array $post): array
{
    $map = [];
    if ($post) {
        walk_blocks(post_blocks($post), function ($b) use (&$map) {
            $def = $GLOBALS['BS_BLOCKS'][$b['type'] ?? ''] ?? null;
            if ($def && !empty($def['admin_only']) && isset($b['id'])) {
                $map[$b['id']] = $b['data'] ?? [];
            }
        });
    }
    return $map;
}

/** Alle Blöcke (auch verschachtelte) durchlaufen */
function walk_blocks(array $blocks, callable $fn): void
{
    foreach ($blocks as $b) {
        $fn($b);
        $cols = $b['data']['columns'] ?? [];
        if (!is_array($cols)) {
            continue;
        }
        foreach ($cols as $col) {
            if (is_array($col) && is_array($col['blocks'] ?? null)) {
                walk_blocks($col['blocks'], $fn);
            }
        }
    }
}

/** Reinen Text aus Blöcken holen (für Auszüge und Suche) */
function blocks_to_text($blocks): string
{
    if (!is_array($blocks)) {
        return '';
    }
    $parts = [];
    walk_blocks($blocks, function ($b) use (&$parts) {
        if (($b['type'] ?? '') === 'html') {
            return;
        }
        foreach (($b['data'] ?? []) as $k => $v) {
            if ($k === 'columns' || (is_string($k) && $k !== '' && $k[0] === '_')) {
                continue;
            }
            _collect_text($v, $k, $parts);
        }
    });
    $text = html_entity_decode(strip_tags(implode(' ', $parts)), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}

function _collect_text($v, $key, array &$parts): void
{
    if (is_string($v)) {
        if (in_array($key, ['text', 'content', 'title', 'caption', 'question', 'answer', 'author'], true)) {
            $parts[] = str_replace(['</p>', '<br>', '</li>'], ' ', $v);
        }
    } elseif (is_array($v)) {
        foreach ($v as $k => $sub) {
            _collect_text($sub, is_string($k) ? $k : $key, $parts);
        }
    }
}

/* ---------------------------------------------------------------------------
 * Hilfsfunktionen für Render-Funktionen
 * ------------------------------------------------------------------------- */

function bd(array $d, string $key, $default = '')
{
    return array_key_exists($key, $d) && $d[$key] !== null ? $d[$key] : $default;
}

function bd_choice(array $d, string $key, array $allowed, string $default): string
{
    $v = (string) bd($d, $key, $default);
    return in_array($v, $allowed, true) ? $v : $default;
}

function bd_bool(array $d, string $key, bool $default = false): bool
{
    if (!array_key_exists($key, $d)) {
        return $default;
    }
    return (bool) $d[$key];
}

/** Wert eines Bild-Felds vereinheitlichen */
function img_value($v): array
{
    if (is_string($v)) {
        return ['src' => $v, 'alt' => '', 'w' => 0, 'h' => 0];
    }
    if (!is_array($v)) {
        return ['src' => '', 'alt' => '', 'w' => 0, 'h' => 0];
    }
    return [
        'src' => (string) ($v['src'] ?? ''),
        'alt' => (string) ($v['alt'] ?? ''),
        'w' => (int) ($v['w'] ?? 0),
        'h' => (int) ($v['h'] ?? 0),
    ];
}

/**
 * Bild ausgeben. Gibt es kleinere Fassungen in der Mediathek, wählt der Browser selbst
 * die passende Größe ($sizes beschreibt, wie breit das Bild ungefähr angezeigt wird).
 */
function img_tag(array $img, string $class = '', ?string $alt = null, bool $lazy = true, string $sizes = '100vw'): string
{
    if ($img['src'] === '') {
        return '';
    }
    $a = '<img src="' . e(media_url($img['src'])) . '" alt="' . e($alt ?? $img['alt']) . '"';
    if (!preg_match('~^(https?:)?//~i', $img['src'])) {
        $srcset = media_srcset($img['src'], (int) $img['w']);
        if ($srcset !== '') {
            $a .= ' srcset="' . e($srcset) . '" sizes="' . e($sizes) . '"';
        }
    }
    if ($img['w'] > 0 && $img['h'] > 0) {
        $a .= ' width="' . $img['w'] . '" height="' . $img['h'] . '"';
    }
    if ($class !== '') {
        $a .= ' class="' . e($class) . '"';
    }
    $a .= $lazy ? ' loading="lazy" decoding="async"' : ' fetchpriority="high"';
    return $a . '>';
}

function link_attrs(string $href, bool $newTab = false): string
{
    $s = ' href="' . e($href) . '"';
    if ($newTab) {
        $s .= ' target="_blank" rel="noopener noreferrer"';
    }
    return $s;
}

function bs_icon(string $name): string
{
    $paths = [
        'heading' => '<path d="M6 4v16M18 4v16M6 12h12"/>',
        'text' => '<path d="M4 6h16M4 10h16M4 14h16M4 18h10"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'button' => '<rect x="3" y="8" width="18" height="8" rx="4"/><path d="M9 12h6"/>',
        'columns' => '<rect x="3" y="4" width="7" height="16" rx="1"/><rect x="14" y="4" width="7" height="16" rx="1"/>',
        'hero' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M7 10h10M9 14h6"/>',
        'features' => '<path d="M12 3l2.6 5.3 5.9.9-4.2 4.1 1 5.8L12 16.4l-5.3 2.7 1-5.8-4.2-4.1 5.9-.9z"/>',
        'gallery' => '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/>',
        'video' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/>',
        'quote' => '<path d="M7 7h4v4c0 3-2 5-4 6M15 7h4v4c0 3-2 5-4 6"/>',
        'faq' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.5v.01"/>',
        'posts' => '<rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/>',
        'spacer' => '<path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/>',
        'divider' => '<path d="M3 12h18"/><path d="M8 6h8M8 18h8" opacity=".4"/>',
        'html' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
        'mediatext' => '<rect x="3" y="5" width="9" height="14" rx="1"/><path d="M15 8h6M15 12h6M15 16h4"/>',
        'notice' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'section' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'subpages' => '<path d="M5 4v12a2 2 0 0 0 2 2h4"/><rect x="11" y="14" width="10" height="7" rx="1.5"/><rect x="3" y="2" width="8" height="5" rx="1.5"/>',
    ];
    $p = $paths[$name] ?? '<circle cx="12" cy="12" r="8"/>';
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
