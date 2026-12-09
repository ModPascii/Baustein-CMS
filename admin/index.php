<?php
/**
 * Baustein CMS – Verwaltungsbereich
 */
require dirname(__DIR__) . '/core/bootstrap.php';

start_session(true);
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

require __DIR__ . '/inc/layout.php';

$p = preg_replace('/[^a-z_\-]/', '', (string) ($_GET['p'] ?? 'dashboard'));

// Seiten, die ohne Anmeldung erreichbar sind
if (in_array($p, ['login', 'lost', 'reset'], true)) {
    require __DIR__ . '/views/' . $p . '.php';
    exit;
}

if ($p === 'logout') {
    if (!empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) ($_GET['_csrf'] ?? ''))) {
        logout();
        start_session(true);
        flash('success', 'Du wurdest abgemeldet.');
    }
    redirect(admin_url('login'));
}

require_login();
remember_site_origin();
do_action('admin_init');

// Hell/Dunkel umschalten. Betrifft nur die Verwaltung, deshalb bleibt der Seiten-Cache der Website unberührt.
if ($p === 'theme') {
    if (is_post()) {
        csrf_check();
        $saved = set_admin_theme((string) ($_POST['theme'] ?? ''));
        if (($_POST['js'] ?? '') === '1') {
            json_response(['ok' => $saved], $saved ? 200 : 400);
        }
    }
    redirect(safe_admin_redirect((string) ($_POST['back'] ?? '')));
}

// Automatisches Backup: admin_footer() stößt es im Hintergrund an, wenn eines fällig ist
if ($p === 'backup-auto') {
    if (is_post() && csrf_valid()) {
        session_write_close(); // andere Seiten der Verwaltung sollen währenddessen nicht warten
        ignore_user_abort(true);
        require_once CMS_ROOT . '/core/system.php';
        backup_auto_run();
    }
    json_response(['ok' => true]);
}

// Nach jeder Änderung im Verwaltungsbereich den Seiten-Cache leeren, damit Besucher sofort den neuen Stand sehen
if (is_post()) {
    register_shutdown_function('page_cache_clear');
}

$views = ['dashboard', 'content', 'edit', 'media', 'menus', 'design', 'plugins', 'users', 'settings', 'profile', 'preview', 'plugin',
    'revisions', 'terms', 'messages', 'stats', 'system', 'sections'];
if (!in_array($p, $views, true)) {
    $p = 'dashboard';
}
require __DIR__ . '/views/' . $p . '.php';
