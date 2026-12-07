<?php
/**
 * Seite eines Plugins im Verwaltungsbereich
 */
defined('CMS') or exit;

$slug = (string) ($_GET['slug'] ?? '');
$pages = plugin_admin_pages();
if (!isset($pages[$slug])) {
    flash('error', 'Diese Seite gibt es nicht.');
    redirect(admin_url());
}
$pg = $pages[$slug];
require_cap($pg['cap']);

// POST-Anfragen an Plugin-Seiten werden immer auf das Sicherheits-Token geprüft
if (is_post()) {
    csrf_check();
}

ob_start();
call_user_func($pg['render']);
$body = (string) ob_get_clean();

admin_header($pg['title'], 'plugin:' . $slug);
echo $body;
admin_footer();
