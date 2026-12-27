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

/** Published entries with their live version, in the wanted language. */
function live_items(string $platform, string $lang = '', string $kind = 'store'): array
{
    return db_all("SELECT i.id, i.kind, i.platform, i.ident, i.category, i.author, i.license, i.icon, i.featured,
            COALESCE(NULLIF(t.name, ''), i.name) AS name,
            COALESCE(NULLIF(t.description, ''), i.description) AS description,
            v.id AS version_id, v.version, v.size, v.sha256, v.changelog, v.file, v.source, v.notes, v.created_at AS version_at
        FROM items i
        JOIN versions v ON v.item_id = i.id AND v.live = 1
        LEFT JOIN item_i18n t ON t.item_id = i.id AND t.lang = ?
        WHERE i.kind = ? AND i.platform = ? AND i.published = 1
        ORDER BY i.featured DESC, name COLLATE NOCASE", [$lang, $kind, $platform]);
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
        return section_open('home_' . $p) || ($p === 'android' && setting_on('api_android') && setting_on('android_self_update'));
    }
    return setting_on('api_' . $p) || section_open('store_' . $p);
}

// ---- Data for the clients ---------------------------------------------------------

/** Rows for /_api/_windows/fetch.php. The client expects every value to be a string. */
function windows_catalog(): array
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
    ], live_items('windows'));
}

/** Rows for /_api/_windows/update.php: the newest Windows client, or nothing. */
function windows_update(): array
{
    $c = live_client('windows');
    return $c ? [[
        'mod_rname' => $c['ident'],
        'mod_name' => $c['name'],
        'mod_version' => $c['version'],
        'mod_download_url' => abs_url('download.php', ['v' => $c['version_id']]),
    ]] : [];
}

/** Rows for /_api/_android/fetch.php. The app refuses addresses without https. */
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
        // Becomes a folder name on the PC.
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/', $ident) || preg_match('/^(con|prn|aux|nul|com\d|lpt\d)$/i', $ident)) {
            throw new UserError('The identifier needs 2 to 64 letters, digits, - or _ (for example "bookstack").');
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
    $made = [];
    if ($package) {
        if ($platform === 'windows') {
            $meta = inspect_windows($package[0])['meta'];
            $made = [
                'ident' => $meta['rname'] ?? '', 'name' => $meta['name'] ?? '', 'description' => $meta['description'] ?? '',
                'author' => $meta['author'] ?? '', 'license' => $meta['license'] ?? '',
            ];
        } else {
            $apk = $package[0] . '.apk';
            try {
                $made = ['ident' => inspect_apk(unwrap_apk($package[0], $apk) ? $apk : $package[0])['package']];
            } finally {
                @unlink($apk);
            }
            if ($fields['ident'] !== '' && $fields['ident'] !== $made['ident']) {
                throw new UserError('The app in this file is "' . $made['ident'] . '", not "' . $fields['ident'] . '".');
            }
        }
    }
    foreach ($made as $key => $value) {
        if ($fields[$key] === '') {
            $fields[$key] = $value;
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
        drop_file($v['file']);
        drop_file($v['source']);
    }
    drop_image($item['icon']);
    audit('Entry deleted', PLATFORMS[$item['platform']] . ' ' . $item['ident']);
}

// ---- Versions -----------------------------------------------------------------------

/** Turns an uploaded package into a new version. Returns the version id. */
function add_version(array $item, array $package, string $version, string $executable, string $changelog, bool $live): int
{
    no_time_limit();
    [$path, $original] = $package;
    $file = $source = '';
    $notes = [];
    try {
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
            $version = check_version('android', $info['version'] !== '' ? $info['version'] : $version);
            if ($info['min_sdk']) {
                $notes[] = 'Needs Android ' . android_name($info['min_sdk']) . ' or newer.';
            }
            $file = new_file_name('apk');
            check_new_version($item, $version);
            if ($wrapped) {
                rename($apk, data_file($file));
                $source = new_file_name('zip');
                rename($path, data_file($source));
            } else {
                rename($path, data_file($file));
            }
        } else {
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
                    $notes[] = 'suitefish.exe reports version ' . $info['file_version'] . '. If the version entered here is higher, clients keep asking for an update.';
                }
                rename($path, data_file($file));
            } else {
                $source = new_file_name('zip');
                $executable = choose_executable($info, $executable, $item['ident']);
                $notes = build_windows($path, data_file($file), $item, $version, $executable, 'auto');
                rename($path, data_file($source));
            }
        }
        $id = db_tx(function () use ($item, $version, $file, $source, $executable, $notes, $changelog, $live): int {
            db_run('INSERT INTO versions (item_id, version, file, source, size, sha256, executable, notes, changelog, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $item['id'], $version, $file, $source, filesize(data_file($file)), hash_file('sha256', data_file($file)),
                $item['platform'] === 'windows' ? $executable : '', implode("\n", $notes), $changelog, time(),
            ]);
            $id = (int) db()->lastInsertId();
            if ($live) {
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
        throw $e;
    } finally {
        @unlink($path);
        @unlink($path . '.apk');
    }
}

function check_new_version(array $item, string $version): void
{
    if (db_value('SELECT 1 FROM versions WHERE item_id = ? AND version = ?', [$item['id'], $version])) {
        throw new UserError('Version ' . $version . ' already exists. Delete it first, or upload a new version number.');
    }
}

/** Compares like the Windows client: 1.2 and 1.2.0 are different versions there. */
function same_version(string $a, string $b): bool
{
    return array_map('intval', explode('.', $a)) === array_map('intval', explode('.', $b));
}

/** Makes one version the one that clients get. 0 takes the entry offline. */
function set_live(array $item, int $versionId): void
{
    db_run('UPDATE versions SET live = (id = ?) WHERE item_id = ?', [$versionId, $item['id']]);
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
