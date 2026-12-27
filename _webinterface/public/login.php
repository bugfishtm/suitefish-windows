<?php
/** Sign-in with password and, if enabled, a second factor. */
declare(strict_types=1);
const SF_DEPTH = 0;
require __DIR__ . '/../app/bootstrap.php';
session_boot(true);
if (user()) {
    redirect(is_staff() ? 'admin/index.php' : '');
}
handle_post(function (string $do): void {
    if ($do === 'password') {
        if (!login_password(post('username', 64), post_password('password'))) {
            redirect('login.php');
        }
        redirect(is_staff() ? 'admin/index.php' : '');
    }
    if ($do === 'code') {
        $row = login_pending() ?? throw new UserError('That took too long. Please sign in again.');
        login_second_factor($row, post('code', 40));
        redirect(is_staff() ? 'admin/index.php' : '');
    }
    if ($do === 'cancel') {
        unset($_SESSION['pending']);
    }
});
$pending = login_pending();
site_header('Sign in', '', false);
?>
<section class="wrap narrow page">
<?php if ($pending): ?>
  <h1>Enter your code</h1>
  <p>Open your authenticator app and enter the 6-digit code. You can also use one of your recovery codes.</p>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="code">
    <?= field('Code', 'code', '', ['required' => true, 'autofocus' => true, 'autocomplete' => 'one-time-code', 'maxlength' => 40]) ?>
    <button class="btn">Confirm</button>
  </form>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><button class="link">Sign in as someone else</button></form>
<?php else: ?>
  <h1>Sign in</h1>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="password">
    <?= field('Username', 'username', is_post() ? post('username', 64) : '', ['required' => true, 'autocomplete' => 'username', 'autofocus' => true, 'maxlength' => 64]) ?>
    <?= field('Password', 'password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
    <button class="btn">Sign in</button>
  </form>
<?php endif ?>
</section>
<?php site_footer();
