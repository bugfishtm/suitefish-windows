<?php
/**
 * Reads Suitefish modules: ZIP files as in the _releases folders of the sf-sw-*
 * (Windows) and sf-an-* (Android) repositories.
 *
 *   _swhash/                  one folder, named like the identifier ("rname")
 *     version.php             identifier, version, name, description, author, links
 *     preview.jpg             picture for the store
 *     _changes/<version>.php  what is new in a version
 *     _lang/<code>.php        name and description in other languages
 *     _licenses/              licenses of used libraries
 *     __Config, __Output, __Persistent   (Windows) user data, kept by updates
 *     app.apk                 (Android) the app
 *
 * The PHP files in a module are only read as text. They are never executed.
 */
declare(strict_types=1);

const MODULE_TYPES = [1 => 'Site', 2 => 'Extension', 3 => 'Image', 4 => 'Windows', 5 => 'Docker', 6 => 'Theme', 7 => 'Language', 8 => 'Library', 9 => 'Android'];
const MODULE_LINKS = ['website' => 'Website', 'documentation' => 'Documentation', 'github' => 'GitHub', 'video' => 'Video'];
/** Folders that only describe a module. The software itself does not need them. */
const MODULE_INFO_FOLDERS = ['_changes', '_lang', '_licenses'];
/** Details an entry takes over from its module, with their maximum length. */
const MODULE_DETAILS = ['name' => 200, 'description' => 10000, 'author' => 200, 'license' => 100];
const PHP_STRING = '(?:"(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\')';

/**
 * What a module says about itself, or null if the file is not a Suitefish module.
 * "preview" holds the picture itself; everything else can be stored as JSON.
 */
function read_module(string $path): ?array
{
    $zip = open_zip($path);
    try {
        if ($zip->locateName('AndroidManifest.xml') !== false) {
            return null; // an app, not a module around one
        }
        $names = zip_names($zip);
        $top = common_folder($names);
        $index = [];
        $nested = [];
        foreach ($names as $i => $name) {
            $index[strtolower(substr($name, strlen($top)))] ??= $i;
            if (preg_match('~^(?:[^/]+/){0,2}version\.php$~i', $name) && count($nested) < 20) {
                $nested[] = $i;
            }
        }
        $text = function (string $name) use ($zip, $index): string {
            return isset($index[$name]) ? zip_text($zip, $index[$name]) : '';
        };
        $php = $text('version.php');
        $values = module_values($php);
        if (($values['rname'] ?? '') === '') {
            foreach ($nested as $i) {
                $inner = module_values(zip_text($zip, $i));
                if (($inner['rname'] ?? '') !== '') {
                    throw new UserError('This ZIP contains the module "' . cut($inner['rname'], 64) . '" next to or inside other files. Upload the ZIP of the module itself, as in the _releases folder of its repository.');
                }
            }
            return null;
        }

        $module = ['rname' => trim($values['rname']), 'version' => trim($values['version'] ?? ''), 'package' => trim($values['package_name'] ?? '')];
        $module['type'] = preg_match('/\$x\[\s*["\']type["\']\s*\]\s*=\s*["\']?(\d+)/', $php, $m) ? (int) $m[1] : 0;
        foreach (MODULE_DETAILS as $key => $max) {
            $module[$key] = module_text($values[$key] ?? '', $max);
        }
        $module['links'] = [];
        foreach (MODULE_LINKS as $key => $label) {
            try {
                $module['links'][$key] = clean_url(trim($values[$key] ?? ''), $label);
            } catch (UserError) {
                continue; // an incomplete address is not worth refusing the module
            }
        }
        $module['links'] = array_filter($module['links']);
        $module['i18n'] = [];
        foreach (array_keys(LANGS) as $lang) {
            $file = $text('_lang/' . $lang . '.php');
            $entry = [];
            foreach (['name', 'description'] as $key) {
                $entry[$key] = preg_match('/^[ \t]*store_version_' . $key . '[ \t]*=(.*)$/m', $file, $m) ? module_text($m[1], MODULE_DETAILS[$key]) : '';
            }
            if (implode('', $entry) !== '') {
                $module['i18n'][$lang] = $entry;
            }
        }
        $module['changelog'] = module_changelog($text('_changes/' . strtolower($module['version']) . '.php'));
        $module['preview'] = '';
        foreach (['preview.jpg', 'preview.jpeg', 'preview.png', 'preview.webp', 'preview.gif'] as $name) {
            if (isset($index[$name]) && $zip->statIndex($index[$name])['size'] <= 8 * 1048576) {
                $module['preview'] = (string) $zip->getFromIndex($index[$name]);
                break;
            }
        }
        return $module;
    } finally {
        $zip->close();
    }
}

/** A small text file from a ZIP as UTF-8, "" if it is too large to be one. */
function zip_text(ZipArchive $zip, int $i): string
{
    if ($zip->statIndex($i)['size'] > 262144) {
        return '';
    }
    $text = str_replace("\r\n", "\n", (string) $zip->getFromIndex($i));
    return preg_match('//u', $text) ? $text : (string) @iconv('Windows-1252', 'UTF-8//IGNORE', $text);
}

/** All text values of a version.php. Unlike the client, this understands escaped quotes and line breaks. */
function module_values(string $php): array
{
    $out = parse_version_php($php);
    preg_match_all('/\$x\[\s*["\']([A-Za-z0-9_-]+)["\']\s*\]\s*=\s*(' . PHP_STRING . ')\s*;/s', $php, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $out[$hit[1]] = php_text($hit[2]);
    }
    return $out;
}

/** The value of a quoted PHP string. */
function php_text(string $quoted): string
{
    $body = substr($quoted, 1, -1);
    return $quoted[0] === '"'
        ? strtr($body, ['\\\\' => '\\', '\\"' => '"', '\\$' => '$', '\\n' => "\n", '\\r' => '', '\\t' => ' '])
        : strtr($body, ['\\\\' => '\\', "\\'" => "'"]);
}

/** Modules may use simple HTML such as br and li in their texts. This makes plain text of it. */
function module_text(string $s, int $max): string
{
    $s = preg_replace(['~<\s*li\b[^>]*>~i', '~<\s*(?:br|/p|/tr|/li|/ul|/ol|/div|/h[1-6])\b[^>]*>~i', '~</?[a-z][^<>]*>~i'], ["\n- ", "\n", ''], $s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace(['/[ \t]+/', '/ ?\n ?/', '/\n{3,}/', '/\n+(?=- )/'], [' ', "\n", "\n\n", "\n"], $s);
    return cut(trim($s), $max);
}

/** The rows of a _changes file, one per line. */
function module_changelog(string $php): string
{
    preg_match_all('/\$x\[\s*["\']rows["\']\s*\]\s*\[[^\n=;]*\]\s*=\s*(' . PHP_STRING . ')\s*;/s', $php, $m);
    $rows = array_filter(array_map(fn (string $row): string => module_text(php_text($row), 1000), $m[1]));
    return cut(implode("\n", count($rows) > 1 ? array_map(fn (string $row): string => '- ' . $row, $rows) : $rows), 5000);
}

/** Refuses modules that belong to another platform or to the Suitefish CMS. */
function check_module_type(?array $module, string $platform): void
{
    $type = $module['type'] ?? 0;
    if (isset(MODULE_TYPES[$type]) && MODULE_TYPES[$type] !== PLATFORMS[$platform]) {
        throw new UserError('"' . $module['rname'] . '" is a module of the type "' . MODULE_TYPES[$type] . '". ' . match ($type) {
            4 => 'Add it under "Windows modules".',
            9 => 'Add it under "Android apps".',
            default => 'It is made for the Suitefish CMS, and the ' . PLATFORMS[$platform] . ' client cannot use it.',
        });
    }
}

/** What is stored about a module with each version: everything but the picture. */
function module_json(?array $module): string
{
    return $module ? json_encode(array_diff_key($module, ['preview' => 1]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) : '';
}

/** Stores the preview picture of a module. Returns "" if there is none, or if it is not a picture. */
function store_preview(?array $module): string
{
    try {
        return ($module['preview'] ?? '') !== '' ? store_image($module['preview']) : '';
    } catch (UserError) {
        return '';
    }
}

// ---- Entry details that follow the module -----------------------------------------

/**
 * The details an entry should have once $module is its live version.
 *
 * A detail follows the module as long as nobody changed it here: it is replaced
 * only if it still says what some version of this module said, or if it is empty
 * and no module has described this entry so far.
 *
 * @param array $known what the versions of this entry say, see known_modules()
 * @return array{0: array, 1: array} the entry, and its translations as lang => [name, description]
 */
function follow_module(array $item, ?array $module, array $known): array
{
    $i18n = [];
    foreach (db_all('SELECT * FROM item_i18n WHERE item_id = ?', [$item['id']]) as $t) {
        $i18n[$t['lang']] = ['name' => $t['name'], 'description' => $t['description']];
    }
    if (!$module) {
        return [$item, $i18n];
    }
    $untouched = function (mixed $now, callable $said, mixed $empty) use ($known): bool {
        return $known ? in_array($now, array_map($said, $known), true) : $now === $empty;
    };
    foreach (array_keys(MODULE_DETAILS) as $key) {
        if ($key === 'name' && $module['name'] === '') {
            continue; // an entry always has a name
        }
        $placeholder = $key === 'name' && $item['name'] === $item['ident'];
        if ($placeholder || $untouched($item[$key], fn (array $m) => $m[$key] ?? '', '')) {
            $item[$key] = $module[$key];
        }
    }
    $none = ['name' => '', 'description' => ''];
    foreach (array_keys(LANGS) as $lang) {
        if ($untouched($i18n[$lang] ?? $none, fn (array $m) => $m['i18n'][$lang] ?? $none, $none)) {
            $i18n[$lang] = $module['i18n'][$lang] ?? $none;
        }
    }
    return [$item, array_filter($i18n, fn (array $t): bool => implode('', $t) !== '')];
}

/** The module descriptions of all versions of an entry, except one. */
function known_modules(int $itemId, int $exceptVersion = 0): array
{
    return array_map(fn (array $v): array => json_decode($v['meta'], true) ?: [],
        db_all("SELECT meta FROM versions WHERE item_id = ? AND id <> ? AND meta <> ''", [$itemId, $exceptVersion]));
}

function save_details(array $item, array $i18n): void
{
    db_run('UPDATE items SET name = ?, description = ?, author = ?, license = ? WHERE id = ?', [$item['name'], $item['description'], $item['author'], $item['license'], $item['id']]);
    save_translations((int) $item['id'], $i18n);
}

/** Replaces all translations of an entry. */
function save_translations(int $itemId, array $i18n): void
{
    db_run('DELETE FROM item_i18n WHERE item_id = ?', [$itemId]);
    foreach ($i18n as $lang => $t) {
        if ($t['name'] !== '' || $t['description'] !== '') {
            db_run('INSERT INTO item_i18n (item_id, lang, name, description) VALUES (?, ?, ?, ?)', [$itemId, $lang, $t['name'], $t['description']]);
        }
    }
}
