<?php
/**
 * Schnittstelle für den Editor: Blöcke als wiederverwendbaren Abschnitt speichern bzw. wieder lösen
 */
defined('CMS') or exit;
if (!user_can('edit_content')) {
    json_response(['error' => 'Keine Berechtigung.'], 403);
}

$api = (string) ($_GET['api'] ?? '');

if ($api === 'create' && is_post()) {
    if (!csrf_valid()) {
        json_response(['error' => 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu.'], 400);
    }
    $name = mb_safe_substr(trim((string) ($_POST['name'] ?? '')), 255);
    $decoded = json_decode((string) ($_POST['blocks'] ?? '[]'), true);
    $blocks = normalize_blocks(is_array($decoded) ? $decoded : []);
    if (!user_can('unfiltered_html')) {
        $blocks = keep_html_blocks($blocks, []);
    }
    // Abschnitte in Abschnitten sind erlaubt, aber nicht der Abschnitt selbst
    if (!$blocks) {
        json_response(['error' => 'Der Block ist leer.'], 400);
    }
    if ($name === '') {
        $name = 'Abschnitt vom ' . format_date(now(), true);
    }
    $id = db_insert('posts', [
        'type' => 'section',
        'title' => $name,
        'slug' => unique_slug('section', $name),
        'content' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'excerpt' => '',
        'meta_description' => '',
        'featured_image' => '',
        'template' => 'default',
        'status' => 'published',
        'published_at' => now(),
        'author_id' => current_user()['id'],
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    page_cache_clear();
    json_response(['id' => (string) $id, 'title' => $name, 'options' => _fields_for_editor([['options' => section_options()]])[0]['options'], 'editUrl' => admin_url('edit', ['id' => $id])]);
}

if ($api === 'get') {
    $s = get_post_by_id((int) ($_GET['id'] ?? 0));
    if (!$s || $s['type'] !== 'section' || $s['status'] === 'trash') {
        json_response(['error' => 'Abschnitt nicht gefunden.'], 404);
    }
    json_response(['id' => (string) $s['id'], 'title' => $s['title'], 'blocks' => post_blocks($s)]);
}

if ($api === 'list') {
    json_response(['options' => _fields_for_editor([['options' => section_options()]])[0]['options']]);
}

json_response(['error' => 'Unbekannte Aktion.'], 400);
