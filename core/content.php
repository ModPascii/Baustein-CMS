<?php
/**
 * Baustein CMS – Seiten und Beiträge
 */
defined('CMS') or exit;

function post_types(): array
{
    return apply_filters('post_types', [
        'page' => ['label' => 'Seiten', 'singular' => 'Seite', 'new' => 'Neue Seite', 'public' => true],
        'post' => ['label' => 'Beiträge', 'singular' => 'Beitrag', 'new' => 'Neuer Beitrag', 'public' => true],
        // Wiederverwendbare Abschnitte: werden mit dem Block „Gespeicherter Abschnitt“ in Seiten eingebunden
        'section' => ['label' => 'Abschnitte', 'singular' => 'Abschnitt', 'new' => 'Neuer Abschnitt', 'public' => false],
    ]);
}

function page_templates(): array
{
    return apply_filters('page_templates', [
        'default' => 'Standard (mit Titel)',
        'full' => 'Volle Breite ohne Titel (für Landingpages)',
    ]);
}

/** Adressen, die nicht als Seiten-Slug verwendet werden dürfen */
function reserved_slugs(): array
{
    return ['blog', 'suche', 'feed', 'sitemap.xml', 'robots.txt', 'admin', 'uploads', 'themes', 'plugins',
        'core', 'data', 'assets', 'index.php', 'install.php', 'config.php'];
}

function get_post_by_id(int $id): ?array
{
    return q_one('SELECT * FROM {posts} WHERE id = ?', [$id]);
}

function get_post_by_slug(string $type, string $slug): ?array
{
    return q_one('SELECT * FROM {posts} WHERE type = ? AND slug = ?', [$type, $slug]);
}

/** Ist ein Eintrag öffentlich sichtbar? (veröffentlicht und Datum erreicht) */
function post_is_public(array $p): bool
{
    return $p['status'] === 'published' && (!$p['published_at'] || $p['published_at'] <= now());
}

function query_posts(string $type, int $limit = 10, int $offset = 0, string $search = ''): array
{
    $sql = "SELECT * FROM {posts} WHERE type = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?)";
    $params = [$type, now()];
    if ($search !== '') {
        $sql .= " AND (title LIKE ? ESCAPE '!' OR content LIKE ? ESCAPE '!')";
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $order = $type === 'post' ? 'published_at DESC, id DESC' : 'title ASC';
    $sql .= ' ORDER BY ' . $order . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
    return q_all($sql, $params);
}

function count_public_posts(string $type): int
{
    return (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?)", [$type, now()]);
}

/* ---------------------------------------------------------------------------
 * Unterseiten: Seiten können unter anderen Seiten liegen, z. B. /angebot/torten
 * ------------------------------------------------------------------------- */

/** Alle Seiten als Liste id => [slug, parent_id, title, status] (einmal pro Aufruf geladen) */
function page_map(bool $reload = false): array
{
    static $map = null;
    if ($map === null || $reload) {
        $map = [];
        foreach (q_all("SELECT id, slug, parent_id, title, status FROM {posts} WHERE type = 'page'") as $r) {
            $map[(int) $r['id']] = ['slug' => $r['slug'], 'parent_id' => (int) $r['parent_id'], 'title' => $r['title'], 'status' => $r['status']];
        }
    }
    return $map;
}

/** Pfad einer Seite inklusive übergeordneter Seiten, z. B. "angebot/torten" */
function page_path(array $p): string
{
    $map = page_map();
    $parts = [$p['slug']];
    $parent = (int) ($p['parent_id'] ?? 0);
    $seen = [(int) $p['id'] => true];
    while ($parent && isset($map[$parent]) && !isset($seen[$parent]) && count($parts) < 10) {
        $seen[$parent] = true;
        array_unshift($parts, $map[$parent]['slug']);
        $parent = $map[$parent]['parent_id'];
    }
    return implode('/', $parts);
}

/** IDs aller Unterseiten (auch verschachtelt) */
function page_descendant_ids(int $id): array
{
    $out = [];
    $map = page_map();
    $queue = [$id];
    while ($queue) {
        $cur = array_shift($queue);
        foreach ($map as $pid => $pg) {
            if ($pg['parent_id'] === $cur && !in_array($pid, $out, true) && $pid !== $id) {
                $out[] = $pid;
                $queue[] = $pid;
            }
        }
    }
    return $out;
}

/** Seiten in Baumreihenfolge, jeweils mit 'depth' */
function pages_as_tree(array $rows): array
{
    $byParent = [];
    $ids = [];
    foreach ($rows as $r) {
        $ids[(int) $r['id']] = true;
    }
    foreach ($rows as $r) {
        $parent = (int) ($r['parent_id'] ?? 0);
        if (!isset($ids[$parent])) {
            $parent = 0;
        }
        $byParent[$parent][] = $r;
    }
    $out = [];
    $walk = function (int $parent, int $depth) use (&$walk, &$byParent, &$out) {
        foreach ($byParent[$parent] ?? [] as $r) {
            $r['depth'] = $depth;
            $out[] = $r;
            if ($depth < 10) {
                $walk((int) $r['id'], $depth + 1);
            }
        }
    };
    $walk(0, 0);
    return $out;
}

/** Vorfahren einer Seite (älteste zuerst), für die Brotkrumen-Navigation */
function page_ancestors(array $p): array
{
    $map = page_map();
    $out = [];
    $parent = (int) ($p['parent_id'] ?? 0);
    while ($parent && isset($map[$parent]) && count($out) < 10) {
        array_unshift($out, ['id' => $parent] + $map[$parent]);
        $parent = $map[$parent]['parent_id'];
    }
    return $out;
}

/* ---------------------------------------------------------------------------
 * Papierkorb
 * ------------------------------------------------------------------------- */

function trash_post(int $id): void
{
    q("UPDATE {posts} SET status = 'trash', updated_at = ? WHERE id = ?", [now(), $id]);
    if ((int) setting('home_page', '0') === $id) {
        set_setting('home_page', '0');
    }
}

/**
 * Veröffentlichen oder zum Entwurf machen (Mehrfach-Auswahl in der Liste).
 * Gibt true zurück, wenn sich etwas geändert hat.
 */
function set_post_status(int $id, string $status): bool
{
    $post = get_post_by_id($id);
    if (!$post || !in_array($status, ['published', 'draft'], true) || $post['type'] === 'section'
        || $post['status'] === 'trash' || $post['status'] === $status) {
        return false;
    }
    $data = ['status' => $status, 'updated_at' => now()];
    if ($status === 'published' && !$post['published_at']) {
        $data['published_at'] = now();
    }
    db_update('posts', $data, 'id = ?', [$id]);
    return true;
}

function restore_post(int $id): void
{
    q("UPDATE {posts} SET status = 'draft', updated_at = ? WHERE id = ? AND status = 'trash'", [now(), $id]);
}

function delete_post_permanently(int $id): void
{
    $post = get_post_by_id($id);
    if (!$post) {
        return;
    }
    q('UPDATE {posts} SET parent_id = ? WHERE parent_id = ?', [$post['parent_id'] ?: null, $id]);
    q('DELETE FROM {posts} WHERE id = ?', [$id]);
    q('DELETE FROM {menu_items} WHERE post_id = ?', [$id]);
    q('DELETE FROM {revisions} WHERE post_id = ?', [$id]);
    q('DELETE FROM {post_terms} WHERE post_id = ?', [$id]);
    if ((int) setting('home_page', '0') === $id) {
        set_setting('home_page', '0');
    }
    do_action('post_deleted', $post);
}

/** Einträge, die länger als 30 Tage im Papierkorb liegen, endgültig löschen */
function purge_trash(): void
{
    $old = q_all("SELECT id FROM {posts} WHERE status = 'trash' AND updated_at < ?", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    foreach ($old as $r) {
        delete_post_permanently((int) $r['id']);
    }
}

function post_url(array $p): string
{
    if ($p['type'] === 'page') {
        if ((int) setting('home_page', '0') === (int) $p['id']) {
            return url('');
        }
        return url(page_path($p));
    }
    if ($p['type'] === 'post') {
        return url('blog/' . $p['slug']);
    }
    return apply_filters('post_url', url($p['slug']), $p);
}

function post_blocks(array $p): array
{
    $b = json_decode((string) $p['content'], true);
    return is_array($b) ? $b : [];
}

function post_excerpt(array $p, int $len = 160): string
{
    if (trim((string) $p['excerpt']) !== '') {
        return str_limit((string) $p['excerpt'], $len);
    }
    return str_limit(blocks_to_text(post_blocks($p)), $len);
}

function unique_slug(string $type, string $slug, int $exceptId = 0): string
{
    $slug = slugify($slug);
    if ($slug === '') {
        $slug = $type === 'post' ? 'beitrag' : 'seite';
    }
    if ($type === 'page' && in_array($slug, reserved_slugs(), true)) {
        $slug .= '-seite';
    }
    $base = $slug;
    $i = 2;
    while (q_val('SELECT id FROM {posts} WHERE type = ? AND slug = ? AND id <> ?', [$type, $slug, $exceptId])) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

/** Kartenansicht für Beitragslisten (Blog, Block „Neueste Beiträge“, Suche) */
function post_cards_html(array $posts, array $o = []): string
{
    $o += ['columns' => 3, 'image' => true, 'excerpt' => true, 'date' => true];
    if (!$posts) {
        return '';
    }
    $h = '<div class="post-cards cols-' . (int) $o['columns'] . '">';
    foreach ($posts as $p) {
        $u = post_url($p);
        $date = $p['published_at'] ?: $p['created_at'];
        $h .= '<article class="post-card">';
        if ($o['image'] && $p['featured_image'] !== '') {
            $sizes = (int) $o['columns'] === 1 ? '(max-width: 700px) 100vw, 320px' : '(max-width: 700px) 100vw, (max-width: 1100px) 50vw, 400px';
            $h .= '<a class="post-card-img" href="' . e($u) . '" tabindex="-1" aria-hidden="true">' . responsive_img((string) $p['featured_image'], '', $sizes) . '</a>';
        }
        $h .= '<div class="post-card-body">';
        if ($o['date'] && $p['type'] === 'post') {
            $h .= '<div class="post-card-meta"><time datetime="' . e(date('c', strtotime($date))) . '">' . e(format_date($date)) . '</time>';
            if ($cat = post_primary_category((int) $p['id'])) {
                $h .= '<a class="post-card-cat" href="' . e(term_url($cat)) . '">' . e($cat['name']) . '</a>';
            }
            $h .= '</div>';
        }
        $h .= '<h3><a href="' . e($u) . '">' . e($p['title']) . '</a></h3>';
        if ($o['excerpt']) {
            $ex = post_excerpt($p, 150);
            if ($ex !== '') {
                $h .= '<p>' . e($ex) . '</p>';
            }
        }
        $h .= '<a class="more" href="' . e($u) . '">Weiterlesen <span aria-hidden="true">→</span></a>';
        $h .= '</div></article>';
    }
    return $h . '</div>';
}

/* ---------------------------------------------------------------------------
 * Menüs
 * ------------------------------------------------------------------------- */

function menu_locations(): array
{
    return apply_filters('menu_locations', [
        'main' => 'Hauptmenü (oben)',
        'footer' => 'Fußzeile',
    ]);
}

/** Menüpunkte mit aufgelöster URL */
function menu_items(string $menu): array
{
    $rows = q_all('SELECT * FROM {menu_items} WHERE menu = ? ORDER BY sort_order, id', [$menu]);
    $out = [];
    foreach ($rows as $r) {
        $href = '';
        $label = $r['label'];
        if ($r['post_id']) {
            $p = get_post_by_id((int) $r['post_id']);
            if (!$p || !post_is_public($p)) {
                continue;
            }
            $href = post_url($p);
            if ($label === '') {
                $label = $p['title'];
            }
        } else {
            $href = resolve_link($r['url']);
        }
        $out[] = ['label' => $label, 'url' => $href, 'new_tab' => (bool) $r['new_tab'], 'post_id' => (int) $r['post_id'], 'raw' => $r];
    }
    return apply_filters('menu_items', $out, $menu);
}
