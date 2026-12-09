<?php
/**
 * Liste der Seiten, Beiträge bzw. Abschnitte – mit Papierkorb
 */
defined('CMS') or exit;
require_cap('edit_content');

$types = post_types();
$type = (string) ($_GET['type'] ?? 'page');
if (!isset($types[$type])) {
    $type = 'page';
}
$T = $types[$type];
$listUrl = admin_url('content', ['type' => $type]);
$status = (string) ($_GET['status'] ?? '');

/* Aktionen ---------------------------------------------------------------------- */
if (is_post()) {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $post = $id ? get_post_by_id($id) : null;
    $action = (string) ($_POST['action'] ?? '');
    // Mehrere auf einmal (Häkchen in der Liste)
    if ($action === 'bulk') {
        $do = (string) ($_POST['bulk_action'] ?? '');
        $ids = array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $n = 0;
        foreach ($ids as $bid) {
            $bp = get_post_by_id($bid);
            if (!$bp || $bp['type'] !== $type) {
                continue;
            }
            if ($do === 'publish' || $do === 'draft') {
                $n += set_post_status($bid, $do === 'publish' ? 'published' : 'draft') ? 1 : 0;
            } elseif ($do === 'trash' && $bp['status'] !== 'trash') {
                trash_post($bid);
                $n++;
            } elseif ($do === 'restore' && $bp['status'] === 'trash') {
                restore_post($bid);
                $n++;
            } elseif ($do === 'delete' && $bp['status'] === 'trash') {
                delete_post_permanently($bid);
                $n++;
            }
        }
        $what = $n === 1 ? '1 ' . $T['singular'] : $n . ' ' . $T['label'];
        $ist = $n === 1 ? ' ist' : ' sind';
        $done = [
            'publish' => $what . $ist . ' jetzt veröffentlicht.',
            'draft' => $what . $ist . ' jetzt Entwurf und für Besucher nicht mehr sichtbar.',
            'trash' => $what . ($n === 1 ? ' liegt' : ' liegen') . ' jetzt im Papierkorb. Dort kannst du alles 30 Tage lang wiederherstellen.',
            'restore' => $what . $ist . ' als Entwurf wiederhergestellt.',
            'delete' => $what . $ist . ' endgültig gelöscht.',
        ];
        if (!$ids || !isset($done[$do])) {
            flash('error', 'Bitte wähle zuerst mindestens einen Eintrag und eine Aktion aus.');
        } elseif ($n === 0) {
            flash('info', 'Es hat sich nichts geändert. Die ausgewählten Einträge hatten schon diesen Status.');
        } else {
            flash('success', $done[$do]);
        }
        redirect($listUrl . ($status !== '' ? '&status=' . urlencode($status) : ''));
    }
    if ($post && $action === 'trash') {
        trash_post($id);
        flash('success', '„' . $post['title'] . '“ liegt jetzt im Papierkorb. Dort kannst du es 30 Tage lang wiederherstellen.');
    } elseif ($post && $action === 'restore') {
        restore_post($id);
        flash('success', '„' . $post['title'] . '“ wurde als Entwurf wiederhergestellt.');
    } elseif ($post && $action === 'delete' && $post['status'] === 'trash') {
        delete_post_permanently($id);
        flash('success', '„' . $post['title'] . '“ wurde endgültig gelöscht.');
    } elseif ($action === 'empty_trash') {
        $n = 0;
        foreach (q_all("SELECT id FROM {posts} WHERE type = ? AND status = 'trash'", [$type]) as $r) {
            delete_post_permanently((int) $r['id']);
            $n++;
        }
        flash('success', $n . ' ' . ($n === 1 ? 'Eintrag' : 'Einträge') . ' endgültig gelöscht.');
    } elseif ($post && $action === 'duplicate') {
        $copy = $post;
        unset($copy['id']);
        $copy['title'] = $post['title'] . ' (Kopie)';
        $copy['slug'] = unique_slug($post['type'], $post['slug'] . '-kopie');
        $copy['status'] = $post['type'] === 'section' ? 'published' : 'draft';
        $copy['created_at'] = $copy['updated_at'] = now();
        $copy['published_at'] = null;
        $copy['author_id'] = current_user()['id'];
        $newId = db_insert('posts', $copy);
        foreach (array_keys(taxonomies()) as $tax) {
            set_post_terms($newId, $tax, post_term_ids($id, $tax));
        }
        flash('success', 'Kopie erstellt.');
        redirect(admin_url('edit', ['id' => $newId]));
    }
    redirect($listUrl . ($status !== '' ? '&status=' . urlencode($status) : ''));
}

purge_trash();

/* Liste ------------------------------------------------------------------------- */
$search = trim((string) ($_GET['q'] ?? ''));
$where = 'type = ?';
$params = [$type];
if ($status === 'trash') {
    $where .= " AND status = 'trash'";
} elseif (in_array($status, ['published', 'draft'], true)) {
    $where .= ' AND status = ?';
    $params[] = $status;
} else {
    $status = '';
    $where .= " AND status <> 'trash'";
}
if ($search !== '') {
    $where .= " AND title LIKE ? ESCAPE '!'";
    $params[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
}
// Seiten werden als Baum angezeigt (Unterseiten eingerückt)
$asTree = $type === 'page' && $search === '' && $status !== 'trash';
$perPage = $asTree ? 500 : 30;
$total = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE $where", $params);
$pages = max(1, (int) ceil($total / $perPage));
$pg = max(1, min($pages, (int) ($_GET['pg'] ?? 1)));
$order = $status === 'trash' ? 'updated_at DESC' : ($type === 'post' ? 'COALESCE(published_at, created_at) DESC, id DESC' : 'title ASC');
$rows = q_all("SELECT * FROM {posts} WHERE $where ORDER BY $order LIMIT $perPage OFFSET " . (($pg - 1) * $perPage), $params);
if ($asTree) {
    $rows = pages_as_tree($rows);
}

$countAll = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = ? AND status <> 'trash'", [$type]);
$countPub = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = ? AND status = 'published'", [$type]);
$countTrash = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = ? AND status = 'trash'", [$type]);
$homeId = (int) setting('home_page', '0');
$authors = [];
foreach (q_all('SELECT id, username, display_name FROM {users}') as $a) {
    $authors[(int) $a['id']] = user_name($a);
}
$navKey = ['post' => 'posts', 'section' => 'sections'][$type] ?? 'pages';
$actions = '';
if ($type === 'post' && user_can('edit_content')) {
    $actions .= '<a class="btn btn-secondary" href="' . e(admin_url('terms')) . '">' . admin_icon('tag') . ' Kategorien & Schlagwörter</a> ';
}
$actions .= '<a class="btn btn-primary" href="' . e(admin_url('edit', ['type' => $type])) . '">+ ' . e($T['new']) . '</a>';

admin_header($T['label'], $navKey, ['actions' => $actions]);
?>
<?php if ($type === 'section'): ?>
  <p class="muted intro-text">Abschnitte sind Inhaltsblöcke, die du einmal anlegst und auf beliebig vielen Seiten einbaust – zum Beispiel Öffnungszeiten, ein Kontaktkasten oder ein Aufruf zum Handeln. Änderst du den Abschnitt, ändert er sich überall. Einbauen: im Editor den Block <strong>„Gespeicherter Abschnitt“</strong> wählen. Oder bei einem Block im Editor auf <strong>„Als Abschnitt speichern“</strong> klicken.</p>
<?php endif; ?>
<div class="toolbar">
  <nav class="tabs">
    <a href="<?= e($listUrl) ?>" class="<?= $status === '' ? 'is-active' : '' ?>">Alle <span><?= $countAll ?></span></a>
    <?php if ($type !== 'section'): ?>
      <a href="<?= e($listUrl . '&status=published') ?>" class="<?= $status === 'published' ? 'is-active' : '' ?>">Veröffentlicht <span><?= $countPub ?></span></a>
      <a href="<?= e($listUrl . '&status=draft') ?>" class="<?= $status === 'draft' ? 'is-active' : '' ?>">Entwürfe <span><?= $countAll - $countPub ?></span></a>
    <?php endif; ?>
    <?php if ($countTrash || $status === 'trash'): ?>
      <a href="<?= e($listUrl . '&status=trash') ?>" class="<?= $status === 'trash' ? 'is-active' : '' ?>"><?= admin_icon('trash') ?> Papierkorb <span><?= $countTrash ?></span></a>
    <?php endif; ?>
  </nav>
  <form method="get" class="search">
    <input type="hidden" name="p" value="content"><input type="hidden" name="type" value="<?= e($type) ?>">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e($T['label']) ?> durchsuchen …">
  </form>
</div>

<?php if ($status === 'trash' && $rows): ?>
  <div class="notice notice-info trash-info">
    <span>Einträge im Papierkorb werden nach 30 Tagen automatisch endgültig gelöscht.</span>
    <form method="post" data-confirm="Alle <?= $countTrash ?> Einträge im Papierkorb endgültig löschen? Das kann nicht rückgängig gemacht werden.">
      <?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="empty_trash">Papierkorb leeren</button>
    </form>
  </div>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="card empty">
    <div class="empty-icon"><?= admin_icon($status === 'trash' ? 'trash' : ['post' => 'post', 'section' => 'section'][$type] ?? 'page') ?></div>
    <?php if ($status === 'trash'): ?>
      <h2>Der Papierkorb ist leer</h2>
      <p class="muted">Gelöschte <?= e($T['label']) ?> landen erst hier und können 30 Tage lang wiederhergestellt werden.</p>
    <?php else: ?>
      <h2><?= $search !== '' ? 'Nichts gefunden' : 'Noch keine ' . e($T['label']) ?></h2>
      <p class="muted"><?= $search !== '' ? 'Versuche einen anderen Suchbegriff.' : 'Lege jetzt los – es dauert nur einen Moment.' ?></p>
      <a class="btn btn-primary" href="<?= e(admin_url('edit', ['type' => $type])) ?>">+ <?= e($T['new']) ?></a>
    <?php endif; ?>
  </div>
<?php else:
    $bulkActions = $status === 'trash'
        ? ['restore' => 'Wiederherstellen', 'delete' => 'Endgültig löschen']
        : ($type === 'section' ? ['trash' => 'In den Papierkorb'] : ['publish' => 'Veröffentlichen', 'draft' => 'Zum Entwurf machen (nicht sichtbar)', 'trash' => 'In den Papierkorb']);
    ?>
  <form method="post" id="bulk" class="bulk-bar" data-bulk>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bulk">
    <span class="bulk-count" aria-live="polite">Nichts ausgewählt</span>
    <select name="bulk_action" aria-label="Aktion für die ausgewählten Einträge">
      <option value="">Aktion wählen …</option>
      <?php foreach ($bulkActions as $k => $label): ?>
        <option value="<?= e($k) ?>"><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-secondary btn-sm">Anwenden</button>
  </form>
  <div class="card table-card">
    <table class="table">
      <thead><tr>
        <th class="col-check"><input type="checkbox" data-bulk-all aria-label="Alle auswählen" title="Alle auswählen"></th>
        <th>Titel</th>
        <?php if ($type !== 'section'): ?><th class="hide-sm">Autor</th><?php endif; ?>
        <th class="hide-sm"><?= $status === 'trash' ? 'Gelöscht' : ($type === 'post' ? 'Datum' : 'Geändert') ?></th>
        <?php if ($type !== 'section' || $status === 'trash'): ?><th>Status</th><?php endif; ?>
        <th class="col-actions"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $title = $r['title'] !== '' ? $r['title'] : '(ohne Titel)';
          $depth = (int) ($r['depth'] ?? 0);
          ?>
        <tr>
          <td class="col-check"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" form="bulk" aria-label="„<?= e($title) ?>“ auswählen"></td>
          <td>
            <?php if ($status === 'trash'): ?>
              <span class="row-title"><?= e($title) ?></span>
            <?php else: ?>
              <a class="row-title" href="<?= e(admin_url('edit', ['id' => $r['id']])) ?>"><?= $depth ? '<span class="tree-indent" style="--depth:' . $depth . '" aria-hidden="true">' . str_repeat('— ', $depth) . '</span>' : '' ?><?= e($title) ?></a>
            <?php endif; ?>
            <?php if ($type === 'page' && (int) $r['id'] === $homeId): ?><span class="badge badge-home">Startseite</span><?php endif; ?>
            <div class="row-sub">
              <?php if ($type === 'section'):
                  $uses = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE status <> 'trash' AND (content LIKE ? OR content LIKE ?)", ['%"section":"' . (int) $r['id'] . '"%', '%"section":' . (int) $r['id'] . '}%']);
                  echo $uses ? 'Eingebaut auf ' . $uses . ($uses === 1 ? ' Seite' : ' Seiten') : 'Noch nirgends eingebaut';
              else: ?>
                <?= e(post_url($r)) ?>
                <?php if ($type === 'post' && ($cats = post_terms((int) $r['id'], 'category'))): ?> · <?= e(implode(', ', array_column($cats, 'name'))) ?><?php endif; ?>
              <?php endif; ?>
            </div>
          </td>
          <?php if ($type !== 'section'): ?><td class="hide-sm"><?= e($authors[(int) $r['author_id']] ?? '–') ?></td><?php endif; ?>
          <td class="hide-sm nowrap"><?= e(format_date($status === 'trash' ? $r['updated_at'] : ($type === 'post' ? ($r['published_at'] ?: $r['created_at']) : $r['updated_at']))) ?></td>
          <?php if ($type !== 'section' || $status === 'trash'): ?><td><?= status_badge($r) ?></td><?php endif; ?>
          <td class="col-actions">
            <div class="row-actions">
              <?php if ($status === 'trash'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-secondary" name="action" value="restore">Wiederherstellen</button></form>
                <form method="post" data-confirm="„<?= e($r['title']) ?>“ endgültig löschen? Das kann nicht rückgängig gemacht werden."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Endgültig löschen</button></form>
              <?php else: ?>
                <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('edit', ['id' => $r['id']])) ?>">Bearbeiten</a>
                <?php if ($type !== 'section'): ?>
                  <a class="btn btn-sm btn-ghost" href="<?= e(post_url($r) . (post_is_public($r) ? '' : (strpos(post_url($r), '?') === false ? '?' : '&') . 'vorschau=1')) ?>" target="_blank" rel="noopener" title="Ansehen"><?= admin_icon('external') ?></a>
                <?php endif; ?>
                <details class="dropdown">
                  <summary class="btn btn-sm btn-ghost" title="Mehr">⋯</summary>
                  <div class="dropdown-menu">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button name="action" value="duplicate">Duplizieren</button></form>
                    <?php if ($type !== 'section' && user_can('edit_content')): ?>
                      <a href="<?= e(admin_url('revisions', ['id' => $r['id']])) ?>">Versionen</a>
                    <?php endif; ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button name="action" value="trash" class="danger">In den Papierkorb</button></form>
                  </div>
                </details>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="pager">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a href="<?= e(admin_url('content', array_filter(['type' => $type, 'status' => $status, 'q' => $search, 'pg' => $i]))) ?>" class="<?= $i === $pg ? 'is-active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<?php
admin_footer();
