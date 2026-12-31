<?php
/** Database access (SQLite through PDO), settings and audit log. */
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . SF_DATA . '/suitefish.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 8000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        if (db_version($pdo) < 1) {
            db_install($pdo);
        }
        if (db_version($pdo) < 2) {
            db_update_2($pdo);
        }
    }
    return $pdo;
}

function db_version(PDO $pdo): int
{
    return (int) $pdo->query('PRAGMA user_version')->fetchColumn();
}

/**
 * Version 2: every version remembers the preview picture and the description of
 * its module. Existing versions get both from their stored package. Settings,
 * users, texts and pictures stay as they are.
 */
function db_update_2(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        if (db_version($pdo) >= 2) { // another request was faster
            $pdo->exec('COMMIT');
            return;
        }
        $versions = $pdo->query("SELECT v.id, v.file, v.source FROM versions v JOIN items i ON i.id = v.item_id WHERE i.kind = 'store'")->fetchAll();
        $used = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        if ($used && !copy(SF_DATA . '/suitefish.sqlite', SF_DATA . '/suitefish-before-1.1.0.sqlite')) {
            throw new RuntimeException('The database could not be backed up before the update.');
        }
        $pdo->exec("ALTER TABLE versions ADD COLUMN preview TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE versions ADD COLUMN meta TEXT NOT NULL DEFAULT ''");
        foreach ($versions as $v) {
            try {
                $module = read_module(data_file($v['source'] !== '' ? $v['source'] : $v['file']));
                if ($module) {
                    db_run("UPDATE versions SET preview = ?, meta = ?, changelog = CASE changelog WHEN '' THEN ? ELSE changelog END WHERE id = ?",
                        [store_preview($module), module_json($module), $module['changelog'], $v['id']]);
                }
            } catch (Throwable $e) {
                error_log('Suitefish: version ' . $v['id'] . ' was kept without module details: ' . $e->getMessage());
            }
        }
        // Only fills what is still empty.
        foreach (db_all("SELECT i.*, v.meta FROM items i JOIN versions v ON v.item_id = i.id AND v.live = 1 WHERE v.meta <> ''") as $item) {
            save_details(...follow_module($item, json_decode($item['meta'], true), []));
        }
        $pdo->exec('PRAGMA user_version = 2');
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function db_install(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    // Another request may have installed the schema while this one waited.
    if (db_version($pdo) >= 1) {
        $pdo->exec('COMMIT');
        return;
    }
    $pdo->exec(<<<'SQL'
CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE COLLATE NOCASE,
    password TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'member',
    active INTEGER NOT NULL DEFAULT 1,
    totp_secret TEXT NOT NULL DEFAULT '',
    totp_enabled INTEGER NOT NULL DEFAULT 0,
    totp_last_step INTEGER NOT NULL DEFAULT 0,
    epoch INTEGER NOT NULL DEFAULT 1,
    created_at INTEGER NOT NULL,
    last_login INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE recovery_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    hash TEXT NOT NULL
);
CREATE TABLE throttle (id INTEGER PRIMARY KEY AUTOINCREMENT, k TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX throttle_k ON throttle (k, at);
CREATE TABLE audit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    at INTEGER NOT NULL, username TEXT NOT NULL, ip TEXT NOT NULL,
    action TEXT NOT NULL, detail TEXT NOT NULL
);
-- kind "store" is a catalog entry; kind "client" is the Suitefish client itself.
CREATE TABLE items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kind TEXT NOT NULL DEFAULT 'store',
    platform TEXT NOT NULL,
    ident TEXT NOT NULL COLLATE NOCASE,
    name TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    author TEXT NOT NULL DEFAULT '',
    license TEXT NOT NULL DEFAULT '',
    icon TEXT NOT NULL DEFAULT '',
    published INTEGER NOT NULL DEFAULT 1,
    featured INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    UNIQUE (kind, platform, ident)
);
CREATE TABLE item_i18n (
    item_id INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    lang TEXT NOT NULL,
    name TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (item_id, lang)
);
-- "file" is what clients download, "source" the untouched upload it was built from.
CREATE TABLE versions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_id INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    version TEXT NOT NULL,
    file TEXT NOT NULL,
    source TEXT NOT NULL DEFAULT '',
    size INTEGER NOT NULL DEFAULT 0,
    sha256 TEXT NOT NULL DEFAULT '',
    executable TEXT NOT NULL DEFAULT '',
    layout TEXT NOT NULL DEFAULT 'auto',
    notes TEXT NOT NULL DEFAULT '',
    changelog TEXT NOT NULL DEFAULT '',
    live INTEGER NOT NULL DEFAULT 0,
    downloads INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    UNIQUE (item_id, version)
);
SQL);
    $add = $pdo->prepare("INSERT INTO items (kind, platform, ident, name, description, author, license, created_at)
        VALUES ('client', ?, ?, ?, ?, 'Bugfish', 'GPL-3.0', ?)");
    $add->execute(['windows', 'suitefish', 'Suitefish for Windows', 'Software store client for Windows.', time()]);
    $add->execute(['android', 'com.suitefish.suitefishapk', 'Suitefish', 'App store client for Android.', time()]);
    $pdo->exec('PRAGMA user_version = 1');
    $pdo->exec('COMMIT');
}

function db_run(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function db_all(string $sql, array $args = []): array
{
    return db_run($sql, $args)->fetchAll();
}

function db_row(string $sql, array $args = []): ?array
{
    return db_run($sql, $args)->fetch() ?: null;
}

function db_value(string $sql, array $args = []): mixed
{
    return db_run($sql, $args)->fetchColumn();
}

/** Runs $work in a transaction and returns its result. */
function db_tx(callable $work): mixed
{
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

// ---- Settings ---------------------------------------------------------------

/** All settings with their defaults. A key that is not listed here does not exist. */
const SF_DEFAULTS = [
    'site_name' => 'Suitefish',
    'accent' => '#ff8000',
    'logo' => '',
    'site_url' => '',
    'trust_proxy' => '0',
    'force_https' => '0',
    'noindex' => '0',
    // Who may see what
    'site_public' => '1',
    'home_windows' => '1',
    'home_android' => '1',
    'home_featured' => '1',
    'store_windows' => '1',
    'store_android' => '1',
    'api_windows' => '1',
    'api_android' => '1',
    'android_self_update' => '1',
    'windows_self_update' => '1',
    'internal_title' => 'This store is internal',
    'internal_text' => 'The software offered here is reserved for members. Sign in to continue.',
    // Home page
    'notice' => '',
    'hero_title' => 'Your own software store, for Windows and Android.',
    'hero_text' => 'Install the Suitefish client and get every app from this server in one place. Free, open source, no ads and no tracking.',
    'hero_image' => '',
    'windows_title' => 'Suitefish for Windows',
    'windows_text' => "Browse the catalog, install software with one click and keep it up to date from your own library.\n\nUnpack the ZIP to a folder of your choice and start **suitefish.exe**.",
    'windows_requirements' => 'Windows 10 (64-bit) or newer, .NET 8 Desktop Runtime or newer',
    'windows_image' => '',
    'android_title' => 'Suitefish for Android',
    'android_text' => "Search the catalog, install apps and see at a glance which ones have an update.\n\nOpen the download on your phone and allow installs from this source when Android asks.",
    'android_requirements' => 'Android 7.0 or newer',
    'android_image' => '',
    'featured_title' => 'Available in the store',
    // Footer
    'footer_text' => '',
    'impressum_label' => 'Impressum',
    'impressum_url' => '',
    'privacy_label' => 'Privacy',
    'privacy_url' => '',
    // Security
    'require_2fa' => '0',
    'session_minutes' => '60',
    'max_upload_mb' => '2048',
];

function settings_cache(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = SF_DEFAULTS;
        foreach (db_all('SELECT k, v FROM settings') as $row) {
            if (isset($cache[$row['k']])) {
                $cache[$row['k']] = $row['v'];
            }
        }
    }
    return $cache;
}

function setting(string $key): string
{
    return settings_cache()[$key];
}

function setting_on(string $key): bool
{
    return setting($key) === '1';
}

function settings_save(array $values): void
{
    db_tx(function () use ($values): void {
        foreach ($values as $k => $v) {
            if (!isset(SF_DEFAULTS[$k])) {
                throw new LogicException('Unknown setting ' . $k);
            }
            db_run('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, (string) $v]);
        }
    });
    settings_cache(true);
}

// ---- Audit log --------------------------------------------------------------

function audit(string $action, string $detail = '', ?string $username = null): void
{
    db_run('INSERT INTO audit (at, username, ip, action, detail) VALUES (?, ?, ?, ?, ?)', [
        time(), $username ?? (user()['username'] ?? '-'), client_ip(), $action, cut($detail, 300),
    ]);
}
