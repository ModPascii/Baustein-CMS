<?php
/**
 * Seite, Beitrag oder Abschnitt bearbeiten (Block-Editor)
 */
defined('CMS') or exit;
require_cap('edit_content');
require_once CMS_ROOT . '/core/presence.php';

$id = (int) ($_GET['id'] ?? 0);
$post = $id ? get_post_by_id($id) : null;
if ($id && !$post) {
    flash('error', 'Dieser Eintrag existiert nicht (mehr).');
    redirect(admin_url());
}
if ($post && $post['status'] === 'trash') {
    flash('error', '„' . $post['title'] . '“ liegt im Papierkorb. Stelle es zuerst wieder her, um es zu bearbeiten.');
    redirect(admin_url('content', ['type' => $post['type'], 'status' => 'trash']));
}
$types = post_types();
$type = $post['type'] ?? (string) ($_GET['type'] ?? 'page');
if (!isset($types[$type])) {
    $type = 'page';
}
$T = $types[$type];
$isSection = $type === 'section';
$isAdmin = user_can('unfiltered_html');

/** Erlaubte übergeordnete Seite prüfen (nicht sie selbst, keine eigene Unterseite) */
$validParent = function (int $parent) use ($id, $type): ?int {
    if ($type !== 'page' || $parent <= 0 || $parent === $id) {
        return null;
    }
    $map = page_map();
    if (!isset($map[$parent]) || $map[$parent]['status'] === 'trash') {
        return null;
    }
    if ($id && in_array($parent, page_descendant_ids($id), true)) {
        return null;
    }
    return $parent;
};

/* Speichern ------------------------------------------------------------------------ */
if (is_post()) {
    csrf_check();
    $title = trim((string) ($_POST['title'] ?? ''));
    $decoded = json_decode((string) ($_POST['content'] ?? '[]'), true);
    $blocks = normalize_blocks(is_array($decoded) ? $decoded : []);
    if (!$isAdmin) {
        $blocks = keep_html_blocks($blocks, existing_html_blocks($post));
    }
    $status = $isSection || ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
    $slugIn = $isSection ? '' : trim((string) ($_POST['slug'] ?? ''));
    $slug = unique_slug($type, $slugIn !== '' ? $slugIn : ($title !== '' ? $title : 'ohne-titel'), $id);

    $pubIn = $isSection ? '' : trim((string) ($_POST['published_at'] ?? ''));
    $publishedAt = $post['published_at'] ?? null;
    if ($pubIn !== '' && ($ts = strtotime($pubIn))) {
        $publishedAt = date('Y-m-d H:i:s', $ts);
    } elseif ($status === 'published' && !$publishedAt) {
        $publishedAt = now();
    }

    $featured = trim((string) ($_POST['featured_image'] ?? ''));
    if ($featured !== '' && (strpos($featured, '..') !== false || !preg_match('~^(uploads/|https?://)~', $featured))) {
        $featured = '';
    }
    $templates = page_templates();
    $template = (string) ($_POST['template'] ?? 'default');
    if (!isset($templates[$template])) {
        $template = 'default';
    }

    $data = [
        'type' => $type,
        'title' => mb_safe_substr($title, 255),
        'slug' => $slug,
        'content' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'excerpt' => trim((string) ($_POST['excerpt'] ?? '')),
        'meta_description' => mb_safe_substr(trim((string) ($_POST['meta_description'] ?? '')), 500),
        'featured_image' => $isSection ? '' : $featured,
        'template' => $template,
        'status' => $status,
        'published_at' => $publishedAt,
        'parent_id' => $validParent((int) ($_POST['parent_id'] ?? 0)),
        'updated_at' => now(),
    ];
    $data = apply_filters('save_post_data', $data, $post);

    // Alte Adressen merken (auch die der Unterseiten), um Weiterleitungen anzulegen
    $oldRoutes = [];
    if ($post && post_is_public($post)) {
        $oldRoutes[$id] = public_route_of($post);
        if ($type === 'page') {
            foreach (page_descendant_ids($id) as $cid) {
                $child = get_post_by_id($cid);
                if ($child && post_is_public($child)) {
                    $oldRoutes[$cid] = public_route_of($child);
                }
            }
        }
    }

    // Hat inzwischen jemand anderes gespeichert? Dann nach dem Speichern darauf hinweisen.
    [$what, $it] = ['post' => ['diesen Beitrag', 'ihn'], 'section' => ['diesen Abschnitt', 'ihn']][$type] ?? ['diese Seite', 'sie'];
    $conflict = '';
    $loadedAt = (string) ($_POST['loaded_at'] ?? '');
    if ($post && $loadedAt !== '' && (string) $post['updated_at'] !== $loadedAt) {
        $by = presence_last_editor($id);
        if (!$by || $type === 'section') {
            $conflict = 'Jemand hat ' . $what . ' gespeichert, während du ' . $it . ' bearbeitet hast. Deine Fassung ist jetzt die aktuelle.';
        } else $conflict = $by['id'] !== (int) current_user()['id']
            ? $by['name'] . ' hatte ' . $what . ' gespeichert, während du ' . $it . ' bearbeitet hast. Deine Fassung ist jetzt die aktuelle. Die Fassung von ' . $by['name'] . ' findest du unter „Versionen“.'
            : 'Du hattest ' . $what . ' in einem anderen Fenster gespeichert, während du ' . $it . ' hier bearbeitet hast. Diese Fassung ist jetzt die aktuelle. Die andere findest du unter „Versionen“.';
    }

    if ($post) {
        // Vor der ersten Änderung den ursprünglichen Stand als Version sichern
        if (!$isSection && count_revisions($id) === 0) {
            save_revision($id);
        }
        db_update('posts', $data, 'id = ?', [$id]);
    } else {
        $data['author_id'] = current_user()['id'];
        $data['created_at'] = now();
        $id = db_insert('posts', $data);
    }
    if ($type === 'page' && user_can('manage_settings') && isset($_POST['home_present'])) {
        $isHome = isset($_POST['is_home']);
        if ($isHome) {
            set_setting('home_page', (string) $id);
        } elseif ((int) setting('home_page', '0') === $id) {
            set_setting('home_page', '0');
        }
    }

    // Kategorien und Schlagwörter
    if ($type === 'post') {
        $catIds = array_map('intval', (array) ($_POST['cats'] ?? []));
        foreach (preg_split('/\s*,\s*/', (string) ($_POST['new_cats'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $name) {
            $catIds[] = ensure_term('category', $name);
        }
        set_post_terms($id, 'category', $catIds);
        $tagIds = [];
        foreach (preg_split('/\s*,\s*/', (string) ($_POST['tags'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $name) {
            $tagIds[] = ensure_term('tag', $name);
        }
        set_post_terms($id, 'tag', $tagIds);
    }

    // Adresse geändert? Dann automatisch weiterleiten, damit alte Links funktionieren
    page_map(true);
    $redirected = 0;
    foreach ($oldRoutes as $rid => $oldRoute) {
        $now = get_post_by_id($rid);
        if ($oldRoute === null || !$now || !post_is_public($now)) {
            continue;
        }
        $newRoute = public_route_of($now);
        if ($newRoute !== null && $newRoute !== $oldRoute && add_redirect($oldRoute, '/' . $newRoute, true)) {
            $redirected++;
        }
    }

    if (!$isSection) {
        save_revision($id);
    }
    do_action('post_saved', $id, $data);

    if ($isSection) {
        $msg = 'Abschnitt gespeichert. Die Änderung gilt überall, wo er eingebaut ist.';
    } else {
        $msg = $status === 'published' ? $T['singular'] . ' gespeichert und veröffentlicht.' : 'Entwurf gespeichert.';
    }
    if ($slugIn !== '' && slugify($slugIn) !== $slug) {
        $msg .= ' Die Adresse war schon vergeben und wurde zu „' . $slug . '“ geändert.';
    }
    if ($redirected) {
        $msg .= ' Die alte Adresse leitet automatisch auf die neue weiter.';
    }
    flash('success', $msg);
    if ($conflict !== '') {
        flash('warning', $conflict);
    }
    redirect(admin_url('edit', ['id' => $id]));
}

/* Formular ------------------------------------------------------------------------- */
$isNew = !$post;
$p = $post ?: [
    'id' => 0, 'title' => '', 'slug' => '', 'content' => '[]', 'excerpt' => '', 'meta_description' => '',
    'featured_image' => '', 'template' => 'default', 'status' => 'draft',
    'published_at' => null, 'updated_at' => null, 'type' => $type, 'parent_id' => (int) ($_GET['parent'] ?? 0),
];
$blocks = post_blocks($p);
if ($isNew && $type === 'page') {
    $blocks = [];
}
$viewUrl = $post && !$isSection ? post_url($post) : '';
$isHome = $post && (int) setting('home_page', '0') === (int) $post['id'];
$revCount = $post && !$isSection ? count_revisions((int) $post['id']) : 0;

// Links für die Link-Auswahl im Editor
$links = [['/', 'Startseite']];
foreach (q_all("SELECT id, type, title, slug, parent_id FROM {posts} WHERE status = 'published' AND type IN ('page', 'post') ORDER BY type, title") as $l) {
    $links[] = [$l['type'] === 'post' ? '/blog/' . $l['slug'] : '/' . page_path($l), ($l['type'] === 'post' ? 'Beitrag: ' : 'Seite: ') . $l['title']];
}
$links[] = ['/blog', 'Blog-Übersicht'];

// Übergeordnete Seiten zur Auswahl
$parentOptions = [];
$parentPath = '';
if ($type === 'page') {
    $exclude = $post ? array_merge([(int) $post['id']], page_descendant_ids((int) $post['id'])) : [];
    $allPages = q_all("SELECT id, title, slug, parent_id, status FROM {posts} WHERE type = 'page' AND status <> 'trash' ORDER BY title");
    foreach (pages_as_tree($allPages) as $pgRow) {
        if (!in_array((int) $pgRow['id'], $exclude, true)) {
            $parentOptions[] = $pgRow;
        }
        if ((int) $pgRow['id'] === (int) $p['parent_id']) {
            $parentPath = page_path($pgRow) . '/';
        }
    }
}

// Wer hat diese Seite sonst noch offen? (Hinweis oben, wird alle 30 Sekunden aktualisiert)
$presenceToken = bin2hex(random_bytes(8));
$presenceMsg = '';
if ($post) {
    $uid = (int) current_user()['id'];
    presence_ping((int) $post['id'], $uid, $presenceToken);
    $presenceMsg = presence_message(presence_others((int) $post['id'], $uid, $presenceToken),
        ['post' => 'diesen Beitrag', 'section' => 'diesen Abschnitt'][$type] ?? 'diese Seite');
}

$editorCfg = [
    'blockTypes' => block_types_for_editor(),
    'categories' => block_categories(),
    'content' => $blocks,
    'links' => $links,
    'previewUrl' => admin_url('preview'),
    'sectionApi' => admin_url('sections'),
    'postId' => (int) $p['id'],
    'type' => $type,
    'isAdmin' => $isAdmin,
    'presence' => $post ? [
        'url' => admin_url('presence'),
        'token' => $presenceToken,
        'loaded' => (string) $post['updated_at'],
        'interval' => PRESENCE_INTERVAL,
    ] : null,
];

$GLOBALS['ADMIN_SCRIPTS'][] = base_path() . '/admin/assets/editor.js?v=' . CMS_VERSION . '-' . @filemtime(__DIR__ . '/../assets/editor.js');
$GLOBALS['ADMIN_SCRIPTS'][] = base_path() . '/admin/assets/editor-hints.js?v=' . CMS_VERSION . '-' . @filemtime(__DIR__ . '/../assets/editor-hints.js');

$hintsPanel = '<section class="panel" id="hints-panel"><h3>Hinweise <span class="hint-count" id="editor-hints-count" hidden></span></h3>'
    . '<div id="editor-hints" aria-live="polite"></div>'
    . '<small class="muted">Nur Tipps. Speichern geht trotzdem.</small></section>';

$navKey = ['post' => 'posts', 'section' => 'sections'][$type] ?? 'pages';
admin_header($isNew ? $T['new'] : $T['singular'] . ' bearbeiten', $navKey, ['body_class' => 'is-editor']);
?>
<form method="post" id="edit-form" class="editor-layout" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="content" id="content-input" value="">
  <?php if ($post): ?><input type="hidden" name="loaded_at" value="<?= e((string) $post['updated_at']) ?>"><?php endif; ?>

  <div class="editor-main">
    <div class="editor-head">
      <a class="btn btn-ghost btn-sm" href="<?= e(admin_url('content', ['type' => $type])) ?>">← <?= e($T['label']) ?></a>
      <div class="editor-head-actions">
        <button type="button" class="btn btn-secondary btn-sm" id="preview-toggle" aria-pressed="false">Vorschau</button>
        <?php if ($viewUrl): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($viewUrl . (post_is_public($post) ? '' : (strpos($viewUrl, '?') === false ? '?' : '&') . 'vorschau=1')) ?>" target="_blank" rel="noopener">Ansehen ↗</a>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-sm" id="save-btn">Speichern</button>
      </div>
    </div>
    <div class="notice notice-warning presence-note" id="presence-note" role="status"<?= $presenceMsg === '' ? ' hidden' : '' ?>>
      <span class="presence-icon" aria-hidden="true">👤</span> <span class="presence-text"><?= e($presenceMsg) ?></span>
    </div>
    <div class="notice notice-warning presence-note" id="presence-changed" role="status" hidden>
      <span class="presence-icon" aria-hidden="true">⚠</span> <span class="presence-text"></span>
      <a class="btn btn-secondary btn-sm" href="<?= e($post ? admin_url('edit', ['id' => $post['id']]) : '#') ?>">Neu laden</a>
    </div>
    <input type="text" name="title" id="title-input" class="title-input" value="<?= e($p['title']) ?>" placeholder="<?= $isSection ? 'Name des Abschnitts (nur intern sichtbar)' : 'Titel eingeben' ?>" aria-label="Titel">
    <div id="bs-editor" class="bs-editor" aria-label="Inhalt"></div>
  </div>

  <aside class="editor-side" id="editor-side">
    <?php if ($isSection):
        $uses = $post ? q_all("SELECT id, type, title FROM {posts} WHERE status <> 'trash' AND id <> ? AND (content LIKE ? OR content LIKE ?) ORDER BY title", [(int) $post['id'], '%"section":"' . (int) $post['id'] . '"%', '%"section":' . (int) $post['id'] . '}%']) : []; ?>
      <section class="panel">
        <h3>Abschnitt</h3>
        <p class="muted small">Ein Abschnitt ist ein wiederverwendbarer Inhaltsblock. Baue ihn auf beliebigen Seiten mit dem Block <strong>„Gespeicherter Abschnitt“</strong> ein. Änderungen hier gelten überall.</p>
        <?php if ($uses): ?>
          <p class="small"><strong>Eingebaut auf:</strong></p>
          <ul class="plain-list small">
            <?php foreach ($uses as $u): ?><li><a href="<?= e(admin_url('edit', ['id' => $u['id']])) ?>"><?= e($u['title'] !== '' ? $u['title'] : '(ohne Titel)') ?></a></li><?php endforeach; ?>
          </ul>
        <?php elseif ($post): ?>
          <p class="muted small">Noch auf keiner Seite eingebaut.</p>
        <?php endif; ?>
        <input type="hidden" name="status" value="published">
        <input type="hidden" name="template" value="default">
        <input type="hidden" name="excerpt" value="">
        <button type="submit" class="btn btn-primary btn-block">Speichern</button>
        <p class="muted small kbd-hint">Tipp: <kbd>Strg</kbd> + <kbd>S</kbd> speichert.</p>
      </section>
      <?= $hintsPanel ?>
    <?php else: ?>
    <section class="panel">
      <h3>Veröffentlichen</h3>
      <div class="field">
        <label for="status">Status</label>
        <select name="status" id="status">
          <option value="draft"<?= $p['status'] !== 'published' ? ' selected' : '' ?>>Entwurf (nicht sichtbar)</option>
          <option value="published"<?= $p['status'] === 'published' ? ' selected' : '' ?>>Veröffentlicht</option>
        </select>
      </div>
      <div class="field">
        <label for="published_at">Veröffentlichungsdatum</label>
        <input type="datetime-local" name="published_at" id="published_at" value="<?= e($p['published_at'] ? date('Y-m-d\TH:i', strtotime($p['published_at'])) : '') ?>">
        <small>Leer = sofort. Ein Datum in der Zukunft plant die Veröffentlichung.</small>
      </div>
      <?php if ($post): ?>
        <p class="muted small">Zuletzt gespeichert: <?= e(format_date($p['updated_at'], true)) ?>
          <?php if ($revCount): ?> · <a href="<?= e(admin_url('revisions', ['id' => $post['id']])) ?>"><?= admin_icon('history') ?> Versionen (<?= $revCount ?>)</a><?php endif; ?></p>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary btn-block">Speichern</button>
      <p class="muted small kbd-hint">Tipp: <kbd>Strg</kbd> + <kbd>S</kbd> speichert.</p>
    </section>

    <?= $hintsPanel ?>

    <section class="panel">
      <h3>Adresse</h3>
      <?php if ($type === 'page'): ?>
        <div class="field">
          <label for="parent_id">Übergeordnete Seite</label>
          <select name="parent_id" id="parent_id">
            <option value="0" data-path="">– keine (Hauptseite) –</option>
            <?php foreach ($parentOptions as $po): ?>
              <option value="<?= (int) $po['id'] ?>" data-path="<?= e(page_path($po) . '/') ?>"<?= (int) $po['id'] === (int) $p['parent_id'] ? ' selected' : '' ?>><?= e(str_repeat('— ', (int) $po['depth']) . ($po['title'] !== '' ? $po['title'] : '(ohne Titel)')) ?></option>
            <?php endforeach; ?>
          </select>
          <small>Macht diese Seite zur Unterseite, z. B. /angebot/torten.</small>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="slug">URL-Name</label>
        <div class="slug-field"><span id="slug-prefix" title="<?= e($type === 'post' ? '/blog/' : '/' . $parentPath) ?>"><?= e($type === 'post' ? '/blog/' : '/' . $parentPath) ?></span><input type="text" name="slug" id="slug" value="<?= e($p['slug']) ?>" placeholder="wird aus dem Titel erzeugt"></div>
        <?php if ($post && $post['status'] === 'published'): ?><small>Änderst du die Adresse, leiten alte Links automatisch weiter.</small><?php endif; ?>
      </div>
      <?php if ($type === 'page' && user_can('manage_settings')): ?>
        <input type="hidden" name="home_present" value="1">
        <label class="check"><input type="checkbox" name="is_home" value="1"<?= $isHome ? ' checked' : '' ?>> Als Startseite verwenden</label>
      <?php endif; ?>
    </section>

    <?php if ($type === 'post'):
        $allCats = get_terms('category');
        $myCats = $post ? post_term_ids((int) $post['id'], 'category') : [];
        $myTags = $post ? array_column(post_terms((int) $post['id'], 'tag'), 'name') : [];
        ?>
    <section class="panel">
      <h3>Kategorien</h3>
      <?php if ($allCats): ?>
        <div class="check-list">
          <?php foreach ($allCats as $c): ?>
            <label class="check"><input type="checkbox" name="cats[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $myCats, true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="new_cats"><?= $allCats ? 'Neue Kategorie' : 'Kategorie' ?></label>
        <input type="text" name="new_cats" id="new_cats" placeholder="z. B. Neuigkeiten">
        <small>Mehrere mit Komma trennen. <a href="<?= e(admin_url('terms')) ?>">Alle verwalten</a></small>
      </div>
      <div class="field">
        <label for="tags">Schlagwörter</label>
        <input type="text" name="tags" id="tags" value="<?= e(implode(', ', $myTags)) ?>" placeholder="z. B. Rezept, Sommer" list="tag-list">
        <datalist id="tag-list"><?php foreach (get_terms('tag') as $tg): ?><option value="<?= e($tg['name']) ?>"><?php endforeach; ?></datalist>
        <small>Mit Komma trennen.</small>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($type === 'page'): ?>
    <section class="panel">
      <h3>Vorlage</h3>
      <div class="field">
        <select name="template" id="template">
          <?php foreach (page_templates() as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $p['template'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </section>
    <?php else: ?>
      <input type="hidden" name="template" value="default">
    <?php endif; ?>

    <section class="panel">
      <h3><?= $type === 'post' ? 'Beitragsbild' : 'Vorschaubild' ?></h3>
      <?= media_input('featured_image', (string) $p['featured_image'], 'image') ?>
      <small class="muted"><?= $type === 'post' ? 'Erscheint in der Blog-Übersicht und beim Teilen in sozialen Netzwerken.' : 'Wird beim Teilen in sozialen Netzwerken angezeigt.' ?></small>
    </section>

    <?php if ($type === 'post'): ?>
    <section class="panel">
      <h3>Auszug</h3>
      <textarea name="excerpt" rows="3" placeholder="Kurze Zusammenfassung (optional)"><?= e($p['excerpt']) ?></textarea>
    </section>
    <?php else: ?>
      <input type="hidden" name="excerpt" value="<?= e($p['excerpt']) ?>">
    <?php endif; ?>

    <section class="panel">
      <h3>Suchmaschinen</h3>
      <div class="field">
        <label for="meta_description">Beschreibung</label>
        <textarea name="meta_description" id="meta_description" rows="3" maxlength="300" placeholder="Wird bei Google unter dem Titel angezeigt"><?= e($p['meta_description']) ?></textarea>
        <small><span id="meta-count"><?= function_exists('mb_strlen') ? mb_strlen($p['meta_description']) : strlen($p['meta_description']) ?></span>/160 Zeichen empfohlen</small>
      </div>
    </section>
    <?php endif; ?>
  </aside>

  <aside class="preview-pane" id="preview-pane" hidden>
    <div class="preview-bar">
      <div class="seg" role="group" aria-label="Gerät">
        <button type="button" data-device="desktop" class="is-active" title="Desktop">Desktop</button>
        <button type="button" data-device="tablet" title="Tablet">Tablet</button>
        <button type="button" data-device="mobile" title="Handy">Handy</button>
      </div>
      <span class="preview-status" id="preview-status"></span>
      <button type="button" class="btn btn-ghost btn-sm" id="preview-close">Schließen ✕</button>
    </div>
    <div class="preview-stage"><iframe id="preview-frame" title="Vorschau"></iframe></div>
  </aside>
</form>
<script>window.BS_EDITOR = <?= json_encode($editorCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php if ($type === 'page'): ?>
<script>
(function () {
  var sel = document.getElementById('parent_id'), pre = document.getElementById('slug-prefix');
  if (sel && pre) sel.addEventListener('change', function () { pre.textContent = pre.title = '/' + (sel.options[sel.selectedIndex].getAttribute('data-path') || ''); });
})();
</script>
<?php endif; ?>
<?php
admin_footer();
