<?php
/**
 * Baustein CMS – Website (Frontend)
 */

// Für den eingebauten PHP-Testserver (php -S localhost:8000 index.php):
// vorhandene Dateien direkt ausliefern, interne Ordner sperren.
if (PHP_SAPI === 'cli-server') {
    $bsPath = urldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (preg_match('~^/(core|data)(/|$)|^/config\.php$|^/(themes|plugins)/.+\.php$|^/uploads/.+\.ph~i', $bsPath)) {
        http_response_code(403);
        exit('Zugriff verweigert.');
    }
    $bsFile = __DIR__ . $bsPath;
    if ($bsPath !== '/' && (is_file($bsFile) || is_dir($bsFile))) {
        return false;
    }
}

require __DIR__ . '/core/bootstrap.php';

// Fertige Seite aus dem Zwischenspeicher? Dann sind wir hier schon fertig.
if (page_cache_serve()) {
    exit;
}

start_session(false);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

/* Route ermitteln -------------------------------------------------------------- */
if (isset($_GET['r'])) {
    $route = (string) $_GET['r'];
} else {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $base = base_path();
    if ($base !== '' && strpos($path, $base) === 0) {
        $path = substr($path, strlen($base));
    }
    $path = preg_replace('~^/index\.php~', '', $path);
    $route = rawurldecode((string) $path);
}
$route = trim($route, '/');
$route = (string) apply_filters('route', $route);
$GLOBALS['BS_ROUTE'] = $route;

/* Wartungsmodus ----------------------------------------------------------------- */
if (setting('maintenance', '0') === '1' && !is_logged_in()) {
    http_response_code(503);
    header('Retry-After: 3600');
    set_page(['title' => 'Wartungsarbeiten', 'noindex' => true]);
    render_page('maintenance', [], 503);
    exit;
}

// Kontaktformular abgeschickt? (leitet bei Erfolg weiter, sonst werden die Fehler im Formular angezeigt)
handle_form_post();

// Ausgabe für den Zwischenspeicher mitschneiden und Seitenaufrufe zählen
page_cache_start($route);
register_shutdown_function(function () use ($route) {
    if (http_response_code() !== 200 || in_array($route, ['feed', 'sitemap.xml', 'robots.txt'], true)) {
        return;
    }
    foreach (headers_list() as $hd) {
        if (stripos($hd, 'content-type:') === 0 && stripos($hd, 'text/html') === false) {
            return;
        }
    }
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    stats_track($route);
});

// Automatisches Backup nach dem Ausliefern der Seite (nur mit PHP-FPM, sonst müsste der Besucher warten).
// Tage wie in backup_auto_intervals() (core/system.php), damit system.php nur geladen wird, wenn es fällig ist.
$autoBackupDays = ['daily' => 1, 'weekly' => 7, 'monthly' => 30][(string) setting('backup_auto', 'weekly')] ?? 0;
if ($autoBackupDays > 0 && function_exists('fastcgi_finish_request')
    && time() >= (int) setting('backup_auto_last', '0') + $autoBackupDays * 86400 - 1800) {
    register_shutdown_function(function () {
        @fastcgi_finish_request();
        require_once CMS_ROOT . '/core/system.php';
        backup_auto_run();
    });
}

do_action('before_route', $route);

/* Hilfsfunktionen ---------------------------------------------------------------- */
function show_post(array $post): void
{
    $preview = isset($_GET['vorschau']) && user_can('edit_content');
    if (!post_is_public($post) && !$preview) {
        show_404();
        return;
    }
    $blocks = post_blocks($post);
    set_page([
        'title' => $post['title'],
        'description' => $post['meta_description'] !== '' ? $post['meta_description'] : post_excerpt($post, 200),
        'image' => $post['featured_image'],
        'post' => $post,
        'body_class' => [$post['type'] === 'post' ? 'single-post' : 'page', 'template-' . $post['template'], 'page-' . $post['slug']],
        'edit_url' => is_logged_in() ? admin_url('edit', ['id' => $post['id']]) : '',
        'noindex' => !post_is_public($post),
    ]);
    $author = $post['author_id'] ? q_one('SELECT id, username, display_name FROM {users} WHERE id = ?', [$post['author_id']]) : null;
    $vars = [
        'post' => $post,
        'blocks_html' => render_blocks($blocks),
        'author' => $author ? user_name($author) : '',
        'is_preview' => !post_is_public($post),
        'breadcrumbs' => $post['type'] === 'page' ? page_ancestors($post) : [],
    ];
    render_page($post['type'] === 'post' ? 'post' : 'page', $vars);
}

function show_404(): void
{
    // Gibt es für diese Adresse eine Weiterleitung (z. B. nach einer Umbenennung)?
    $route = (string) ($GLOBALS['BS_ROUTE'] ?? '');
    if ($route !== '' && ($r = find_redirect($route))) {
        header('Location: ' . $r[0], true, $r[1]);
        exit;
    }
    log_not_found($route);
    set_page(['title' => 'Seite nicht gefunden', 'noindex' => true, 'body_class' => ['error-404']]);
    render_page('404', [], 404);
}

function show_blog(int $page): void
{
    $per = max(1, (int) setting('posts_per_page', '9'));
    $total = count_public_posts('post');
    $pages = max(1, (int) ceil($total / $per));
    $page = max(1, min($page, $pages));
    $posts = query_posts('post', $per, ($page - 1) * $per);
    $isHome = (int) setting('home_page', '0') === 0;
    set_page([
        'title' => $isHome ? '' : 'Blog',
        'body_class' => ['blog'],
    ]);
    render_page('blog', [
        'posts' => $posts,
        'page' => $page,
        'pages' => $pages,
        'pagination' => pagination_html($page, $pages, $isHome ? '' : 'blog'),
        'heading' => $isHome ? site_name() : 'Blog',
        'description' => '',
    ]);
}

/** Beiträge einer Kategorie oder eines Schlagworts */
function show_term(array $term, int $page): void
{
    $info = taxonomies()[$term['taxonomy']];
    $per = max(1, (int) setting('posts_per_page', '9'));
    $total = count_posts_by_term((int) $term['id']);
    $pages = max(1, (int) ceil($total / $per));
    $page = max(1, min($page, $pages));
    $posts = query_posts_by_term((int) $term['id'], $per, ($page - 1) * $per);
    $heading = ($term['taxonomy'] === 'tag' ? 'Schlagwort: ' : $info['singular'] . ': ') . $term['name'];
    set_page([
        'title' => $heading,
        'description' => $term['description'] !== '' ? $term['description'] : $info['singular'] . ' „' . $term['name'] . '“ – alle Beiträge',
        'body_class' => ['blog', 'term-archive', 'term-' . $term['taxonomy']],
        'noindex' => $total === 0,
    ]);
    render_page('blog', [
        'posts' => $posts,
        'page' => $page,
        'pages' => $pages,
        'pagination' => pagination_html($page, $pages, 'blog/' . $info['route'] . '/' . $term['slug']),
        'heading' => $heading,
        'description' => (string) $term['description'],
        'term' => $term,
    ]);
}

/* Routen ------------------------------------------------------------------------- */
$seite = max(1, (int) ($_GET['seite'] ?? 1));

if ($route === '') {
    $homeId = (int) setting('home_page', '0');
    $home = $homeId ? get_post_by_id($homeId) : null;
    if ($home && $home['type'] === 'page' && (post_is_public($home) || user_can('edit_content'))) {
        show_post($home);
    } else {
        show_blog($seite);
    }
} elseif ($route === 'blog') {
    show_blog($seite);
} elseif (preg_match('~^blog/(kategorie|schlagwort)/([^/]+)$~', $route, $m)) {
    $term = get_term_by_slug($m[1] === 'kategorie' ? 'category' : 'tag', $m[2]);
    $term ? show_term($term, $seite) : show_404();
} elseif (preg_match('~^blog/([^/]+)$~', $route, $m)) {
    $post = get_post_by_slug('post', $m[1]);
    $post ? show_post($post) : show_404();
} elseif ($route === 'suche') {
    $term = trim((string) ($_GET['q'] ?? ''));
    $term = function_exists('mb_substr') ? mb_substr($term, 0, 100) : substr($term, 0, 100);
    $results = [];
    if ($term !== '') {
        $results = array_merge(query_posts('page', 20, 0, $term), query_posts('post', 30, 0, $term));
    }
    set_page(['title' => $term !== '' ? 'Suche nach „' . $term . '“' : 'Suche', 'noindex' => true, 'body_class' => ['search']]);
    render_page('search', ['term' => $term, 'results' => $results]);
} elseif ($route === 'feed') {
    header('Content-Type: application/rss+xml; charset=utf-8');
    $posts = query_posts('post', 20);
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
    echo '<title>' . e(site_name()) . '</title><link>' . e(absolute_url(url('blog'))) . '</link>';
    echo '<description>' . e(site_tagline()) . '</description><language>de-de</language>';
    echo '<atom:link href="' . e(absolute_url(url('feed'))) . '" rel="self" type="application/rss+xml"/>';
    foreach ($posts as $p) {
        $link = absolute_url(post_url($p));
        echo '<item><title>' . e($p['title']) . '</title><link>' . e($link) . '</link><guid>' . e($link) . '</guid>';
        echo '<pubDate>' . e(date(DATE_RSS, strtotime($p['published_at'] ?: $p['created_at']))) . '</pubDate>';
        foreach (post_terms((int) $p['id'], 'category') as $c) {
            echo '<category>' . e($c['name']) . '</category>';
        }
        echo '<description>' . e(post_excerpt($p, 300)) . '</description></item>';
    }
    echo '</channel></rss>';
} elseif ($route === 'sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (['page', 'post'] as $type) {
        foreach (query_posts($type, 5000) as $p) {
            echo '<url><loc>' . e(absolute_url(post_url($p))) . '</loc><lastmod>' . e(date('Y-m-d', strtotime($p['updated_at']))) . '</lastmod></url>';
        }
    }
    if ((int) setting('home_page', '0') !== 0) {
        echo '<url><loc>' . e(absolute_url(url('blog'))) . '</loc></url>';
    }
    foreach (get_terms('category') as $t) {
        if (count_posts_by_term((int) $t['id']) > 0) {
            echo '<url><loc>' . e(absolute_url(term_url($t))) . '</loc></url>';
        }
    }
    echo '</urlset>';
} elseif ($route === 'robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    if (setting('noindex', '0') === '1') {
        echo "User-agent: *\nDisallow: /\n";
    } else {
        echo "User-agent: *\nDisallow: " . base_path() . "/admin/\n\nSitemap: " . absolute_url(url('sitemap.xml')) . "\n";
    }
} else {
    $handled = apply_filters('custom_route', false, $route);
    if (!$handled) {
        // Seiten, auch Unterseiten wie "angebot/torten": die letzte Stelle ist der URL-Name
        $parts = explode('/', $route);
        $page = get_post_by_slug('page', (string) end($parts));
        if ($page) {
            $canonical = page_path($page);
            $isHome = (int) setting('home_page', '0') === (int) $page['id'];
            if ($isHome && post_is_public($page)) {
                header('Location: ' . url(''), true, 301);
                exit;
            }
            if ($canonical !== $route) {
                // Falsche oder veraltete Adresse: zur richtigen weiterleiten (wenn die Seite öffentlich ist)
                if (post_is_public($page)) {
                    header('Location: ' . url($canonical) . (isset($_GET['vorschau']) ? (strpos(url($canonical), '?') === false ? '?' : '&') . 'vorschau=1' : ''), true, 301);
                    exit;
                }
                $page = null;
            }
        }
        $page ? show_post($page) : show_404();
    }
}
