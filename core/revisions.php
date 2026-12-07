<?php
/**
 * Baustein CMS – Versionsverlauf
 *
 * Bei jedem Speichern wird eine Kopie des Inhalts abgelegt. Frühere Fassungen lassen sich
 * vergleichen und mit einem Klick wiederherstellen. Pro Eintrag bleiben die letzten 30 Versionen erhalten.
 */
defined('CMS') or exit;

const REVISIONS_KEEP = 30;

/** Felder eines Eintrags, die in einer Version gespeichert werden */
function revision_fields(): array
{
    return ['title', 'slug', 'content', 'excerpt', 'meta_description', 'featured_image', 'template', 'status', 'published_at', 'parent_id'];
}

/** Aktuellen Stand eines Eintrags als neue Version speichern */
function save_revision(int $postId): void
{
    $post = get_post_by_id($postId);
    if (!$post) {
        return;
    }
    $data = array_intersect_key($post, array_flip(revision_fields()));
    $data['terms'] = [];
    if ($post['type'] === 'post') {
        foreach (array_keys(taxonomies()) as $tax) {
            $data['terms'][$tax] = post_term_ids($postId, $tax);
        }
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // Keine doppelte Version, wenn sich nichts geändert hat
    $last = q_one('SELECT data FROM {revisions} WHERE post_id = ? ORDER BY id DESC LIMIT 1', [$postId]);
    if ($last && $last['data'] === $json) {
        return;
    }
    $u = current_user();
    db_insert('revisions', ['post_id' => $postId, 'user_id' => $u['id'] ?? null, 'created_at' => now(), 'data' => $json]);
    $ids = q_all('SELECT id FROM {revisions} WHERE post_id = ? ORDER BY id DESC', [$postId]);
    foreach (array_slice($ids, REVISIONS_KEEP) as $r) {
        q('DELETE FROM {revisions} WHERE id = ?', [$r['id']]);
    }
}

function get_revisions(int $postId): array
{
    return q_all('SELECT r.id, r.post_id, r.user_id, r.created_at, r.data, u.username, u.display_name
        FROM {revisions} r LEFT JOIN {users} u ON u.id = r.user_id WHERE r.post_id = ? ORDER BY r.id DESC', [$postId]);
}

function count_revisions(int $postId): int
{
    return (int) q_val('SELECT COUNT(*) FROM {revisions} WHERE post_id = ?', [$postId]);
}

function get_revision(int $id): ?array
{
    $r = q_one('SELECT * FROM {revisions} WHERE id = ?', [$id]);
    if ($r) {
        $r['fields'] = json_decode((string) $r['data'], true) ?: [];
    }
    return $r;
}

/** Eintrag auf eine frühere Version zurücksetzen */
function restore_revision(array $rev): void
{
    $post = get_post_by_id((int) $rev['post_id']);
    if (!$post) {
        return;
    }
    // Den bisherigen Stand sichern, falls er noch nicht als Version vorliegt
    save_revision((int) $post['id']);
    $f = $rev['fields'];
    $data = [];
    foreach (revision_fields() as $k) {
        if (array_key_exists($k, $f) && $k !== 'status' && $k !== 'published_at') {
            $data[$k] = $f[$k];
        }
    }
    $blocks = normalize_blocks(json_decode((string) ($data['content'] ?? '[]'), true) ?: []);
    if (!user_can('unfiltered_html')) {
        $blocks = keep_html_blocks($blocks, existing_html_blocks($post));
    }
    $data['content'] = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (isset($data['slug'])) {
        $data['slug'] = unique_slug($post['type'], (string) $data['slug'], (int) $post['id']);
    }
    if (isset($data['parent_id'])) {
        $parent = (int) $data['parent_id'];
        $data['parent_id'] = ($parent && $parent !== (int) $post['id'] && !in_array($parent, page_descendant_ids((int) $post['id']), true)) ? $parent : null;
    }
    $data['updated_at'] = now();
    $oldPath = public_route_of($post);
    db_update('posts', $data, 'id = ?', [(int) $post['id']]);
    if (!empty($f['terms']) && is_array($f['terms'])) {
        foreach ($f['terms'] as $tax => $ids) {
            if (isset(taxonomies()[$tax]) && is_array($ids)) {
                set_post_terms((int) $post['id'], $tax, $ids);
            }
        }
    }
    page_map(true);
    $new = get_post_by_id((int) $post['id']);
    if ($new && $oldPath !== null && post_is_public($new)) {
        $newPath = public_route_of($new);
        if ($newPath !== null && $newPath !== $oldPath) {
            add_redirect($oldPath, '/' . $newPath, true);
        }
    }
    save_revision((int) $post['id']);
}

/** Inhalt als Textzeilen (ein Block je Zeile) für den Vergleich */
function revision_lines(array $fields): array
{
    $lines = [];
    $lines[] = 'Titel: ' . ($fields['title'] ?? '');
    $blocks = json_decode((string) ($fields['content'] ?? '[]'), true) ?: [];
    walk_blocks($blocks, function ($b) use (&$lines) {
        $def = $GLOBALS['BS_BLOCKS'][$b['type'] ?? ''] ?? null;
        $label = $def['label'] ?? ($b['type'] ?? '?');
        $text = blocks_to_text([['type' => $b['type'] ?? '', 'data' => array_diff_key($b['data'] ?? [], ['columns' => 1])]]);
        if (($b['type'] ?? '') === 'section') {
            $s = get_post_by_id((int) ($b['data']['section'] ?? 0));
            $text = $s ? '„' . $s['title'] . '“' : '(gelöschter Abschnitt)';
        } elseif ($text === '') {
            $img = $b['data']['image']['src'] ?? ($b['data']['url'] ?? '');
            $text = is_string($img) ? basename($img) : '';
        }
        $lines[] = '[' . $label . '] ' . str_limit($text, 220);
    });
    return $lines;
}

/** Einfacher zeilenweiser Vergleich (längste gemeinsame Teilfolge) */
function diff_lines(array $a, array $b): array
{
    $n = count($a);
    $m = count($b);
    if ($n * $m > 250000) {
        return array_merge(array_map(fn ($l) => ['-', $l], $a), array_map(fn ($l) => ['+', $l], $b));
    }
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        }
    }
    $out = [];
    $i = $j = 0;
    while ($i < $n && $j < $m) {
        if ($a[$i] === $b[$j]) {
            $out[] = ['=', $a[$i]];
            $i++;
            $j++;
        } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
            $out[] = ['-', $a[$i++]];
        } else {
            $out[] = ['+', $b[$j++]];
        }
    }
    while ($i < $n) {
        $out[] = ['-', $a[$i++]];
    }
    while ($j < $m) {
        $out[] = ['+', $b[$j++]];
    }
    return $out;
}
