<?php
/**
 * Vorschau mit dem aktiven Theme:
 *  - POST: ungespeicherte Inhalte aus dem Editor
 *  - GET ?rev=ID: eine frühere Version aus dem Versionsverlauf
 */
defined('CMS') or exit;
require_cap('edit_content');

$u = current_user();
$revId = (int) ($_GET['rev'] ?? 0);

if ($revId && !is_post()) {
    $rev = get_revision($revId);
    $existing = $rev ? get_post_by_id((int) $rev['post_id']) : null;
    if (!$rev || !$existing) {
        http_response_code(404);
        exit('Version nicht gefunden.');
    }
    $f = $rev['fields'];
    $id = (int) $existing['id'];
    $type = $existing['type'] === 'post' ? 'post' : 'page';
    $blocks = normalize_blocks(json_decode((string) ($f['content'] ?? '[]'), true) ?: []);
    $template = (string) ($f['template'] ?? 'default');
    $title = (string) ($f['title'] ?? '');
    $featured = (string) ($f['featured_image'] ?? '');
    $excerpt = (string) ($f['excerpt'] ?? '');
} else {
    if (!is_post()) {
        http_response_code(405);
        exit;
    }
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $existing = $id ? get_post_by_id($id) : null;
    $type = ($_POST['type'] ?? 'page') === 'post' ? 'post' : 'page';
    $decoded = json_decode((string) ($_POST['content'] ?? '[]'), true);
    $blocks = normalize_blocks(is_array($decoded) ? $decoded : []);
    if (!user_can('unfiltered_html')) {
        $blocks = keep_html_blocks($blocks, existing_html_blocks($existing));
    }
    $template = (string) ($_POST['template'] ?? 'default');
    $title = trim((string) ($_POST['title'] ?? ''));
    $featured = (string) ($_POST['featured_image'] ?? '');
    $excerpt = (string) ($_POST['excerpt'] ?? '');
}

if (!isset(page_templates()[$template])) {
    $template = 'default';
}
if (strpos($featured, '..') !== false || ($featured !== '' && !preg_match('~^(uploads/|https?://)~', $featured))) {
    $featured = '';
}
$post = [
    'id' => $id,
    'type' => $type,
    'title' => $title !== '' ? $title : 'Ohne Titel',
    'slug' => $existing['slug'] ?? 'vorschau',
    'parent_id' => $existing['parent_id'] ?? null,
    'content' => json_encode($blocks),
    'excerpt' => $excerpt,
    'meta_description' => '',
    'featured_image' => $featured,
    'template' => $template,
    'status' => 'published',
    'author_id' => $existing['author_id'] ?? $u['id'],
    'created_at' => $existing['created_at'] ?? now(),
    'updated_at' => now(),
    'published_at' => $existing['published_at'] ?? now(),
];

$GLOBALS['BS_PREVIEW'] = true;
$GLOBALS['BS_NO_CACHE'] = true;
set_page([
    'title' => $post['title'],
    'post' => $post,
    'noindex' => true,
    'body_class' => [$type === 'post' ? 'single-post' : 'page', 'template-' . $template, 'is-preview'],
]);
header('X-Frame-Options: SAMEORIGIN');
ob_start();
render_page($type === 'post' ? 'post' : 'page', [
    'post' => $post,
    'blocks_html' => render_blocks($blocks),
    'author' => user_name($u),
    'is_preview' => false,
]);
$html = (string) ob_get_clean();
// Links in der Vorschau in neuem Tab öffnen
$html = preg_replace('~<head([^>]*)>~i', '<head$1><base target="_blank">', $html, 1);
echo $html;
