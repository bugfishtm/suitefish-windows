<?php
/** Own password, two-factor authentication and recovery codes. */
declare(strict_types=1);
const SF_DEPTH = 1;
const SF_WITHOUT_2FA = true;
require __DIR__ . '/../../app/bootstrap.php';
$me = require_role();
$codes = null;

handle_post(function (string $do) use ($me, &$codes): void {
    $id = (int) $me['id'];
    switch ($do) {
        case 'password':
            confirm_password($me);
            db_run('UPDATE users SET password = ? WHERE id = ?', [check_password(post_password('password'), post_password('password2')), $id]);
            bump_epoch($id);
            audit('Password changed');
            flash('Your password was changed. All other sessions were signed out.');
            redirect('admin/account.php');
        case 'enable':
            if ($me['totp_enabled'] || empty($_SESSION['new_totp'])) {
                redirect('admin/account.php');
            }
            confirm_password($me);
            $secret = decrypt($_SESSION['new_totp']);
            $step = totp_match($secret, (string) preg_replace('/\D/', '', post('code', 20)));
            if (!$step) {
                throw new UserError('This code does not match. Check that the clock of your phone is set automatically.');
            }
            db_run('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ?', [encrypt($secret), $step, $id]);
            unset($_SESSION['new_totp']);
            bump_epoch($id);
            $codes = new_recovery_codes($id);
            audit('2FA switched on');
            flash('Two-factor authentication is on.');
            return;
        case 'codes':
            confirm_password($me);
            if ($me['totp_enabled']) {
                $codes = new_recovery_codes($id);
                audit('New recovery codes');
            }
            return;
        case 'disable':
            confirm_password($me);
            if (setting_on('require_2fa')) {
                throw new UserError('This site requires two-factor authentication, so it cannot be switched off.');
            }
            db_run("UPDATE users SET totp_enabled = 0, totp_secret = '', totp_last_step = 0 WHERE id = ?", [$id]);
            db_run('DELETE FROM recovery_codes WHERE user_id = ?', [$id]);
            bump_epoch($id);
            audit('2FA switched off');
            flash('Two-factor authentication is off.');
            redirect('admin/account.php');
    }
});
$me = user();
admin_header('My account', 'account');
$confirm = fn (string $id): string => '<div class="field"><label for="' . $id . '">Your current password</label><input id="' . $id . '" type="password" name="current_password" required autocomplete="current-password"></div>';
if ($codes): ?>
<section class="panel codes"><h2>Your recovery codes</h2>
  <p>Store these codes somewhere safe, for example in a password manager. Each one signs you in once if you lose your phone. They are shown only now.</p>
  <ul><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach ?></ul>
</section>
<?php endif ?>
<section class="panel"><h2>Two-factor authentication</h2>
<?php if ($me['totp_enabled']): $left = (int) db_value('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ?', [$me['id']]); ?>
  <p><span class="tag live">On</span> <?= $left ?> of 10 recovery codes are unused.</p>
  <form method="post" class="stack narrowform"><?= csrf_field() ?><?= $confirm('cp-2fa') ?>
    <p class="buttons"><button class="btn quiet" name="do" value="codes">Create new recovery codes</button><button class="btn danger" name="do" value="disable">Switch off</button></p></form>
<?php else:
    $_SESSION['new_totp'] ??= encrypt(totp_new_secret());
    $secret = decrypt($_SESSION['new_totp']); ?>
  <p>With 2FA, signing in needs your password and a code from an app such as Aegis, Google Authenticator or your password manager.</p>
  <div class="enroll"><?= qr_svg(totp_uri($secret, $me['username'])) ?>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="enable">
      <p>1. Scan the QR code with the app, or enter this key: <code class="key"><?= e(implode(' ', str_split($secret, 4))) ?></code></p>
      <p>2. Enter the code the app shows, and your password.</p>
      <?= field('6-digit code', 'code', '', ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 10]) ?>
      <?= $confirm('cp-enable') ?>
      <p><button class="btn">Switch on</button></p></form></div>
<?php endif ?>
</section>
<section class="panel"><h2>Change password</h2>
  <form method="post" class="stack narrowform"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="username" value="<?= e($me['username']) ?>" autocomplete="username">
    <?= $confirm('cp-pw') ?>
    <?= field('New password', 'password', '', ['type' => 'password', 'required' => true, 'minlength' => PASSWORD_MIN, 'autocomplete' => 'new-password']) ?>
    <?= field('Repeat new password', 'password2', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
    <p><button class="btn">Change password</button></p></form>
</section>
<?php admin_footer();
