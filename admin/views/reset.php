<?php
/**
 * Neues Passwort über den Link aus der E-Mail festlegen
 */
defined('CMS') or exit;

$uid = (int) ($_GET['u'] ?? ($_POST['u'] ?? 0));
$token = (string) ($_GET['t'] ?? ($_POST['t'] ?? ''));
$user = check_password_reset($uid, $token);
$error = '';

if ($user && is_post()) {
    $pw = (string) ($_POST['password'] ?? '');
    $pw2 = (string) ($_POST['password2'] ?? '');
    if (!csrf_valid()) {
        $error = 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.';
    } elseif ($pp = password_problem($pw)) {
        $error = $pp;
    } elseif ($pw !== $pw2) {
        $error = 'Die beiden Passwörter stimmen nicht überein.';
    } else {
        q("UPDATE {users} SET password = ?, reset_hash = '', reset_expires = NULL WHERE id = ?", [password_hash($pw, PASSWORD_DEFAULT), $user['id']]);
        flash('success', 'Dein neues Passwort ist gespeichert. Du kannst dich jetzt anmelden.');
        redirect(admin_url('login'));
    }
}
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= cms_brand_favicon() ?>
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Neues Passwort ‹ <?= e(site_name()) ?></title>
<?= admin_theme_script(true) ?>
<link rel="stylesheet" href="<?= e(base_path()) ?>/admin/assets/admin.css?v=<?= e(CMS_VERSION . '-' . @filemtime(dirname(__DIR__) . '/assets/admin.css')) ?>">
</head>
<body class="login-page">
  <main class="login-box">
    <div class="login-brand"><span class="brand-logo"><?= cms_brand_mark() ?></span><div><strong><?= e(site_name()) ?></strong><small>Neues Passwort</small></div></div>
    <?php if (!$user): ?>
      <div class="card">
        <h2 class="login-step">Link ungültig</h2>
        <p class="muted">Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere einfach einen neuen an.</p>
        <a class="btn btn-primary btn-block" href="<?= e(admin_url('lost')) ?>">Neuen Link anfordern</a>
      </div>
    <?php else: ?>
      <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="card" action="<?= e(admin_url('reset')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="u" value="<?= (int) $user['id'] ?>">
        <input type="hidden" name="t" value="<?= e($token) ?>">
        <p class="muted small">Neues Passwort für <strong><?= e($user['username']) ?></strong>:</p>
        <div class="field">
          <label for="password">Neues Passwort</label>
          <input type="password" id="password" name="password" required minlength="8" autofocus autocomplete="new-password">
        </div>
        <div class="field">
          <label for="password2">Wiederholen</label>
          <input type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Passwort speichern</button>
      </form>
    <?php endif; ?>
    <p class="login-foot"><a href="<?= e(admin_url('login')) ?>">← Zurück zur Anmeldung</a></p>
  </main>
  <?= admin_credit() ?>
</body>
</html>
