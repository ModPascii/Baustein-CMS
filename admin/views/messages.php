<?php
/**
 * Nachrichten aus dem Kontaktformular
 */
defined('CMS') or exit;
require_cap('read_messages');

$id = (int) ($_GET['id'] ?? 0);
$filter = ($_GET['filter'] ?? '') === 'unread' ? 'unread' : '';

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $mid = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete' && $mid) {
        q('DELETE FROM {messages} WHERE id = ?', [$mid]);
        flash('success', 'Nachricht gelöscht.');
    } elseif ($action === 'unread' && $mid) {
        q('UPDATE {messages} SET is_read = 0 WHERE id = ?', [$mid]);
        flash('success', 'Als ungelesen markiert.');
    } elseif ($action === 'read_all') {
        q('UPDATE {messages} SET is_read = 1 WHERE is_read = 0');
        flash('success', 'Alle Nachrichten als gelesen markiert.');
    } elseif ($action === 'delete_read') {
        $n = (int) q_val('SELECT COUNT(*) FROM {messages} WHERE is_read = 1');
        q('DELETE FROM {messages} WHERE is_read = 1');
        flash('success', $n . ' gelesene Nachricht' . ($n === 1 ? '' : 'en') . ' gelöscht.');
    }
    redirect(admin_url('messages', $filter ? ['filter' => $filter] : []));
}

$msg = $id ? q_one('SELECT * FROM {messages} WHERE id = ?', [$id]) : null;
if ($msg && !(int) $msg['is_read']) {
    q('UPDATE {messages} SET is_read = 1 WHERE id = ?', [$id]);
    $msg['is_read'] = 1;
}

$perPage = 30;
$where = $filter === 'unread' ? 'WHERE is_read = 0' : '';
$total = (int) q_val("SELECT COUNT(*) FROM {messages} $where");
$pages = max(1, (int) ceil($total / $perPage));
$pg = max(1, min($pages, (int) ($_GET['pg'] ?? 1)));
$rows = q_all("SELECT * FROM {messages} $where ORDER BY id DESC LIMIT $perPage OFFSET " . (($pg - 1) * $perPage));
$countAll = (int) q_val('SELECT COUNT(*) FROM {messages}');
$countUnread = unread_messages();
$mailError = (string) setting('mail_last_error', '');

admin_header('Nachrichten', 'messages');
?>
<?php if ($mailError !== '' && user_can('manage_settings')): ?>
  <div class="notice notice-warning">Der letzte E-Mail-Versand hat nicht geklappt: <em><?= e(rtrim(str_limit($mailError, 200), '.')) ?></em>. Nachrichten gehen nicht verloren – sie stehen alle hier. <a href="<?= e(admin_url('settings', ['tab' => 'mail'])) ?>">E-Mail-Einstellungen prüfen</a></div>
<?php endif; ?>

<?php if ($msg):
    $data = json_decode((string) $msg['data'], true) ?: [];
    $page = $msg['post_id'] ? get_post_by_id((int) $msg['post_id']) : null;
    // Formulare in gespeicherten Abschnitten: statt des Abschnittsnamens die Adresse der Seite zeigen
    $pageLabel = ($page && $page['type'] !== 'section') ? (string) $page['title'] : null;
    $subject = $data['Betreff'] ?? ('Re: ' . ($msg['form'] ?: 'Deine Nachricht'));
    ?>
  <div class="toolbar"><a class="btn btn-ghost btn-sm" href="<?= e(admin_url('messages', $filter ? ['filter' => $filter] : [])) ?>">← Alle Nachrichten</a></div>
  <article class="card message-detail">
    <header class="message-head">
      <div>
        <h2 class="card-title"><?= e($msg['name']) ?></h2>
        <p class="muted small"><a href="mailto:<?= e($msg['email']) ?>"><?= e($msg['email']) ?></a> · <?= e(format_date($msg['created_at'], true)) ?> · <?= e($msg['form']) ?></p>
      </div>
      <div class="row-actions">
        <a class="btn btn-primary btn-sm" href="mailto:<?= e($msg['email']) ?>?subject=<?= e(rawurlencode((string) $subject)) ?>"><?= admin_icon('mail') ?> Antworten</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $msg['id'] ?>"><button class="btn btn-sm btn-secondary" name="action" value="unread">Als ungelesen markieren</button></form>
        <form method="post" data-confirm="Diese Nachricht löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $msg['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
      </div>
    </header>
    <dl class="message-fields">
      <?php foreach ($data as $label => $value):
          if (in_array($label, ['Name', 'E-Mail', 'Nachricht'], true)) {
              continue;
          } ?>
        <dt><?= e($label) ?></dt>
        <dd><?= $label === 'Seite' && preg_match('~^https?://~', (string) $value) ? '<a href="' . e($value) . '" target="_blank" rel="noopener">' . e($pageLabel ?? ((string) parse_url((string) $value, PHP_URL_PATH) ?: $value)) . '</a>' : e($value) ?></dd>
      <?php endforeach; ?>
    </dl>
    <div class="message-body"><?= nl2br(e($data['Nachricht'] ?? '')) ?></div>
  </article>
<?php else: ?>
  <div class="toolbar">
    <nav class="tabs">
      <a href="<?= e(admin_url('messages')) ?>" class="<?= $filter === '' ? 'is-active' : '' ?>">Alle <span><?= $countAll ?></span></a>
      <a href="<?= e(admin_url('messages', ['filter' => 'unread'])) ?>" class="<?= $filter === 'unread' ? 'is-active' : '' ?>">Ungelesen <span><?= $countUnread ?></span></a>
    </nav>
    <?php if ($countAll): ?>
      <div class="row-actions">
        <?php if ($countUnread): ?><form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-secondary" name="action" value="read_all">Alle als gelesen markieren</button></form><?php endif; ?>
        <form method="post" data-confirm="Alle gelesenen Nachrichten löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="delete_read">Gelesene löschen</button></form>
      </div>
    <?php endif; ?>
  </div>
  <?php if (!$rows): ?>
    <div class="card empty">
      <div class="empty-icon"><?= admin_icon('mail') ?></div>
      <h2><?= $filter ? 'Keine ungelesenen Nachrichten' : 'Noch keine Nachrichten' ?></h2>
      <p class="muted">Nachrichten aus dem Kontaktformular erscheinen hier – und werden zusätzlich per E-Mail an dich geschickt. Ein Kontaktformular fügst du im Editor mit dem Block <strong>„Kontaktformular“</strong> ein.</p>
    </div>
  <?php else: ?>
    <div class="card table-card">
      <table class="table messages-table">
        <thead><tr><th>Von</th><th>Nachricht</th><th class="hide-sm">Eingegangen</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $d = json_decode((string) $r['data'], true) ?: [];
            $url = admin_url('messages', array_filter(['id' => $r['id'], 'filter' => $filter]));
            ?>
          <tr class="<?= (int) $r['is_read'] ? '' : 'is-unread' ?>">
            <td><a class="row-title" href="<?= e($url) ?>"><?= (int) $r['is_read'] ? '' : '<span class="dot" title="Ungelesen"></span>' ?><?= e($r['name']) ?></a><div class="row-sub"><?= e($r['email']) ?></div></td>
            <td><a href="<?= e($url) ?>" class="msg-preview"><?php if (!empty($d['Betreff'])): ?><strong><?= e($d['Betreff']) ?></strong> – <?php endif; ?><?= e(str_limit((string) ($d['Nachricht'] ?? ''), 120)) ?></a></td>
            <td class="hide-sm nowrap"><?= e(format_date($r['created_at'], true)) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <nav class="pager">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <a href="<?= e(admin_url('messages', array_filter(['filter' => $filter, 'pg' => $i]))) ?>" class="<?= $i === $pg ? 'is-active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
<?php endif;
admin_footer();
