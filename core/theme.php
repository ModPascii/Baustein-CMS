<?php
/**
 * Baustein CMS – Themes und Template-Funktionen
 *
 * Ein Theme liegt in themes/<name>/ und enthält theme.json, style.css und Templates
 * (layout.php, page.php, post.php, blog.php, search.php, 404.php).
 * Fehlende Templates werden vom Eltern-Theme ("parent" in theme.json) bzw. vom Standard-Theme genommen.
 */
defined('CMS') or exit;

$GLOBALS['BS_PAGE'] = [
    'title' => '',
    'description' => '',
    'image' => '',
    'post' => null,
    'body_class' => [],
    'noindex' => false,
    'edit_url' => '',
];

function list_themes(): array
{
    $out = [];
    foreach (glob(CMS_ROOT . '/themes/*/theme.json') ?: [] as $file) {
        $slug = basename(dirname($file));
        if (!preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
            continue;
        }
        $info = json_decode((string) file_get_contents($file), true) ?: [];
        $out[$slug] = $info + [
            'name' => $slug,
            'description' => '',
            'author' => '',
            'version' => '',
            'parent' => '',
            'preview' => ['#ffffff', '#111111', '#2563eb'],
        ];
        $out[$slug]['slug'] = $slug;
    }
    ksort($out);
    return $out;
}

function active_theme(): string
{
    $t = (string) setting('theme', 'standard');
    if (!preg_match('/^[a-z0-9_\-]+$/i', $t) || !is_dir(CMS_ROOT . '/themes/' . $t)) {
        $t = 'standard';
    }
    return $t;
}

/** Theme-Kette: aktives Theme, Eltern-Theme, Standard-Theme */
function theme_chain(): array
{
    static $chain = null;
    if ($chain !== null) {
        return $chain;
    }
    $themes = list_themes();
    $chain = [];
    $t = active_theme();
    while ($t !== '' && isset($themes[$t]) && !in_array($t, $chain, true)) {
        $chain[] = $t;
        $t = (string) ($themes[$t]['parent'] ?? '');
    }
    if (!in_array('standard', $chain, true) && is_dir(CMS_ROOT . '/themes/standard')) {
        $chain[] = 'standard';
    }
    return $chain;
}

function locate_template(string $name): ?string
{
    foreach (theme_chain() as $t) {
        $f = CMS_ROOT . '/themes/' . $t . '/' . $name . '.php';
        if (is_file($f)) {
            return $f;
        }
    }
    return null;
}

/** Template ausführen und HTML zurückgeben */
function render_template(string $name, array $vars = []): string
{
    $file = locate_template($name);
    if (!$file) {
        return '';
    }
    extract($vars, EXTR_SKIP);
    ob_start();
    include $file;
    return (string) ob_get_clean();
}

/** Komplette Seite ausgeben: Inhalt-Template in layout.php einbetten, Hinweis auf Baustein CMS einsetzen */
function render_page(string $template, array $vars = [], int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $content = render_template($template, $vars);
    echo insert_cms_credit(render_template('layout', ['content' => $content] + $vars));
}

function set_page(array $data): void
{
    $GLOBALS['BS_PAGE'] = array_merge($GLOBALS['BS_PAGE'], $data);
}

function page_info(string $key)
{
    return $GLOBALS['BS_PAGE'][$key] ?? null;
}

function theme_url(string $file = ''): string
{
    foreach (theme_chain() as $t) {
        if ($file === '' || is_file(CMS_ROOT . '/themes/' . $t . '/' . $file)) {
            return base_path() . '/themes/' . $t . '/' . $file;
        }
    }
    return base_path() . '/themes/standard/' . $file;
}

function site_name(): string
{
    return (string) setting('site_title', 'Meine Website');
}

function site_tagline(): string
{
    return (string) setting('tagline', '');
}

/** Titel für das <title>-Tag */
function document_title(): string
{
    $t = (string) page_info('title');
    $site = site_name();
    $title = $t !== '' && $t !== $site ? $t . ' – ' . $site : $site . (site_tagline() !== '' && $t === '' ? ' – ' . site_tagline() : '');
    return apply_filters('document_title', $title);
}

function body_class(): string
{
    $c = (array) page_info('body_class');
    $c[] = 'theme-' . active_theme();
    $c[] = 'header-' . setting('header_style', 'light');
    if (show_admin_bar()) {
        $c[] = 'has-adminbar';
    }
    return implode(' ', array_map('e', apply_filters('body_class', array_unique($c))));
}

function font_stacks(): array
{
    return [
        'system' => ['label' => 'Modern (Systemschrift)', 'css' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'],
        'humanist' => ['label' => 'Freundlich (Humanist)', 'css' => 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif'],
        'geometric' => ['label' => 'Geometrisch', 'css' => 'Avenir, Montserrat, Corbel, "URW Gothic", source-sans-pro, sans-serif'],
        'serif' => ['label' => 'Klassisch (Serif)', 'css' => 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif'],
        'slab' => ['label' => 'Markant (Slab)', 'css' => 'Rockwell, "Rockwell Nova", "Roboto Slab", "DejaVu Serif", "Sitka Small", serif'],
        'mono' => ['label' => 'Technisch (Monospace)', 'css' => 'ui-monospace, "Cascadia Code", "Source Code Pro", Menlo, Consolas, monospace'],
    ];
}

/** Ausgabe im <head>: Meta-Tags, Stylesheets, Design-Variablen, Plugin-Hooks */
function head(): void
{
    $desc = trim((string) page_info('description'));
    if ($desc === '') {
        $desc = site_tagline();
    }
    $title = document_title();
    echo '<title>' . e($title) . "</title>\n";
    if ($desc !== '') {
        echo '<meta name="description" content="' . e(str_limit($desc, 300)) . '">' . "\n";
    }
    if (setting('noindex', '0') === '1' || page_info('noindex')) {
        echo '<meta name="robots" content="noindex, nofollow">' . "\n";
    }
    echo '<meta property="og:title" content="' . e(page_info('title') ?: site_name()) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . e(site_name()) . '">' . "\n";
    if ($desc !== '') {
        echo '<meta property="og:description" content="' . e(str_limit($desc, 300)) . '">' . "\n";
    }
    $img = (string) page_info('image');
    if ($img !== '') {
        echo '<meta property="og:image" content="' . e(preg_match('~^https?://~', $img) ? $img : absolute_url(media_url($img))) . '">' . "\n";
    }
    $fav = (string) setting('favicon', '');
    if ($fav !== '') {
        echo '<link rel="icon" href="' . e(media_url($fav)) . '">' . "\n";
    }
    echo '<link rel="alternate" type="application/rss+xml" title="' . e(site_name()) . '" href="' . e(url('feed')) . '">' . "\n";

    $v = '?v=' . CMS_VERSION;
    echo '<link rel="stylesheet" href="' . e(base_path() . '/assets/blocks.css' . $v) . '">' . "\n";
    foreach (array_reverse(theme_chain()) as $t) {
        if (is_file(CMS_ROOT . '/themes/' . $t . '/style.css')) {
            $mt = @filemtime(CMS_ROOT . '/themes/' . $t . '/style.css');
            echo '<link rel="stylesheet" href="' . e(base_path() . '/themes/' . $t . '/style.css?v=' . $mt) . '">' . "\n";
        }
    }
    echo '<style>' . design_css() . "</style>\n";
    if (show_admin_bar()) {
        echo '<link rel="stylesheet" href="' . e(base_path() . '/assets/adminbar.css' . $v) . '">' . "\n";
    }
    do_action('head');
}

/** CSS-Variablen aus den Design-Einstellungen */
function design_css(): string
{
    $accent = valid_color(setting('accent_color', ''), '#2563eb');
    $fonts = font_stacks();
    $body = $fonts[setting('font_body', 'system')]['css'] ?? $fonts['system']['css'];
    $headf = $fonts[setting('font_heading', 'system')]['css'] ?? $body;
    $radius = ['square' => '2px', 'soft' => '10px', 'round' => '999px'][setting('button_shape', 'soft')] ?? '10px';
    $cardRadius = setting('button_shape', 'soft') === 'square' ? '2px' : '14px';
    $css = ':root{--accent:' . $accent . ';--accent-contrast:' . contrast_color($accent) . ';--font-body:' . $body . ';--font-heading:' . $headf
        . ';--btn-radius:' . $radius . ';--radius:' . $cardRadius . ';}';
    $custom = (string) setting('custom_css', '');
    if ($custom !== '') {
        $css .= "\n" . str_ireplace('</style', '', $custom);
    }
    return $css;
}

/** Ausgabe vor </body> */
function footer_scripts(): void
{
    echo '<script src="' . e(base_path() . '/assets/blocks.js?v=' . CMS_VERSION) . '" defer></script>' . "\n";
    foreach (array_reverse(theme_chain()) as $t) {
        if (is_file(CMS_ROOT . '/themes/' . $t . '/script.js')) {
            echo '<script src="' . e(base_path() . '/themes/' . $t . '/script.js?v=' . @filemtime(CMS_ROOT . '/themes/' . $t . '/script.js')) . '" defer></script>' . "\n";
        }
    }
    do_action('footer');
}

/** Leiste oben für angemeldete Benutzer */
function show_admin_bar(): bool
{
    return empty($GLOBALS['BS_PREVIEW']) && is_logged_in();
}

function admin_bar(): void
{
    $u = current_user();
    if (!$u || !show_admin_bar()) {
        return;
    }
    $edit = (string) page_info('edit_url');
    echo '<div class="bs-adminbar" role="navigation" aria-label="Verwaltung">'
        . '<a href="' . e(admin_url()) . '" class="bs-ab-brand"><span class="bs-ab-logo">' . cms_brand_mark() . '</span> Dashboard</a>'
        . ($edit !== '' ? '<a href="' . e($edit) . '">✎ Diese Seite bearbeiten</a>' : '')
        . '<a href="' . e(admin_url('edit', ['type' => 'page'])) . '">+ Neue Seite</a>'
        . '<span class="bs-ab-spacer"></span>'
        . '<span class="bs-ab-user">' . e(user_name($u)) . '</span>'
        . '<a href="' . e(admin_url('logout', ['_csrf' => csrf_token()])) . '">Abmelden</a>'
        . '</div>';
}

/** Navigationsmenü als <ul> */
function nav_menu(string $location, string $class = 'menu'): string
{
    $items = menu_items($location);
    if (!$items) {
        return '';
    }
    $current = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
    $h = '<ul class="' . e($class) . '">';
    foreach ($items as $it) {
        $active = $it['url'] !== '' && rtrim($it['url'], '/') === rtrim((string) $current, '/');
        $h .= '<li' . ($active ? ' class="is-active"' : '') . '><a href="' . e($it['url']) . '"'
            . ($active ? ' aria-current="page"' : '')
            . ($it['new_tab'] ? ' target="_blank" rel="noopener"' : '') . '>' . e($it['label']) . '</a></li>';
    }
    return $h . '</ul>';
}

function site_logo_html(): string
{
    $logo = (string) setting('logo', '');
    $name = site_name();
    if ($logo !== '') {
        $h = (int) setting('logo_height', '40');
        $h = $h > 0 ? $h : 40;
        return '<img src="' . e(media_url($logo)) . '" alt="' . e($name) . '" style="height:' . $h . 'px;width:auto">';
    }
    return '<span class="site-name">' . e($name) . '</span>';
}

function footer_text(): string
{
    $t = (string) setting('footer_text', '');
    if ($t === '') {
        $t = '© {jahr} {name}';
    }
    return str_replace(['{jahr}', '{name}'], [date('Y'), site_name()], $t);
}

/** Seitennummerierung */
function pagination_html(int $page, int $pages, string $route, array $query = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $h = '<nav class="pagination" aria-label="Seiten">';
    if ($page > 1) {
        $h .= '<a href="' . e(url($route, $page - 1 > 1 ? ['seite' => $page - 1] + $query : $query)) . '" rel="prev">← Neuere</a>';
    }
    $h .= '<span>Seite ' . $page . ' von ' . $pages . '</span>';
    if ($page < $pages) {
        $h .= '<a href="' . e(url($route, ['seite' => $page + 1] + $query)) . '" rel="next">Ältere →</a>';
    }
    return $h . '</nav>';
}
