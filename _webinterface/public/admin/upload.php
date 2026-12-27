<?php
/** Receives large packages in pieces, so that PHP upload limits do not matter. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin', 'editor');
header('Content-Type: application/json');

$fail = function (int $code, string $text): never {
    http_response_code($code);
    exit(json_encode(['error' => $text]));
};
if (!is_post()) {
    $fail(405, 'Use POST.');
}
csrf_check();
session_write_close();
if (get('token') === '') {
    clean_uploads();
    $token = bin2hex(random_bytes(16));
    touch(upload_part($token));
    exit(json_encode(['token' => $token]));
}
try {
    $part = upload_part(get('token'));
} catch (UserError $e) {
    $fail(400, $e->getMessage());
}
$out = is_file($part) ? fopen($part, 'r+b') : false;
if (!$out || !flock($out, LOCK_EX)) {
    $fail(404, 'This upload is not known.');
}
$offset = (int) get('offset');
$size = fstat($out)['size'];
if ($offset !== $size) {
    // A repeated piece: tell the browser where to continue.
    http_response_code(409);
    exit(json_encode(['size' => $size]));
}
$max = (int) setting('max_upload_mb') * 1048576;
fseek($out, $offset);
$written = stream_copy_to_stream(fopen('php://input', 'rb'), $out, $max - $size + 1);
if ($written === false || $size + $written > $max) {
    ftruncate($out, $size);
    $fail(413, 'The file is larger than ' . setting('max_upload_mb') . ' MB.');
}
if ($written !== (int) ($_SERVER['CONTENT_LENGTH'] ?? $written)) {
    ftruncate($out, $size);
    $fail(507, 'The piece could not be stored. Is there enough free space?');
}
echo json_encode(['size' => $size + $written]);
