<?php
/**
 * Design: Theme wählen und anpassen
 */
defined('CMS') or exit;
require_cap('manage_design');

$themes = list_themes();
$fonts = font_stacks();

require_once CMS_ROOT . '/core/system.php';
$canInstall = file_mods_allowed() && zip_available();

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload') {
        try {
            $f = $_FILES['package'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException(upload_error_text((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE)));
            }
            $new = install_package((string) $f['tmp_name'], (string) $f['name'], 'theme', isset($_POST['overwrite']));
            if (isset($themes[$new])) {
                flash('success', 'Theme „' . $new . '“ wurde aktualisiert.' . ($new === active_theme() ? '' : ' Klicke auf „Aktivieren“, um es zu benutzen.'));
            } else {
                flash('success', 'Theme „' . $new . '“ wurde installiert. Klicke auf „Aktivieren“, um es zu benutzen.');
            }
        } catch (Throwable $e) {
            flash('error', 'Installation fehlgeschlagen: ' . $e->getMessage());
        }
        redirect(admin_url('design'));
    }
    if ($action === 'delete') {
        $t = (string) ($_POST['theme'] ?? '');
        if (isset($themes[$t]) && $t !== active_theme() && $t !== 'standard') {
            try {
                delete_package('theme', $t);
                flash('success', 'Theme „' . $themes[$t]['name'] . '“ wurde gelöscht.');
            } catch (Throwable $e) {
                flash('error', $e->getMessage());
            }
        }
        redirect(admin_url('design'));
    }
    if ($action === 'activate') {
        $t = (string) ($_POST['theme'] ?? '');
        if (isset($themes[$t])) {
            set_setting('theme', $t);
            flash('success', 'Theme „' . $themes[$t]['name'] . '“ ist jetzt aktiv.');
        }
    } elseif ($action === 'customize') {
        $mediaOk = function ($v) {
            $v = trim((string) $v);
            return ($v === '' || (strpos($v, '..') === false && preg_match('~^(uploads/|https?://)~', $v))) ? $v : '';
        };
        set_setting('accent_color', valid_color($_POST['accent_color'] ?? '', '#2563eb'));
        set_setting('font_body', isset($fonts[$_POST['font_body'] ?? '']) ? $_POST['font_body'] : 'system');
        set_setting('font_heading', isset($fonts[$_POST['font_heading'] ?? '']) ? $_POST['font_heading'] : 'system');
        set_setting('button_shape', in_array($_POST['button_shape'] ?? '', ['square', 'soft', 'round'], true) ? $_POST['button_shape'] : 'soft');
        set_setting('header_style', in_array($_POST['header_style'] ?? '', ['light', 'dark', 'accent'], true) ? $_POST['header_style'] : 'light');
        set_setting('logo', $mediaOk($_POST['logo'] ?? ''));
        set_setting('logo_height', (string) max(16, min(160, (int) ($_POST['logo_height'] ?? 40))));
        set_setting('favicon', $mediaOk($_POST['favicon'] ?? ''));
        set_setting('footer_text', trim((string) ($_POST['footer_text'] ?? '')));
        set_setting('show_search', isset($_POST['show_search']) ? '1' : '0');
        $socialBad = [];
        foreach (social_networks() as $key => $net) {
            $in = trim((string) ($_POST['social'][$key] ?? ''));
            $url = social_link_normalize($key, $in);
            if ($in !== '' && $url === '') {
                $socialBad[$net['label']] = $net['example'];
                continue; // bisherige Adresse behalten
            }
            set_setting('social_' . $key, $url);
        }
        if (user_can('unfiltered_html')) {
            set_setting('custom_css', (string) ($_POST['custom_css'] ?? ''));
        }
        flash('success', 'Design gespeichert.');
        if ($socialBad) {
            flash('error', 'Nicht übernommen: ' . implode(', ', array_keys($socialBad)) . '. Bitte trag die vollständige Adresse ein, z. B. ' . reset($socialBad) . '.');
        }
    }
    redirect(admin_url('design'));
}

$active = active_theme();
$accent = valid_color(setting('accent_color', ''), '#2563eb');
$presets = ['#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0d9488', '#0891b2', '#334155'];

admin_header('Design', 'design', [
    'actions' => '<a class="btn btn-secondary" href="' . e(url('')) . '" target="_blank" rel="noopener">Website ansehen ↗</a>',
]);
?>
<section class="card">
  <h2 class="card-title">Themes</h2>
  <div class="themes">
    <?php foreach ($themes as $slug => $t):
        $pv = (array) $t['preview']; ?>
      <div class="theme<?= $slug === $active ? ' is-active' : '' ?>">
        <div class="theme-preview" style="background:<?= e(valid_color($pv[0] ?? '', '#ffffff')) ?>;color:<?= e(valid_color($pv[1] ?? '', '#111111')) ?>">
          <div class="tp-bar"><span></span><i></i><i></i><i></i></div>
          <div class="tp-hero" style="background:<?= e(valid_color($pv[2] ?? '', '#2563eb')) ?>"></div>
          <div class="tp-lines"><i></i><i></i><i style="width:60%"></i></div>
        </div>
        <div class="theme-info">
          <strong><?= e($t['name']) ?></strong>
          <p class="muted small"><?= e($t['description']) ?></p>
          <?php if ($slug === $active): ?>
            <span class="badge badge-published">Aktiv</span>
          <?php else: ?>
            <form method="post" class="theme-actions"><?= csrf_field() ?><input type="hidden" name="theme" value="<?= e($slug) ?>"><button class="btn btn-secondary btn-sm" name="action" value="activate">Aktivieren</button>
              <?php if ($canInstall && $slug !== 'standard'): ?><button class="btn btn-ghost btn-sm danger" name="action" value="delete" data-confirm-click="Theme „<?= e($t['name']) ?>“ endgültig vom Server löschen?">Löschen</button><?php endif; ?>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($canInstall): ?>
    <details class="upload-card">
      <summary class="btn btn-secondary btn-sm">+ Theme hochladen (ZIP)</summary>
      <form method="post" enctype="multipart/form-data" class="inline-form">
        <?= csrf_field() ?>
        <input type="file" name="package" accept=".zip,application/zip" required>
        <label class="check"><input type="checkbox" name="overwrite" value="1"> Vorhandene Version ersetzen (Update)</label>
        <button class="btn btn-primary btn-sm" name="action" value="upload">Installieren</button>
      </form>
      <p class="muted small">Ein Theme ist ein Ordner mit einer <code>theme.json</code> und Vorlagen-Dateien. Wie du eigene Themes baust, steht in der README. Themes enthalten Programmcode – installiere nur Themes aus vertrauenswürdigen Quellen.</p>
    </details>
  <?php endif; ?>
</section>

<form method="post" class="card design-form">
  <?= csrf_field() ?>
  <h2 class="card-title">Anpassen</h2>

  <div class="form-grid">
    <div>
      <h3>Farben &amp; Formen</h3>
      <div class="field">
        <label for="accent_color">Akzentfarbe</label>
        <div class="color-row">
          <input type="color" id="accent_color" name="accent_color" value="<?= e($accent) ?>">
          <div class="swatches">
            <?php foreach ($presets as $c): ?>
              <button type="button" class="swatch" style="background:<?= e($c) ?>" data-color="<?= e($c) ?>" title="<?= e($c) ?>"></button>
            <?php endforeach; ?>
          </div>
        </div>
        <small>Für Buttons, Links und Hervorhebungen.</small>
      </div>
      <div class="field">
        <label>Form der Buttons</label>
        <div class="radio-cards">
          <?php foreach (['square' => 'Eckig', 'soft' => 'Abgerundet', 'round' => 'Rund'] as $k => $label): ?>
            <label class="radio-card"><input type="radio" name="button_shape" value="<?= e($k) ?>"<?= setting('button_shape', 'soft') === $k ? ' checked' : '' ?>><span class="rc-demo rc-<?= e($k) ?>"><?= e($label) ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label for="header_style">Kopfzeile</label>
        <select id="header_style" name="header_style">
          <?php foreach (['light' => 'Hell', 'dark' => 'Dunkel', 'accent' => 'Akzentfarbe'] as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= setting('header_style', 'light') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="show_search" value="1"<?= setting('show_search', '1') === '1' ? ' checked' : '' ?>> Suche in der Kopfzeile anzeigen</label>
    </div>

    <div>
      <h3>Schriften</h3>
      <p class="muted small">Alle Schriften sind auf den Geräten der Besucher vorhanden – es werden keine Schriften von Google o. Ä. geladen (datenschutzfreundlich).</p>
      <div class="field">
        <label for="font_heading">Überschriften</label>
        <select id="font_heading" name="font_heading">
          <?php foreach ($fonts as $k => $f): ?>
            <option value="<?= e($k) ?>" style="font-family:<?= e($f['css']) ?>"<?= setting('font_heading', 'system') === $k ? ' selected' : '' ?>><?= e($f['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="font_body">Fließtext</label>
        <select id="font_body" name="font_body">
          <?php foreach ($fonts as $k => $f): ?>
            <option value="<?= e($k) ?>" style="font-family:<?= e($f['css']) ?>"<?= setting('font_body', 'system') === $k ? ' selected' : '' ?>><?= e($f['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="font-sample" id="font-sample">
        <strong style="font-family:<?= e($fonts[setting('font_heading', 'system')]['css'] ?? '') ?>">Überschrift Beispiel</strong>
        <p style="font-family:<?= e($fonts[setting('font_body', 'system')]['css'] ?? '') ?>">Franz jagt im komplett verwahrlosten Taxi quer durch Bayern.</p>
      </div>
    </div>

    <div>
      <h3>Logo &amp; Symbol</h3>
      <div class="field">
        <label>Logo</label>
        <?= media_input('logo', (string) setting('logo', ''), 'image', 'Logo wählen') ?>
        <small>Ohne Logo wird der Name der Website angezeigt.</small>
      </div>
      <div class="field">
        <label for="logo_height">Logo-Höhe (Pixel)</label>
        <input type="number" id="logo_height" name="logo_height" min="16" max="160" value="<?= e(setting('logo_height', '40')) ?>">
      </div>
      <div class="field">
        <label>Browser-Symbol (Favicon)</label>
        <?= media_input('favicon', (string) setting('favicon', ''), 'image', 'Symbol wählen') ?>
        <small>Quadratisches Bild, z. B. 512 × 512 Pixel (PNG).</small>
      </div>
    </div>

    <div>
      <h3>Fußzeile</h3>
      <div class="field">
        <label for="footer_text">Text in der Fußzeile</label>
        <input type="text" id="footer_text" name="footer_text" value="<?= e(setting('footer_text', '© {jahr} {name}')) ?>">
        <small>Platzhalter: <code>{jahr}</code> und <code>{name}</code>. Darunter steht immer „Erstellt mit Baustein CMS · © Pascii“.</small>
      </div>
      <?php if (user_can('unfiltered_html')): ?>
      <div class="field">
        <label for="custom_css">Eigenes CSS</label>
        <textarea id="custom_css" name="custom_css" rows="8" class="code" spellcheck="false" placeholder=".site-header { … }"><?= e(setting('custom_css', '')) ?></textarea>
        <small>Für Fortgeschrittene: eigene Stilregeln, die zuletzt geladen werden.</small>
      </div>
      <?php endif; ?>
    </div>

    <div class="span-all">
      <h3>Social Media</h3>
      <p class="muted small">Trag die Adressen deiner Profile ein. Die Symbole erscheinen dann in der Fußzeile. Leere Felder werden nicht angezeigt. Es werden nur Links gesetzt, es gehen keine Daten an die Netzwerke.</p>
      <div class="social-grid">
        <?php foreach (social_networks() as $key => $net): ?>
          <div class="field">
            <label for="social_<?= e($key) ?>"><span class="social-ico"><?= social_icon($key, 15) ?></span> <?= e($net['label']) ?></label>
            <input type="text" id="social_<?= e($key) ?>" name="social[<?= e($key) ?>]" value="<?= e(setting('social_' . $key, '')) ?>" placeholder="<?= e($net['example']) ?>" autocomplete="off" spellcheck="false">
            <?php if ($key === 'whatsapp'): ?><small>Handynummer, am besten mit Ländervorwahl. Ohne Vorwahl wird +49 (Deutschland) angenommen.</small><?php elseif ($net['handle'] !== ''): ?><small>Adresse oder kurz <code>@deinname</code></small><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="form-actions"><button class="btn btn-primary" name="action" value="customize">Design speichern</button></div>
</form>
<script>
(function () {
  var input = document.getElementById('accent_color');
  document.querySelectorAll('.swatch').forEach(function (b) {
    b.addEventListener('click', function () { input.value = b.dataset.color; });
  });
  var stacks = <?= json_encode(array_map(function ($f) { return $f['css']; }, $fonts), JSON_HEX_TAG) ?>;
  var sample = document.getElementById('font-sample');
  ['font_heading', 'font_body'].forEach(function (id) {
    document.getElementById(id).addEventListener('change', function () {
      sample.querySelector(id === 'font_heading' ? 'strong' : 'p').style.fontFamily = stacks[this.value];
    });
  });
})();
</script>
<?php
admin_footer();
