<?php
/** Accounts, sign-in, two-factor authentication and brute-force protection. */
declare(strict_types=1);

const ROLES = [
    'admin' => 'Administrator: everything, including users and settings',
    'editor' => 'Editor: manages software and client releases',
    'member' => 'Member: sees the internal store',
];
const PASSWORD_MIN = 10;
/** Even a session in constant use ends after this many seconds. */
const SESSION_MAX = 86400;

/** The signed-in user, or null. */
function user(bool $reload = false): ?array
{
    static $user = false;
    if ($user !== false && !$reload) {
        return $user;
    }
    $user = null;
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['uid'])) {
        $row = db_row('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
        $idle = time() - ($_SESSION['seen'] ?? 0);
        $_SESSION['since'] ??= time(); // sessions from before version 1.1.1
        // The epoch changes with password and 2FA, which ends all other sessions.
        if ($row && (int) $row['epoch'] === $_SESSION['epoch'] && $idle <= max(5, (int) setting('session_minutes')) * 60
            && time() - $_SESSION['since'] <= SESSION_MAX) {
            $_SESSION['seen'] = time();
            $user = $row;
        } else {
            $_SESSION = [];
        }
    }
    return $user;
}

function is_staff(): bool
{
    return in_array(user()['role'] ?? '', ['admin', 'editor'], true);
}

/** Guards a page. */
function require_role(string ...$roles): array
{
    $user = user();
    if (!$user) {
        redirect('login.php');
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        page_message('No access', 'Your account does not have access to this page.');
    }
    return $user;
}

/** "2FA is required" applies to every page, including internal pages and downloads. */
function enforce_2fa(): void
{
    if (setting_on('require_2fa') && ($user = user()) && !$user['totp_enabled']) {
        flash('This site requires two-factor authentication. Set it up to continue.', 'error');
        redirect('admin/account.php');
    }
}

function check_username(string $name): string
{
    if (!preg_match('/^[A-Za-z0-9._@-]{3,64}$/', $name)) {
        throw new UserError('A username has 3 to 64 letters, digits or . _ @ -');
    }
    return $name;
}

function check_password(string $password, string $repeat): string
{
    if (strlen($password) < PASSWORD_MIN || strlen($password) > 1000) {
        throw new UserError('The password needs at least ' . PASSWORD_MIN . ' characters.');
    }
    if ($password !== $repeat) {
        throw new UserError('The two passwords are not the same.');
    }
    return hash_password($password);
}

/** Hashing first avoids the 72-byte limit of bcrypt. */
function hash_password(string $password): string
{
    return password_hash(base64_encode(hash('sha384', $password, true)), PASSWORD_DEFAULT);
}

function verify_password(string $password, string $hash): bool
{
    return password_verify(base64_encode(hash('sha384', $password, true)), $hash);
}

/** Passwords are read unchanged: no trimming, no cutting. */
function post_password(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

// ---- Brute-force protection -------------------------------------------------

/** Counts an attempt before it is checked, so parallel requests cannot slip through. */
function throttle(array $limits, int $minutes = 15): void
{
    $since = time() - $minutes * 60;
    db_run('DELETE FROM throttle WHERE at < ?', [time() - 86400]);
    foreach ($limits as $key => $max) {
        db_run('INSERT INTO throttle (k, at) VALUES (?, ?)', [$key, time()]);
        if ((int) db_value('SELECT COUNT(*) FROM throttle WHERE k = ? AND at > ?', [$key, $since]) > $max) {
            throw new UserError('Too many attempts. Wait ' . $minutes . ' minutes and try again.');
        }
    }
}

function throttle_clear(string ...$keys): void
{
    foreach ($keys as $key) {
        db_run('DELETE FROM throttle WHERE k = ?', [$key]);
    }
}

/** IPv6 users own a whole /64, so that is what gets counted. */
function ip_key(): string
{
    $raw = @inet_pton(client_ip());
    return 'ip:' . ($raw !== false && strlen($raw) === 16 ? bin2hex(substr($raw, 0, 8)) : client_ip());
}

// ---- Sign-in ----------------------------------------------------------------

/** Step 1. Returns true when signed in, false when a 2FA code is still needed. */
function login_password(string $username, string $password): bool
{
    $pair = 'login:' . strtolower($username) . '|' . ip_key();
    throttle([ip_key() => 30, $pair => 6, 'login:' . strtolower($username) => 100]);
    $row = db_row('SELECT * FROM users WHERE username = ?', [$username]);
    // Unknown names are checked against the hash of an existing account and then
    // refused, so the response time does not tell which names exist.
    $ok = verify_password($password, $row['password'] ?? (string) db_value('SELECT password FROM users ORDER BY id LIMIT 1'));
    if (!$row || !$ok || !$row['active']) {
        audit('Sign-in failed', '', cut($username, 64));
        throw new UserError('Username or password is wrong.');
    }
    throttle_clear($pair);
    if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
        db_run('UPDATE users SET password = ? WHERE id = ?', [hash_password($password), $row['id']]);
    }
    if ($row['totp_enabled']) {
        session_regenerate_id(true);
        $_SESSION['pending'] = ['uid' => (int) $row['id'], 'epoch' => (int) $row['epoch'], 'at' => time()];
        return false;
    }
    login_complete($row);
    return true;
}

function login_pending(): ?array
{
    $p = $_SESSION['pending'] ?? null;
    if (!$p || time() - $p['at'] > 300) {
        unset($_SESSION['pending']);
        return null;
    }
    return db_row('SELECT * FROM users WHERE id = ? AND active = 1 AND epoch = ?', [$p['uid'], $p['epoch']]);
}

/** Step 2: a code from the authenticator app, or a recovery code. */
function login_second_factor(array $row, string $code): void
{
    throttle(['2fa:' . $row['id'] => 8]);
    if (!check_second_factor($row, $code)) {
        audit('2FA code rejected', '', $row['username']);
        throw new UserError('This code is not valid. Codes work once and change every 30 seconds.');
    }
    throttle_clear('2fa:' . $row['id']);
    login_complete($row);
}

function check_second_factor(array $row, string $code): bool
{
    $code = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (preg_match('/^\d{6}$/', $code)) {
        $step = totp_match(decrypt($row['totp_secret']), $code);
        // The WHERE makes every code work only once.
        return $step > 0
            && db_run('UPDATE users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?', [$step, $row['id'], $step])->rowCount() === 1;
    }
    if (strlen($code) === 16) {
        return db_run('DELETE FROM recovery_codes WHERE user_id = ? AND hash = ?', [$row['id'], hash('sha256', $code)])->rowCount() > 0;
    }
    return false;
}

function login_complete(array $row): void
{
    session_boot(true);
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $row['id'], 'epoch' => (int) $row['epoch'], 'seen' => time(), 'since' => time()];
    db_run('UPDATE users SET last_login = ? WHERE id = ?', [time(), $row['id']]);
    user(true);
    audit('Signed in');
}

/** Ends every other session of a user; keeps the current one if it is their own. */
function bump_epoch(int $userId): void
{
    db_run('UPDATE users SET epoch = epoch + 1 WHERE id = ?', [$userId]);
    if (($_SESSION['uid'] ?? 0) === $userId) {
        $_SESSION['epoch'] = (int) db_value('SELECT epoch FROM users WHERE id = ?', [$userId]);
        session_regenerate_id(true);
    }
    user(true);
}

/** Creates ten new recovery codes (80 random bits each) and returns them once. */
function new_recovery_codes(int $userId): array
{
    return db_tx(function () use ($userId): array {
        db_run('DELETE FROM recovery_codes WHERE user_id = ?', [$userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $code = '';
            foreach (str_split(random_bytes(16)) as $b) {
                $code .= strtolower(B32[ord($b) & 31]);
            }
            db_run('INSERT INTO recovery_codes (user_id, hash) VALUES (?, ?)', [$userId, hash('sha256', $code)]);
            $codes[] = implode('-', str_split($code, 4));
        }
        return $codes;
    });
}

/** Asks for the password again before a security setting changes. */
function confirm_password(array $user): void
{
    throttle(['confirm:' . $user['id'] => 10]);
    if (!verify_password(post_password('current_password'), $user['password'])) {
        throw new UserError('Your current password is wrong.');
    }
    throttle_clear('confirm:' . $user['id']);
}
