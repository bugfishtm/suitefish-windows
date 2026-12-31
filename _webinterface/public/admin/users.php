<?php
/** Accounts and roles. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
$me = require_role('admin');

handle_post(function (string $do) use ($me): void {
    // Someone who only got hold of an open session must not be able to add or take over accounts.
    if (in_array($do, ['create', 'save', 'password', 'reset_2fa', 'delete'], true)) {
        confirm_password($me);
    }
    if ($do === 'create') {
        $name = check_username(post('username', 64));
        $role = isset(ROLES[post('role')]) ? post('role') : 'member';
        $hash = check_password(post_password('password'), post_password('password2'));
        if (db_value('SELECT 1 FROM users WHERE username = ?', [$name])) {
            throw new UserError('This username is taken.');
        }
        db_run('INSERT INTO users (username, password, role, created_at) VALUES (?, ?, ?, ?)', [$name, $hash, $role, time()]);
        audit('User created', $name . ' (' . $role . ')');
        flash('User ' . $name . ' was created.');
        redirect('admin/users.php');
    }
    $u = db_row('SELECT * FROM users WHERE id = ?', [(int) post('user_id')]) ?? throw new UserError('This user does not exist any more.');
    if ((int) $u['id'] === (int) $me['id']) {
        throw new UserError('Change your own account under "My account". Another administrator can change your role.');
    }
    switch ($do) {
        case 'save':
            $role = isset(ROLES[post('role')]) ? post('role') : $u['role'];
            db_run('UPDATE users SET role = ?, active = ? WHERE id = ?', [$role, (int) (post('active') === '1'), $u['id']]);
            audit('User changed', $u['username'] . ' (' . $role . (post('active') === '1' ? '' : ', blocked') . ')');
            break;
        case 'password':
            db_run('UPDATE users SET password = ? WHERE id = ?', [check_password(post_password('password'), post_password('password')), $u['id']]);
            bump_epoch((int) $u['id']);
            audit('Password reset', $u['username']);
            break;
        case 'reset_2fa':
            db_run("UPDATE users SET totp_enabled = 0, totp_secret = '', totp_last_step = 0 WHERE id = ?", [$u['id']]);
            db_run('DELETE FROM recovery_codes WHERE user_id = ?', [$u['id']]);
            bump_epoch((int) $u['id']);
            audit('2FA removed', $u['username']);
            break;
        case 'delete':
            db_run('DELETE FROM users WHERE id = ?', [$u['id']]);
            audit('User deleted', $u['username']);
            break;
        default:
            return;
    }
    flash($do === 'delete' ? $u['username'] . ' was deleted.' : $u['username'] . ' was changed.');
    redirect('admin/users.php');
});

$roleSelect = function (string $current, string $id): string {
    $out = '<select id="' . $id . '" name="role">';
    foreach (ROLES as $role => $text) {
        $out .= '<option value="' . $role . '"' . ($role === $current ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $out . '</select>';
};
$confirm = fn (string $id): string => '<label for="' . $id . '">Your own password</label><input id="' . $id . '" type="password" name="current_password" required autocomplete="current-password">';
admin_header('Users', 'users');
?><p class="sub">Every change here needs your own password.</p><?php
foreach (db_all('SELECT * FROM users ORDER BY username') as $u): $id = (int) $u['id']; ?>
<details class="panel user"><summary><strong><?= e($u['username']) ?></strong> <span class="tag"><?= e(strtok(ROLES[$u['role']], ':')) ?></span>
  <?= $u['totp_enabled'] ? '<span class="tag live">2FA on</span>' : '<span class="tag">2FA off</span>' ?><?= $u['active'] ? '' : ' <span class="tag bad">Blocked</span>' ?>
  <small>Last sign-in: <?= e(human_date((int) $u['last_login'], true)) ?></small></summary>
  <?php if ($id === (int) $me['id']): ?><p>This is you. Change it under <a href="<?= e(url('admin/account.php')) ?>">My account</a>.</p><?php else: ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="user_id" value="<?= $id ?>">
    <label for="role-<?= $id ?>">Role</label><?= $roleSelect($u['role'], 'role-' . $id) ?>
    <label class="check"><input type="checkbox" name="active" value="1"<?= $u['active'] ? ' checked' : '' ?>> May sign in</label><?= $confirm('cp-save-' . $id) ?><button class="btn small">Save</button></form>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="user_id" value="<?= $id ?>">
    <label for="pw-<?= $id ?>">New password</label><input id="pw-<?= $id ?>" type="password" name="password" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password"><?= $confirm('cp-pw-' . $id) ?><button class="btn small quiet">Set password</button></form>
  <?php if ($u['totp_enabled']): ?>
  <form method="post" class="row" data-confirm="Remove two-factor authentication for <?= e($u['username']) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="reset_2fa"><input type="hidden" name="user_id" value="<?= $id ?>">
    <?= $confirm('cp-2fa-' . $id) ?><button class="btn small quiet">Remove 2FA</button></form>
  <?php endif ?>
  <form method="post" class="row" data-confirm="Delete the user <?= e($u['username']) ?>? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="user_id" value="<?= $id ?>">
    <?= $confirm('cp-del-' . $id) ?><button class="btn small danger">Delete user</button></form>
  <?php endif ?>
</details>
<?php endforeach ?>
<section class="panel"><h2>Add a user</h2>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <div class="cols"><?= field('Username', 'username', post('username', 64), ['required' => true, 'autocomplete' => 'off']) ?>
      <div class="field"><label for="new-role">Role</label><?= $roleSelect(post('role') ?: 'member', 'new-role') ?></div>
      <?= field('Password', 'password', '', ['type' => 'password', 'required' => true, 'minlength' => PASSWORD_MIN, 'autocomplete' => 'new-password']) ?>
      <?= field('Repeat password', 'password2', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
      <?= field('Your own password', 'current_password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?></div>
    <p><button class="btn">Add user</button></p></form>
</section>
<?php admin_footer();
