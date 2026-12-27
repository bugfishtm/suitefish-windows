<?php
/** Newest version of the Suitefish Windows client. */
declare(strict_types=1);
const SF_DEPTH = 2;
const SF_API = true;
require __DIR__ . '/../../../app/bootstrap.php';
send_json('windows', setting_on('api_windows') ? windows_update() : []);
