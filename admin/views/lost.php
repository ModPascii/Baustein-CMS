<?php
/**
 * Passwort vergessen: Link zum Zurücksetzen per E-Mail anfordern
 */
defined('CMS') or exit;

if (is_logged_in()) {
    redirect(admin_url());
}
$sent = false;
$error = '';
if (is_post()) {
    if (!csrf_valid()) {
        $error = 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.';
    } else {
        $login = trim((string) ($_POST['login'] ?? ''));
        if ($login !== '') {
            send_password_reset($login);
        }
        $sent = true;
    }
}
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= cms_brand_favicon() ?>
<meta name="robots" content="noindex, nofollow">
<title>Passwort vergessen ‹ <?= e(site_name()) ?></title>
<?= admin_theme_script(true) ?>
<link rel="stylesheet" href="<?= e(base_path()) ?>/admin/assets/admin.css?v=<?= e(CMS_VERSION . '-' . @filemtime(dirname(__DIR__) . '/assets/admin.css')) ?>">
</head>
<body class="login-page">
  <main class="login-box">
    <div class="login-brand"><span class="brand-logo"><?= cms_brand_mark() ?></span><div><strong><?= e(site_name()) ?></strong><small>Passwort vergessen</small></div></div>
    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($sent): ?>
      <div class="card">
        <h2 class="login-step">Schau in dein Postfach</h2>
        <p class="muted">Wenn es ein Konto mit diesen Angaben und einer hinterlegten E-Mail-Adresse gibt, haben wir dir gerade einen Link zum Zurücksetzen geschickt. Er ist eine Stunde lang gültig.</p>
        <p class="muted small">Keine E-Mail bekommen? Schau im Spam-Ordner nach. Ein Administrator kann dir auch unter „Benutzer“ ein neues Passwort setzen.</p>
      </div>
    <?php else: ?>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <p class="muted small">Gib deinen Benutzernamen oder deine E-Mail-Adresse ein. Du bekommst dann einen Link, mit dem du ein neues Passwort festlegen kannst.</p>
        <div class="field">
          <label for="login">Benutzername oder E-Mail</label>
          <input type="text" id="login" name="login" required autofocus autocomplete="username">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Link anfordern</button>
      </form>
    <?php endif; ?>
    <p class="login-foot"><a href="<?= e(admin_url('login')) ?>">← Zurück zur Anmeldung</a></p>
  </main>
  <?= admin_credit() ?>
</body>
</html>
