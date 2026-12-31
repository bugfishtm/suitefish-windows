<?php
/**
 * Reads uploaded packages and turns them into what the clients can install.
 * A Suitefish module (see module.php) already is what the clients need, so it is
 * delivered exactly as uploaded whenever that is possible.
 *
 * Windows clients from 1.1.0 on need nothing special. These rules come from the
 * older ones, which are still in use:
 *  - the ZIP must contain one folder named exactly like the identifier
 *  - that folder needs a version.php, which the client reads with two regular
 *    expressions; without it the installed software never appears in the library
 *  - "software_executable" is reduced to its file name, so only a file directly
 *    in the module folder can be started
 *  - up to 1.0.1, an update deletes all subfolders except __Output, __Config,
 *    __Persistent and then copies top-level FILES only, so subfolders would be
 *    missing afterwards
 *
 * For the last two rules this file adds a small launcher (.cmd). It unpacks the
 * subfolders from sf-folders.zip at the first start after every install or update.
 */
declare(strict_types=1);

const KEPT_FOLDERS = ['__output', '__config', '__persistent'];
const FOLDER_ARCHIVE = 'sf-folders.zip';

/** Real manifests are far below this. The limit protects the memory of the server. */
const MANIFEST_MAX = 16 * 1048576;

function data_file(string $name): string
{
    if (!preg_match('/^[a-z0-9_]+\.[a-z0-9]+$/D', $name)) {
        throw new LogicException('Bad file name');
    }
    return SF_DATA . '/files/' . $name;
}

function new_file_name(string $ext): string
{
    return bin2hex(random_bytes(12)) . '.' . $ext;
}

function drop_file(string $name): void
{
    if ($name !== '') {
        @unlink(data_file($name));
    }
}

// ---- ZIP helpers --------------------------------------------------------------

function open_zip(string $path): ZipArchive
{
    $zip = new ZipArchive();
    if (!is_file($path) || filesize($path) === 0 || $zip->open($path) !== true) {
        throw new UserError('This file is not a readable ZIP archive.');
    }
    if ($zip->numFiles > 100000) {
        throw new UserError('This archive has more than 100,000 files.');
    }
    return $zip;
}

/** All files of a ZIP as index => path, without folders and macOS leftovers. */
function zip_names(ZipArchive $zip): array
{
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = preg_replace('~^(\./)+~', '', str_replace('\\', '/', (string) $zip->getNameIndex($i)));
        if ($name !== '' && !str_ends_with($name, '/') && !preg_match('~(^|/)(__MACOSX/|\.DS_Store$)~', $name)) {
            $names[$i] = $name;
        }
    }
    return $names;
}

/** The folder that contains all these files, as "name/", or "". */
function common_folder(array $names): string
{
    $top = explode('/', (string) reset($names))[0] . '/';
    foreach ($names as $name) {
        if (!str_starts_with($name, $top)) {
            return '';
        }
    }
    return $top;
}

/**
 * Lists the files of a ZIP as index => relative path, without a single wrapping
 * folder and without macOS leftovers. Refuses names Windows cannot create.
 */
function zip_files(ZipArchive $zip): array
{
    $files = zip_names($zip);
    foreach ($files as $i => $name) {
        if (($zip->statIndex($i)['encryption_method'] ?? 0) !== 0) {
            throw new UserError('This archive is password protected. Upload it without a password.');
        }
        if (preg_match('~[\x00-\x1f<>:"|?*]|^/|//|(^|/)[^/]*[. ](/|$)~', $name)) {
            throw new UserError('The archive contains a file name that Windows cannot create: ' . cut(preg_replace('/[^\x20-\x7e]/', '?', $name), 120));
        }
    }
    if (!$files) {
        throw new UserError('This archive contains no files.');
    }
    $top = common_folder($files);
    $seen = [];
    foreach ($files as $i => $name) {
        $files[$i] = $name = substr($name, strlen($top));
        $key = strtolower($name);
        if (isset($seen[$key])) {
            throw new UserError('Two files differ only in upper and lower case, which Windows cannot store: ' . $name);
        }
        $seen[$key] = true;
    }
    return $files;
}

// ---- version.php (the module description of the Windows client) -----------------

/** Reads version.php exactly like Windows clients before 1.1.0 do. Newer ones understand this and more. */
function parse_version_php(string $content): array
{
    $out = [];
    preg_match_all('/\$x\[\s*"(?<key>[^"]+)"\s*\]\s*=\s*("|\')(?<value>.*?)("|\');/', $content, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $out[$hit['key']] = $hit['value'];
    }
    preg_match_all('/\$x\[\s*"(?<key>[^"]+)"\s*\]\s*=\s*("|\')(?<prefix>.*?)("|\')\s*\.\s*\$x\[\s*"(?<ref>[^"]+)"\s*\];/', $content, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $out[$hit['key']] = $hit['prefix'] . ($out[$hit['ref']] ?? '');
    }
    return $out;
}

function make_version_php(array $values): string
{
    $lines = "<?php\n// Written by the Suitefish web interface.\n";
    foreach ($values as $key => $value) {
        $lines .= '$x["' . $key . '"] = "' . version_value($key, $value) . "\";\n";
    }
    return $lines;
}

/** A value that neither PHP nor the client's parser can misread between double quotes. */
function version_value(string $key, string $value): string
{
    $value = str_replace(['\\', '"'], ['', "'"], preg_replace('/\s+/', ' ', trim($value)));
    $value = preg_replace('/\$(?=[A-Za-z_{])|(?<=\{)\$/', '', $value); // no PHP variables, but "$5" stays
    $value = str_replace("';", "' ;", $value);
    if (in_array($key, ['author', 'license'], true)) {
        $value = str_replace('/', '-', $value); // clients before 1.1.0 cut everything before a slash
    }
    return $value;
}

/**
 * Changes only the given values of an existing version.php and keeps everything
 * else as its author wrote it. Values that already say the same are not touched.
 */
function patch_version_php(string $php, array $values): string
{
    $new = $php;
    $check = [];
    $now = parse_version_php($php);
    foreach ($values as $key => $value) {
        $isText = isset(MODULE_DETAILS[$key]);
        $said = $now[$key] ?? '';
        if (($isText ? module_text($said, MODULE_DETAILS[$key]) : $said) === $value) {
            continue;
        }
        $check[$key] = $value = version_value($key, $value);
        $line = '$x["' . $key . '"] = "' . $value . '";';
        $new = preg_replace_callback('/\$x\[\s*["\']' . $key . '["\']\s*\]\s*=(?:[^;"\']++|' . PHP_STRING . ')*+;/s', fn (): string => $line, $new, -1, $count);
        if (!$count) {
            $new = preg_replace('/\?>\s*$/', '', $new) . "\n" . $line . "\n";
        }
    }
    // If this file is written in a way we did not expect, write a plain one instead.
    return array_diff_assoc($check, parse_version_php($new)) === []
        ? $new
        : make_version_php($values + array_filter($now, fn ($k) => preg_match('/^[A-Za-z0-9_-]+$/', (string) $k), ARRAY_FILTER_USE_KEY));
}

// ---- Windows modules ------------------------------------------------------------

/** What a Windows package says about itself. Reads program files only if $readVersion is set. */
function inspect_windows(string $path, bool $readVersion = false): array
{
    $zip = open_zip($path);
    $files = zip_files($zip);
    $info = ['meta' => [], 'version_php' => '', 'executables' => [], 'folders' => [], 'file_version' => ''];
    foreach ($files as $i => $name) {
        if (strtolower($name) === 'version.php' && $zip->statIndex($i)['size'] <= 262144) {
            $info['version_php'] = (string) $zip->getFromIndex($i);
            $info['meta'] = array_filter(parse_version_php($info['version_php']), fn ($v) => preg_match('//u', $v) === 1);
        }
        if (preg_match('/\.(exe|msi|bat|cmd)$/i', $name)) {
            $info['executables'][$i] = $name;
        }
        if (str_contains($name, '/')) {
            $info['folders'][explode('/', $name)[0]] = true;
        }
    }
    // Left are the folders the software needs, but would lose with an update.
    $harmless = array_merge(KEPT_FOLDERS, isset($info['meta']['rname']) ? MODULE_INFO_FOLDERS : []);
    $info['folders'] = array_filter($info['folders'], fn ($f) => !in_array(strtolower((string) $f), $harmless, true), ARRAY_FILTER_USE_KEY);
    // Files closest to the top are the most likely programs.
    uasort($info['executables'], fn ($a, $b) => [substr_count($a, '/'), !preg_match('/\.exe$/i', $a), $a] <=> [substr_count($b, '/'), !preg_match('/\.exe$/i', $b), $b]);
    // A client package has other programs next to suitefish.exe, too.
    $first = preg_grep('~(^|/)suitefish\.exe$~i', $info['executables']);
    foreach ($readVersion ? $first + $info['executables'] : [] as $i => $name) {
        if (preg_match('/\.exe$/i', $name) && ($in = $zip->getStream($zip->getNameIndex($i)))) {
            $info['file_version'] = pe_version($in);
            fclose($in);
            break;
        }
    }
    $info['executables'] = array_values($info['executables']);
    $info['folders'] = array_map('strval', array_keys($info['folders']));
    $zip->close();
    return $info;
}

/**
 * File version from the resources of a Windows program, "" if there is none.
 * Reads in pieces that overlap, so the size of the program does not matter.
 *
 * @param resource $in
 */
function pe_version($in): string
{
    $key = "F\0i\0l\0e\0V\0e\0r\0s\0i\0o\0n\0";
    $keep = '';
    while (!feof($in)) {
        $data = $keep . stream_get_contents($in, 1048576);
        $at = strpos($data, $key);
        if ($at !== false) {
            $text = str_replace("\0", '', substr($data . stream_get_contents($in, 80), $at + strlen($key), 80));
            return preg_match('/^\s*(\d+(?:\.\d+){1,3})/', $text, $m) ? $m[1] : '';
        }
        $keep = substr($data, -strlen($key));
    }
    return '';
}

/** Picks the program to start: the wanted one, else the one that looks right. */
function choose_executable(array $info, string $wanted, string $ident): string
{
    $wanted = str_replace('\\', '/', $wanted !== '' ? $wanted : ($info['meta']['software_executable'] ?? ''));
    foreach ($info['executables'] as $exe) {
        if (strcasecmp($exe, $wanted) === 0) {
            return $exe;
        }
    }
    foreach ($info['executables'] as $exe) {
        if (strcasecmp(basename($exe), $ident . '.exe') === 0) {
            return $exe;
        }
    }
    return $info['executables'][0] ?? '';
}

/**
 * Builds the package that the Windows client downloads.
 * Entries are only renamed, never unpacked, so this is fast for large files too.
 *
 * @return string[] notes for the administrator
 */
function build_windows(string $source, string $target, array $item, string $version, string $executable, string $layout): array
{
    $notes = [];
    $ident = $item['ident'];
    $info = inspect_windows($source);
    $launcher = 'Start-' . $ident . '.cmd';
    $isModule = isset($info['meta']['rname']) && preg_match('//u', $info['version_php']);
    $needsLauncher = $executable !== '' && ($info['folders'] || str_contains($executable, '/'));
    if ($needsLauncher && ($layout === 'plain' || !preg_match('~^[A-Za-z0-9 ._/()+-]+$~', $executable))) {
        $needsLauncher = false;
        if (str_contains($executable, '/')) {
            $notes[] = 'Windows clients before 1.1.0 can only start programs in the top folder, so "Start" does not work there.';
        }
    }
    if ($info['folders'] && !$needsLauncher) {
        $notes[] = 'Windows clients up to 1.0.1 lose these folders when they update to this version: '
            . implode(', ', array_slice($info['folders'], 0, 8)) . '. New installs and newer clients are not affected.';
    }
    if (!$info['executables']) {
        $notes[] = 'No program (.exe, .msi, .bat, .cmd) was found, so the client has nothing to start.';
    }

    $values = [
        'rname' => $ident,
        'name' => $item['name'],
        'description' => $item['description'],
        'version' => $version,
        'author' => $item['author'],
        'license' => $item['license'],
        'software_executable' => $needsLauncher ? $launcher : $executable,
    ];
    // Extra values of an existing version.php are kept.
    $versionPhp = $isModule ? patch_version_php($info['version_php'], $values)
        : make_version_php($values + array_filter($info['meta'], fn ($k) => preg_match('/^[A-Za-z0-9_-]+$/', (string) $k), ARRAY_FILTER_USE_KEY));
    if (!$needsLauncher && $versionPhp === $info['version_php'] && all_inside($source, $ident)) {
        copy_or_fail($source, $target);
        $notes[] = 'Delivered exactly as uploaded.';
        return $notes;
    }

    $replaced = fn (string $f): bool => str_contains($f, '/') && in_array(explode('/', $f)[0], $info['folders'], true);
    $part = $target . '.part';
    $inner = $target . '.folders';
    try {
        if ($needsLauncher && $info['folders']) {
            // sf-folders.zip: a copy that keeps only the subfolders.
            copy_or_fail($source, $inner);
            rebuild_zip($inner, fn (string $f): ?string => $replaced($f) ? $f : null);
        }
        copy_or_fail($source, $part);
        $drop = array_map('strtolower', ['version.php', FOLDER_ARCHIVE, $launcher]);
        rebuild_zip($part, function (string $f) use ($ident, $needsLauncher, $drop, $replaced): ?string {
            if (in_array(strtolower($f), $drop, true) || ($needsLauncher && $replaced($f))) {
                return null;
            }
            return $ident . '/' . $f;
        }, function (ZipArchive $zip) use ($ident, $version, $versionPhp, $executable, $needsLauncher, $launcher, $inner, $info): void {
            $zip->addFromString($ident . '/version.php', $versionPhp);
            if ($needsLauncher) {
                $zip->addFromString($ident . '/' . $launcher, launcher_script($version, $executable, (bool) $info['folders']));
                if ($info['folders']) {
                    $zip->addFile($inner, $ident . '/' . FOLDER_ARCHIVE);
                    $zip->setCompressionName($ident . '/' . FOLDER_ARCHIVE, ZipArchive::CM_STORE);
                }
            }
        });
        if (!rename($part, $target)) {
            throw new RuntimeException('Cannot write ' . $target);
        }
    } finally {
        @unlink($part);
        @unlink($inner);
    }
    if ($needsLauncher) {
        $notes[] = 'Starts through ' . $launcher . ', so that subfolders work and survive updates.';
    }
    return $notes;
}

/** Is every entry of this ZIP inside the folder $folder, spelled exactly like this? */
function all_inside(string $path, string $folder): bool
{
    $zip = open_zip($path);
    $inside = true;
    for ($i = 0; $i < $zip->numFiles && $inside; $i++) {
        $inside = str_starts_with((string) $zip->getNameIndex($i), $folder . '/');
    }
    $zip->close();
    return $inside;
}

function copy_or_fail(string $from, string $to): void
{
    if (!copy($from, $to)) {
        throw new UserError('The server could not store the package. Is there enough free space?');
    }
}

/** Renames or removes (null) every file of a ZIP, then lets $extra add files. */
function rebuild_zip(string $path, callable $rename, ?callable $extra = null): void
{
    $zip = open_zip($path);
    $files = zip_files($zip);
    $final = [];
    for ($i = $zip->numFiles - 1; $i >= 0; $i--) {
        $name = isset($files[$i]) ? $rename($files[$i]) : null;
        if ($name === null) {
            $zip->deleteIndex($i);
        } else {
            // Two passes, because a new name may still belong to another entry.
            $zip->renameIndex($i, '~sf~' . $i);
            $final[$i] = $name;
        }
    }
    foreach ($final as $i => $name) {
        if (!$zip->renameIndex($i, $name)) {
            throw new UserError('The package could not be rearranged at: ' . $name);
        }
    }
    if ($extra) {
        $extra($zip);
    }
    if (!$zip->close()) {
        throw new UserError('The package could not be written. Is there enough free space?');
    }
}

function launcher_script(string $version, string $executable, bool $folders): string
{
    $win = str_replace('/', '\\', $executable);
    $dir = str_contains($win, '\\') ? substr($win, 0, strrpos($win, '\\')) : '';
    $lines = ['@echo off', 'rem Written by the Suitefish web interface.', 'cd /d "%~dp0"'];
    if ($folders) {
        // The marker is a folder: the client removes it on update, which triggers unpacking.
        $marker = '_sf-ready-' . $version;
        $lines[] = 'if exist "' . $marker . '\" goto run';
        $lines[] = 'echo Preparing files, please wait...';
        $lines[] = '"%SystemRoot%\System32\tar.exe" -xf ' . FOLDER_ARCHIVE;
        $lines[] = 'if errorlevel 1 goto failed';
        $lines[] = 'mkdir "' . $marker . '"';
        $lines[] = ':run';
    }
    if ($dir !== '') {
        $lines[] = 'cd /d "%~dp0' . $dir . '"';
    }
    $lines[] = 'start "" "%~dp0' . $win . '"';
    $lines[] = 'exit /b 0';
    if ($folders) {
        array_push($lines, ':failed', 'echo The files could not be unpacked. Please install this software again.', 'pause', 'exit /b 1');
    }
    return implode("\r\n", $lines) . "\r\n";
}

// ---- Android packages -------------------------------------------------------------

/** If $path is a ZIP around exactly one APK, unpacks it to $target and returns true. */
function unwrap_apk(string $path, string $target): bool
{
    $zip = open_zip($path);
    if ($zip->locateName('AndroidManifest.xml') !== false) {
        return false;
    }
    $apks = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (preg_match('/\.apk$/i', $name) && !str_contains($name, '__MACOSX/')) {
            $apks[] = $name;
        }
    }
    if (count($apks) !== 1) {
        throw new UserError($apks
            ? 'This ZIP contains ' . count($apks) . ' APK files. Upload a ZIP with exactly one, or the APK itself.'
            : 'This file is neither an Android app (APK) nor a ZIP with an APK inside.');
    }
    if ($zip->statName($apks[0])['size'] > (int) setting('max_upload_mb') * 1048576) {
        throw new UserError('The APK inside this ZIP is larger than ' . setting('max_upload_mb') . ' MB.');
    }
    $in = $zip->getStream($apks[0]);
    $out = fopen($target, 'wb');
    $size = $zip->statName($apks[0])['size'];
    // One byte more than announced is enough to notice a ZIP that lies about its size.
    if (!$in || !$out || stream_copy_to_stream($in, $out, $size + 1) !== $size) {
        throw new UserError('The APK inside the ZIP could not be unpacked.');
    }
    fclose($out);
    return true;
}

/** Package, version and minimum Android version from the binary manifest of an APK. */
function inspect_apk(string $path): array
{
    $zip = open_zip($path);
    $size = $zip->statName('AndroidManifest.xml')['size'] ?? 0;
    $xml = $size <= MANIFEST_MAX ? $zip->getFromName('AndroidManifest.xml') : false;
    $zip->close();
    $info = ['package' => '', 'version' => '', 'min_sdk' => 0];
    if ($xml === false || strlen($xml) < 36) {
        throw new UserError('This file is not an Android app: AndroidManifest.xml is missing or damaged.');
    }
    $u16 = fn (int $p): int => unpack('v', substr($xml, $p, 2) . "\0\0")[1];
    $u32 = fn (int $p): int => unpack('V', substr($xml, $p, 4) . "\0\0\0\0")[1];
    $strings = [];
    $ids = [];
    $end = strlen($xml);
    for ($pos = 8; $pos + 8 <= $end; $pos += $size) {
        $type = $u16($pos);
        $size = $u32($pos + 4);
        if ($size < 8) {
            break;
        }
        if ($type === 0x0001) { // string pool
            $count = min($u32($pos + 8), 20000);
            $utf8 = ($u32($pos + 16) & 0x100) !== 0;
            $start = $pos + $u32($pos + 20);
            for ($i = 0; $i < $count; $i++) {
                $p = $start + $u32($pos + 28 + $i * 4);
                if ($p + 2 > $end) {
                    break;
                }
                if ($utf8) {
                    $p += (ord($xml[$p]) & 0x80) ? 2 : 1;
                    $len = ord($xml[$p++] ?? "\0");
                    if ($len & 0x80) {
                        $len = (($len & 0x7f) << 8) | ord($xml[$p++] ?? "\0");
                    }
                    $strings[$i] = substr($xml, $p, $len);
                } else {
                    $len = $u16($p);
                    $p += 2;
                    if ($len & 0x8000) {
                        $len = (($len & 0x7fff) << 16) | $u16($p);
                        $p += 2;
                    }
                    $strings[$i] = (string) @iconv('UTF-16LE', 'UTF-8//IGNORE', substr($xml, $p, $len * 2));
                }
            }
        } elseif ($type === 0x0180) { // resource ids of the attribute names
            for ($i = 0; $i < min(intdiv($size - 8, 4), 20000); $i++) {
                $ids[$i] = $u32($pos + 8 + $i * 4);
            }
        } elseif ($type === 0x0102) { // start of an element
            $tag = $strings[$u32($pos + 20)] ?? '';
            $at = $pos + 16 + $u16($pos + 24);
            $step = $u16($pos + 26);
            for ($i = 0; $i < $u16($pos + 28); $i++, $at += $step) {
                $name = $u32($at + 4);
                $isString = ord($xml[$at + 15] ?? "\0") === 0x03;
                $value = $u32($at + 16);
                if ($tag === 'manifest' && ($strings[$name] ?? '') === 'package' && $isString) {
                    $info['package'] = $strings[$value] ?? '';
                } elseif (($ids[$name] ?? 0) === 0x0101021c && $isString) {
                    $info['version'] = trim($strings[$value] ?? '');
                } elseif (($ids[$name] ?? 0) === 0x0101020c && !$isString) {
                    $info['min_sdk'] = $value;
                }
            }
            if ($tag === 'application') {
                break; // everything we need comes before this element
            }
        }
    }
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)+$/', $info['package'])) {
        throw new UserError('The package name of this Android app could not be read.');
    }
    return $info;
}

/** Android version name for an API level, for "needs Android x" texts. */
function android_name(int $sdk): string
{
    $names = [21 => '5.0', 22 => '5.1', 23 => '6.0', 24 => '7.0', 25 => '7.1', 26 => '8.0', 27 => '8.1', 28 => '9', 29 => '10', 30 => '11', 31 => '12', 32 => '12L'];
    return $names[$sdk] ?? ($sdk > 32 ? (string) ($sdk - 20) : 'API ' . $sdk);
}

// ---- Images -------------------------------------------------------------------------

/** Stores a picture (PNG, JPEG, WebP, GIF) and returns its new file name. */
function store_image(string $data): string
{
    $info = @getimagesizefromstring($data);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'][$info[2] ?? 0] ?? '';
    if ($ext === '' || $info[0] < 1 || $info[0] > 8000 || $info[1] > 8000) {
        throw new UserError('Pictures must be PNG, JPEG, WebP or GIF files, up to 8000 pixels wide.');
    }
    $name = new_file_name($ext);
    if (file_put_contents(SF_DATA . '/media/' . $name, $data) !== strlen($data)) {
        @unlink(SF_DATA . '/media/' . $name);
        throw new UserError('The server could not store the picture. Is there enough free space?');
    }
    return $name;
}

/**
 * The new values for several image fields, given as field => current picture.
 * If one of them is refused, everything stays as it was. The old pictures are
 * still there afterwards: call drop_replaced() once the new values are saved.
 */
function images_from_form(array $current): array
{
    $new = [];
    try {
        foreach ($current as $field => $old) {
            $new[$field] = image_from_form($field, $old);
        }
    } catch (UserError $e) {
        drop_replaced($new, $current);
        throw $e;
    }
    return $new;
}

/** Deletes the pictures that are only in $before, not in $after. */
function drop_replaced(array $before, array $after): void
{
    foreach (array_diff($before, $after) as $name) {
        drop_image($name);
    }
}

/** The new value for an image setting: upload, removal, or the old picture. */
function image_from_form(string $field, string $old): string
{
    $file = $_FILES[$field] ?? null;
    if ($file && !is_array($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 8 * 1048576) {
            throw new UserError('The picture could not be uploaded. The limit is 8 MB, or less if PHP is set lower.');
        }
        return store_image((string) file_get_contents($file['tmp_name']));
    }
    return post($field . '_remove') === '1' ? '' : $old;
}

function drop_image(string $name): void
{
    if (preg_match('/^[a-f0-9]+\.[a-z]+$/D', $name)) {
        @unlink(SF_DATA . '/media/' . $name);
    }
}
