<?php
/**
 * Plugin Name: Ankündigungsleiste & Hinweisbox
 * Description: Zeigt eine farbige Leiste oben auf jeder Seite (z. B. für Angebote oder Öffnungszeiten) und fügt den Block „Hinweisbox“ hinzu. Gleichzeitig ein Beispiel, wie man eigene Plugins schreibt.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/* 1. Eigenen Block registrieren ------------------------------------------- */
register_block('notice', [
    'label' => 'Hinweisbox',
    'icon' => bs_icon('notice'),
    'category' => 'plugins',
    'description' => 'Farbig hervorgehobener Hinweis',
    'fields' => [
        ['name' => 'style', 'type' => 'select', 'label' => 'Art', 'default' => 'info', 'half' => true,
            'options' => ['info' => 'Info (blau)', 'success' => 'Erfolg (grün)', 'warning' => 'Achtung (gelb)', 'danger' => 'Wichtig (rot)']],
        ['name' => 'title', 'type' => 'text', 'label' => 'Titel (optional)', 'half' => true, 'summary' => true],
        ['name' => 'text', 'type' => 'richtext', 'label' => 'Text'],
    ],
    'render' => function (array $d) {
        $style = bd_choice($d, 'style', ['info', 'success', 'warning', 'danger'], 'info');
        $icons = ['info' => 'ℹ️', 'success' => '✅', 'warning' => '⚠️', 'danger' => '❗'];
        $title = trim((string) bd($d, 'title'));
        $text = sanitize_html((string) bd($d, 'text'));
        if ($title === '' && $text === '') {
            return '';
        }
        return '<div class="notice-box notice-' . $style . '" role="note"><span class="nb-icon" aria-hidden="true">' . $icons[$style] . '</span><div>'
            . ($title !== '' ? '<strong class="nb-title">' . e($title) . '</strong>' : '')
            . '<div class="rt">' . $text . '</div></div></div>';
    },
]);

/* 2. CSS für Block und Leiste --------------------------------------------- */
add_action('head', function () {
    echo '<style>
.notice-box{display:flex;gap:.9rem;padding:1.1rem 1.25rem;border-radius:var(--radius);border:1px solid;line-height:1.6}
.notice-box .nb-icon{font-size:1.3rem;line-height:1.3}
.notice-box .nb-title{display:block;margin-bottom:.2rem}
.notice-info{background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a}
.notice-success{background:#f0fdf4;border-color:#bbf7d0;color:#14532d}
.notice-warning{background:#fffbeb;border-color:#fde68a;color:#78350f}
.notice-danger{background:#fef2f2;border-color:#fecaca;color:#7f1d1d}
.ann-bar{background:var(--accent);color:var(--accent-contrast);text-align:center;padding:.55rem 1rem;font-size:.95rem;font-weight:600}
.ann-bar a{color:inherit;text-decoration:underline;text-underline-offset:3px;margin-left:.4rem}
</style>' . "\n";
});

/* 3. Ankündigungsleiste ausgeben ------------------------------------------- */
add_action('body_open', function () {
    if (setting('ann_enabled', '0') !== '1') {
        return;
    }
    $text = trim((string) setting('ann_text', ''));
    if ($text === '') {
        return;
    }
    $link = resolve_link((string) setting('ann_link', ''));
    echo '<div class="ann-bar" role="region" aria-label="Ankündigung">' . e($text)
        . ($link !== '' ? '<a href="' . e($link) . '">' . e(setting('ann_link_text', 'Mehr erfahren')) . ' →</a>' : '')
        . '</div>';
});

/* 4. Einstellungsseite im Verwaltungsbereich ---------------------------- */
add_admin_page('ankuendigung', 'Ankündigung', function () {
    if (is_post()) {
        // Das Sicherheits-Token wurde bereits vom CMS geprüft.
        set_setting('ann_enabled', isset($_POST['ann_enabled']) ? '1' : '0');
        set_setting('ann_text', trim((string) ($_POST['ann_text'] ?? '')));
        set_setting('ann_link', trim((string) ($_POST['ann_link'] ?? '')));
        set_setting('ann_link_text', trim((string) ($_POST['ann_link_text'] ?? '')));
        flash('success', 'Ankündigung gespeichert.');
        redirect(admin_url('plugin', ['slug' => 'ankuendigung']));
    }
    ?>
    <form method="post" class="card narrow-card">
      <?= csrf_field() ?>
      <h2 class="card-title">Ankündigungsleiste</h2>
      <label class="check"><input type="checkbox" name="ann_enabled" value="1"<?= setting('ann_enabled', '0') === '1' ? ' checked' : '' ?>> Leiste anzeigen</label>
      <div class="field"><label for="ann_text">Text</label>
        <input type="text" id="ann_text" name="ann_text" value="<?= e(setting('ann_text', '')) ?>" placeholder="z. B. Sommerpause vom 1. bis 14. August"></div>
      <div class="form-row">
        <div class="field"><label for="ann_link">Link (optional)</label><input type="text" id="ann_link" name="ann_link" value="<?= e(setting('ann_link', '')) ?>" placeholder="/kontakt"></div>
        <div class="field"><label for="ann_link_text">Link-Text</label><input type="text" id="ann_link_text" name="ann_link_text" value="<?= e(setting('ann_link_text', 'Mehr erfahren')) ?>"></div>
      </div>
      <p class="muted small">Die Leiste erscheint ganz oben auf jeder Seite in deiner Akzentfarbe.</p>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <?php
});
