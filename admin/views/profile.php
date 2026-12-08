<?php
/**
 * Eigenes Profil, Passwort ändern und Zwei-Faktor-Anmeldung
 */
defined('CMS') or exit;

$me = current_user();
$errors = [];
$errors2fa = [];
$action = (string) ($_POST['action'] ?? 'profile');

if (is_post()) {
    csrf_check();

    if ($action === '2fa_start') {
        $_SESSION['2fa_setup'] = totp_new_secret();
        redirect(admin_url('profile') . '#zwei-faktor');
    }
    if ($action === '2fa_cancel') {
        unset($_SESSION['2fa_setup']);
        redirect(admin_url('profile') . '#zwei-faktor');
    }
    if ($action === '2fa_confirm' && !empty($_SESSION['2fa_setup'])) {
        $step = totp_verify((string) $_SESSION['2fa_setup'], (string) ($_POST['code'] ?? ''));
        if ($step > 0) {
            [$plain, $hashes] = totp_backup_codes();
            q('UPDATE {users} SET totp_secret = ?, totp_backup = ?, totp_last = ? WHERE id = ?', [$_SESSION['2fa_setup'], json_encode($hashes), $step, $me['id']]);
            unset($_SESSION['2fa_setup']);
            $_SESSION['2fa_codes'] = $plain;
            flash('success', 'Die Zwei-Faktor-Anmeldung ist jetzt aktiv.');
            redirect(admin_url('profile') . '#zwei-faktor');
        }
        $errors2fa[] = 'Der Code stimmt nicht. Prüfe, ob die Uhrzeit auf deinem Handy stimmt, und gib den aktuellen Code ein.';
    }
    if (in_array($action, ['2fa_disable', '2fa_codes'], true)) {
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $me['password'])) {
            $errors2fa[] = 'Bitte gib zur Bestätigung dein aktuelles Passwort richtig ein.';
        } elseif ($action === '2fa_disable') {
            q("UPDATE {users} SET totp_secret = '', totp_backup = NULL, totp_last = 0 WHERE id = ?", [$me['id']]);
            flash('success', 'Die Zwei-Faktor-Anmeldung ist ausgeschaltet.');
            redirect(admin_url('profile') . '#zwei-faktor');
        } else {
            [$plain, $hashes] = totp_backup_codes();
            q('UPDATE {users} SET totp_backup = ? WHERE id = ?', [json_encode($hashes), $me['id']]);
            $_SESSION['2fa_codes'] = $plain;
            flash('success', 'Neue Notfall-Codes erzeugt. Die alten gelten nicht mehr.');
            redirect(admin_url('profile') . '#zwei-faktor');
        }
    }

    if ($action === 'admin_theme') {
        set_admin_theme((string) ($_POST['admin_theme'] ?? ''));
        flash('success', 'Darstellung gespeichert.');
        redirect(admin_url('profile') . '#darstellung');
    }

    if ($action === 'profile') {
        $display = trim((string) ($_POST['display_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $new2 = (string) ($_POST['new_password2'] ?? '');

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die E-Mail-Adresse ist ungültig.';
        } elseif ($email !== '' && q_val('SELECT id FROM {users} WHERE email = ? AND id <> ?', [$email, $me['id']])) {
            $errors[] = 'Diese E-Mail-Adresse wird schon verwendet.';
        }
        $data = ['display_name' => $display, 'email' => $email];
        if ($new !== '') {
            if (!password_verify($current, $me['password'])) {
                $errors[] = 'Das aktuelle Passwort ist falsch.';
            } elseif ($pp = password_problem($new)) {
                $errors[] = $pp;
            } elseif ($new !== $new2) {
                $errors[] = 'Die neuen Passwörter stimmen nicht überein.';
            } else {
                $data['password'] = password_hash($new, PASSWORD_DEFAULT);
            }
        }
        if (!$errors) {
            db_update('users', $data, 'id = ?', [$me['id']]);
            if (isset($data['password'])) {
                session_regenerate_id(true);
            }
            flash('success', isset($data['password']) ? 'Profil und Passwort gespeichert.' : 'Profil gespeichert.');
            redirect(admin_url('profile'));
        }
    }
}

$has2fa = user_has_2fa($me);
$setupSecret = (string) ($_SESSION['2fa_setup'] ?? '');
$newCodes = $_SESSION['2fa_codes'] ?? null;
unset($_SESSION['2fa_codes']);
$backupLeft = count(json_decode((string) ($me['totp_backup'] ?? '[]'), true) ?: []);

admin_header('Mein Profil', '');
?>
<form method="post" class="card narrow-card">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="profile">
  <?php foreach ($errors as $err): ?><div class="notice notice-error"><?= e($err) ?></div><?php endforeach; ?>
  <h2 class="card-title">Profil</h2>
  <div class="field"><label>Benutzername</label><input type="text" value="<?= e($me['username']) ?>" disabled></div>
  <div class="form-row">
    <div class="field"><label for="display_name">Anzeigename</label><input type="text" id="display_name" name="display_name" value="<?= e($action === 'profile' && isset($_POST['display_name']) ? $_POST['display_name'] : $me['display_name']) ?>"></div>
    <div class="field"><label for="email">E-Mail</label><input type="email" id="email" name="email" value="<?= e($action === 'profile' && isset($_POST['email']) ? $_POST['email'] : $me['email']) ?>">
      <small>Wird für „Passwort vergessen“ gebraucht.</small></div>
  </div>
  <h2 class="card-title">Passwort ändern</h2>
  <div class="field"><label for="current_password">Aktuelles Passwort</label><input type="password" id="current_password" name="current_password" autocomplete="current-password"></div>
  <div class="form-row">
    <div class="field"><label for="new_password">Neues Passwort</label><input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password"></div>
    <div class="field"><label for="new_password2">Wiederholen</label><input type="password" id="new_password2" name="new_password2" minlength="8" autocomplete="new-password"></div>
  </div>
  <p class="muted small">Leer lassen, wenn du das Passwort nicht ändern möchtest.</p>
  <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
</form>

<form method="post" class="card narrow-card" id="darstellung">
  <h2 class="card-title"><?= admin_icon('moon') ?> Darstellung der Verwaltung</h2>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="admin_theme">
  <p class="muted">Gilt nur für diesen Verwaltungsbereich und nur für dich. Deine Website sieht für Besucher weiterhin genauso aus wie vorher.</p>
  <div class="theme-choice">
    <?php foreach (admin_theme_names() as $key => $label): ?>
      <label class="theme-option">
        <input type="radio" name="admin_theme" value="<?= e($key) ?>"<?= admin_theme($me) === $key ? ' checked' : '' ?>>
        <span class="to-demo to-<?= e($key) ?>" aria-hidden="true"><i></i><b></b></span>
        <span class="to-label"><?= e($label) ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <p class="muted small">„Wie mein Gerät“ folgt der Einstellung deines Computers oder Handys, zum Beispiel abends automatisch dunkel. Schnell umschalten kannst du auch mit dem Mond-Symbol oben rechts.</p>
  <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
</form>

<section class="card narrow-card" id="zwei-faktor">
  <h2 class="card-title"><?= admin_icon('shield') ?> Zwei-Faktor-Anmeldung</h2>
  <?php foreach ($errors2fa as $err): ?><div class="notice notice-error"><?= e($err) ?></div><?php endforeach; ?>

  <?php if ($newCodes): ?>
    <div class="notice notice-warning"><strong>Notiere dir jetzt diese Notfall-Codes</strong> und bewahre sie sicher auf (z. B. ausgedruckt). Damit kommst du in dein Konto, falls dein Handy verloren geht. Jeder Code funktioniert nur einmal. Sie werden nur jetzt angezeigt.</div>
    <ol class="backup-codes"><?php foreach ($newCodes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ol>
    <p><button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Drucken</button></p>
  <?php endif; ?>

  <?php if ($has2fa): ?>
    <p><span class="badge badge-published">Aktiv</span> Bei der Anmeldung wird zusätzlich ein Code aus deiner Authenticator-App abgefragt. Noch <?= $backupLeft ?> Notfall-Code<?= $backupLeft === 1 ? '' : 's' ?> übrig.</p>
    <form method="post" class="inline-form">
      <?= csrf_field() ?>
      <div class="field"><label for="pw2fa">Aktuelles Passwort zur Bestätigung</label><input type="password" id="pw2fa" name="current_password" autocomplete="current-password" required></div>
      <div class="form-actions">
        <button class="btn btn-secondary" name="action" value="2fa_codes">Neue Notfall-Codes erzeugen</button>
        <button class="btn btn-ghost danger" name="action" value="2fa_disable">Zwei-Faktor-Anmeldung ausschalten</button>
      </div>
    </form>
  <?php elseif ($setupSecret !== ''):
      require_once CMS_ROOT . '/core/qr.php';
      $uri = totp_uri($setupSecret, $me['username']); ?>
    <ol class="setup-steps">
      <li>Installiere eine Authenticator-App auf deinem Handy, z. B. <em>Google Authenticator</em>, <em>Microsoft Authenticator</em> oder <em>Aegis</em>.</li>
      <li>Scanne in der App diesen QR-Code:</li>
    </ol>
    <div class="qr-box">
      <?= BsQr::svg($uri, 5) ?>
      <div>
        <p class="muted small">QR-Code lässt sich nicht scannen? Gib in der App diesen Schlüssel von Hand ein:</p>
        <code class="secret-key"><?= e(trim(chunk_split($setupSecret, 4, ' '))) ?></code>
        <p class="muted small"><a href="<?= e($uri) ?>">Auf dem Handy direkt in der App öffnen</a></p>
      </div>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <div class="field"><label for="code">3. Gib den 6-stelligen Code aus der App ein</label>
        <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="code-input" placeholder="123456" autofocus></div>
      <div class="form-actions">
        <button class="btn btn-primary" name="action" value="2fa_confirm">Bestätigen und einschalten</button>
        <button class="btn btn-ghost" name="action" value="2fa_cancel" formnovalidate>Abbrechen</button>
      </div>
    </form>
  <?php else: ?>
    <p class="muted">Schütze dein Konto zusätzlich: Nach dem Passwort wird ein Code abgefragt, den nur dein Handy kennt. Selbst wer dein Passwort errät, kommt so nicht hinein.</p>
    <form method="post"><?= csrf_field() ?><button class="btn btn-primary" name="action" value="2fa_start">Zwei-Faktor-Anmeldung einrichten</button></form>
  <?php endif; ?>
</section>
<?php
admin_footer();
