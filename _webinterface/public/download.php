<?php
/** Delivers packages to browsers and to both clients. */
declare(strict_types=1);
const SF_DEPTH = 0;
const SF_ANY_SCHEME = true; // a client that uses http must still get its files
require __DIR__ . '/../app/bootstrap.php';

$ident = get('module');
if ($ident !== '') {
    // Old address of the Windows client: /_store/module/<identifier>-<version>.zip
    $v = db_row("SELECT v.* FROM versions v JOIN items i ON i.id = v.item_id
        WHERE i.kind = 'store' AND i.platform = 'windows' AND i.ident || '-' || v.version = ?", [$ident]);
} else {
    $v = db_row('SELECT * FROM versions WHERE id = ?', [(int) get('v')]);
}
$item = $v ? db_row('SELECT * FROM items WHERE id = ?', [$v['item_id']]) : null;
if (!$item || !may_download($v, $item)) {
    http_response_code(404);
    page_message('Not available', 'This download does not exist, or it is reserved for members.');
}
$file = $v['file'];
if (get('zip') === '1' && $v['source'] !== '' && ($item['kind'] === 'client' || is_staff())) {
    $file = $v['source'];
}
$path = data_file($file);
if (!is_file($path)) {
    error_log('Suitefish: package file is missing: ' . $path);
    http_response_code(404);
    page_message('Not available', 'The file of this version is missing on the server.');
}
// Count whole downloads once, not every resumed part.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !preg_match('/^bytes=[1-9]/', $_SERVER['HTTP_RANGE'] ?? '')) {
    db_run('UPDATE versions SET downloads = downloads + 1 WHERE id = ?', [$v['id']]);
}
$apk = str_ends_with($file, '.apk');
send_file($path, $item['ident'] . '-' . $v['version'] . ($apk ? '.apk' : '.zip'), $apk ? 'application/vnd.android.package-archive' : 'application/zip');
