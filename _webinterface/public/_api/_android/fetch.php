<?php
/** Catalog for the Suitefish Android app, in the language given by ?lang= */
declare(strict_types=1);
const SF_DEPTH = 2;
const SF_API = true;
require __DIR__ . '/../../../app/bootstrap.php';
send_json('android', setting_on('api_android') ? android_catalog(isset(LANGS[get('lang')]) ? get('lang') : 'en') : []);
