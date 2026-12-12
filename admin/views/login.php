<?php
defined('CMS') or exit;

$back = (string) ($_GET['back'] ?? ($_POST['back'] ?? ''));
if (is_logged_in()) {
    redirect(safe_admin_redirect($back));
}

$error = '';
$login = '';
$step = !empty($_SESSION['2fa_uid']) ? '2fa' : 'password';
if (isset($_GET['neu'])) {
    unset($_SESSION['2fa_uid'], $_SESSION['2fa_time']);
    $step = 'password';
}

if (is_post()) {
    if (!csrf_valid()) {
        $error = 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.';
    } elseif (isset($_POST['code'])) {
        $res = attempt_2fa((string) $_POST['code']);
        if ($res === true) {
            redirect(safe_admin_redirect($back));
        }
        if ($res === 'expired') {
            $step = 'password';
            $error = 'Die Anmeldung hat zu lange gedauert. Bitte melde dich noch einmal an.';
        } else {
            $step = '2fa';
            $error = (string) $res;
        }
    } else {
        $login = trim((string) ($_POST['login'] ?? ''));
        $res = attempt_login($login, (string) ($_POST['password'] ?? ''));
        if ($res === true) {
            redirect(safe_admin_redirect($back));
        }
        if ($res === '2fa') {
            $step = '2fa';
        } else {
            $error = (string) $res;
        }
    }
}
$flashes = take_flashes();
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= cms_brand_favicon() ?>
<meta name="robots" content="noindex, nofollow">
<title>Anmelden ‹ <?= e(site_name()) ?></title>
<?= admin_theme_script(true) ?>
<link rel="stylesheet" href="<?= e(base_path()) ?>/admin/assets/admin.css?v=<?= e(CMS_VERSION . '-' . @filemtime(dirname(__DIR__) . '/assets/admin.css')) ?>">
</head>
<body class="login-page">
  <main class="login-box">
    <div class="login-brand"><span class="brand-logo"><?= cms_brand_mark() ?></span><div><strong><?= e(site_name()) ?></strong><small>Verwaltung</small></div></div>
    <?php foreach ($flashes as $f): ?>
      <div class="notice notice-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php if ($error !== ''): ?>
      <div class="notice notice-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($step === '2fa'): ?>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <h2 class="login-step">Bestätigungscode</h2>
        <p class="muted small">Öffne deine Authenticator-App und gib den 6-stelligen Code für <strong><?= e(site_name()) ?></strong> ein. Ohne Handy kannst du auch einen deiner Notfall-Codes verwenden.</p>
        <div class="field">
          <label for="code">Code</label>
          <input type="text" id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="12" class="code-input" placeholder="123456">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Bestätigen</button>
      </form>
      <p class="login-foot"><a href="<?= e(admin_url('login', ['neu' => 1])) ?>">← Mit anderem Konto anmelden</a></p>
    <?php else: ?>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <div class="field">
          <label for="login">Benutzername oder E-Mail</label>
          <input type="text" id="login" name="login" value="<?= e($login) ?>" required autofocus autocomplete="username">
        </div>
        <div class="field">
          <label for="password">Passwort</label>
          <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
      </form>
      <p class="login-foot"><a href="<?= e(admin_url('lost')) ?>">Passwort vergessen?</a> · <a href="<?= e(url('')) ?>">Zur Website</a></p>
    <?php endif; ?>
  </main>
  <?= admin_credit() ?>
</body>
</html>
