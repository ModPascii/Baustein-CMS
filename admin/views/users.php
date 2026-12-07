<?php
/**
 * Benutzer verwalten (nur Administratoren)
 */
defined('CMS') or exit;
require_cap('manage_users');

$me = current_user();
$roles = role_names();
$editId = isset($_GET['id']) ? (int) $_GET['id'] : null;
$isNew = isset($_GET['new']);
$errors = [];
$form = ['username' => '', 'display_name' => '', 'email' => '', 'role' => 'editor'];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'save');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $target = q_one('SELECT * FROM {users} WHERE id = ?', [$id]);
        $admins = (int) q_val("SELECT COUNT(*) FROM {users} WHERE role = 'admin'");
        if (!$target) {
            flash('error', 'Benutzer nicht gefunden.');
        } elseif ((int) $target['id'] === (int) $me['id']) {
            flash('error', 'Du kannst dich nicht selbst löschen.');
        } elseif ($target['role'] === 'admin' && $admins <= 1) {
            flash('error', 'Der letzte Administrator kann nicht gelöscht werden.');
        } else {
            q('UPDATE {posts} SET author_id = ? WHERE author_id = ?', [$me['id'], $id]);
            q('DELETE FROM {users} WHERE id = ?', [$id]);
            flash('success', 'Benutzer „' . $target['username'] . '“ gelöscht. Seine Inhalte wurden dir zugeordnet.');
        }
        redirect(admin_url('users'));
    }

    if ($action === 'reset_2fa') {
        $target = q_one('SELECT * FROM {users} WHERE id = ?', [$id]);
        if ($target) {
            q("UPDATE {users} SET totp_secret = '', totp_backup = NULL, totp_last = 0 WHERE id = ?", [$id]);
            flash('success', 'Die Zwei-Faktor-Anmeldung von „' . $target['username'] . '“ wurde ausgeschaltet. Die Person kann sich jetzt nur mit dem Passwort anmelden und sie im Profil neu einrichten.');
        }
        redirect(admin_url('users', ['id' => $id]));
    }

    $form = [
        'username' => trim((string) ($_POST['username'] ?? '')),
        'display_name' => trim((string) ($_POST['display_name'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'role' => isset($roles[$_POST['role'] ?? '']) ? $_POST['role'] : 'editor',
    ];
    $pw = (string) ($_POST['password'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $form['username'])) {
        $errors[] = 'Benutzername: 3–60 Zeichen (Buchstaben, Zahlen, Punkt, Minus, Unterstrich).';
    } elseif (q_val('SELECT id FROM {users} WHERE username = ? AND id <> ?', [$form['username'], $id])) {
        $errors[] = 'Dieser Benutzername ist schon vergeben.';
    }
    if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Die E-Mail-Adresse ist ungültig.';
    } elseif ($form['email'] !== '' && q_val('SELECT id FROM {users} WHERE email = ? AND id <> ?', [$form['email'], $id])) {
        $errors[] = 'Diese E-Mail-Adresse wird schon verwendet.';
    }
    if (!$id || $pw !== '') {
        if ($pp = password_problem($pw)) {
            $errors[] = $pp;
        }
    }
    if ($id && (int) $id === (int) $me['id'] && $form['role'] !== 'admin') {
        $errors[] = 'Du kannst dir nicht selbst die Administrator-Rechte entziehen.';
    }

    if (!$errors) {
        $data = $form;
        if ($pw !== '') {
            $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
        }
        if ($id) {
            db_update('users', $data, 'id = ?', [$id]);
            flash('success', 'Benutzer gespeichert.');
        } else {
            $data['created_at'] = now();
            $id = db_insert('users', $data);
            flash('success', 'Benutzer „' . $form['username'] . '“ angelegt.');
        }
        redirect(admin_url('users'));
    }
    $editId = $id ?: null;
    $isNew = !$id;
}

$editUser = null;
if ($editId) {
    $editUser = q_one('SELECT * FROM {users} WHERE id = ?', [$editId]);
    if ($editUser && !is_post()) {
        $form = array_intersect_key($editUser, $form);
    }
}

admin_header('Benutzer', 'users', [
    'actions' => '<a class="btn btn-primary" href="' . e(admin_url('users', ['new' => 1])) . '">+ Neuer Benutzer</a>',
]);

if ($isNew || $editUser):
?>
  <form method="post" class="card narrow-card">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">
    <h2 class="card-title"><?= $editUser ? 'Benutzer bearbeiten' : 'Neuer Benutzer' ?></h2>
    <?php foreach ($errors as $err): ?><div class="notice notice-error"><?= e($err) ?></div><?php endforeach; ?>
    <div class="form-row">
      <div class="field"><label for="username">Benutzername</label><input type="text" id="username" name="username" value="<?= e($form['username']) ?>" required></div>
      <div class="field"><label for="display_name">Anzeigename</label><input type="text" id="display_name" name="display_name" value="<?= e($form['display_name']) ?>"></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="email">E-Mail</label><input type="email" id="email" name="email" value="<?= e($form['email']) ?>"></div>
      <div class="field"><label for="role">Rolle</label>
        <select id="role" name="role">
          <?php foreach ($roles as $k => $label): ?><option value="<?= e($k) ?>"<?= $form['role'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="field">
      <label for="password"><?= $editUser ? 'Neues Passwort (leer lassen = unverändert)' : 'Passwort' ?></label>
      <input type="password" id="password" name="password" autocomplete="new-password" <?= $editUser ? '' : 'required' ?> minlength="8">
    </div>
    <p class="muted small"><strong>Administratoren</strong> dürfen alles. <strong>Redakteure</strong> dürfen Seiten, Beiträge, Medien und Menüs bearbeiten, aber keine Einstellungen, Designs, Plugins oder Benutzer ändern.</p>
    <div class="form-actions">
      <button class="btn btn-primary" name="action" value="save">Speichern</button>
      <a class="btn btn-ghost" href="<?= e(admin_url('users')) ?>">Abbrechen</a>
    </div>
  </form>
  <?php if ($editUser && user_has_2fa($editUser) && (int) $editUser['id'] !== (int) $me['id']): ?>
    <form method="post" class="card narrow-card" data-confirm="Zwei-Faktor-Anmeldung für „<?= e($editUser['username']) ?>“ wirklich ausschalten?">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $editUser['id'] ?>">
      <h2 class="card-title"><?= admin_icon('shield') ?> Zwei-Faktor-Anmeldung</h2>
      <p class="muted">Diese Person nutzt die Zwei-Faktor-Anmeldung. Wenn sie ihr Handy und die Notfall-Codes verloren hat, kannst du sie hier ausschalten.</p>
      <button class="btn btn-secondary" name="action" value="reset_2fa">Zwei-Faktor-Anmeldung ausschalten</button>
    </form>
  <?php endif; ?>
<?php else:
    $users = q_all('SELECT * FROM {users} ORDER BY username');
?>
  <div class="card table-card">
    <table class="table">
      <thead><tr><th>Benutzer</th><th class="hide-sm">E-Mail</th><th>Rolle</th><th class="hide-sm">Seit</th><th class="col-actions"></th></tr></thead>
      <tbody>
      <?php foreach ($users as $usr): ?>
        <tr>
          <td><a class="row-title" href="<?= e(admin_url('users', ['id' => $usr['id']])) ?>"><?= e(user_name($usr)) ?></a><div class="row-sub"><?= e($usr['username']) ?><?= (int) $usr['id'] === (int) $me['id'] ? ' · Das bist du' : '' ?></div></td>
          <td class="hide-sm"><?= e($usr['email']) ?></td>
          <td><span class="badge"><?= e($roles[$usr['role']] ?? $usr['role']) ?></span><?php if (user_has_2fa($usr)): ?> <span class="badge badge-published" title="Zwei-Faktor-Anmeldung aktiv">2FA</span><?php endif; ?></td>
          <td class="hide-sm nowrap"><?= e(format_date($usr['created_at'])) ?></td>
          <td class="col-actions"><div class="row-actions">
            <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('users', ['id' => $usr['id']])) ?>">Bearbeiten</a>
            <?php if ((int) $usr['id'] !== (int) $me['id']): ?>
              <form method="post" data-confirm="Benutzer „<?= e($usr['username']) ?>“ wirklich löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $usr['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
admin_footer();
