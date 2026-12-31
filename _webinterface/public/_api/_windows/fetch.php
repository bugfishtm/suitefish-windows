<?php
/** Catalog for the Suitefish Windows client, in the language given by ?lang= (from client 1.1.0 on) */
declare(strict_types=1);
const SF_DEPTH = 2;
const SF_API = true;
require __DIR__ . '/../../../app/bootstrap.php';
send_json('windows', setting_on('api_windows') ? windows_catalog(isset(LANGS[get('lang')]) ? get('lang') : '') : []);
