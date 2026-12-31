<?php
/**
 * Suitefish web interface - bootstrap.
 *
 * Every page in public/ defines SF_DEPTH (how many folders below public/ it
 * lives) and then includes this file. API endpoints also define SF_API.
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('Suitefish needs PHP 8.1 or newer.');
}
foreach (['pdo_sqlite', 'zip', 'openssl'] as $ext) {
    if (!extension_loaded($ext)) {
        http_response_code(500);
        exit('Suitefish needs the PHP extension "' . $ext . '".');
    }
}

const SF_WEB_VERSION = '1.2.0';
define('SF_ROOT', dirname(__DIR__));
define('SF_DATA', rtrim((string) (getenv('SF_DATA_DIR') ?: SF_ROOT . '/data'), '/\\'));

ini_set('display_errors', '0');
@date_default_timezone_set(getenv('TZ') ?: date_default_timezone_get());

/** An error whose message is meant for the person using the page. */
class UserError extends RuntimeException
{
}

set_exception_handler(function (Throwable $e): void {
    error_log('Suitefish: ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Something went wrong. The details are in the PHP error log of this server.';
});

foreach (['db', 'http', 'totp', 'qr', 'auth', 'packages', 'module', 'catalog', 'view'] as $part) {
    require __DIR__ . '/' . $part . '.php';
}

if (data_exposed()) {
    http_response_code(500);
    exit('This web server ignores .htaccess files, so everyone could open the data folder. Point the domain at the "public" folder instead.');
}

foreach (['', '/files', '/media', '/tmp', '/sessions'] as $dir) {
    if (!is_dir(SF_DATA . $dir) && !@mkdir(SF_DATA . $dir, 0770, true)) {
        http_response_code(500);
        exit('The data folder is not writable by the web server.');
    }
}

if (!defined('SF_API')) {
    if (!defined('SF_ANY_SCHEME')) {
        force_https();
    }
    send_security_headers();
    session_boot(false);
    // First start: nobody can sign in yet, so everything leads to the setup page.
    if (!defined('SF_SETUP') && (int) db_value('SELECT COUNT(*) FROM users') === 0) {
        redirect('setup.php');
    }
    // Pages that must work without it: own account, sign-out, Impressum and privacy.
    if (!defined('SF_WITHOUT_2FA')) {
        enforce_2fa();
    }
}
