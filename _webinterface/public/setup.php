<?php
/**
 * First start: creates the administrator. The setup key is written to the data
 * folder, so only someone with access to the server files can use this page.
 */
declare(strict_types=1);
const SF_DEPTH = 0;
const SF_SETUP = true;
require __DIR__ . '/../app/bootstrap.php';
if ((int) db_value('SELECT COUNT(*) FROM users') > 0) {
    redirect('login.php');
}
session_boot(true);
$keyFile = SF_DATA . '/setup-key.txt';
$readKey = fn (): string => trim((string) @file_get_contents($keyFile));
// An empty or damaged key file (full disk, for example) must never count as a key.
$validKey = fn (string $key): bool => preg_match('/^[a-f0-9]{24}$/D', $key) === 1;
if (!$validKey($readKey())) {
    $tmp = $keyFile . '.' . bin2hex(random_bytes(6));
    file_put_contents($tmp, bin2hex(random_bytes(12)) . "\n");
    // Two first visitors at once: the last file wins, and only that one is valid.
    if ($validKey(trim((string) @file_get_contents($tmp)))) {
        rename($tmp, $keyFile);
    }
    @unlink($tmp);
}
handle_post(function () use ($keyFile, $readKey, $validKey): void {
    throttle(['setup|' . ip_key() => 10]);
    $key = $readKey();
    if (!$validKey($key)) {
        throw new UserError('The server could not write data/setup-key.txt. Is the data folder writable, and is there enough free space?');
    }
    if (!hash_equals($key, post('key', 64))) {
        throw new UserError('The setup key is wrong. It is in the file data/setup-key.txt on the server.');
    }
    $name = check_username(post('username', 64));
    $hash = check_password(post_password('password'), post_password('password2'));
    // One statement, so two parallel requests cannot create two administrators.
    $made = db_run("INSERT INTO users (username, password, role, created_at) SELECT ?, ?, 'admin', ? WHERE NOT EXISTS (SELECT 1 FROM users)", [$name, $hash, time()]);
    if ($made->rowCount() !== 1) {
        redirect('login.php');
    }
    @unlink($keyFile);
    login_complete(db_row('SELECT * FROM users WHERE username = ?', [$name]));
    flash('Welcome! Protect your account with two-factor authentication now.');
    redirect('admin/account.php');
});
site_header('Set up', '', false);
?>
<section class="wrap narrow page">
  <h1>Set up your store</h1>
  <p>Create the administrator account. The setup key is in the file <code>data/setup-key.txt</code> on your server.</p>
  <form method="post" class="stack"><?= csrf_field() ?>
    <?= field('Setup key', 'key', '', ['required' => true, 'autocomplete' => 'off']) ?>
    <?= field('Username', 'username', is_post() ? post('username', 64) : '', ['required' => true, 'autocomplete' => 'username']) ?>
    <?= field('Password', 'password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'minlength' => PASSWORD_MIN, 'hint' => 'At least ' . PASSWORD_MIN . ' characters.']) ?>
    <?= field('Repeat password', 'password2', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
    <button class="btn">Create administrator</button>
  </form>
</section>
<?php site_footer();
