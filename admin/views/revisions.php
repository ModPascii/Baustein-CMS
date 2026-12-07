<?php
/**
 * Versionsverlauf einer Seite oder eines Beitrags: ansehen, vergleichen, wiederherstellen
 */
defined('CMS') or exit;
require_cap('edit_content');

$postId = (int) ($_GET['id'] ?? 0);
$post = $postId ? get_post_by_id($postId) : null;
if (!$post || $post['type'] === 'section') {
    flash('error', 'Dieser Eintrag existiert nicht (mehr).');
    redirect(admin_url());
}

if (is_post()) {
    csrf_check();
    $rev = get_revision((int) ($_POST['rev'] ?? 0));
    if ($rev && (int) $rev['post_id'] === $postId && $post['status'] !== 'trash') {
        restore_revision($rev);
        flash('success', 'Die Version vom ' . format_date($rev['created_at'], true) . ' wurde wiederhergestellt. Der vorherige Stand bleibt im Verlauf erhalten.');
        redirect(admin_url('edit', ['id' => $postId]));
    }
    flash('error', 'Diese Version konnte nicht wiederhergestellt werden.');
    redirect(admin_url('revisions', ['id' => $postId]));
}

$revs = get_revisions($postId);
$current = array_intersect_key($post, array_flip(revision_fields()));
$isCurrent = function (array $r) use ($current): bool {
    $f = json_decode((string) $r['data'], true) ?: [];
    return ($f['title'] ?? null) === $current['title'] && ($f['content'] ?? null) === $current['content']
        && ($f['slug'] ?? null) === $current['slug'];
};
$selId = (int) ($_GET['rev'] ?? 0);
if (!$selId && $revs) {
    // Standard: die neueste Version, die sich vom aktuellen Stand unterscheidet
    foreach ($revs as $r) {
        if (!$isCurrent($r)) {
            $selId = (int) $r['id'];
            break;
        }
    }
    $selId = $selId ?: (int) $revs[0]['id'];
}
$sel = $selId ? get_revision($selId) : null;
if ($sel && (int) $sel['post_id'] !== $postId) {
    $sel = null;
}
$view = ($_GET['view'] ?? '') === 'preview' ? 'preview' : 'diff';
$T = post_types()[$post['type']] ?? ['label' => 'Inhalte', 'singular' => 'Eintrag'];

admin_header('Versionen: ' . ($post['title'] !== '' ? $post['title'] : '(ohne Titel)'), $post['type'] === 'post' ? 'posts' : 'pages', [
    'actions' => '<a class="btn btn-secondary" href="' . e(admin_url('edit', ['id' => $postId])) . '">← Zurück zum Bearbeiten</a>',
]);
?>
<?php if (!$revs): ?>
  <div class="card empty">
    <div class="empty-icon"><?= admin_icon('history') ?></div>
    <h2>Noch keine Versionen</h2>
    <p class="muted">Ab jetzt wird bei jedem Speichern automatisch eine Version abgelegt. Die letzten <?= REVISIONS_KEEP ?> bleiben erhalten.</p>
  </div>
<?php else: ?>
<div class="rev-layout">
  <nav class="card rev-list" aria-label="Versionen">
    <h2 class="card-title"><?= count($revs) ?> Version<?= count($revs) === 1 ? '' : 'en' ?></h2>
    <ol>
      <?php foreach ($revs as $i => $r):
          $f = json_decode((string) $r['data'], true) ?: [];
          $cur = $isCurrent($r);
          ?>
        <li>
          <a href="<?= e(admin_url('revisions', ['id' => $postId, 'rev' => $r['id'], 'view' => $view])) ?>" class="<?= (int) $r['id'] === $selId ? 'is-active' : '' ?>">
            <strong><?= e(format_date($r['created_at'], true)) ?></strong>
            <span class="muted small"><?= e($r['username'] ? user_name($r) : 'Unbekannt') ?><?= ($f['status'] ?? '') === 'published' ? '' : ' · Entwurf' ?></span>
            <?php if ($cur): ?><span class="badge badge-published">Aktueller Stand</span><?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ol>
    <p class="muted small">Die letzten <?= REVISIONS_KEEP ?> Versionen bleiben erhalten.</p>
  </nav>

  <section class="card rev-detail">
    <?php if ($sel):
        $selCurrent = $isCurrent($sel);
        ?>
      <div class="rev-head">
        <div>
          <h2 class="card-title">Version vom <?= e(format_date($sel['created_at'], true)) ?></h2>
          <p class="muted small">Titel: „<?= e((string) ($sel['fields']['title'] ?? '')) ?>“ · Adresse: <?= e((string) ($sel['fields']['slug'] ?? '')) ?></p>
        </div>
        <?php if (!$selCurrent): ?>
          <form method="post" data-confirm="Diese Version wiederherstellen? Der aktuelle Stand bleibt im Verlauf erhalten.">
            <?= csrf_field() ?><input type="hidden" name="rev" value="<?= (int) $sel['id'] ?>">
            <button class="btn btn-primary"><?= admin_icon('history') ?> Diese Version wiederherstellen</button>
          </form>
        <?php endif; ?>
      </div>
      <nav class="tabs">
        <a href="<?= e(admin_url('revisions', ['id' => $postId, 'rev' => $sel['id']])) ?>" class="<?= $view === 'diff' ? 'is-active' : '' ?>">Unterschiede</a>
        <a href="<?= e(admin_url('revisions', ['id' => $postId, 'rev' => $sel['id'], 'view' => 'preview'])) ?>" class="<?= $view === 'preview' ? 'is-active' : '' ?>">Vorschau</a>
      </nav>
      <?php if ($view === 'preview'): ?>
        <iframe class="rev-frame" src="<?= e(admin_url('preview', ['rev' => $sel['id']])) ?>" title="Vorschau der Version"></iframe>
      <?php else:
          $diff = diff_lines(revision_lines($current), revision_lines($sel['fields']));
          $changes = count(array_filter($diff, fn ($d) => $d[0] !== '='));
          ?>
        <?php if (!$changes): ?>
          <p class="muted">Diese Version stimmt inhaltlich mit dem aktuellen Stand überein.</p>
        <?php else: ?>
          <p class="muted small diff-legend"><span class="diff-del">Rot</span> steht jetzt auf der Seite und fehlt in dieser Version. <span class="diff-add">Grün</span> steht in dieser Version und fehlt jetzt. Beim Wiederherstellen wird Grün übernommen.</p>
        <?php endif; ?>
        <ol class="diff">
          <?php foreach ($diff as [$op, $line]): ?>
            <li class="<?= $op === '-' ? 'diff-del' : ($op === '+' ? 'diff-add' : 'diff-same') ?>"><span class="diff-op" aria-hidden="true"><?= $op === '=' ? '' : ($op === '-' ? '−' : '+') ?></span><?= e($line) ?></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
<?php endif;
admin_footer();
