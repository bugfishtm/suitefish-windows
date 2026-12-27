<?php
declare(strict_types=1);
const SF_DEPTH = 0;
const SF_WITHOUT_2FA = true;
require __DIR__ . '/../app/bootstrap.php';
if (is_post()) {
    csrf_check();
    $_SESSION = [];
    session_destroy();
    setcookie('suitefish', '', ['expires' => 1, 'path' => base_path() . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
}
redirect('');
