<?php
/** Requests, URLs, headers, sessions and small text helpers. */
declare(strict_types=1);

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cut(string $s, int $max): string
{
    return preg_match('/^.{0,' . $max . '}/us', $s, $m) ? $m[0] : '';
}

function get(string $key): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function post(string $key, int $max = 20000): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v) || !preg_match('//u', $v)) {
        return '';
    }
    return cut(trim(str_replace("\r\n", "\n", $v)), $max);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

// ---- URLs -------------------------------------------------------------------

function is_https(?bool $trustProxy = null): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return ($trustProxy ?? setting_on('trust_proxy'))
        && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0])) === 'https';
}

/**
 * "Always use https": sends visitors who came over http to https, and tells
 * browsers to use https for the next 30 days. The data and downloads for the
 * clients are not affected.
 */
function force_https(): void
{
    if (!setting_on('force_https')) {
        return;
    }
    if (is_https()) {
        header('Strict-Transport-Security: max-age=2592000');
        return;
    }
    $site = parse_url(setting('site_url'));
    $host = ($site['scheme'] ?? '') === 'https'
        ? $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '')
        : preg_replace('/:\d+$/', '', request_host());
    $path = $_SERVER['REQUEST_URI'] ?? '/';
    header('Location: https://' . $host . (str_starts_with($path, '/') ? $path : '/'), true, 302);
    exit;
}

/**
 * True if the whole folder was uploaded into the website and the web server
 * ignores .htaccess files: then everyone could download the data folder.
 */
function data_exposed(): bool
{
    $web = ($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($web === false || isset($_SERVER['SF_HTACCESS']) || isset($_SERVER['REDIRECT_SF_HTACCESS'])) {
        return false;
    }
    $slash = fn (string $p): string => rtrim(str_replace('\\', '/', $p), '/') . '/';
    return str_starts_with($slash(realpath(SF_DATA) ?: SF_DATA), $slash($web));
}

/** Path of the public folder as the browser sees it, "" or "/sub". */
function base_path(): string
{
    $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    for ($i = 0; $i < SF_DEPTH; $i++) {
        $path = str_replace('\\', '/', dirname($path));
    }
    $path = rtrim($path, '/.');
    // Whole folder uploaded: the .htaccess next to public/ keeps "/public" out of the addresses.
    if (str_ends_with($path, '/public') && !str_starts_with($_SERVER['REQUEST_URI'] ?? '', $path . '/')) {
        $path = substr($path, 0, -strlen('/public'));
    }
    return $path;
}

function url(string $path = '', array $query = []): string
{
    return base_path() . '/' . $path . ($query ? '?' . http_build_query($query) : '');
}

/** The host the browser asked for, with its port. */
function request_host(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(:\d{1,5})?$/iD', $host) ? $host : 'localhost';
}

/** Absolute address of the public folder, without a trailing slash. */
function site_url(): string
{
    if (setting('site_url') !== '') {
        return setting('site_url');
    }
    return (is_https() ? 'https://' : 'http://') . request_host() . base_path();
}

function abs_url(string $path, array $query = []): string
{
    return site_url() . '/' . $path . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

/** Accepts only complete http(s) addresses. "" stays "", anything else is an error. */
function clean_url(string $value, string $label): string
{
    if ($value === '') {
        return '';
    }
    if (!preg_match('~^https?://[^\s<>"\']+$~i', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
        throw new UserError($label . ' must be a complete address that starts with https:// or http://.');
    }
    return $value;
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (setting_on('trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // The last entry is the one our own proxy added; earlier ones can be forged.
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim(end($parts));
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
}

// ---- Headers and session ----------------------------------------------------

function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= bin2hex(random_bytes(12));
}

function send_security_headers(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'nonce-" . csp_nonce()
        . "'; script-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
}

/** Visitors get no cookie: a session only starts for sign-in, or if one exists. */
function session_boot(bool $force): void
{
    if (session_status() === PHP_SESSION_ACTIVE || (!$force && empty($_COOKIE['suitefish']))) {
        return;
    }
    session_name('suitefish');
    session_save_path(SF_DATA . '/sessions');
    session_cache_limiter('');
    session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => 1,
        'cookie_secure' => is_https() ? 1 : 0,
        'cookie_samesite' => 'Lax',
        'cookie_path' => base_path() . '/',
        'gc_maxlifetime' => max(5, (int) setting('session_minutes')) * 60,
        'gc_probability' => 1,
        'gc_divisor' => 100,
    ]);
    header('Cache-Control: no-store');
}

function csrf_token(): string
{
    session_boot(true);
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    session_boot(true);
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('This form has expired, or the upload was larger than this server accepts. Go back, reload the page and try again.');
    }
}

function flash(string $text, string $type = 'ok'): void
{
    session_boot(true);
    $_SESSION['flash'][] = [$type, $text];
}

/** Runs a form handler and shows UserErrors as a message instead of an error page. */
function handle_post(callable $work): void
{
    if (!is_post()) {
        return;
    }
    csrf_check();
    try {
        $work(post('do', 40));
    } catch (UserError $e) {
        flash($e->getMessage(), 'error');
    }
}

/** Sends a file, with support for resuming a download. */
function send_file(string $path, string $name, string $type, bool $inline = false): never
{
    $size = filesize($path);
    $from = 0;
    $to = $size - 1;
    if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && $m[1] . $m[2] !== '') {
        $from = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $to = $m[1] === '' || $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        if ($from > $to) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $from-$to/$size");
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    no_time_limit();
    ini_set('zlib.output_compression', '0');
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    if ($inline) {
        header("Content-Security-Policy: default-src 'none'"); // a picture never needs to load anything
    }
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"');
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($to - $from + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        exit;
    }
    $in = fopen($path, 'rb');
    fseek($in, $from);
    $left = $to - $from + 1;
    while ($left > 0 && !feof($in) && !connection_aborted()) {
        $chunk = fread($in, min(262144, $left));
        $left -= strlen($chunk);
        echo $chunk;
        flush();
    }
    exit;
}

/** Large packages take a while. Some hosts disable this function. */
function no_time_limit(): void
{
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
}

// ---- Formatting -------------------------------------------------------------

function human_size(int $bytes): string
{
    foreach (['B', 'KB', 'MB', 'GB'] as $i => $unit) {
        if ($bytes < 1024 ** ($i + 1) || $unit === 'GB') {
            return round($bytes / 1024 ** $i, $i > 1 ? 1 : 0) . ' ' . $unit;
        }
    }
    return '';
}

function human_date(int $t, bool $time = false): string
{
    return $t ? date($time ? 'Y-m-d H:i' : 'Y-m-d', $t) : 'never';
}

/** Small safe text format: paragraphs, **bold** and [links](https://...). */
function fmt(string $text): string
{
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim($text)) as $p) {
        if ($p === '') {
            continue;
        }
        $p = e($p);
        $p = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $p);
        $p = preg_replace('~\[([^\]\n]+)\]\((https?://[^\s)]+)\)~', '<a href="$2" rel="noopener">$1</a>', $p);
        $out .= '<p>' . nl2br($p, false) . '</p>';
    }
    return $out;
}
