<?php
/**
 * Einstellungen: Allgemein, E-Mail, Weiterleitungen
 */
defined('CMS') or exit;
require_cap('manage_settings');

$tabs = ['general' => 'Allgemein', 'mail' => 'E-Mail', 'mail_design' => 'E-Mail-Gestaltung', 'redirects' => 'Weiterleitungen'];
require_once __DIR__ . '/../inc/mail-design-tab.php';
$tab = (string) ($_GET['tab'] ?? 'general');
if (!isset($tabs[$tab])) {
    $tab = 'general';
}
$tabUrl = fn (string $t) => admin_url('settings', $t === 'general' ? [] : ['tab' => $t]);
$timezones = ['Europe/Berlin', 'Europe/Vienna', 'Europe/Zurich', 'Europe/Luxembourg', 'Europe/Brussels', 'Europe/Amsterdam', 'Europe/London', 'Europe/Paris', 'Europe/Rome', 'Europe/Madrid', 'UTC'];
$errors = [];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($tab === 'mail_design') {
        mail_design_tab_post($tabUrl);
    }

    if ($tab === 'general') {
        if ($action === 'clear_cache') {
            page_cache_clear();
            flash('success', 'Der Zwischenspeicher wurde geleert.');
            redirect($tabUrl('general') . '#cache');
        }
        $title = trim((string) ($_POST['site_title'] ?? ''));
        set_setting('site_title', $title !== '' ? $title : 'Meine Website');
        set_setting('tagline', trim((string) ($_POST['tagline'] ?? '')));
        $home = (int) ($_POST['home_page'] ?? 0);
        $homePost = $home > 0 ? get_post_by_id($home) : null;
        set_setting('home_page', (string) ($homePost && $homePost['type'] === 'page' && $homePost['status'] !== 'trash' ? $home : 0));
        set_setting('posts_per_page', (string) max(1, min(50, (int) ($_POST['posts_per_page'] ?? 9))));
        set_setting('pretty_urls', isset($_POST['pretty_urls']) ? '1' : '0');
        set_setting('noindex', isset($_POST['noindex']) ? '1' : '0');
        set_setting('maintenance', isset($_POST['maintenance']) ? '1' : '0');
        $tz = (string) ($_POST['timezone'] ?? 'Europe/Berlin');
        set_setting('timezone', in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Europe/Berlin');
        set_setting('page_cache', isset($_POST['page_cache']) ? '1' : '0');
        set_setting('cache_ttl', (string) max(1, min(168, (int) ($_POST['cache_ttl'] ?? 12))));
        set_setting('stats_enabled', isset($_POST['stats_enabled']) ? '1' : '0');
        set_setting('media_webp', isset($_POST['media_webp']) ? '1' : '0');
        do_action('settings_saved');
        flash('success', 'Einstellungen gespeichert.');
        redirect($tabUrl('general'));
    }

    if ($tab === 'mail') {
        $contact = trim((string) ($_POST['contact_email'] ?? ''));
        $from = trim((string) ($_POST['mail_from'] ?? ''));
        if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die Empfänger-Adresse ist ungültig.';
        }
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die Absender-Adresse ist ungültig.';
        }
        $host = trim((string) ($_POST['smtp_host'] ?? ''));
        if ($host !== '' && !preg_match('/^[a-z0-9.\-]+$/i', $host)) {
            $errors[] = 'Der SMTP-Server darf nur aus Buchstaben, Zahlen, Punkten und Minus bestehen (z. B. smtp.example.com).';
        }
        if (!$errors) {
            set_setting('contact_email', $contact);
            set_setting('mail_from', $from);
            set_setting('mail_from_name', trim((string) ($_POST['mail_from_name'] ?? '')));
            set_setting('smtp_host', $host);
            set_setting('smtp_port', (string) max(1, min(65535, (int) ($_POST['smtp_port'] ?? 587))));
            $secure = (string) ($_POST['smtp_secure'] ?? 'tls');
            set_setting('smtp_secure', in_array($secure, ['tls', 'ssl', 'none'], true) ? $secure : 'tls');
            set_setting('smtp_user', trim((string) ($_POST['smtp_user'] ?? '')));
            $pass = (string) ($_POST['smtp_pass'] ?? '');
            if ($pass !== '' || isset($_POST['smtp_pass_clear'])) {
                set_setting('smtp_pass', $pass);
            }
            if ($action === 'test') {
                $to = site_contact_email() ?: (string) (current_user()['email'] ?? '');
                $res = $to === '' ? 'Es ist keine Empfänger-Adresse eingetragen.' : send_mail($to, 'Test-E-Mail von ' . site_name(), "Hallo,\n\ndiese Test-E-Mail zeigt: Der E-Mail-Versand von " . site_name() . " funktioniert.\n\nGesendet am " . format_date(now(), true) . ".\n");
                if ($res === true) {
                    flash('success', 'Einstellungen gespeichert und Test-E-Mail an ' . $to . ' geschickt. Schau in dein Postfach (auch in den Spam-Ordner).');
                } else {
                    flash('error', 'Einstellungen gespeichert, aber die Test-E-Mail konnte nicht gesendet werden: ' . $res);
                }
            } else {
                flash('success', 'E-Mail-Einstellungen gespeichert.');
            }
            redirect($tabUrl('mail'));
        }
    }

    if ($tab === 'redirects') {
        // Liste „Seite nicht gefunden“
        if ($action === 'nf_redirect') {
            $nf = q_one('SELECT * FROM {not_found} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            $target = trim((string) ($_POST['target'] ?? ''));
            if ($nf && $target !== '' && !preg_match('~^https?://~i', $target)) {
                $target = '/' . ltrim($target, '/');
            }
            if (!$nf) {
                flash('error', 'Diese Adresse steht nicht mehr in der Liste.');
            } elseif ($target === '' || $target === '/' . $nf['path']) {
                flash('error', 'Bitte gib an, wohin /' . $nf['path'] . ' führen soll, z. B. /kontakt.');
            } elseif (add_redirect($nf['path'], $target)) {
                flash('success', 'Besucher von /' . $nf['path'] . ' landen jetzt auf ' . $target . '.');
            }
            redirect($tabUrl('redirects') . '#nicht-gefunden');
        }
        if ($action === 'nf_delete') {
            q('DELETE FROM {not_found} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            redirect($tabUrl('redirects') . '#nicht-gefunden');
        }
        if ($action === 'nf_clear') {
            q('DELETE FROM {not_found}');
            flash('success', 'Die Liste „Seite nicht gefunden“ ist leer.');
            redirect($tabUrl('redirects') . '#nicht-gefunden');
        }
        if ($action === 'delete') {
            q('DELETE FROM {redirects} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Weiterleitung gelöscht.');
            redirect($tabUrl('redirects'));
        }
        $source = normalize_redirect_source((string) ($_POST['source'] ?? ''));
        $target = trim((string) ($_POST['target'] ?? ''));
        $code = (int) ($_POST['code'] ?? 301) === 302 ? 302 : 301;
        if ($source === '') {
            $errors[] = 'Bitte gib die alte Adresse an, z. B. /alte-seite.';
        }
        if ($target === '' || (!preg_match('~^https?://~i', $target) && !preg_match('~^/~', $target))) {
            $errors[] = 'Das Ziel muss mit / beginnen (z. B. /neue-seite) oder eine vollständige Adresse sein (https://…).';
        }
        if (!$errors) {
            if (add_redirect($source, $target, false, $code)) {
                flash('success', 'Weiterleitung von /' . $source . ' gespeichert.');
            } else {
                flash('error', 'Alte und neue Adresse sind gleich.');
            }
            redirect($tabUrl('redirects'));
        }
    }
}

admin_header('Einstellungen', 'settings');
?>
<nav class="tabs page-tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a href="<?= e($tabUrl($k)) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php foreach ($errors as $err): ?><div class="notice notice-error"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($tab === 'general'):
    $pages = q_all("SELECT id, title, status FROM {posts} WHERE type = 'page' AND status <> 'trash' ORDER BY title");
    ?>
<form method="post" class="card narrow-card">
  <?= csrf_field() ?>
  <h2 class="card-title">Allgemein</h2>
  <div class="field">
    <label for="site_title">Name der Website</label>
    <input type="text" id="site_title" name="site_title" value="<?= e(setting('site_title')) ?>" required>
  </div>
  <div class="field">
    <label for="tagline">Untertitel</label>
    <input type="text" id="tagline" name="tagline" value="<?= e(setting('tagline')) ?>">
    <small>Kurzer Satz, der deine Website beschreibt. Wird u. a. in Suchmaschinen angezeigt.</small>
  </div>

  <h2 class="card-title">Startseite &amp; Blog</h2>
  <div class="field">
    <label for="home_page">Startseite zeigt</label>
    <select id="home_page" name="home_page">
      <option value="0">Die neuesten Blog-Beiträge</option>
      <?php foreach ($pages as $pg): ?>
        <option value="<?= (int) $pg['id'] ?>"<?= (int) setting('home_page', '0') === (int) $pg['id'] ? ' selected' : '' ?>>Seite: <?= e($pg['title']) ?><?= $pg['status'] !== 'published' ? ' (Entwurf)' : '' ?></option>
      <?php endforeach; ?>
    </select>
    <small>Der Blog ist immer unter <code><?= e(url('blog')) ?></code> erreichbar.</small>
  </div>
  <div class="field">
    <label for="posts_per_page">Beiträge pro Seite</label>
    <input type="number" id="posts_per_page" name="posts_per_page" min="1" max="50" value="<?= e(setting('posts_per_page', '9')) ?>">
  </div>

  <h2 class="card-title" id="cache">Geschwindigkeit</h2>
  <label class="check"><input type="checkbox" name="page_cache" value="1"<?= setting('page_cache', '1') === '1' ? ' checked' : '' ?>>
    <span>Seiten zwischenspeichern (Cache)<br><small class="muted">Fertige Seiten werden gespeichert und Besuchern sofort ausgeliefert – das macht die Website deutlich schneller. Nach jeder Änderung im Verwaltungsbereich wird der Speicher automatisch geleert. Angemeldete Benutzer sehen immer den aktuellen Stand.</small></span></label>
  <div class="form-row">
    <div class="field">
      <label for="cache_ttl">Spätestens erneuern nach (Stunden)</label>
      <input type="number" id="cache_ttl" name="cache_ttl" min="1" max="168" value="<?= e(setting('cache_ttl', '12')) ?>">
    </div>
    <div class="field">
      <label>Zurzeit gespeichert</label>
      <p class="field-static"><?= page_cache_count() ?> Seite(n) <button class="btn btn-secondary btn-sm" form="cache-clear-form">Jetzt leeren</button></p>
    </div>
  </div>
  <label class="check"><input type="checkbox" name="media_webp" value="1"<?= setting('media_webp', '1') === '1' ? ' checked' : '' ?>>
    <span>Bilder zusätzlich als WebP speichern<br><small class="muted">Beim Hochladen werden verkleinerte Fassungen (480, 960 und 1600 Pixel breit) erzeugt. Handys laden so nur so viel, wie sie brauchen. WebP-Dateien sind meist 25–35 % kleiner.<?= function_exists('imagewebp') ? '' : ' <strong>Dein Server unterstützt WebP leider nicht – es werden JPG/PNG-Fassungen erzeugt.</strong>' ?></small></span></label>

  <h2 class="card-title">Statistik</h2>
  <label class="check"><input type="checkbox" name="stats_enabled" value="1"<?= setting('stats_enabled', '1') === '1' ? ' checked' : '' ?>>
    <span>Besucher zählen (ohne Cookies)<br><small class="muted">Zählt Seitenaufrufe, Besucher und Herkunft – ohne Cookies und ohne IP-Adressen zu speichern. Dafür ist kein Cookie-Banner nötig. Angemeldete Benutzer und Suchmaschinen-Bots werden nicht gezählt.</small></span></label>

  <h2 class="card-title">Technik</h2>
  <label class="check"><input type="checkbox" name="pretty_urls" value="1"<?= setting('pretty_urls', '1') === '1' ? ' checked' : '' ?>>
    <span>Schöne Adressen (z. B. <code>/kontakt</code>)<br><small class="muted">Benötigt Apache mit mod_rewrite oder die nginx-Regel aus der README. Wenn Seiten nach dem Aktivieren „nicht gefunden“ werden, schalte diese Option aus.</small></span></label>
  <label class="check"><input type="checkbox" name="noindex" value="1"<?= setting('noindex', '0') === '1' ? ' checked' : '' ?>>
    <span>Suchmaschinen bitten, die Website nicht aufzunehmen<br><small class="muted">Praktisch, solange die Seite noch im Aufbau ist.</small></span></label>
  <label class="check"><input type="checkbox" name="maintenance" value="1"<?= setting('maintenance', '0') === '1' ? ' checked' : '' ?>>
    <span>Wartungsmodus<br><small class="muted">Besucher sehen nur einen Hinweis. Angemeldete Benutzer sehen die normale Website.</small></span></label>
  <div class="field">
    <label for="timezone">Zeitzone</label>
    <select id="timezone" name="timezone">
      <?php foreach ($timezones as $tz): ?><option value="<?= e($tz) ?>"<?= setting('timezone', 'Europe/Berlin') === $tz ? ' selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?>
    </select>
  </div>

  <div class="form-actions"><button class="btn btn-primary" name="action" value="save">Einstellungen speichern</button></div>
</form>
<form method="post" id="cache-clear-form" hidden><?= csrf_field() ?><input type="hidden" name="action" value="clear_cache"></form>

<?php elseif ($tab === 'mail'):
    $err = (string) setting('mail_last_error', '');
    $hasPass = setting('smtp_pass', '') !== '';
    $v = fn (string $k, string $d = '') => is_post() ? (string) ($_POST[$k] ?? $d) : (string) setting($k, $d);
    ?>
<form method="post" class="card narrow-card">
  <?= csrf_field() ?>
  <?php if ($err !== ''): ?><div class="notice notice-warning"><strong>Letzter Fehler beim Versand:</strong> <?= e($err) ?></div><?php endif; ?>
  <h2 class="card-title">Empfänger</h2>
  <div class="field">
    <label for="contact_email">Nachrichten aus dem Kontaktformular gehen an</label>
    <input type="email" id="contact_email" name="contact_email" value="<?= e($v('contact_email')) ?>" placeholder="<?= e(site_contact_email()) ?>">
    <small>Leer = E-Mail-Adresse des ersten Administrators. Im Block „Kontaktformular“ kannst du pro Formular einen anderen Empfänger eintragen.</small>
  </div>

  <h2 class="card-title">Absender</h2>
  <div class="form-row">
    <div class="field">
      <label for="mail_from">Absender-Adresse</label>
      <input type="email" id="mail_from" name="mail_from" value="<?= e($v('mail_from')) ?>" placeholder="<?= e(mail_from_address()) ?>">
    </div>
    <div class="field">
      <label for="mail_from_name">Absender-Name</label>
      <input type="text" id="mail_from_name" name="mail_from_name" value="<?= e($v('mail_from_name')) ?>" placeholder="<?= e(site_name()) ?>">
    </div>
  </div>
  <p class="muted small">Tipp: Nimm eine Adresse deiner eigenen Domain. E-Mails von fremden Adressen landen oft im Spam.</p>
  <p class="muted small">Logo, Farbe und Texte der E-Mails stellst du unter <a href="<?= e($tabUrl('mail_design')) ?>">E-Mail-Gestaltung</a> ein.</p>

  <h2 class="card-title">Postausgangsserver (SMTP)</h2>
  <p class="muted small">Optional, aber empfohlen: Mit den SMTP-Daten deines E-Mail-Postfachs (findest du beim Hoster bzw. E-Mail-Anbieter) kommen E-Mails viel zuverlässiger an. Leer lassen = Versand über den Webserver (PHP <code>mail()</code>).</p>
  <div class="form-row">
    <div class="field">
      <label for="smtp_host">SMTP-Server</label>
      <input type="text" id="smtp_host" name="smtp_host" value="<?= e($v('smtp_host')) ?>" placeholder="z. B. smtp.ionos.de">
    </div>
    <div class="field">
      <label for="smtp_port">Port</label>
      <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" value="<?= e($v('smtp_port', '587')) ?>">
    </div>
  </div>
  <div class="field">
    <label for="smtp_secure">Verschlüsselung</label>
    <select id="smtp_secure" name="smtp_secure">
      <?php foreach (['tls' => 'STARTTLS (meist Port 587) – empfohlen', 'ssl' => 'SSL/TLS (meist Port 465)', 'none' => 'Keine (nicht empfohlen)'] as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $v('smtp_secure', 'tls') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="form-row">
    <div class="field">
      <label for="smtp_user">Benutzername</label>
      <input type="text" id="smtp_user" name="smtp_user" value="<?= e($v('smtp_user')) ?>" autocomplete="off" placeholder="meist die E-Mail-Adresse">
    </div>
    <div class="field">
      <label for="smtp_pass">Passwort</label>
      <input type="password" id="smtp_pass" name="smtp_pass" value="" autocomplete="new-password" placeholder="<?= $hasPass ? '•••••••• (gespeichert)' : '' ?>">
      <?php if ($hasPass): ?><small><label class="check inline"><input type="checkbox" name="smtp_pass_clear" value="1"> Gespeichertes Passwort entfernen</label></small><?php endif; ?>
    </div>
  </div>
  <p class="muted small">Das Passwort wird in der Datenbank gespeichert. Nutze am besten ein eigenes Postfach nur für die Website.</p>

  <div class="form-actions">
    <button class="btn btn-primary" name="action" value="save">Speichern</button>
    <button class="btn btn-secondary" name="action" value="test">Speichern und Test-E-Mail senden</button>
  </div>
</form>

<?php elseif ($tab === 'mail_design'):
    mail_design_tab_render();
    ?>

<?php else:
    $redirects = q_all('SELECT * FROM {redirects} ORDER BY created_at DESC, id DESC');
    $notFound = q_all('SELECT * FROM {not_found} ORDER BY hits DESC, last_seen DESC LIMIT 50');
    $notFoundTotal = (int) q_val('SELECT COUNT(*) FROM {not_found}');
    // Öffentliche Adressen für Vorschläge und die Auswahlliste beim Tippen
    $routes = [];
    foreach (['page', 'post'] as $pt) {
        foreach (query_posts($pt, 5000) as $pp) {
            $rt = public_route_of($pp);
            if ($rt !== null) {
                $routes[] = $rt;
            }
        }
    }
    ?>
<div class="card" id="nicht-gefunden">
  <h2 class="card-title">Seite nicht gefunden</h2>
  <p class="muted small">Diese Adressen haben Besucher aufgerufen, aber es gibt sie auf deiner Website nicht. Oft sind das alte Links von anderen Websites oder aus Google. Trag ein, wohin sie führen sollen. Baustein schlägt eine passende Seite vor, wenn es eine ähnliche gibt.</p>
  <?php if (!$notFound): ?>
    <p class="muted">Bisher hat niemand eine Adresse aufgerufen, die es nicht gibt.</p>
  <?php else: ?>
    <datalist id="bs-routes"><?php foreach ($routes as $rt): ?><option value="/<?= e($rt) ?>"><?php endforeach; ?></datalist>
    <div class="table-wrap">
    <table class="table nf-table">
      <thead><tr><th>Adresse</th><th class="num">Aufrufe</th><th class="hide-sm">Zuletzt</th><th>Weiterleiten nach</th><th class="col-actions"></th></tr></thead>
      <tbody>
      <?php foreach ($notFound as $nf):
          $suggest = suggest_redirect_target((string) $nf['path'], $routes); ?>
        <tr>
          <td><code>/<?= e($nf['path']) ?></code><?php if ($nf['referrer'] !== ''): ?><div class="row-sub">Link auf <?= strpos($nf['referrer'], '/') === 0 ? 'deiner Seite <code>' . e($nf['referrer']) . '</code>' : e($nf['referrer']) ?></div><?php endif; ?></td>
          <td class="num"><?= (int) $nf['hits'] ?></td>
          <td class="hide-sm nowrap"><?= e(format_date($nf['last_seen'])) ?></td>
          <td>
            <form method="post" class="nf-form">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $nf['id'] ?>">
              <input type="text" name="target" value="<?= e($suggest) ?>" list="bs-routes" placeholder="/neue-seite" aria-label="Ziel für /<?= e($nf['path']) ?>" required>
              <button class="btn btn-sm btn-primary" name="action" value="nf_redirect">Weiterleiten</button>
            </form>
          </td>
          <td class="col-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $nf['id'] ?>"><button class="btn btn-sm btn-ghost" name="action" value="nf_delete" title="Aus der Liste entfernen, z. B. bei einem Tippfehler">Entfernen</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <form method="post" class="nf-clear" data-confirm="Die ganze Liste „Seite nicht gefunden“ leeren?">
      <?= csrf_field() ?>
      <?php if ($notFoundTotal > count($notFound)): ?><span class="muted small">Die <?= count($notFound) ?> häufigsten von <?= $notFoundTotal ?> Adressen. </span><?php endif; ?>
      <button class="btn btn-sm btn-ghost danger" name="action" value="nf_clear">Liste leeren</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2 class="card-title">Neue Weiterleitung</h2>
  <p class="muted small">Leitet Besucher von einer alten Adresse auf eine neue um – z. B. nach einem Umzug von einer anderen Website. Wenn du die Adresse einer veröffentlichten Seite änderst, legt Baustein die Weiterleitung automatisch an.</p>
  <form method="post" class="redirect-form">
    <?= csrf_field() ?>
    <div class="field"><label for="source">Alte Adresse</label><input type="text" id="source" name="source" value="<?= e((string) ($_POST['source'] ?? '')) ?>" placeholder="/alte-seite" required></div>
    <div class="field"><label for="target">Neues Ziel</label><input type="text" id="target" name="target" value="<?= e((string) ($_POST['target'] ?? '')) ?>" placeholder="/neue-seite oder https://…" required></div>
    <div class="field"><label for="code">Art</label>
      <select id="code" name="code"><option value="301">Dauerhaft (301)</option><option value="302"<?= (int) ($_POST['code'] ?? 301) === 302 ? ' selected' : '' ?>>Vorübergehend (302)</option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn btn-primary" name="action" value="add">Hinzufügen</button></div>
  </form>
</div>
<?php if ($redirects): ?>
  <div class="card table-card">
    <table class="table">
      <thead><tr><th>Alte Adresse</th><th>Ziel</th><th class="num hide-sm">Aufrufe</th><th class="hide-sm">Angelegt</th><th class="col-actions"></th></tr></thead>
      <tbody>
      <?php foreach ($redirects as $r): ?>
        <tr>
          <td><code>/<?= e($r['source']) ?></code><?php if ((int) $r['auto']): ?> <span class="badge" title="Automatisch angelegt, weil sich die Adresse geändert hat">automatisch</span><?php endif; ?><?php if ((int) $r['code'] === 302): ?> <span class="badge">302</span><?php endif; ?></td>
          <td><code><?= e($r['target']) ?></code></td>
          <td class="num hide-sm"><?= (int) $r['hits'] ?></td>
          <td class="hide-sm nowrap"><?= e(format_date($r['created_at'])) ?></td>
          <td class="col-actions"><form method="post" data-confirm="Weiterleitung von /<?= e($r['source']) ?> löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php else: ?>
  <p class="muted">Noch keine Weiterleitungen.</p>
<?php endif; ?>
<?php endif;
admin_footer();
