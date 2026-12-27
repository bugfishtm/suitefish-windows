<?php
/** Forwards to the address set under Settings. */
declare(strict_types=1);
const SF_DEPTH = 0;
const SF_WITHOUT_2FA = true;
require __DIR__ . '/../app/bootstrap.php';

if (setting('impressum_url') === '') {
    http_response_code(404);
    page_message(setting('impressum_label'), 'This page has not been set up yet.');
}
header('Location: ' . setting('impressum_url'), true, 302);
