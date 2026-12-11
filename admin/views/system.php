<?php
/**
 * Backup & Update
 */
defined('CMS') or exit;
require_cap('manage_system');
require_once CMS_ROOT . '/core/system.php';

$backupDir = CMS_ROOT . '/data/backups';
$validName = fn (string $n) => (bool) preg_match('/^[a-z0-9._\-]+\.zip$/i', $n) && is_file($backupDir . '/' . $n);

// Backup herunterladen
if (isset($_GET['download'])) {
    $name = basename((string) $_GET['download']);
    if (!$validName($name)) {
        flash('error', 'Die Datei wurde nicht gefunden.');
        redirect(admin_url('system'));
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($backupDir . '/' . $name));
    readfile($backupDir . '/' . $name);
    exit;
}

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'backup') {
            $file = backup_create(isset($_POST['with_uploads']));
            flash('success', 'Backup erstellt (' . human_filesize((int) filesize($file)) . '). Lade es herunter und bewahre es an einem sicheren Ort auf.');
            redirect(admin_url('system', ['neu' => basename($file)]));
        }
        if ($action === 'backup_auto') {
            $iv = (string) ($_POST['backup_auto'] ?? 'weekly');
            set_setting('backup_auto', isset(backup_auto_intervals()[$iv]) ? $iv : 'weekly');
            set_setting('backup_auto_uploads', isset($_POST['backup_auto_uploads']) ? '1' : '0');
            flash('success', $iv === 'off' ? 'Automatische Backups sind ausgeschaltet.' : 'Einstellungen für automatische Backups gespeichert.');
            redirect(admin_url('system'));
        }
        if ($action === 'delete_backup') {
            $name = basename((string) ($_POST['file'] ?? ''));
            if ($validName($name)) {
                @unlink($backupDir . '/' . $name);
                flash('success', 'Backup gelöscht.');
            }
            redirect(admin_url('system'));
        }
        if ($action === 'update_settings') {
            $u = trim((string) ($_POST['update_url'] ?? ''));
            if ($u !== '' && !preg_match('~^https://[^/?#\s]+~i', $u)) {
                throw new RuntimeException('Die Update-Adresse muss mit https:// beginnen.');
            }
            if (defined('CMS_UPDATE_SOURCE') && rtrim($u, '/') === rtrim((string) CMS_UPDATE_SOURCE, '/')) {
                $u = ''; // entspricht der voreingestellten Quelle
            }
            if ($u !== trim((string) setting('update_url', ''))) {
                set_setting('update_url', $u);
                set_setting('update_cache', '');
            }
            set_setting('update_auto', isset($_POST['update_auto']) ? '1' : '0');
            flash('success', 'Einstellungen für Updates gespeichert.');
            redirect(admin_url('system') . '#update');
        }
        if ($action === 'check') {
            if (update_source() === '') {
                throw new RuntimeException('Bitte trage zuerst eine Update-Quelle ein.');
            }
            try {
                update_check();
            } catch (Throwable $e) {
                // Die Meldung wird unten bei „Update“ angezeigt
            }
            redirect(admin_url('system') . '#update');
        }
        if ($action === 'update_upload' || $action === 'update_remote') {
            if (!file_mods_allowed()) {
                throw new RuntimeException('Updates über die Verwaltung sind in config.php abgeschaltet.');
            }
            if ($action === 'update_upload') {
                $f = $_FILES['package'] ?? null;
                if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(upload_error_text((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE)));
                }
                $zipFile = (string) $f['tmp_name'];
            } else {
                $info = update_check();
                if (!$info || !$info['newer'] || !preg_match('~^https://~i', $info['url'])) {
                    throw new RuntimeException('Es ist kein neueres Update verfügbar.');
                }
                $zipFile = CMS_ROOT . '/data/update-' . bin2hex(random_bytes(6)) . '.zip';
                try {
                    http_get($info['url'], 120, $zipFile);
                    // Prüfsumme vergleichen, wenn die Quelle eine angibt (GitHub tut das automatisch)
                    if ($info['sha256'] !== '' && !hash_equals($info['sha256'], (string) hash_file('sha256', $zipFile))) {
                        throw new RuntimeException('Die heruntergeladene Datei ist unvollständig oder beschädigt. Das Update wurde nicht installiert. Bitte versuche es noch einmal.');
                    }
                    // Offizielle Updates sind digital unterschrieben: Unterschrift prüfen
                    if (update_signature_required()) {
                        if ($info['sig'] === '') {
                            throw new RuntimeException('Dieses Update ist nicht digital unterschrieben. Aus Sicherheitsgründen wurde es nicht installiert.');
                        }
                        update_verify_signature($zipFile, (string) http_get($info['sig'], 30), CMS_PLUGIN_KEY);
                    }
                } catch (Throwable $e) {
                    @unlink($zipFile);
                    throw $e;
                }
            }
            try {
                $v = install_update($zipFile);
            } finally {
                if ($action === 'update_remote') {
                    @unlink($zipFile);
                }
            }
            flash('success', 'Baustein CMS wurde auf Version ' . $v . ' aktualisiert. Eine Sicherung der alten Programmdateien liegt unter den Backups („vor-update-…“).');
            redirect(admin_url('system'));
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect(admin_url('system') . (strpos($action, 'update') === 0 || $action === 'check' ? '#update' : ''));
    }
}
$updSource = update_source();
$updInfo = $updSource !== '' ? update_cached() : null;

$backups = is_dir($backupDir) ? backup_list() : [];
$autoKey = isset(backup_auto_intervals()[setting('backup_auto', 'weekly')]) ? (string) setting('backup_auto', 'weekly') : 'weekly';
$autoStatus = backup_auto_status();
$autoNext = backup_auto_next();
$newFile = (string) ($_GET['neu'] ?? '');
$mods = file_mods_allowed();
$zipOk = zip_available();

admin_header('Backup & Update', 'system');
?>
<section class="card">
  <h2 class="card-title"><?= admin_icon('system') ?> Backup</h2>
  <p class="muted">Ein Backup enthält deine komplette Website: alle Inhalte (Datenbank), Einstellungen, hochgeladene Bilder und Dateien, Themes und Plugins. Lade es herunter und bewahre es auf deinem Computer auf – auf dem Server allein ist es bei einem Serverausfall nicht sicher. Auf dem Server bleiben die letzten 5 Backups, die du per Klick erstellt hast.</p>
  <?php if (!$zipOk): ?>
    <div class="notice notice-warning">Auf diesem Server fehlt die PHP-Erweiterung „zip“. Bitte deinen Hoster, sie zu aktivieren – oder sichere die Ordner per FTP (siehe README).</div>
  <?php else: ?>
    <form method="post" class="inline-form backup-form">
      <?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="with_uploads" value="1" checked> Mit Bildern und Dateien (Ordner „uploads“)</label>
      <button class="btn btn-primary" name="action" value="backup">Backup jetzt erstellen</button>
    </form>

    <h3 class="sub-title">Automatische Backups</h3>
    <form method="post" class="inline-form backup-form">
      <?= csrf_field() ?>
      <div class="field">
        <label for="backup_auto">Backup automatisch anlegen</label>
        <select id="backup_auto" name="backup_auto">
          <?php foreach (backup_auto_intervals() as $k => [$label]): ?>
            <option value="<?= e($k) ?>"<?= $k === $autoKey ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="backup_auto_uploads" value="1"<?= setting('backup_auto_uploads', '1') === '1' ? ' checked' : '' ?>> Mit Bildern und Dateien</label>
      <button class="btn btn-secondary" name="action" value="backup_auto">Speichern</button>
    </form>
    <p class="muted small">Das Backup entsteht von selbst im Hintergrund, sobald es fällig ist und jemand die Verwaltung öffnet. Auf dem Server bleiben die letzten 3 automatischen Backups, ältere werden gelöscht.
      <?php if ($autoStatus && $autoStatus['ok']): ?>Das letzte wurde am <?= e(date('d.m.Y', (int) $autoStatus['time'])) ?> um <?= e(date('H:i', (int) $autoStatus['time'])) ?> Uhr angelegt.<?php endif; ?>
      <?php if ($autoNext > 0): ?>Das nächste ist <?= $autoNext <= time() ? 'jetzt fällig' : 'ab ' . e(date('d.m.Y', $autoNext)) . ' fällig' ?>.<?php endif; ?></p>
    <?php if ($autoStatus && !$autoStatus['ok']): ?>
      <div class="notice notice-warning">Das automatische Backup am <?= e(date('d.m.Y', (int) $autoStatus['time'])) ?> um <?= e(date('H:i', (int) $autoStatus['time'])) ?> Uhr hat nicht geklappt: <?= e((string) ($autoStatus['error'] ?? '')) ?> Es wird in ein paar Stunden noch einmal versucht.</div>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($backups): ?>
    <table class="table backup-table">
      <thead><tr><th>Datei</th><th class="num">Größe</th><th class="hide-sm">Erstellt</th><th class="col-actions"></th></tr></thead>
      <tbody>
      <?php foreach ($backups as $b): ?>
        <tr<?= $b['name'] === $newFile ? ' class="is-new"' : '' ?>>
          <td><?= e($b['name']) ?><?php if (strpos($b['name'], 'vor-update-') === 0): ?> <span class="badge" title="Automatisch vor einem Update angelegt (nur Programmdateien)">vor Update</span><?php elseif (strpos($b['name'], 'auto-backup-') === 0): ?> <span class="badge" title="Automatisch angelegt">automatisch</span><?php endif; ?></td>
          <td class="num nowrap"><?= e(human_filesize($b['size'])) ?></td>
          <td class="hide-sm nowrap"><?= e(date('d.m.Y H:i', $b['time'])) ?></td>
          <td class="col-actions"><div class="row-actions">
            <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('system', ['download' => $b['name']])) ?>">Herunterladen</a>
            <form method="post" data-confirm="Backup „<?= e($b['name']) ?>“ vom Server löschen?"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($b['name']) ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete_backup">Löschen</button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <details class="help-details">
    <summary>Wie stelle ich ein Backup wieder her?</summary>
    <ol>
      <li>Baustein CMS (gleiche oder neuere Version) auf den Webspace hochladen – <strong>nicht</strong> installieren.</li>
      <li>Das Backup entpacken und alles darüber kopieren: <code>config.php</code>, <code>data/</code>, <code>uploads/</code>, <code>themes/</code>, <code>plugins/</code>.</li>
      <li>Bei MySQL: die Datei <code>datenbank.sql</code> mit phpMyAdmin („Importieren“) in die Datenbank einspielen. Bei SQLite ist nichts weiter zu tun.</li>
    </ol>
    <p class="muted small">Die Anleitung liegt auch als <code>BACKUP-LIESMICH.txt</code> in jedem Backup.</p>
  </details>
</section>

<section class="card" id="update">
  <h2 class="card-title">Update</h2>
  <p>Installiert ist <strong>Baustein CMS <?= e(CMS_VERSION) ?></strong>.</p>
  <?php
  $checkedAt = $updInfo && !empty($updInfo['checked']) ? date('d.m.Y', (int) $updInfo['checked']) . ' um ' . date('H:i', (int) $updInfo['checked']) . ' Uhr' : '';
  ?>
  <?php if ($updSource === ''): ?>
    <p class="muted">Es ist keine Update-Quelle eingestellt. Lade neue Versionen unten als ZIP-Datei hoch oder trage bei „Andere Update-Quelle verwenden“ eine Quelle ein.</p>
  <?php elseif ($updInfo && $updInfo['newer']): ?>
    <div class="notice notice-success update-notice">
      <p><strong>Version <?= e($updInfo['version']) ?> ist verfügbar.</strong></p>
      <?php if (trim((string) $updInfo['notes']) !== ''): ?><p class="update-notes"><?= update_notes_html((string) $updInfo['notes']) ?></p><?php endif; ?>
      <?php if (!empty($updInfo['page'])): ?><p><a href="<?= e($updInfo['page']) ?>" target="_blank" rel="noopener">Alle Details zu Version <?= e($updInfo['version']) ?> ansehen</a></p><?php endif; ?>
      <?php if ($updInfo['url'] === ''): ?>
        <p>Die Download-Datei wird gerade noch bereitgestellt. Versuche es in ein paar Minuten noch einmal.</p>
      <?php elseif ($mods && $zipOk): ?>
        <form method="post" class="inline-form" data-confirm="Version <?= e($updInfo['version']) ?> jetzt herunterladen und installieren? Das dauert einen Moment – bitte die Seite nicht schließen."><?= csrf_field() ?><button class="btn btn-primary" name="action" value="update_remote">Jetzt aktualisieren</button></form>
        <p class="small">Vorher wird automatisch eine Sicherung der Programmdateien angelegt. <strong>Tipp:</strong> Erstelle zusätzlich oben ein vollständiges Backup.</p>
      <?php else: ?>
        <p><a href="<?= e($updInfo['url']) ?>" rel="noopener">ZIP-Datei herunterladen</a> und per FTP hochladen.</p>
      <?php endif; ?>
    </div>
  <?php elseif ($updInfo && ($updInfo['error'] ?? '') !== ''): ?>
    <div class="notice notice-warning">Die Suche nach Updates hat zuletzt nicht geklappt<?= $checkedAt !== '' ? ' (' . e($checkedAt) . ')' : '' ?>: <?= e($updInfo['error']) ?></div>
  <?php elseif ($updInfo && !empty($updInfo['version'])): ?>
    <p>Du hast die neueste Version. <span class="muted">Zuletzt geprüft am <?= e($checkedAt) ?>.</span></p>
  <?php endif; ?>

  <?php if ($updSource !== ''): ?>
    <form method="post" class="inline-form">
      <?= csrf_field() ?>
      <button class="btn btn-secondary" name="action" value="check">Jetzt nach Updates suchen</button>
    </form>
  <?php endif; ?>

  <?php if (!$mods): ?>
    <div class="notice notice-info">Updates und das Hochladen von Plugins/Themes über die Verwaltung sind abgeschaltet (<code>DISALLOW_FILE_MODS</code> in <code>config.php</code>). Lade neue Versionen per FTP hoch.</div>
  <?php else: ?>
    <h3 class="sub-title">Update per ZIP-Datei</h3>
    <p class="muted">Lade die ZIP-Datei einer neuen Version hoch. Deine Inhalte, Einstellungen, Bilder, eigenen Themes und Plugins bleiben erhalten. Vorher wird automatisch eine Sicherung der alten Programmdateien angelegt.</p>
    <form method="post" enctype="multipart/form-data" class="inline-form" data-confirm="Jetzt aktualisieren? Das dauert einen Moment – bitte die Seite nicht schließen.">
      <?= csrf_field() ?>
      <input type="file" name="package" accept=".zip,application/zip" required>
      <button class="btn btn-primary" name="action" value="update_upload">Update installieren</button>
    </form>
    <p class="muted small">Höchstens <?= e(human_filesize(upload_limit_bytes())) ?> pro Datei (Grenze deines Servers).</p>
  <?php endif; ?>

  <h3 class="sub-title">Einstellungen</h3>
  <form method="post">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="update_auto" value="1"<?= setting('update_auto', '1') === '1' ? ' checked' : '' ?>> Einmal am Tag automatisch nach Updates suchen</label>
    <p class="muted small">
      <?php if ($updSource !== ''): ?>Gefragt wird bei <strong><?= e(update_source_label($updSource)) ?></strong><?= update_source_is_default() ? ' (offizielle Quelle)' : '' ?>.<?php endif; ?>
      Die Suche läuft nur, wenn ein Administrator die Übersicht öffnet. Dabei erfährt die Quelle nur die Adresse deines Servers und die installierte Versionsnummer, keine Daten deiner Besucher oder Inhalte.
    </p>
    <details class="help-details"<?= (!update_source_is_default() || $updSource === '') ? ' open' : '' ?>>
      <summary>Andere Update-Quelle verwenden</summary>
      <p class="muted small">Trag die Adresse eines Projekts auf GitHub oder Codeberg ein (z. B. <code>https://github.com/name/projekt</code>). Dann wird jeweils die neueste Veröffentlichung samt angehängter ZIP-Datei verwendet. Alternativ geht eine eigene JSON-Adresse wie <code>{"version": "1.3.0", "url": "https://…/baustein-cms-1.3.0.zip", "notes": "…"}</code>.<?php if (defined('CMS_UPDATE_SOURCE') && CMS_UPDATE_SOURCE !== ''): ?> Leer lassen, um die offizielle Quelle zu verwenden.<?php endif; ?></p>
      <input type="url" name="update_url" value="<?= e(setting('update_url', '')) ?>" placeholder="<?= e(defined('CMS_UPDATE_SOURCE') && CMS_UPDATE_SOURCE !== '' ? CMS_UPDATE_SOURCE : 'https://github.com/name/projekt') ?>" class="grow">
    </details>
    <p><button class="btn btn-secondary" name="action" value="update_settings">Speichern</button></p>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Server</h2>
  <?php
  $free = @disk_free_space(CMS_ROOT);
  $info = [
      'PHP-Version' => PHP_VERSION,
      'Datenbank' => db_driver() === 'mysql' ? 'MySQL / MariaDB' : 'SQLite',
      'ZIP-Erweiterung' => $zipOk ? 'vorhanden' : 'fehlt (Backups und Updates nicht möglich)',
      'Bildbearbeitung (GD)' => function_exists('imagecreatetruecolor') ? 'vorhanden' . (function_exists('imagewebp') ? ', mit WebP' : ', ohne WebP') : 'fehlt (Bilder werden nicht verkleinert)',
      'Upload-Grenze' => human_filesize(upload_limit_bytes()),
      'Freier Speicherplatz' => $free ? human_filesize((int) $free) : 'unbekannt',
      'Datei-Änderungen über die Verwaltung' => $mods ? 'erlaubt' : 'abgeschaltet (DISALLOW_FILE_MODS)',
  ];
  ?>
  <dl class="info-list">
    <?php foreach ($info as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?>
  </dl>
</section>
<?php
admin_footer();
