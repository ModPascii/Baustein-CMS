<?php
/**
 * Kategorien und Schlagwörter für Beiträge verwalten
 */
defined('CMS') or exit;
require_cap('edit_content');

$taxes = taxonomies();
$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $tax = (string) ($_POST['taxonomy'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete' && ($t = get_term($id))) {
        delete_term($id);
        flash('success', $taxes[$t['taxonomy']]['singular'] . ' „' . $t['name'] . '“ gelöscht. Die Beiträge bleiben erhalten.');
        redirect(admin_url('terms'));
    }
    if ($action === 'save' && isset($taxes[$tax])) {
        $name = mb_safe_substr(trim((string) ($_POST['name'] ?? '')), 100);
        $slugIn = trim((string) ($_POST['slug'] ?? ''));
        $desc = mb_safe_substr(trim((string) ($_POST['description'] ?? '')), 1000);
        if ($name === '') {
            $errors[$tax] = 'Bitte gib einen Namen ein.';
        } else {
            $dupe = q_val('SELECT id FROM {terms} WHERE taxonomy = ? AND LOWER(name) = LOWER(?) AND id <> ?', [$tax, $name, $id]);
            if ($dupe) {
                $errors[$tax] = 'Diesen Namen gibt es schon.';
            }
        }
        if (empty($errors[$tax])) {
            $slug = unique_term_slug($tax, $slugIn !== '' ? $slugIn : $name, $id);
            if ($id && ($t = get_term($id)) && $t['taxonomy'] === $tax) {
                $oldUrl = 'blog/' . $taxes[$tax]['route'] . '/' . $t['slug'];
                db_update('terms', ['name' => $name, 'slug' => $slug, 'description' => $desc], 'id = ?', [$id]);
                if ($t['slug'] !== $slug) {
                    add_redirect($oldUrl, '/blog/' . $taxes[$tax]['route'] . '/' . $slug, true);
                }
                flash('success', $taxes[$tax]['singular'] . ' gespeichert.');
            } else {
                db_insert('terms', ['taxonomy' => $tax, 'name' => $name, 'slug' => $slug, 'description' => $desc]);
                flash('success', $taxes[$tax]['singular'] . ' „' . $name . '“ angelegt.');
            }
            redirect(admin_url('terms'));
        }
        $editId = $id;
    }
}

$editTerm = $editId ? get_term($editId) : null;

admin_header('Kategorien & Schlagwörter', 'posts', [
    'actions' => '<a class="btn btn-secondary" href="' . e(admin_url('content', ['type' => 'post'])) . '">← Beiträge</a>',
]);
?>
<p class="muted intro-text">Mit <strong>Kategorien</strong> ordnest du Beiträge in feste Rubriken (z. B. „Neuigkeiten“, „Rezepte“). <strong>Schlagwörter</strong> sind freie Stichwörter. Beides erscheint im Beitrag als Link, und Besucher sehen unter <code>/blog/kategorie/…</code> bzw. <code>/blog/schlagwort/…</code> alle passenden Beiträge.</p>
<div class="terms-grid">
<?php foreach ($taxes as $tax => $info):
    $terms = get_terms_with_counts($tax);
    $editing = $editTerm && $editTerm['taxonomy'] === $tax ? $editTerm : null;
    $f = $editing ?: ['id' => 0, 'name' => '', 'slug' => '', 'description' => ''];
    if (is_post() && ($_POST['taxonomy'] ?? '') === $tax) {
        $f = ['id' => (int) ($_POST['id'] ?? 0), 'name' => (string) ($_POST['name'] ?? ''), 'slug' => (string) ($_POST['slug'] ?? ''), 'description' => (string) ($_POST['description'] ?? '')];
    }
    ?>
  <section class="card">
    <h2 class="card-title"><?= admin_icon('tag') ?> <?= e($info['label']) ?></h2>
    <form method="post" class="term-form" id="form-<?= e($tax) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="taxonomy" value="<?= e($tax) ?>">
      <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
      <?php if (!empty($errors[$tax])): ?><div class="notice notice-error"><?= e($errors[$tax]) ?></div><?php endif; ?>
      <div class="form-row">
        <div class="field"><label for="name-<?= e($tax) ?>"><?= $f['id'] ? 'Name' : e($info['new']) ?></label>
          <input type="text" id="name-<?= e($tax) ?>" name="name" value="<?= e($f['name']) ?>" maxlength="100" required<?= $editing ? ' autofocus' : '' ?>></div>
        <?php if ($f['id']): ?>
          <div class="field"><label for="slug-<?= e($tax) ?>">URL-Name</label><input type="text" id="slug-<?= e($tax) ?>" name="slug" value="<?= e($f['slug']) ?>"></div>
        <?php endif; ?>
      </div>
      <?php if ($tax === 'category'): ?>
        <div class="field"><label for="desc-<?= e($tax) ?>">Beschreibung <span class="muted">(optional, erscheint über der Beitragsliste)</span></label>
          <textarea id="desc-<?= e($tax) ?>" name="description" rows="2"><?= e($f['description']) ?></textarea></div>
      <?php endif; ?>
      <div class="form-actions">
        <button class="btn btn-primary btn-sm" name="action" value="save"><?= $f['id'] ? 'Speichern' : '+ Hinzufügen' ?></button>
        <?php if ($f['id']): ?><a class="btn btn-ghost btn-sm" href="<?= e(admin_url('terms')) ?>">Abbrechen</a><?php endif; ?>
      </div>
    </form>

    <?php if (!$terms): ?>
      <p class="muted small">Noch keine <?= e($info['label']) ?>. Du kannst sie auch direkt beim Bearbeiten eines Beitrags anlegen.</p>
    <?php else: ?>
      <table class="table term-table">
        <thead><tr><th>Name</th><th class="num">Beiträge</th><th class="col-actions"></th></tr></thead>
        <tbody>
        <?php foreach ($terms as $t): ?>
          <tr<?= $editing && (int) $editing['id'] === (int) $t['id'] ? ' class="is-editing"' : '' ?>>
            <td><a class="row-title" href="<?= e(admin_url('terms', ['edit' => $t['id']])) ?>#form-<?= e($tax) ?>"><?= e($t['name']) ?></a>
              <div class="row-sub"><a href="<?= e(term_url($t)) ?>" target="_blank" rel="noopener"><?= e('/blog/' . $info['route'] . '/' . $t['slug']) ?></a></div></td>
            <td class="num"><?= (int) $t['cnt'] ?></td>
            <td class="col-actions"><div class="row-actions">
              <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('terms', ['edit' => $t['id']])) ?>#form-<?= e($tax) ?>">Bearbeiten</a>
              <form method="post" data-confirm="„<?= e($t['name']) ?>“ löschen? Die Beiträge selbst bleiben erhalten."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>
<?php
admin_footer();
