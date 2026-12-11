<?php
/**
 * Plugin-Katalog: offizielle Plugins mit einem Klick installieren
 */
defined('CMS') or exit;
require_cap('manage_plugins');

require_once CMS_ROOT . '/core/system.php';
$canInstall = file_mods_allowed() && zip_available();

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $slug = (string) ($_POST['plugin'] ?? '');
    if ($action === 'plugin_check') {
        try {
            plugin_updates_check();
            flash('success', 'Der Katalog ist auf dem neuesten Stand.');
        } catch (Throwable $e) {
            flash('error', 'Der Katalog konnte nicht geladen werden: ' . $e->getMessage());
        }
    } elseif ($action === 'catalog_install') {
        try {
            $name = plugin_catalog_install($slug);
            flash('success', 'Plugin „' . $name . '“ wurde installiert. Aktiviere es jetzt unter „Plugins“, um es zu nutzen.');
        } catch (Throwable $e) {
            flash('error', 'Installation fehlgeschlagen: ' . $e->getMessage());
        }
    }
    redirect(admin_url('katalog'));
}

// Einmal am Tag die Liste neu laden
plugin_updates_auto_check();
$why = plugin_updates_unavailable();
$cache = plugin_updates_cached();
$catalog = plugin_catalog();
// Offizielle Plugins, die schon installiert sind (werden mit „Installiert“ gezeigt)
$installed = [];
if ($why === '' && is_array($cache['list'] ?? null)) {
    $mine = list_plugins();
    $updates = plugin_updates_available();
    foreach ($cache['list'] as $slug => $item) {
        if (isset($mine[$slug])) {
            $installed[$slug] = $item + ['active' => in_array($slug, active_plugins(), true), 'update' => isset($updates[$slug])];
        }
    }
    uasort($installed, function ($a, $b) {
        $k = ['Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u'];
        return strnatcasecmp(strtr((string) $a['name'], $k), strtr((string) $b['name'], $k));
    });
}

admin_header('Plugin-Katalog', 'katalog');
?>
<p class="muted">Hier findest du die offiziellen Plugins von Baustein CMS. Nach dem Installieren aktivierst du ein Plugin unter <a href="<?= e(admin_url('plugins')) ?>">Plugins</a>. Plugins, die du schon installiert hast, siehst du weiter unten.</p>
<form method="post" class="inline-form plugin-update-status">
  <?= csrf_field() ?>
  <span class="small muted">
    <?php if ($why === ''): ?>
      <?php if (!empty($cache['checked'])): ?>Katalog geladen am <?= e(date('d.m.Y', (int) $cache['checked'])) ?> um <?= e(date('H:i', (int) $cache['checked'])) ?> Uhr.<?php else: ?>Der Katalog wurde noch nicht geladen.<?php endif; ?>
      <?php if (($cache['error'] ?? '') !== ''): ?> <span class="danger"><?= e($cache['error']) ?></span><?php endif; ?>
    <?php endif; ?>
  </span>
  <?php if ($why === ''): ?><button class="btn btn-ghost btn-sm" name="action" value="plugin_check">Neu laden</button><?php endif; ?>
</form>
<?php if ($why !== ''): ?>
  <div class="card"><p class="muted"><?= e($why) ?> Die offiziellen Plugins findest du auch als ZIP-Dateien auf <a href="https://github.com/ModPascii/baustein-cms/releases/tag/plugins" target="_blank" rel="noopener">GitHub</a>. Lade sie dort herunter und unter <a href="<?= e(admin_url('plugins')) ?>">Plugins</a> mit „Plugin hochladen“ wieder hoch.</p></div>
<?php elseif (!is_array($cache['list'] ?? null)): ?>
  <div class="card"><p class="muted">Der Katalog wurde noch nicht geladen. Klicke oben auf „Neu laden“.</p></div>
<?php elseif (!$catalog): ?>
  <div class="card"><p class="muted">Du hast schon alle offiziellen Plugins installiert.</p></div>
<?php endif; ?>
<?php if ($why === '' && $catalog): ?>
  <div class="plugin-list">
  <?php foreach ($catalog as $slug => $item): ?>
    <div class="card plugin">
      <?= admin_plugin_icon($item['icon'] ?? '') ?>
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
<?php if ($installed): ?>
  <h2 class="card-title katalog-installed">Schon installiert</h2>
  <div class="plugin-list">
  <?php foreach ($installed as $slug => $item): ?>
    <div class="card plugin<?= $item['active'] ? ' is-active' : '' ?>">
      <?= admin_plugin_icon($item['icon'] ?? '') ?>
      <div class="plugin-body">
        <h3><?= e($item['name']) ?> <small class="muted">v<?= e($item['version']) ?></small></h3>
        <p class="muted"><?= e($item['description']) ?></p>
      </div>
      <div class="plugin-action">
        <span class="badge<?= $item['active'] ? ' badge-published' : '' ?>"><?= $item['active'] ? 'Aktiv' : 'Installiert' ?></span>
        <a class="btn btn-<?= $item['update'] ? 'primary' : 'secondary' ?> btn-sm" href="<?= e(admin_url('plugins')) ?>"><?= $item['update'] ? 'Update ansehen' : 'Verwalten' ?></a>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
admin_footer();
