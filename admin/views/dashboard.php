<?php
defined('CMS') or exit;

$counts = [
    'page' => (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = 'page' AND status <> 'trash'"),
    'post' => (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type = 'post' AND status <> 'trash'"),
    'media' => (int) q_val('SELECT COUNT(*) FROM {media}'),
    'users' => (int) q_val('SELECT COUNT(*) FROM {users}'),
];
$drafts = (int) q_val("SELECT COUNT(*) FROM {posts} WHERE status = 'draft' AND type IN ('page', 'post')");
$recent = q_all("SELECT * FROM {posts} WHERE status <> 'trash' ORDER BY updated_at DESC LIMIT 6");
$u = current_user();
$hour = (int) date('G');
$greet = $hour < 11 ? 'Guten Morgen' : ($hour < 18 ? 'Hallo' : 'Guten Abend');
$typeNames = ['page' => 'Seite', 'post' => 'Beitrag', 'section' => 'Abschnitt'];
$unread = user_can('read_messages') ? unread_messages() : 0;
$mailError = user_can('manage_settings') ? (string) setting('mail_last_error', '') : '';

// Backup-Erinnerung für Administratoren
$backupHint = '';
if (user_can('manage_system')) {
    $files = array_merge(glob(CMS_ROOT . '/data/backups/backup-*.zip') ?: [], glob(CMS_ROOT . '/data/backups/auto-backup-*.zip') ?: []);
    $lastBackup = $files ? max(array_map('filemtime', $files)) : 0;
    $hasContent = ($counts['page'] + $counts['post']) > 3;
    if ($hasContent && (!$lastBackup || $lastBackup < time() - 30 * 86400)) {
        $backupHint = $lastBackup ? 'Dein letztes Backup ist vom ' . date('d.m.Y', $lastBackup) . '.' : 'Du hast noch kein Backup erstellt.';
    }
}

// Einmal am Tag nach einer neuen Version fragen (nur Administratoren)
$update = null;
if (user_can('manage_system')) {
    update_auto_check();
    $update = update_available();
}
$pluginUpdates = [];
if (user_can('manage_plugins')) {
    plugin_updates_auto_check();
    $pluginUpdates = plugin_updates_available();
}

// Box „Baustein CMS unterstützen“ (nur Administratoren, lässt sich ausblenden)
$donate = user_can('manage_system') ? donate_url() : '';
$donateBox = $donate !== '' && setting('donate_hidden', '0') !== '1';

admin_header('Dashboard', 'dashboard');
?>
<div class="welcome card">
  <div>
    <h2><?= e($greet) ?>, <?= e(user_name($u)) ?>!</h2>
    <p class="muted">Hier verwaltest du deine Website <strong><?= e(site_name()) ?></strong>.</p>
  </div>
  <div class="welcome-actions">
    <?php if (user_can('edit_content')): ?>
      <a class="btn btn-primary" href="<?= e(admin_url('edit', ['type' => 'page'])) ?>">+ Neue Seite</a>
      <a class="btn btn-secondary" href="<?= e(admin_url('edit', ['type' => 'post'])) ?>">+ Neuer Beitrag</a>
    <?php endif; ?>
    <a class="btn btn-secondary" href="<?= e(url('')) ?>" target="_blank" rel="noopener">Website ansehen</a>
  </div>
</div>

<?php if ($update): ?>
  <div class="notice notice-info"><?= admin_icon('system') ?> <strong>Baustein CMS <?= e($update['version']) ?> ist verfügbar.</strong> Installiert ist Version <?= e(CMS_VERSION) ?>. <a href="<?= e(admin_url('system')) ?>#update">Ansehen und aktualisieren</a></div>
<?php endif; ?>
<?php if ($pluginUpdates): ?>
  <div class="notice notice-info"><?= admin_icon('puzzle') ?> <strong><?= count($pluginUpdates) === 1 ? 'Für 1 Plugin ist ein Update verfügbar.' : 'Für ' . count($pluginUpdates) . ' Plugins sind Updates verfügbar.' ?></strong> <a href="<?= e(admin_url('plugins')) ?>">Ansehen und aktualisieren</a></div>
<?php endif; ?>
<?php if ($unread): ?>
  <div class="notice notice-info"><?= admin_icon('mail') ?> Du hast <strong><?= $unread ?> ungelesene Nachricht<?= $unread === 1 ? '' : 'en' ?></strong> aus dem Kontaktformular. <a href="<?= e(admin_url('messages', ['filter' => 'unread'])) ?>">Jetzt lesen</a></div>
<?php endif; ?>
<?php if ($mailError !== ''): ?>
  <div class="notice notice-warning">Der E-Mail-Versand hat zuletzt nicht geklappt. Nachrichten aus dem Kontaktformular findest du trotzdem unter „Nachrichten“. <a href="<?= e(admin_url('settings', ['tab' => 'mail'])) ?>">E-Mail-Einstellungen prüfen</a></div>
<?php endif; ?>
<?php if ($backupHint !== ''): ?>
  <div class="notice notice-info"><?= e($backupHint) ?> Ein regelmäßiges Backup schützt dich vor Datenverlust. <a href="<?= e(admin_url('system')) ?>">Backup erstellen</a></div>
<?php endif; ?>
<?php if (setting('maintenance', '0') === '1'): ?>
  <div class="notice notice-warning">Der <strong>Wartungsmodus</strong> ist aktiv – Besucher sehen nur einen Hinweis. <?php if (user_can('manage_settings')): ?><a href="<?= e(admin_url('settings')) ?>">Ändern</a><?php endif; ?></div>
<?php endif; ?>
<?php if (setting('noindex', '0') === '1'): ?>
  <div class="notice notice-info">Suchmaschinen werden gebeten, diese Website nicht zu indexieren. <?php if (user_can('manage_settings')): ?><a href="<?= e(admin_url('settings')) ?>">Ändern</a><?php endif; ?></div>
<?php endif; ?>

<?php if (user_can('view_stats') && stats_enabled()):
    $st = stats_summary(14);
    $vals = array_column($st['daily'], 'views');
    $week = array_sum(array_slice($vals, -7));
    $mx = max(1, max($vals));
    $pts = [];
    foreach ($vals as $i => $v) {
        $pts[] = round($i * (160 / max(1, count($vals) - 1)), 1) . ',' . round(34 - $v / $mx * 30, 1);
    }
    $lastPt = explode(',', (string) end($pts));
    ?>
  <a class="card stats-widget" href="<?= e(admin_url('stats')) ?>">
    <div class="sw-figure"><span class="stat-label">Seitenaufrufe heute</span><strong><?= number_format($st['today']['views'], 0, ',', '.') ?></strong><span class="muted small"><?= number_format($st['today']['visitors'], 0, ',', '.') ?> Besucher</span></div>
    <div class="sw-figure"><span class="stat-label">Letzte 7 Tage</span><strong><?= number_format($week, 0, ',', '.') ?></strong><span class="muted small">Seitenaufrufe</span></div>
    <div class="sw-trend">
      <svg viewBox="-4 -2 168 40" class="sparkline" role="img" aria-label="Verlauf der Seitenaufrufe in den letzten 14 Tagen"><polyline points="<?= e(implode(' ', $pts)) ?>"/><circle cx="<?= e($lastPt[0]) ?>" cy="<?= e($lastPt[1]) ?>" r="4"/></svg>
      <span class="muted small">14 Tage · Statistik ansehen →</span>
    </div>
  </a>
<?php endif; ?>

<div class="stats">
  <a class="stat card" href="<?= e(admin_url('content', ['type' => 'page'])) ?>"><span class="stat-icon"><?= admin_icon('page') ?></span><strong><?= $counts['page'] ?></strong><span>Seiten</span></a>
  <a class="stat card" href="<?= e(admin_url('content', ['type' => 'post'])) ?>"><span class="stat-icon"><?= admin_icon('post') ?></span><strong><?= $counts['post'] ?></strong><span>Beiträge</span></a>
  <a class="stat card" href="<?= e(admin_url('media')) ?>"><span class="stat-icon"><?= admin_icon('media') ?></span><strong><?= $counts['media'] ?></strong><span>Medien</span></a>
  <a class="stat card" href="<?= e(user_can('manage_users') ? admin_url('users') : '#') ?>"><span class="stat-icon"><?= admin_icon('users') ?></span><strong><?= $counts['users'] ?></strong><span>Benutzer</span></a>
</div>

<div class="grid-2">
  <section class="card">
    <h2 class="card-title">Zuletzt bearbeitet</h2>
    <?php if (!$recent): ?>
      <p class="muted">Noch keine Inhalte.</p>
    <?php else: ?>
      <ul class="list">
      <?php foreach ($recent as $r): ?>
        <li>
          <a href="<?= e(admin_url('edit', ['id' => $r['id']])) ?>"><?= e($r['title'] !== '' ? $r['title'] : '(ohne Titel)') ?></a>
          <span class="list-meta"><?= e($typeNames[$r['type']] ?? $r['type']) ?> · <?= e(format_date($r['updated_at'], true)) ?> <?= $r['type'] === 'section' ? '' : status_badge($r) ?></span>
        </li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($drafts > 0): ?><p class="muted small"><?= $drafts ?> Entw<?= $drafts === 1 ? 'urf' : 'ürfe' ?> noch nicht veröffentlicht.</p><?php endif; ?>
  </section>

  <section class="card">
    <h2 class="card-title">Erste Schritte</h2>
    <ol class="steps">
      <li><a href="<?= e(admin_url('settings')) ?>">Name und Untertitel</a> der Website festlegen</li>
      <li><a href="<?= e(admin_url('design')) ?>">Design anpassen</a> – Farben, Schrift und Logo</li>
      <li><a href="<?= e(admin_url('content', ['type' => 'page'])) ?>">Seiten bearbeiten</a> – Blöcke hinzufügen und anordnen</li>
      <li><a href="<?= e(admin_url('menus')) ?>">Menü einrichten</a></li>
      <li><a href="<?= e(admin_url('settings', ['tab' => 'mail'])) ?>">E-Mail-Versand einrichten</a>, damit Nachrichten aus dem Kontaktformular ankommen</li>
      <li><a href="<?= e(admin_url('profile')) ?>#zwei-faktor">Zwei-Faktor-Anmeldung</a> für dein Konto einschalten</li>
      <li><strong>Impressum und Datenschutz</strong> ausfüllen</li>
    </ol>
    <div class="sysinfo">
      <span>Baustein CMS <?= e(CMS_VERSION) ?></span>
      <span>PHP <?= e(PHP_VERSION) ?></span>
      <span><?= db_driver() === 'mysql' ? 'MySQL/MariaDB' : 'SQLite' ?></span>
      <span>Theme: <?= e(list_themes()[active_theme()]['name'] ?? active_theme()) ?></span>
      <?php if ($donate !== '' && !$donateBox): ?><a class="sysinfo-donate" href="<?= e($donate) ?>" target="_blank" rel="noopener"><?= admin_icon('heart') ?> Unterstützen</a><?php endif; ?>
    </div>
  </section>
</div>

<?php if ($donateBox): ?>
  <section class="card donate-card">
    <span class="donate-icon"><?= admin_icon('heart') ?></span>
    <div class="donate-text">
      <h2 class="card-title">Baustein CMS unterstützen</h2>
      <p class="muted">Baustein CMS ist kostenlos und wird in der Freizeit weiterentwickelt. Wenn es dir gefällt, freue ich mich über eine kleine Spende. Sie hilft, neue Funktionen und Updates zu bauen.</p>
    </div>
    <div class="donate-actions">
      <a class="btn btn-primary" href="<?= e($donate) ?>" target="_blank" rel="noopener">Jetzt spenden</a>
      <form method="post" action="<?= e(admin_url('donate-hide')) ?>"><?= csrf_field() ?><button class="btn btn-ghost">Ausblenden</button></form>
    </div>
  </section>
<?php endif; ?>
<?php
admin_footer();
