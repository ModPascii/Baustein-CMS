<?php
/**
 * Einstellungen → E-Mail-Gestaltung
 * Aussehen aller E-Mails (Logo, Farbe, Schrift, Fußzeile) und Texte der einzelnen E-Mails.
 */
defined('CMS') or exit;

/** Aussehen aus dem Formular (noch nicht gespeichert) */
function mail_design_from_post(): array
{
    return [
        'html' => isset($_POST['mail_html']) ? '1' : '0',
        'logo_mode' => (string) ($_POST['mail_logo_mode'] ?? 'site'),
        'logo' => (string) ($_POST['mail_logo'] ?? ''),
        'color' => valid_color($_POST['mail_color'] ?? '', '#2563eb'),
        'font' => (string) ($_POST['mail_font'] ?? 'modern'),
        'footer' => trim(str_replace(["\r\n", "\r"], "\n", (string) ($_POST['mail_footer'] ?? ''))),
    ];
}

/** Eigener Text aus dem Formular */
function mail_tpl_from_post(): array
{
    return [
        'subject' => trim(str_replace(["\r", "\n"], ' ', (string) ($_POST['subject'] ?? ''))),
        'body' => trim(str_replace(["\r\n", "\r"], "\n", (string) ($_POST['body'] ?? ''))),
    ];
}

/** Ganze Vorschau-Seite (Betreff oben, darunter die E-Mail) */
function mail_preview_page(string $subject, string $body, array $design): string
{
    $from = trim((string) setting('mail_from_name', '')) ?: site_name();
    $bar = '<div style="font:13px/1.5 system-ui,sans-serif;background:#fff;border-bottom:1px solid #e5e7eb;padding:10px 16px;color:#374151">'
        . '<div><span style="color:#6b7280">Von:</span> ' . e($from) . ' &lt;' . e(mail_from_address()) . '&gt;</div>'
        . '<div><span style="color:#6b7280">Betreff:</span> <strong>' . e($subject) . '</strong></div></div>';
    if (!$design['html']) {
        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><base target="_blank"></head><body style="margin:0;background:#fff">' . $bar
            . '<pre style="margin:0;padding:20px 16px;font:14px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap;color:#1f2937">' . e($body) . '</pre></body></html>';
    }
    $html = mail_render_html($subject, $body, $design);
    $html = str_replace('<head>', '<head><base target="_blank">', $html);
    return preg_replace('~(<body[^>]*>)~', '$1' . $bar, $html, 1);
}

/** Testmail an den angemeldeten Benutzer */
function mail_send_test(string $subject, string $body, array $designOverride = [])
{
    $to = (string) (current_user()['email'] ?? '') ?: site_contact_email();
    if ($to === '') {
        return [false, 'Es ist keine Empfänger-Adresse bekannt. Trag in deinem Profil eine E-Mail-Adresse ein.'];
    }
    $res = send_mail($to, '[Test] ' . $subject, $body, ['design' => $designOverride]);
    return $res === true
        ? [true, 'Test-E-Mail an ' . $to . ' geschickt. Schau in dein Postfach (auch in den Spam-Ordner).']
        : [false, 'Die Test-E-Mail konnte nicht gesendet werden: ' . $res];
}

function mail_design_tab_post(callable $tabUrl): void
{
    $action = (string) ($_POST['action'] ?? '');
    $templates = mail_templates();
    $key = (string) ($_POST['key'] ?? '');
    $previewKey = isset($templates[(string) ($_POST['preview_key'] ?? '')]) ? (string) $_POST['preview_key'] : (string) array_key_first($templates);

    // Aussehen ------------------------------------------------------------
    if (in_array($action, ['design_save', 'design_preview', 'design_test'], true)) {
        $d = mail_design_from_post();
        if ($action === 'design_preview') {
            [$subject, $body] = mail_template_sample($previewKey);
            header('Content-Type: text/html; charset=utf-8');
            echo mail_preview_page($subject, $body, mail_design($d));
            exit;
        }
        if ($action === 'design_test') {
            [$subject, $body] = mail_template_sample($previewKey);
            [$ok, $msg] = mail_send_test($subject, $body, $d);
            flash($ok ? 'success' : 'error', $msg . ($ok ? ' Das Aussehen ist noch nicht gespeichert.' : ''));
            redirect($tabUrl('mail_design'));
        }
        // Geprüfte Werte speichern (ungültiges Bild, Schrift usw. fallen weg)
        $clean = mail_design($d);
        set_setting('mail_html', $clean['html'] ? '1' : '0');
        foreach (['logo_mode', 'logo', 'color', 'font', 'footer'] as $k) {
            set_setting('mail_' . $k, $clean[$k]);
        }
        flash('success', 'Das Aussehen der E-Mails ist gespeichert.');
        redirect($tabUrl('mail_design'));
    }

    // Texte einzelner E-Mails -----------------------------------------------
    if (!isset($templates[$key])) {
        flash('error', 'Diese E-Mail gibt es nicht (mehr). Ist das Plugin noch aktiv?');
        redirect($tabUrl('mail_design'));
    }
    $tpl = $templates[$key];
    $custom = mail_tpl_from_post();
    $anchor = '#mail-' . $key;
    if ($action === 'tpl_preview') {
        [$subject, $body] = mail_template_sample($key, $custom);
        header('Content-Type: text/html; charset=utf-8');
        echo mail_preview_page($subject, $body, mail_design());
        exit;
    }
    if ($action === 'tpl_reset') {
        set_setting('mail_tpl_' . $key, '');
        flash('success', '„' . $tpl['label'] . '“ hat wieder den Standardtext.');
        redirect($tabUrl('mail_design') . $anchor);
    }
    $missing = [];
    foreach ((array) $tpl['required'] as $req) {
        if ($custom['body'] !== '' && strpos($custom['body'], '{' . $req . '}') === false) {
            $missing[] = '{' . $req . '}';
        }
    }
    if ($missing) {
        flash('error', 'Im Text fehlt ' . implode(' und ', $missing) . '. Ohne diesen Platzhalter funktioniert die E-Mail nicht. Der Text wurde nicht gespeichert.');
        redirect($tabUrl('mail_design') . $anchor);
    }
    if ($action === 'tpl_test') {
        [$subject, $body] = mail_template_sample($key, $custom);
        [$ok, $msg] = mail_send_test($subject, $body);
        flash($ok ? 'success' : 'error', $msg . ($ok ? ' Die Platzhalter sind mit Beispielen gefüllt. Der Text ist noch nicht gespeichert.' : ''));
        redirect($tabUrl('mail_design') . $anchor);
    }
    // Speichern: Gleich wie der Standard = nichts Eigenes speichern
    $norm = fn (string $s) => trim(str_replace(["\r\n", "\r"], "\n", $s));
    $store = [
        'subject' => $custom['subject'] === $norm((string) $tpl['subject']) ? '' : $custom['subject'],
        'body' => $custom['body'] === $norm((string) $tpl['body']) ? '' : $custom['body'],
    ];
    set_setting('mail_tpl_' . $key, $store['subject'] === '' && $store['body'] === '' ? '' : json_encode($store, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    flash('success', 'Der Text für „' . $tpl['label'] . '“ ist gespeichert.');
    redirect($tabUrl('mail_design') . $anchor);
}

function mail_design_tab_render(): void
{
    $d = mail_design();
    $templates = mail_templates();
    $groups = [];
    foreach ($templates as $k => $t) {
        $groups[$t['group']][$k] = $t;
    }
    $firstKey = (string) array_key_first($templates);
    [$sSubject, $sBody] = mail_template_sample($firstKey);
    $siteLogo = (string) setting('logo', '');
    $siteLogoSvg = (bool) preg_match('/\.svgz?$/i', $siteLogo);
    $accent = valid_color(setting('accent_color', ''), '#2563eb');
    ?>
<div class="mail-design">
  <div class="mail-design-main">
    <form method="post" class="card" id="mail-design-form">
      <h2 class="card-title">Aussehen aller E-Mails</h2>
      <?= csrf_field() ?>
      <p class="muted small">Gilt für alle E-Mails deiner Website: Kontaktformular, Formulare, Newsletter, Terminbuchung, Passwort vergessen und mehr. Rechts siehst du sofort, wie es aussieht.</p>
      <label class="check"><input type="checkbox" name="mail_html" value="1"<?= $d['html'] ? ' checked' : '' ?>>
        <span>Gestaltete E-Mails verschicken<br><small class="muted">Mit Logo, Farbe und Fußzeile. Ausgeschaltet gehen alle E-Mails als reiner Text hinaus, so wie bisher. E-Mail-Programme, die keine Gestaltung zeigen, bekommen immer auch den reinen Text.</small></span></label>

      <div class="field">
        <label for="mail_logo_mode">Oben in der E-Mail</label>
        <select id="mail_logo_mode" name="mail_logo_mode">
          <?php foreach (['site' => 'Logo der Website (aus Design)', 'own' => 'Eigenes Bild nur für E-Mails', 'name' => 'Name der Website als Text', 'none' => 'Nichts'] as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $d['logo_mode'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($siteLogo === ''): ?><small>Unter <a href="<?= e(admin_url('design')) ?>">Design</a> ist noch kein Logo eingestellt. Dann steht oben der Name der Website.</small>
        <?php elseif ($siteLogoSvg): ?><small>Dein Logo ist eine SVG-Datei. Viele E-Mail-Programme (z. B. Gmail, Outlook) zeigen SVG nicht an. Dann steht oben der Name der Website. Wähle am besten ein eigenes Bild als PNG oder JPG.</small><?php endif; ?>
      </div>
      <div class="field mail-own-logo"<?= $d['logo_mode'] === 'own' ? '' : ' hidden' ?>>
        <label>Bild für E-Mails</label>
        <?= media_input('mail_logo', $d['logo'], 'image', 'Bild wählen') ?>
        <small>Am besten PNG oder JPG, etwa 400 Pixel breit. Es wird höchstens 56 Pixel hoch angezeigt.</small>
      </div>

      <div class="form-row">
        <div class="field">
          <label for="mail_color">Farbe</label>
          <div class="color-row">
            <input type="color" id="mail_color" name="mail_color" value="<?= e($d['color']) ?>">
            <button type="button" class="btn btn-link btn-sm" id="mail-color-site" data-color="<?= e($accent) ?>">Farbe der Website</button>
          </div>
          <small>Für die Linie oben, Knöpfe und Links.</small>
        </div>
        <div class="field">
          <label for="mail_font">Schrift</label>
          <select id="mail_font" name="mail_font">
            <?php foreach (mail_fonts() as $k => $f): ?><option value="<?= e($k) ?>"<?= $d['font'] === $k ? ' selected' : '' ?>><?= e($f['label']) ?></option><?php endforeach; ?>
          </select>
          <small>Nur Schriften, die fast jedes E-Mail-Programm kennt.</small>
        </div>
      </div>

      <div class="field">
        <label for="mail_footer">Fußzeile</label>
        <textarea id="mail_footer" name="mail_footer" rows="3"><?= e($d['footer']) ?></textarea>
        <small>Steht klein unter jeder E-Mail, z. B. Adresse oder Öffnungszeiten. Platzhalter: <code>{website}</code> Name der Website, <code>{adresse}</code> Adresse der Website, <code>{jahr}</code> aktuelles Jahr. Leer = keine Fußzeile.</small>
      </div>

      <div class="field">
        <label for="preview_key">Beispiel in der Vorschau</label>
        <select id="preview_key" name="preview_key">
          <?php foreach ($groups as $g => $list): ?><optgroup label="<?= e($g) ?>"><?php foreach ($list as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t['label']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select>
      </div>

      <div class="form-actions">
        <button class="btn btn-primary" name="action" value="design_save">Aussehen speichern</button>
        <button class="btn btn-secondary" name="action" value="design_test">Test-E-Mail an mich</button>
        <button class="btn btn-ghost" name="action" value="design_preview" formtarget="mail-preview" data-preview>Vorschau</button>
      </div>
    </form>

    <div class="card">
      <h2 class="card-title">Texte der E-Mails</h2>
      <p class="muted small">Hier änderst du Betreff und Text jeder E-Mail. Wörter in geschweiften Klammern wie <code>{name}</code> sind Platzhalter: Beim Versand stehen dort die echten Angaben. Klick auf einen Platzhalter, um ihn einzufügen. Was du nicht änderst, bleibt beim Standardtext.</p>
      <?php foreach ($groups as $g => $list): ?>
        <h3 class="mail-group"><?= e($g) ?></h3>
        <?php foreach ($list as $k => $t):
            $c = mail_template_custom($k);
            $isCustom = $c['subject'] !== '' || $c['body'] !== '';
            ?>
          <details class="mail-tpl" id="mail-<?= e($k) ?>">
            <summary><strong><?= e($t['label']) ?></strong><?php if ($t['to'] !== ''): ?> <span class="muted small">an <?= e($t['to']) ?></span><?php endif; ?><?php if ($isCustom): ?> <span class="badge">eigener Text</span><?php endif; ?></summary>
            <form method="post" class="mail-tpl-form">
              <?= csrf_field() ?><input type="hidden" name="key" value="<?= e($k) ?>">
              <div class="field">
                <label for="subj-<?= e($k) ?>">Betreff</label>
                <input type="text" id="subj-<?= e($k) ?>" name="subject" value="<?= e($c['subject'] !== '' ? $c['subject'] : $t['subject']) ?>">
              </div>
              <div class="field">
                <label for="body-<?= e($k) ?>">Text</label>
                <textarea id="body-<?= e($k) ?>" name="body" rows="10" class="mono"><?= e($c['body'] !== '' ? $c['body'] : $t['body']) ?></textarea>
                <small>Leerzeile = neuer Absatz. Eine Zeile, die nur aus einem Link besteht, wird zum Knopf. Alles nach einer Zeile mit <code>-- </code> (zwei Minus und Leerzeichen) steht klein und grau darunter.</small>
              </div>
              <div class="mail-vars">
                <?php foreach (['website' => 'Name der Website'] + (array) $t['vars'] as $var => $desc): ?>
                  <button type="button" class="mail-var" data-var="{<?= e($var) ?>}" title="<?= e($desc) ?>">{<?= e($var) ?>}</button>
                  <span class="muted small"><?= e($desc) ?></span>
                <?php endforeach; ?>
              </div>
              <div class="form-actions">
                <button class="btn btn-primary" name="action" value="tpl_save">Speichern</button>
                <button class="btn btn-ghost" name="action" value="tpl_preview" formtarget="mail-preview" data-preview>Vorschau</button>
                <button class="btn btn-secondary" name="action" value="tpl_test">Test-E-Mail an mich</button>
                <?php if ($isCustom): ?><button class="btn btn-ghost danger" name="action" value="tpl_reset" data-confirm-click="Eigenen Text verwerfen und wieder den Standardtext nehmen?">Standardtext</button><?php endif; ?>
              </div>
            </form>
          </details>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  </div>

  <aside class="mail-design-preview">
    <div class="card">
      <h2 class="card-title">Vorschau</h2>
      <iframe name="mail-preview" title="Vorschau der E-Mail" sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="<?= e(mail_preview_page($sSubject, $sBody, $d)) ?>"></iframe>
      <p class="muted small">Mit Beispielangaben. Jedes E-Mail-Programm zeigt E-Mails etwas anders an. Schick dir zur Sicherheit eine Test-E-Mail.</p>
    </div>
  </aside>
</div>
<script>
(function () {
  var form = document.getElementById('mail-design-form');
  var btn = form.querySelector('[data-preview]');
  var timer;
  function refresh(f, b) { if (f.requestSubmit) { f.requestSubmit(b); } }
  function later() { clearTimeout(timer); timer = setTimeout(function () { refresh(form, btn); }, 400); }
  form.addEventListener('input', later);
  form.addEventListener('change', later);
  var mode = document.getElementById('mail_logo_mode');
  var own = form.querySelector('.mail-own-logo');
  mode.addEventListener('change', function () { own.hidden = mode.value !== 'own'; });
  // Das Bild wird über die Mediathek gesetzt, ohne input-Ereignis
  var logoInput = form.querySelector('input[name="mail_logo"]');
  var last = logoInput ? logoInput.value : '';
  setInterval(function () { if (logoInput && logoInput.value !== last) { last = logoInput.value; later(); } }, 700);
  document.getElementById('mail-color-site').addEventListener('click', function () {
    document.getElementById('mail_color').value = this.dataset.color; later();
  });

  document.querySelectorAll('.mail-tpl').forEach(function (det) {
    var f = det.querySelector('form');
    var pb = f.querySelector('[data-preview]');
    var lastField = f.querySelector('textarea');
    var t;
    f.querySelectorAll('input[type=text], textarea').forEach(function (el) {
      el.addEventListener('focus', function () { lastField = el; });
    });
    f.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { refresh(f, pb); }, 500); });
    det.addEventListener('toggle', function () { if (det.open) refresh(f, pb); });
    f.querySelectorAll('.mail-var').forEach(function (b) {
      b.addEventListener('click', function () {
        var el = lastField, v = b.dataset.var;
        var s = el.selectionStart || el.value.length, en = el.selectionEnd || s;
        el.value = el.value.slice(0, s) + v + el.value.slice(en);
        el.focus(); el.selectionStart = el.selectionEnd = s + v.length;
        refresh(f, pb);
      });
    });
  });
  if (location.hash && location.hash.indexOf('#mail-') === 0) {
    var d = document.getElementById(location.hash.slice(1));
    if (d && d.tagName === 'DETAILS') { d.open = true; }
  }
})();
</script>
<?php
}
