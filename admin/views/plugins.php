<?php
/**
 * Plugins aktivieren und deaktivieren
 */
defined('CMS') or exit;
require_cap('manage_plugins');

$plugins = list_plugins();
$active = active_plugins();

require_once CMS_ROOT . '/core/system.php';
$canInstall = file_mods_allowed() && zip_available();

if (is_post()) {
    csrf_check();
    $slug = (string) ($_POST['plugin'] ?? '');
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload') {
        try {
            $f = $_FILES['package'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException(upload_error_text((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE)));
            }
            $new = install_package((string) $f['tmp_name'], (string) $f['name'], 'plugin', isset($_POST['overwrite']));
            if (isset($plugins[$new])) {
                flash('success', 'Plugin „' . $new . '“ wurde aktualisiert.' . (in_array($new, $active, true) ? '' : ' Aktiviere es, um es zu nutzen.'));
            } else {
                flash('success', 'Plugin „' . $new . '“ wurde installiert. Aktiviere es jetzt, um es zu nutzen.');
            }
        } catch (Throwable $e) {
            flash('error', 'Installation fehlgeschlagen: ' . $e->getMessage());
        }
        redirect(admin_url('plugins'));
    }
    if ($action === 'plugin_check') {
        try {
            $found = plugin_updates_check();
            flash('success', $found ? count($found) . ' Plugin-Update' . (count($found) === 1 ? ' ist' : 's sind') . ' verfügbar.' : 'Alle Plugins sind auf dem neuesten Stand.');
        } catch (Throwable $e) {
            flash('error', 'Die Suche nach Plugin-Updates hat nicht geklappt: ' . $e->getMessage());
        }
        redirect(admin_url('plugins'));
    }
    if ($action === 'catalog_install') {
        try {
            $name = plugin_catalog_install($slug);
            flash('success', 'Plugin „' . $name . '“ wurde installiert. Aktiviere es jetzt, um es zu nutzen.');
        } catch (Throwable $e) {
            flash('error', 'Installation fehlgeschlagen: ' . $e->getMessage());
        }
        redirect(admin_url('plugins'));
    }
    if ($action === 'plugin_update' && isset($plugins[$slug])) {
        try {
            $v = plugin_update_install($slug);
            flash('success', 'Plugin „' . $plugins[$slug]['name'] . '“ wurde auf Version ' . $v . ' aktualisiert.');
        } catch (Throwable $e) {
            flash('error', 'Update fehlgeschlagen: ' . $e->getMessage());
        }
        redirect(admin_url('plugins'));
    }
    if ($action === 'delete' && isset($plugins[$slug]) && !in_array($slug, $active, true)) {
        try {
            delete_package('plugin', $slug);
            flash('success', 'Plugin „' . $plugins[$slug]['name'] . '“ wurde gelöscht.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect(admin_url('plugins'));
    }
    if (isset($plugins[$slug])) {
        if ($action === 'activate' && !in_array($slug, $active, true)) {
            // Plugin testweise laden, damit ein fehlerhaftes Plugin die Seite nicht lahmlegt
            try {
                include_once $plugins[$slug]['file'];
                do_action('plugin_activated_' . $slug);
                $active[] = $slug;
                set_active_plugins($active);
                flash('success', 'Plugin „' . $plugins[$slug]['name'] . '“ aktiviert.');
            } catch (Throwable $e) {
                flash('error', 'Das Plugin konnte nicht aktiviert werden: ' . $e->getMessage());
            }
        } elseif ($action === 'deactivate') {
            set_active_plugins(array_diff($active, [$slug]));
            flash('success', 'Plugin „' . $plugins[$slug]['name'] . '“ deaktiviert.');
        }
    }
    redirect(admin_url('plugins'));
}

// Einmal am Tag nach Plugin-Updates fragen
plugin_updates_auto_check();
$pluginUpdates = plugin_updates_available();
$pluginUpdateWhy = plugin_updates_unavailable();
$pluginUpdateCache = plugin_updates_cached();
$catalog = plugin_catalog();

$errors = json_decode((string) setting('plugin_errors', '[]'), true) ?: [];
if ($errors) {
    set_setting('plugin_errors', '[]');
}

admin_header('Plugins', 'plugins');
?>
<?php if ($errors): ?>
  <div class="notice notice-error">Folgende Plugins wurden wegen eines Fehlers automatisch deaktiviert: <?= e(implode(', ', $errors)) ?></div>
<?php endif; ?>
<p class="muted">Plugins erweitern deine Website um neue Funktionen und Blöcke.<?= $canInstall ? ' Offizielle Plugins installierst du unten unter „Plugins entdecken“. Andere Plugins lädst du hier als ZIP-Datei hoch – oder per FTP in den Ordner <code>plugins/</code>.' : ' Neue Plugins lädst du per FTP in den Ordner <code>plugins/</code> hoch.' ?></p>
<?php if ($canInstall): ?>
  <details class="card upload-card">
    <summary class="btn btn-secondary btn-sm">+ Plugin hochladen (ZIP)</summary>
    <form method="post" enctype="multipart/form-data" class="inline-form">
      <?= csrf_field() ?>
      <input type="file" name="package" accept=".zip,application/zip" required>
      <label class="check"><input type="checkbox" name="overwrite" value="1"> Vorhandene Version ersetzen (Update)</label>
      <button class="btn btn-primary btn-sm" name="action" value="upload">Installieren</button>
    </form>
    <p class="muted small"><strong>Achtung:</strong> Plugins sind Programmcode und haben vollen Zugriff auf deine Website. Installiere nur Plugins aus Quellen, denen du vertraust.</p>
  </details>
<?php endif; ?>

<?php if ($pluginUpdates): ?>
  <div class="notice notice-info"><?= admin_icon('system') ?> <strong><?= count($pluginUpdates) === 1 ? 'Für 1 Plugin ist ein Update verfügbar.' : 'Für ' . count($pluginUpdates) . ' Plugins sind Updates verfügbar.' ?></strong> Du findest den Knopf „Aktualisieren“ beim jeweiligen Plugin.</div>
<?php endif; ?>
<form method="post" class="inline-form plugin-update-status">
  <?= csrf_field() ?>
  <span class="small muted">
    <?php if ($pluginUpdateWhy !== ''): ?>
      <?= e($pluginUpdateWhy) ?>
    <?php else: ?>
      <?php if (!empty($pluginUpdateCache['checked'])): ?>Zuletzt nach Plugin-Updates gesucht am <?= e(date('d.m.Y', (int) $pluginUpdateCache['checked'])) ?> um <?= e(date('H:i', (int) $pluginUpdateCache['checked'])) ?> Uhr.<?php else: ?>Noch nicht nach Plugin-Updates gesucht.<?php endif; ?>
      <?php if (($pluginUpdateCache['error'] ?? '') !== ''): ?> <span class="danger"><?= e($pluginUpdateCache['error']) ?></span><?php endif; ?>
    <?php endif; ?>
  </span>
  <?php if ($pluginUpdateWhy === ''): ?><button class="btn btn-ghost btn-sm" name="action" value="plugin_check">Jetzt suchen</button><?php endif; ?>
</form>

<?php if (!$plugins): ?>
  <div class="card empty"><h2>Noch keine Plugins installiert</h2><p class="muted">Unten unter „Plugins entdecken“ findest du die offiziellen Plugins von Baustein CMS.</p></div>
<?php else: ?>
  <div class="plugin-list">
  <?php foreach ($plugins as $slug => $pl):
      $on = in_array($slug, $active, true); ?>
    <div class="card plugin<?= $on ? ' is-active' : '' ?>">
      <div class="plugin-icon"><?= admin_icon('puzzle') ?></div>
      <div class="plugin-body">
        <h3><?= e($pl['name']) ?> <?php if ($pl['version'] !== ''): ?><small class="muted">v<?= e($pl['version']) ?></small><?php endif; ?></h3>
        <p class="muted"><?= e($pl['description']) ?></p>
        <?php if ($pl['author'] !== ''): ?><p class="small muted">von <?= e($pl['author']) ?></p><?php endif; ?>
        <?php if (isset($pluginUpdates[$slug])): ?><p class="small"><strong>Version <?= e($pluginUpdates[$slug]['version']) ?> ist verfügbar.</strong><?php if (trim($pluginUpdates[$slug]['notes']) !== ''): ?> <?= e($pluginUpdates[$slug]['notes']) ?><?php endif; ?></p><?php endif; ?>
      </div>
      <form method="post" class="plugin-action">
        <?= csrf_field() ?>
        <input type="hidden" name="plugin" value="<?= e($slug) ?>">
        <?php if (isset($pluginUpdates[$slug]) && $canInstall): ?>
          <button class="btn btn-primary btn-sm" name="action" value="plugin_update" data-confirm-click="Plugin „<?= e($pl['name']) ?>“ jetzt auf Version <?= e($pluginUpdates[$slug]['version']) ?> aktualisieren?">Aktualisieren</button>
        <?php endif; ?>
        <?php if ($on): ?>
          <span class="badge badge-published">Aktiv</span>
          <button class="btn btn-secondary btn-sm" name="action" value="deactivate">Deaktivieren</button>
        <?php else: ?>
          <button class="btn btn-primary btn-sm" name="action" value="activate">Aktivieren</button>
          <?php if ($canInstall): ?><button class="btn btn-ghost btn-sm danger" name="action" value="delete" data-confirm-click="Plugin „<?= e($pl['name']) ?>“ endgültig löschen? Der Ordner wird vom Server entfernt.">Löschen</button><?php endif; ?>
        <?php endif; ?>
      </form>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>

<h2 class="plugin-catalog-title" id="katalog">Plugins entdecken</h2>
<?php if ($pluginUpdateWhy !== ''): ?>
  <div class="card"><p class="muted"><?= e($pluginUpdateWhy) ?> Die offiziellen Plugins findest du auch als ZIP-Dateien auf <a href="https://github.com/ModPascii/baustein-cms/releases/tag/plugins" target="_blank" rel="noopener">GitHub</a>. Lade sie dort herunter und oben mit „Plugin hochladen“ wieder hoch.</p></div>
<?php elseif (!is_array($pluginUpdateCache['list'] ?? null)): ?>
  <div class="card"><p class="muted">Der Katalog wurde noch nicht geladen. Klicke oben auf „Jetzt suchen“.</p></div>
<?php elseif (!$catalog): ?>
  <div class="card"><p class="muted">Du hast schon alle offiziellen Plugins installiert.</p></div>
<?php else: ?>
  <div class="plugin-list">
  <?php foreach ($catalog as $slug => $item): ?>
    <div class="card plugin">
      <div class="plugin-icon"><?= admin_icon('puzzle') ?></div>
      <div class="plugin-body">
        <h3><?= e($item['name']) ?> <small class="muted">v<?= e($item['version']) ?></small></h3>
        <p class="muted"><?= e($item['description']) ?></p>
        <p class="small muted">von <?= e($item['author']) ?></p>
      </div>
      <?php if ($canInstall): ?>
        <form method="post" class="plugin-action">
          <?= csrf_field() ?>
          <input type="hidden" name="plugin" value="<?= e($slug) ?>">
          <button class="btn btn-primary btn-sm" name="action" value="catalog_install">Installieren</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
admin_footer();
