<?php
/**
 * Baustein CMS – Kategorien und Schlagwörter für Beiträge
 */
defined('CMS') or exit;

function taxonomies(): array
{
    return [
        'category' => ['label' => 'Kategorien', 'singular' => 'Kategorie', 'new' => 'Neue Kategorie', 'route' => 'kategorie'],
        'tag' => ['label' => 'Schlagwörter', 'singular' => 'Schlagwort', 'new' => 'Neues Schlagwort', 'route' => 'schlagwort'],
    ];
}

function get_terms(string $taxonomy): array
{
    return q_all('SELECT * FROM {terms} WHERE taxonomy = ? ORDER BY name', [$taxonomy]);
}

/** Begriffe mit Anzahl der veröffentlichten Beiträge */
function get_terms_with_counts(string $taxonomy): array
{
    return q_all(
        "SELECT t.*, (SELECT COUNT(*) FROM {post_terms} pt JOIN {posts} p ON p.id = pt.post_id
            WHERE pt.term_id = t.id AND p.status <> 'trash') AS cnt
         FROM {terms} t WHERE t.taxonomy = ? ORDER BY t.name",
        [$taxonomy]
    );
}

function get_term(int $id): ?array
{
    return q_one('SELECT * FROM {terms} WHERE id = ?', [$id]);
}

function get_term_by_slug(string $taxonomy, string $slug): ?array
{
    return q_one('SELECT * FROM {terms} WHERE taxonomy = ? AND slug = ?', [$taxonomy, $slug]);
}

function unique_term_slug(string $taxonomy, string $name, int $exceptId = 0): string
{
    $base = slugify($name) ?: 'begriff';
    $slug = $base;
    $i = 2;
    while (q_val('SELECT id FROM {terms} WHERE taxonomy = ? AND slug = ? AND id <> ?', [$taxonomy, $slug, $exceptId])) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

/** Begriff suchen oder neu anlegen. Gibt die ID zurück. */
function ensure_term(string $taxonomy, string $name): int
{
    $name = mb_safe_substr(trim(preg_replace('/\s+/u', ' ', $name)), 100);
    if ($name === '' || !isset(taxonomies()[$taxonomy])) {
        return 0;
    }
    $lower = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
    foreach (get_terms($taxonomy) as $t) {
        if ((function_exists('mb_strtolower') ? mb_strtolower($t['name']) : strtolower($t['name'])) === $lower) {
            return (int) $t['id'];
        }
    }
    return db_insert('terms', ['taxonomy' => $taxonomy, 'name' => $name, 'slug' => unique_term_slug($taxonomy, $name), 'description' => '']);
}

function post_terms(int $postId, string $taxonomy): array
{
    return q_all('SELECT t.* FROM {terms} t JOIN {post_terms} pt ON pt.term_id = t.id WHERE pt.post_id = ? AND t.taxonomy = ? ORDER BY t.name', [$postId, $taxonomy]);
}

function post_term_ids(int $postId, string $taxonomy): array
{
    return array_map('intval', array_column(post_terms($postId, $taxonomy), 'id'));
}

/** Zuordnung eines Beitrags zu Begriffen einer Taxonomie ersetzen */
function set_post_terms(int $postId, string $taxonomy, array $termIds): void
{
    $termIds = array_values(array_unique(array_filter(array_map('intval', $termIds))));
    foreach (post_term_ids($postId, $taxonomy) as $old) {
        if (!in_array($old, $termIds, true)) {
            q('DELETE FROM {post_terms} WHERE post_id = ? AND term_id = ?', [$postId, $old]);
        }
    }
    $current = post_term_ids($postId, $taxonomy);
    foreach ($termIds as $tid) {
        $t = get_term($tid);
        if ($t && $t['taxonomy'] === $taxonomy && !in_array($tid, $current, true)) {
            q('INSERT INTO {post_terms} (post_id, term_id) VALUES (?, ?)', [$postId, $tid]);
        }
    }
}

function delete_term(int $id): void
{
    q('DELETE FROM {post_terms} WHERE term_id = ?', [$id]);
    q('DELETE FROM {terms} WHERE id = ?', [$id]);
}

function term_url(array $t): string
{
    $route = taxonomies()[$t['taxonomy']]['route'] ?? 'kategorie';
    return url('blog/' . $route . '/' . $t['slug']);
}

/** Erste Kategorie eines Beitrags (für die Kartenansicht) */
function post_primary_category(int $postId): ?array
{
    static $cache = [];
    if (!array_key_exists($postId, $cache)) {
        $cats = post_terms($postId, 'category');
        $cache[$postId] = $cats[0] ?? null;
    }
    return $cache[$postId];
}

/** Veröffentlichte Beiträge eines Begriffs */
function query_posts_by_term(int $termId, int $limit = 10, int $offset = 0): array
{
    return q_all(
        "SELECT p.* FROM {posts} p JOIN {post_terms} pt ON pt.post_id = p.id
         WHERE pt.term_id = ? AND p.type = 'post' AND p.status = 'published' AND (p.published_at IS NULL OR p.published_at <= ?)
         ORDER BY p.published_at DESC, p.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        [$termId, now()]
    );
}

function count_posts_by_term(int $termId): int
{
    return (int) q_val(
        "SELECT COUNT(*) FROM {posts} p JOIN {post_terms} pt ON pt.post_id = p.id
         WHERE pt.term_id = ? AND p.type = 'post' AND p.status = 'published' AND (p.published_at IS NULL OR p.published_at <= ?)",
        [$termId, now()]
    );
}

/** Links zu Kategorien und Schlagwörtern eines Beitrags (für Templates) */
function post_terms_html(array $post): string
{
    $h = '';
    foreach (taxonomies() as $tax => $info) {
        $terms = post_terms((int) $post['id'], $tax);
        if (!$terms) {
            continue;
        }
        $links = [];
        foreach ($terms as $t) {
            $links[] = '<a href="' . e(term_url($t)) . '" class="term term-' . e($tax) . '">' . e($tax === 'tag' ? '#' . $t['name'] : $t['name']) . '</a>';
        }
        $h .= '<div class="post-terms post-terms-' . e($tax) . '"><span class="label">' . e(count($terms) > 1 ? $info['label'] : $info['singular']) . ':</span> ' . implode(' ', $links) . '</div>';
    }
    return $h;
}

/** Auswahlliste der Kategorien für Blöcke */
function category_options(): array
{
    $out = ['' => 'Alle Kategorien'];
    try {
        foreach (get_terms('category') as $t) {
            $out[(string) $t['id']] = $t['name'];
        }
    } catch (Throwable $e) {
        // Tabelle existiert noch nicht
    }
    return $out;
}
