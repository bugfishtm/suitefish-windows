<?php
/** Delivers uploaded pictures. Their names are random and never reused. */
declare(strict_types=1);
const SF_DEPTH = 0;
const SF_API = true;
require __DIR__ . '/../app/bootstrap.php';

$types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];
$name = get('f');
if (!preg_match('/^[a-f0-9]{24}\.(png|jpg|webp|gif)$/D', $name, $m) || !is_file(SF_DATA . '/media/' . $name)) {
    http_response_code(404);
    exit;
}
header('Cache-Control: public, max-age=31536000, immutable');
send_file(SF_DATA . '/media/' . $name, $name, $types[$m[1]], true);
