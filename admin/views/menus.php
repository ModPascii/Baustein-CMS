<?php
/**
 * Menüs verwalten
 */
defined('CMS') or exit;
require_cap('manage_menus');

$locations = menu_locations();
$menu = (string) ($_GET['menu'] ?? 'main');
if (!isset($locations[$menu])) {
    $menu = array_key_first($locations);
}
$self = admin_url('menus', ['menu' => $menu]);

function menu_renumber(string $menu): void
{
    $i = 0;
    foreach (q_all('SELECT id FROM {menu_items} WHERE menu = ? ORDER BY sort_order, id', [$menu]) as $r) {
        q('UPDATE {menu_items} SET sort_order = ? WHERE id = ?', [$i++, $r['id']]);
    }
}

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $max = (int) q_val('SELECT COALESCE(MAX(sort_order), -1) FROM {menu_items} WHERE menu = ?', [$menu]);

    // Geänderte Beschriftungen immer mitspeichern (auch beim Verschieben)
    foreach ((array) ($_POST['items'] ?? []) as $iid => $it) {
        $upd = [
            'label' => trim((string) ($it['label'] ?? '')),
            'new_tab' => !empty($it['new_tab']) ? 1 : 0,
        ];
        if (isset($it['url'])) {
            $upd['url'] = trim((string) $it['url']);
        }
        db_update('menu_items', $upd, 'id = ? AND menu = ?', [(int) $iid, $menu]);
    }

    if ($action === 'add_pages') {
        $ids = array_map('intval', (array) ($_POST['pages'] ?? []));
        foreach ($ids as $pid) {
            if ($pid > 0 && get_post_by_id($pid)) {
                db_insert('menu_items', ['menu' => $menu, 'label' => '', 'url' => '', 'post_id' => $pid, 'new_tab' => 0, 'sort_order' => ++$max]);
            }
        }
        flash('success', count($ids) === 1 ? 'Menüpunkt hinzugefügt.' : count($ids) . ' Menüpunkte hinzugefügt.');
    } elseif ($action === 'add_link') {
        $label = trim((string) ($_POST['label'] ?? ''));
        $href = trim((string) ($_POST['url'] ?? ''));
        if ($label === '' || $href === '') {
            flash('error', 'Bitte Beschriftung und Link angeben.');
        } else {
            db_insert('menu_items', ['menu' => $menu, 'label' => $label, 'url' => $href, 'post_id' => null,
                'new_tab' => isset($_POST['new_tab']) ? 1 : 0, 'sort_order' => ++$max]);
            flash('success', 'Link hinzugefügt.');
        }
    } elseif ($action === 'save') {
        flash('success', 'Menü gespeichert.');
    } elseif (in_array($action, ['up', 'down', 'delete'], true)) {
        $iid = (int) ($_POST['item'] ?? 0);
        if ($action === 'delete') {
            q('DELETE FROM {menu_items} WHERE id = ? AND menu = ?', [$iid, $menu]);
        } else {
            menu_renumber($menu);
            $rows = q_all('SELECT id, sort_order FROM {menu_items} WHERE menu = ? ORDER BY sort_order, id', [$menu]);
            foreach ($rows as $i => $r) {
                if ((int) $r['id'] === $iid) {
                    $j = $action === 'up' ? $i - 1 : $i + 1;
                    if (isset($rows[$j])) {
                        q('UPDATE {menu_items} SET sort_order = ? WHERE id = ?', [$rows[$j]['sort_order'], $r['id']]);
                        q('UPDATE {menu_items} SET sort_order = ? WHERE id = ?', [$r['sort_order'], $rows[$j]['id']]);
                    }
                    break;
                }
            }
        }
    }
    redirect($self);
}

$items = q_all('SELECT * FROM {menu_items} WHERE menu = ? ORDER BY sort_order, id', [$menu]);
$allPosts = q_all("SELECT id, type, title, status, parent_id FROM {posts} WHERE type IN ('page', 'post') ORDER BY type, title");
$byId = [];
foreach ($allPosts as $ap) {
    $byId[(int) $ap['id']] = $ap;
}
// Zur Auswahl: Seiten als Baum, danach Beiträge (ohne Papierkorb)
$live = array_filter($allPosts, fn ($ap) => $ap['status'] !== 'trash');
$allPosts = array_merge(
    pages_as_tree(array_values(array_filter($live, fn ($ap) => $ap['type'] === 'page'))),
    array_values(array_filter($live, fn ($ap) => $ap['type'] === 'post'))
);

admin_header('Menüs', 'menus');
?>
<nav class="tabs tabs-lg">
  <?php foreach ($locations as $key => $label): ?>
    <a href="<?= e(admin_url('menus', ['menu' => $key])) ?>" class="<?= $key === $menu ? 'is-active' : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<div class="grid-menu">
  <div>
    <section class="card">
      <h2 class="card-title">Seiten hinzufügen</h2>
      <form method="post">
        <?= csrf_field() ?>
        <div class="checklist">
          <?php foreach ($allPosts as $ap): ?>
            <label class="check"><input type="checkbox" name="pages[]" value="<?= (int) $ap['id'] ?>">
              <span><?= !empty($ap['depth']) ? '<span class="tree-indent" aria-hidden="true">' . str_repeat('— ', (int) $ap['depth']) . '</span>' : '' ?><?= e($ap['title']) ?> <small class="muted"><?= $ap['type'] === 'post' ? 'Beitrag' : '' ?><?= $ap['status'] !== 'published' ? ' (Entwurf)' : '' ?></small></span></label>
          <?php endforeach; ?>
        </div>
        <button class="btn btn-secondary btn-sm" name="action" value="add_pages">Zum Menü hinzufügen</button>
      </form>
    </section>
    <section class="card">
      <h2 class="card-title">Eigener Link</h2>
      <form method="post">
        <?= csrf_field() ?>
        <div class="field"><label>Beschriftung</label><input type="text" name="label" placeholder="z. B. Blog"></div>
        <div class="field"><label>Link</label><input type="text" name="url" placeholder="/blog oder https://…"></div>
        <label class="check"><input type="checkbox" name="new_tab" value="1"> In neuem Tab öffnen</label>
        <button class="btn btn-secondary btn-sm" name="action" value="add_link">Hinzufügen</button>
      </form>
      <p class="muted small">Tipp: Interne Adressen mit „/“ beginnen, z. B. <code>/blog</code> oder <code>/suche</code>.</p>
    </section>
  </div>

  <section class="card">
    <h2 class="card-title"><?= e($locations[$menu]) ?></h2>
    <?php if (!$items): ?>
      <p class="muted">Dieses Menü ist noch leer. Füge links Seiten oder Links hinzu.</p>
    <?php else: ?>
      <form method="post" id="menu-form">
        <?= csrf_field() ?>
        <ul class="menu-items">
        <?php foreach ($items as $i => $it):
            $linked = $it['post_id'] ? ($byId[(int) $it['post_id']] ?? null) : null; ?>
          <li class="menu-item">
            <div class="mi-order">
              <button type="submit" name="action" value="up" formaction="" onclick="this.form.item.value=<?= (int) $it['id'] ?>" class="icon-btn" <?= $i === 0 ? 'disabled' : '' ?> title="Nach oben">↑</button>
              <button type="submit" name="action" value="down" onclick="this.form.item.value=<?= (int) $it['id'] ?>" class="icon-btn" <?= $i === count($items) - 1 ? 'disabled' : '' ?> title="Nach unten">↓</button>
            </div>
            <div class="mi-fields">
              <input type="text" name="items[<?= (int) $it['id'] ?>][label]" value="<?= e($it['label']) ?>" placeholder="<?= e($linked['title'] ?? 'Beschriftung') ?>" aria-label="Beschriftung">
              <?php if ($it['post_id']): ?>
                <span class="mi-target"><?= $linked ? '→ ' . e($linked['title']) . ($linked['status'] !== 'published' ? ' <em>(Entwurf – wird nicht angezeigt)</em>' : '') : '<em>Seite gelöscht</em>' ?></span>
              <?php else: ?>
                <input type="text" name="items[<?= (int) $it['id'] ?>][url]" value="<?= e($it['url']) ?>" aria-label="Link">
              <?php endif; ?>
              <label class="check small"><input type="checkbox" name="items[<?= (int) $it['id'] ?>][new_tab]" value="1"<?= $it['new_tab'] ? ' checked' : '' ?>> Neuer Tab</label>
            </div>
            <button type="submit" name="action" value="delete" onclick="this.form.item.value=<?= (int) $it['id'] ?>" class="icon-btn danger" title="Entfernen">✕</button>
          </li>
        <?php endforeach; ?>
        </ul>
        <input type="hidden" name="item" value="">
        <button class="btn btn-primary" name="action" value="save">Menü speichern</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php
admin_footer();
