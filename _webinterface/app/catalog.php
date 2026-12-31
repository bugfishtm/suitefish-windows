<?php
/** Catalog entries, versions, uploads and the data served to the clients. */
declare(strict_types=1);

/** Language codes of the Android client. Note "in" for Hindi and "kr" for Korean. */
const LANGS = [
    'de' => 'German', 'en' => 'English', 'es' => 'Spanish', 'fr' => 'French', 'in' => 'Hindi', 'it' => 'Italian',
    'ja' => 'Japanese', 'kr' => 'Korean', 'pt' => 'Portuguese', 'ru' => 'Russian', 'tr' => 'Turkish', 'zh' => 'Chinese',
];
const PLATFORMS = ['windows' => 'Windows', 'android' => 'Android'];

// ---- Reading --------------------------------------------------------------------

/**
 * The picture of an entry i with its live version v: the one uploaded by hand,
 * else the preview.jpg of the live version, else the newest one there is.
 */
const PICTURE_SQL = "COALESCE(NULLIF(i.icon, ''), NULLIF(v.preview, ''),
    (SELECT p.preview FROM versions p WHERE p.item_id = i.id AND p.preview <> '' ORDER BY p.id DESC LIMIT 1), '')";

/** Published entries with their live version, in the wanted language. */
function live_items(string $platform, string $lang = '', string $kind = 'store'): array
{
    return db_all("SELECT i.id, i.kind, i.platform, i.ident, i.category, i.author, i.license, i.featured,
            " . PICTURE_SQL . " AS icon,
            COALESCE(NULLIF(t.name, ''), i.name) AS name,
            COALESCE(NULLIF(t.description, ''), i.description) AS description,
            v.id AS version_id, v.version, v.size, v.sha256, v.changelog, v.file, v.source, v.notes, v.meta, v.created_at AS version_at
        FROM items i
        JOIN versions v ON v.item_id = i.id AND v.live = 1
        LEFT JOIN item_i18n t ON t.item_id = i.id AND t.lang = ?
        WHERE i.kind = ? AND i.platform = ? AND i.published = 1
        ORDER BY i.featured DESC, name COLLATE NOCASE", [$lang, $kind, $platform]);
}

/** The preview.jpg of an entry, no matter if another picture was uploaded by hand. */
function item_preview(int $itemId): string
{
    return (string) db_value("SELECT preview FROM versions WHERE item_id = ? AND preview <> '' ORDER BY live DESC, id DESC LIMIT 1", [$itemId]);
}

/** The Suitefish client itself, as offered on the home page. */
function live_client(string $platform): ?array
{
    return live_items($platform, '', 'client')[0] ?? null;
}

/** Best language for a website visitor, from the browser settings. */
function visitor_lang(): string
{
    foreach (explode(',', strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = substr(trim($part), 0, 2);
        $code = ['hi' => 'in', 'ko' => 'kr'][$code] ?? $code;
        if (isset(LANGS[$code])) {
            return $code;
        }
    }
    return 'en';
}

function icon_path(string $icon): string
{
    return $icon === '' ? 'assets/logo.png' : 'media.php?f=' . $icon;
}

// ---- Access ---------------------------------------------------------------------

/** May visitors see this part of the website? Signed-in users always may. */
function section_open(string $setting): bool
{
    return setting_on('site_public') && setting_on($setting);
}

function may_download(array $version, array $item): bool
{
    if (is_staff()) {
        return true;
    }
    if (!$version['live'] || !$item['published']) {
        return false;
    }
    if (user()) {
        return true;
    }
    $p = $item['platform'];
    if ($item['kind'] === 'client') {
        return section_open('home_' . $p) || (setting_on('api_' . $p) && setting_on($p . '_self_update'));
    }
    return setting_on('api_' . $p) || section_open('store_' . $p);
}

// ---- Data for the clients ---------------------------------------------------------

/**
 * Rows for /_api/_windows/fetch.php. Every value has to be a string.
 * Everything below the download address is only used from client 1.1.0 on, which
 * refuses a download that does not match size and SHA-256.
 */
function windows_catalog(string $lang = ''): array
{
    return array_map(fn (array $i): array => [
        'mod_rname' => $i['ident'],
        'mod_name' => $i['name'],
        'mod_description' => one_line($i['description']),
        'mod_version' => $i['version'],
        'mod_author' => $i['author'],
        'mod_license' => $i['license'],
        'mod_image_url' => abs_url(icon_path($i['icon'])),
        'mod_download_url' => abs_url('download.php', ['v' => $i['version_id']]),
        'mod_size' => (string) $i['size'],
        'mod_sha256' => $i['sha256'],
        'mod_category' => $i['category'],
        'mod_changelog' => $i['changelog'],
        'mod_website' => json_decode($i['meta'], true)['links']['website'] ?? '',
    ], live_items('windows', $lang));
}

/**
 * Rows for /_api/_windows/update.php: the newest Windows client, or nothing.
 * From version 1.1.0 on the client installs it by itself, but only over https and
 * only if the SHA-256 is right.
 */
function windows_update(): array
{
    $c = setting_on('windows_self_update') ? live_client('windows') : null;
    return $c ? [[
        'mod_rname' => $c['ident'],
        'mod_name' => $c['name'],
        'mod_version' => $c['version'],
        'mod_download_url' => abs_url('download.php', ['v' => $c['version_id']]),
        'mod_size' => (string) $c['size'],
        'mod_sha256' => $c['sha256'],
        'mod_changelog' => $c['changelog'],
    ]] : [];
}

/**
 * Rows for /_api/_android/fetch.php. The app refuses addresses without https.
 * From version 1.0.5 on it also checks the size and the SHA-256 of the download;
 * older versions ignore these two values.
 */
function android_catalog(string $lang): array
{
    $items = live_items('android', $lang);
    if (setting_on('android_self_update') && ($client = live_client('android'))) {
        $items = array_filter($items, fn ($i) => $i['ident'] !== $client['ident']);
        array_unshift($items, $client);
    }
    $https = fn (string $url): string => preg_replace('~^http://~', 'https://', $url);
    return array_map(fn (array $i): array => [
        'app_package' => $i['ident'],
        'app_name' => $i['name'],
        'app_category' => $i['category'] !== '' ? $i['category'] : 'Other',
        'app_version' => $i['version'],
        'app_description' => $i['description'],
        'app_image_url' => $https(abs_url(icon_path($i['icon']))),
        'app_download_url' => $https(abs_url('download.php', ['v' => $i['version_id']])),
        'app_size' => (string) $i['size'],
        'app_sha256' => $i['sha256'],
    ], array_values($items));
}

function one_line(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

function send_json(string $platform, array $rows): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    if (!setting_on('api_' . $platform)) {
        http_response_code(403);
        exit('{"error":"This store is switched off."}');
    }
    echo json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

// ---- Uploads ----------------------------------------------------------------------

/** Path of an upload in progress. It belongs to one user. */
function upload_part(string $token): string
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        throw new UserError('This upload is not known. Please choose the file again.');
    }
    return SF_DATA . '/tmp/' . (int) user()['id'] . '_' . $token . '.part';
}

/**
 * The package sent with a form: uploaded in pieces by the script, or as a normal
 * form file. Returns [temporary path, original name], or null if there is none.
 */
function uploaded_package(): ?array
{
    $token = post('upload_token');
    if ($token !== '') {
        $part = upload_part($token);
        if (!is_file($part)) {
            throw new UserError('The upload is no longer there. Please choose the file again.');
        }
        return [$part, cut(post('upload_name'), 200)];
    }
    $file = $_FILES['package'] ?? null;
    if (!$file || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new UserError('The upload failed. The file may be larger than PHP allows (' . ini_get('upload_max_filesize') . ').');
    }
    $part = upload_part(bin2hex(random_bytes(16)));
    if (!move_uploaded_file($file['tmp_name'], $part)) {
        throw new UserError('The upload could not be stored.');
    }
    return [$part, cut((string) $file['name'], 200)];
}

/** Removes uploads that were started more than a day ago and never finished. */
function clean_uploads(): void
{
    foreach (glob(SF_DATA . '/tmp/*') ?: [] as $file) {
        if (filemtime($file) < time() - 86400) {
            @unlink($file);
        }
    }
}

// ---- Entries ----------------------------------------------------------------------

function check_ident(string $platform, string $ident): string
{
    if ($platform === 'windows') {
        // Becomes a folder name on the PC. Official modules start with "_".
        if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9_-]{1,63}$/', $ident) || preg_match('/^(con|prn|aux|nul|com\d|lpt\d)$/i', $ident)) {
            throw new UserError('The identifier needs 2 to 64 letters, digits, - or _ (for example "_swhash").');
        }
    } elseif (!preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)+$/', $ident)) {
        throw new UserError('The package name must look like "com.example.app".');
    }
    return $ident;
}

function check_version(string $platform, string $version): string
{
    if ($platform === 'windows') {
        // Must be readable for System.Version, otherwise updates are never found.
        if (!preg_match('/^\d{1,9}(\.\d{1,9}){1,3}$/', $version)) {
            throw new UserError('Windows versions need 2 to 4 numbers separated by dots, for example 1.2 or 1.2.0.');
        }
    } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._+()-]{0,63}$/', $version)) {
        throw new UserError('The version could not be read from the app. Enter it exactly as in the app, for example 1.2.0.');
    }
    return $version;
}

function find_item(int $id): array
{
    $item = db_row('SELECT * FROM items WHERE id = ?', [$id]);
    if (!$item) {
        http_response_code(404);
        page_message('Not found', 'This entry does not exist (any more).');
    }
    return $item;
}

/** Creates an entry; empty fields are filled from the package if there is one. */
function create_item(string $platform, array $fields, ?array $package): int
{
    if ($package) {
        $module = read_module($package[0]);
        check_module_type($module, $platform);
        $ident = $module['rname'] ?? '';
        if ($platform === 'android') {
            $apk = $package[0] . '.apk';
            try {
                $ident = inspect_apk(unwrap_apk($package[0], $apk) ? $apk : $package[0])['package'];
            } finally {
                @unlink($apk);
            }
        }
        // Installed software is recognised by its identifier, so it cannot be renamed here.
        if ($fields['ident'] !== '' && $ident !== '' && $fields['ident'] !== $ident) {
            throw new UserError('The identifier in this file is "' . $ident . '", not "' . $fields['ident'] . '". Leave the field empty to use it.');
        }
        $fields['ident'] = $fields['ident'] !== '' ? $fields['ident'] : $ident;
        foreach ($module ? array_keys(MODULE_DETAILS) : [] as $key) {
            $fields[$key] = $fields[$key] !== '' ? $fields[$key] : $module[$key];
        }
    }
    if ($fields['ident'] === '') {
        throw new UserError($platform === 'windows'
            ? 'Enter an identifier. This package does not contain one.'
            : 'Enter a package name or choose an APK.');
    }
    check_ident($platform, $fields['ident']);
    if ($fields['name'] === '') {
        $fields['name'] = $fields['ident'];
    }
    if (db_value("SELECT 1 FROM items WHERE kind = 'store' AND platform = ? AND ident = ?", [$platform, $fields['ident']])) {
        throw new UserError('"' . $fields['ident'] . '" already exists. Open it and add a new version there.');
    }
    db_run("INSERT INTO items (kind, platform, ident, name, category, description, author, license, created_at) VALUES ('store', ?, ?, ?, ?, ?, ?, ?, ?)", [
        $platform, $fields['ident'], $fields['name'], $fields['category'], $fields['description'], $fields['author'], $fields['license'], time(),
    ]);
    $id = (int) db()->lastInsertId();
    audit('Entry created', PLATFORMS[$platform] . ' ' . $fields['ident']);
    return $id;
}

function delete_item(array $item): void
{
    $versions = db_all('SELECT * FROM versions WHERE item_id = ?', [$item['id']]);
    db_run("DELETE FROM items WHERE id = ? AND kind = 'store'", [$item['id']]);
    foreach ($versions as $v) {
        drop_version_files($v);
    }
    drop_image($item['icon']);
    audit('Entry deleted', PLATFORMS[$item['platform']] . ' ' . $item['ident']);
}

function drop_version_files(array $v): void
{
    drop_file($v['file']);
    drop_file($v['source']);
    drop_image($v['preview']);
}

// ---- Versions -----------------------------------------------------------------------

/** Turns an uploaded package into a new version. Returns the version id. */
function add_version(array $item, array $package, string $version, string $executable, string $changelog, bool $live): int
{
    no_time_limit();
    [$path, $original] = $package;
    $file = $source = $preview = '';
    $notes = [];
    try {
        $module = $item['kind'] === 'store' ? read_module($path) : null;
        check_module_type($module, $item['platform']);
        [$details, $i18n] = follow_module($item, $module, known_modules((int) $item['id']));
        $changelog = $changelog !== '' ? $changelog : ($module['changelog'] ?? '');
        if ($item['platform'] === 'android') {
            $apk = $path . '.apk';
            $wrapped = unwrap_apk($path, $apk);
            $info = inspect_apk($wrapped ? $apk : $path);
            if ($info['package'] !== $item['ident']) {
                @unlink($apk);
                throw new UserError('This is the app "' . $info['package'] . '", but this entry is for "' . $item['ident'] . '".');
            }
            // The installed version comes from the APK, so the catalog must say the same.
            if ($info['version'] !== '' && $version !== '' && $version !== $info['version']) {
                $notes[] = 'Version ' . $info['version'] . ' was used, as stated in the app.';
            }
            if ($module && $info['version'] !== '' && $module['version'] !== $info['version']) {
                $notes[] = 'The version.php of this module says ' . ($module['version'] ?: 'nothing') . ', but the app inside is version ' . $info['version'] . '. Android only knows the version of the app.';
            }
            if (!in_array($module['package'] ?? '', ['', $info['package']], true)) {
                $notes[] = 'The version.php of this module names another package: ' . $module['package'] . '.';
            }
            $version = check_version('android', $info['version'] !== '' ? $info['version'] : $version);
            if ($info['min_sdk']) {
                $notes[] = 'Needs Android ' . android_name($info['min_sdk']) . ' or newer.';
            }
            $file = new_file_name('apk');
            check_new_version($item, $version, $module && $module['version'] !== $version
                ? 'The version.php of this module says ' . $module['version'] . ', but the app.apk inside still is version ' . $version . ', and that one already exists. Put the new app into the module and upload it again.' : '');
            if ($wrapped) {
                rename($apk, data_file($file));
                $source = new_file_name('zip');
                rename($path, data_file($source));
            } else {
                rename($path, data_file($file));
            }
        } else {
            // Versions 1.0.x did not accept the leading "_", so entries without it exist.
            if ($module && strcasecmp(ltrim($module['rname'], '_'), ltrim($item['ident'], '_')) !== 0) {
                throw new UserError('This is the module "' . $module['rname'] . '", but this entry is for "' . $item['ident'] . '".');
            }
            $info = inspect_windows($path, true);
            if ($version === '') {
                $version = $item['kind'] === 'store' ? ($info['meta']['version'] ?? '') : '';
                $version = $version !== '' ? $version : $info['file_version'];
            }
            if ($version === '') {
                throw new UserError('Enter the version. It could not be read from the package.');
            }
            check_version('windows', $version);
            check_new_version($item, $version);
            $file = new_file_name('zip');
            if ($item['kind'] === 'client') {
                if (!preg_grep('~(^|/)suitefish\.exe$~i', $info['executables'])) {
                    throw new UserError('This ZIP does not contain suitefish.exe, so it is not the Windows client.');
                }
                if ($info['file_version'] !== '' && !same_version($info['file_version'], $version)) {
                    $notes[] = 'suitefish.exe reports version ' . $info['file_version'] . ', not ' . $version . '. Clients refuse to update themselves to it. Delete this version and upload it again without entering a version.';
                }
                rename($path, data_file($file));
            } else {
                $source = new_file_name('zip');
                $executable = choose_executable($info, $executable, $item['ident']);
                $notes = build_windows($path, data_file($file), $details, $version, $executable, 'auto');
                rename($path, data_file($source));
            }
        }
        $preview = store_preview($module);
        if ($module && $preview === '') {
            $notes[] = 'This module has no usable preview.jpg, so the store shows your logo instead.';
        }
        $id = db_tx(function () use ($item, $details, $i18n, $module, $preview, $version, $file, $source, $executable, $notes, $changelog, $live): int {
            db_run('INSERT INTO versions (item_id, version, file, source, size, sha256, executable, notes, changelog, created_at, preview, meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $item['id'], $version, $file, $source, filesize(data_file($file)), hash_file('sha256', data_file($file)),
                $item['platform'] === 'windows' ? $executable : '', implode("\n", $notes), $changelog, time(), $preview, module_json($module),
            ]);
            $id = (int) db()->lastInsertId();
            if ($live) {
                if ($module) {
                    save_details($details, $i18n);
                }
                set_live($item, $id);
            }
            return $id;
        });
        audit($live ? 'Version uploaded and deployed' : 'Version uploaded', $item['ident'] . ' ' . $version . ' (' . $original . ')');
        return $id;
    } catch (Throwable $e) {
        foreach ([$file, $source] as $name) {
            drop_file($name);
        }
        drop_image($preview);
        throw $e;
    } finally {
        @unlink($path);
        @unlink($path . '.apk');
    }
}

function check_new_version(array $item, string $version, string $message = ''): void
{
    if (db_value('SELECT 1 FROM versions WHERE item_id = ? AND version = ?', [$item['id'], $version])) {
        throw new UserError($message !== '' ? $message : 'Version ' . $version . ' already exists. Delete it first, or upload a new version number.');
    }
}

/** Compares like Windows clients before 1.1.0: 1.2 and 1.2.0 are different versions there. */
function same_version(string $a, string $b): bool
{
    return array_map('intval', explode('.', $a)) === array_map('intval', explode('.', $b));
}

/** Makes one version the one that clients get. 0 takes the entry offline. */
function set_live(array $item, int $versionId): void
{
    db_run('UPDATE versions SET live = (id = ?) WHERE item_id = ?', [$versionId, $item['id']]);
}

/** Makes an existing version live: a new one, or an older one to go back to. */
function deploy_version(array $item, array $v): void
{
    $module = $v['meta'] !== '' ? json_decode($v['meta'], true) : null;
    [$details, $i18n] = follow_module($item, $module, known_modules((int) $item['id'], (int) $v['id']));
    // Name and description may have changed since this package was built.
    rebuild_version($details, $v, $v['executable'], $v['layout']);
    db_tx(function () use ($item, $module, $details, $i18n, $v): void {
        if ($module) {
            save_details($details, $i18n);
        }
        set_live($item, (int) $v['id']);
    });
}

/** Builds the Windows package again after its details have changed. */
function rebuild_version(array $item, array $v, string $executable, string $layout): void
{
    if ($item['platform'] !== 'windows' || $item['kind'] !== 'store') {
        return;
    }
    no_time_limit();
    $executable = choose_executable(inspect_windows(data_file($v['source'])), $executable, $item['ident']);
    $file = new_file_name('zip');
    $notes = build_windows(data_file($v['source']), data_file($file), $item, $v['version'], $executable, $layout);
    db_run('UPDATE versions SET file = ?, size = ?, sha256 = ?, executable = ?, layout = ?, notes = ? WHERE id = ?', [
        $file, filesize(data_file($file)), hash_file('sha256', data_file($file)), $executable, $layout, implode("\n", $notes), $v['id'],
    ]);
    drop_file($v['file']);
}
