<?php
/** Page frames for the website and the admin area. */
declare(strict_types=1);

/** Accent colour as CSS, with a text colour that stays readable on it. */
function theme_css(): string
{
    $hex = preg_match('/^#[0-9a-f]{6}$/i', setting('accent')) ? setting('accent') : SF_DEFAULTS['accent'];
    $light = 0.0;
    foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
        $c = hexdec(substr($hex, 1 + $i * 2, 2)) / 255;
        $light += $weight * ($c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
    }
    return ':root{--accent:' . $hex . ';--on-accent:' . ($light > 0.18 ? '#141414' : '#fff') . '}';
}

function html_head(string $title, bool $index): void
{
    $name = setting('site_name');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title === '' ? $name : $title . ' - ' . $name) . '</title>'
        . (!$index || setting_on('noindex') ? '<meta name="robots" content="noindex, nofollow">' : '')
        . '<link rel="icon" href="' . e(url(setting('logo') !== '' ? icon_path(setting('logo')) : 'favicon.ico')) . '">'
        . '<link rel="stylesheet" href="' . e(url('assets/style.css', ['v' => SF_WEB_VERSION])) . '">'
        . '<style nonce="' . csp_nonce() . '">' . theme_css() . '</style>'
        . '<script src="' . e(url('assets/app.js', ['v' => SF_WEB_VERSION])) . '" defer></script></head>';
}

function brand(string $href): string
{
    return '<a class="brand" href="' . e(url($href)) . '"><img src="' . e(url(icon_path(setting('logo')))) . '" alt="" width="40" height="40"><span>'
        . e(setting('site_name')) . '</span></a>';
}

function flashes(): void
{
    foreach ($_SESSION['flash'] ?? [] as [$type, $text]) {
        echo '<p class="flash ' . e($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . nl2br(e($text), false) . '</p>';
    }
    unset($_SESSION['flash']);
}

// ---- Website ------------------------------------------------------------------------

function site_header(string $title, string $active = '', bool $index = true): void
{
    html_head($title, $index);
    $in = user() !== null;
    $nav = [];
    if ($in || setting_on('site_public')) {
        $nav[''] = 'Home';
        if ($in || setting_on('store_windows')) {
            $nav['store.php?platform=windows'] = 'Windows software';
        }
        if ($in || setting_on('store_android')) {
            $nav['store.php?platform=android'] = 'Android apps';
        }
    }
    echo '<body class="site"><a class="skip" href="#main">Skip to content</a><header class="top"><div class="wrap">' . brand('') . '<nav aria-label="Main">';
    foreach ($nav as $href => $label) {
        echo '<a href="' . e(url($href)) . '"' . ($href === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav><a class="btn quiet" href="' . e(url($in ? 'admin/index.php' : 'login.php')) . '">' . ($in ? 'Admin area' : 'Sign in') . '</a></div></header><main id="main">';
    if (setting('notice') !== '' && $nav) {
        echo '<div class="notice"><div class="wrap">' . fmt(setting('notice')) . '</div></div>';
    }
    if (!empty($_SESSION['flash'])) {
        echo '<div class="wrap">';
        flashes();
        echo '</div>';
    }
}

/** Impressum and privacy links. They stay visible on internal and sign-in pages. */
function legal_links(): string
{
    $out = '';
    foreach (['impressum', 'privacy'] as $key) {
        if (setting($key . '_url') !== '') {
            $out .= '<a href="' . e(url($key . '.php')) . '">' . e(setting($key . '_label')) . '</a>';
        }
    }
    return $out;
}

function site_footer(): void
{
    echo '</main><footer class="foot"><div class="wrap"><div>' . (setting('footer_text') !== '' ? fmt(setting('footer_text')) : '<p>' . e(setting('site_name')) . '</p>')
        . '</div><nav aria-label="Legal">' . legal_links() . '</nav></div></footer></body></html>';
}

/** Shows the "internal" page and stops, unless this section is open or someone is signed in. */
function require_section(string $setting = ''): void
{
    if (user() || ($setting === '' ? setting_on('site_public') : section_open($setting))) {
        return;
    }
    http_response_code(403);
    site_header(setting('internal_title'), '', false);
    echo '<section class="message wrap"><img src="' . e(url(icon_path(setting('logo')))) . '" alt="" width="96" height="96"><h1>' . e(setting('internal_title')) . '</h1>'
        . fmt(setting('internal_text')) . '<p><a class="btn" href="' . e(url('login.php')) . '">Sign in</a></p></section>';
    site_footer();
    exit;
}

function page_message(string $title, string $text): never
{
    site_header($title, '', false);
    echo '<section class="message wrap"><h1>' . e($title) . '</h1><p>' . e($text) . '</p><p><a class="btn" href="' . e(url(user() ? 'admin/index.php' : '')) . '">Back</a></p></section>';
    site_footer();
    exit;
}

/** One catalog entry in a list. */
function item_card(array $i): string
{
    $meta = array_filter([$i['category'], 'v' . $i['version'], human_size((int) $i['size'])]);
    return '<li><a class="item" href="' . e(url('item.php', ['id' => $i['id']])) . '"><img src="' . e(url(icon_path($i['icon']))) . '" alt="" width="72" height="72" loading="lazy">'
        . '<span><strong>' . e($i['name']) . '</strong><small>' . e(implode(' · ', $meta)) . '</small><span class="desc">' . e(cut(one_line($i['description']), 300)) . '</span></span></a></li>';
}

// ---- Admin area ------------------------------------------------------------------------

function admin_header(string $title, string $active): void
{
    html_head($title, false);
    $user = user();
    $nav = [];
    if (is_staff()) {
        $nav = [
            'index' => ['admin/index.php', 'Overview'],
            'windows' => ['admin/items.php?platform=windows', 'Windows modules'],
            'android' => ['admin/items.php?platform=android', 'Android apps'],
            'clients' => ['admin/clients.php', 'Suitefish clients'],
            'connect' => ['admin/connect.php', 'Connect devices'],
        ];
    }
    if ($user['role'] === 'admin') {
        $nav += [
            'home' => ['admin/home.php', 'Home page'],
            'settings' => ['admin/settings.php', 'Settings'],
            'users' => ['admin/users.php', 'Users'],
            'log' => ['admin/log.php', 'Activity log'],
        ];
    }
    $nav['account'] = ['admin/account.php', 'My account'];
    echo '<body class="admin"><a class="skip" href="#main">Skip to content</a><header class="side">' . brand('admin/index.php') . '<nav aria-label="Admin">';
    foreach ($nav as $key => [$href, $label]) {
        echo '<a href="' . e(url($href)) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav><div class="who"><a href="' . e(url('')) . '">View website</a><form method="post" action="' . e(url('logout.php')) . '">' . csrf_field()
        . '<button class="link">Sign out ' . e($user['username']) . '</button></form></div></header><main id="main"><h1>' . e($title) . '</h1>';
    flashes();
}

function admin_footer(): void
{
    echo '</main></body></html>';
}

/** Id for a form field. A name used twice on a page gets a second, different id. */
function field_id(string $name): string
{
    static $used = [];
    $used[$name] = ($used[$name] ?? 0) + 1;
    return 'f-' . $name . ($used[$name] > 1 ? '-' . $used[$name] : '');
}

function field(string $label, string $name, string $value = '', array $o = []): string
{
    $id = field_id($name);
    $attr = '';
    foreach (array_diff_key($o, ['hint' => 1, 'type' => 1, 'rows' => 1]) as $k => $v) {
        $attr .= $v === false ? '' : ' ' . $k . ($v === true ? '' : '="' . e($v) . '"');
    }
    $hint = isset($o['hint']) ? '<small id="' . $id . '-hint">' . e($o['hint']) . '</small>' : '';
    $attr .= $hint !== '' ? ' aria-describedby="' . $id . '-hint"' : '';
    $input = isset($o['rows'])
        ? '<textarea id="' . $id . '" name="' . $name . '" rows="' . $o['rows'] . '"' . $attr . '>' . e($value) . '</textarea>'
        : '<input id="' . $id . '" name="' . $name . '" type="' . ($o['type'] ?? 'text') . '" value="' . e($value) . '"' . $attr . '>';
    return '<div class="field"><label for="' . $id . '">' . e($label) . '</label>' . $input . $hint . '</div>';
}

function toggle(string $label, string $name, bool $on, string $hint = ''): string
{
    return '<label class="toggle"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '><span>' . e($label)
        . ($hint !== '' ? '<small>' . e($hint) . '</small>' : '') . '</span></label>';
}

/** $fallback is the picture that is used as long as none is uploaded here. */
function image_field(string $label, string $name, string $current, string $hint = '', string $fallback = ''): string
{
    return '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label><div class="picture">'
        . ($current . $fallback !== '' ? '<img src="' . e(url(icon_path($current ?: $fallback))) . '" alt="Current picture">' : '')
        . '<div><input id="f-' . $name . '" type="file" name="' . $name . '" accept="image/png,image/jpeg,image/webp,image/gif">'
        . ($current !== '' ? '<label class="check"><input type="checkbox" name="' . $name . '_remove" value="1"> Remove picture</label>' : '')
        . ($hint !== '' ? '<small>' . e($hint) . '</small>' : '') . '</div></div></div>';
}

/** File field for packages. The script sends large files in pieces. */
function package_field(string $label, string $accept, string $hint, bool $required = true): string
{
    $id = field_id('package');
    return '<div class="field"><label for="' . $id . '">' . e($label) . '</label><input id="' . $id . '" type="file" name="package" accept="' . e($accept) . '"' . ($required ? ' required' : '')
        . ' data-upload="' . e(url('admin/upload.php')) . '" data-max="' . (int) setting('max_upload_mb') . '"><small>' . e($hint) . '</small>'
        . '<progress max="100" value="0" hidden></progress><p class="upload-state" role="status"></p></div>';
}

/** A form with a single button. */
function action_form(string $do, string $label, array $values = [], string $confirm = '', string $class = 'quiet'): string
{
    $out = '<form method="post" class="inline"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '">';
    foreach ($values as $k => $v) {
        $out .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
    }
    return $out . '<button class="btn small ' . $class . '">' . e($label) . '</button></form>';
}

/** Versions of an entry with deploy, rollback and delete. */
function versions_table(array $item): void
{
    $rows = db_all('SELECT * FROM versions WHERE item_id = ? ORDER BY id DESC', [$item['id']]);
    if (!$rows) {
        echo '<p class="empty">No version yet. Upload the first one below.</p>';
        return;
    }
    echo '<div class="scroll"><table class="versions"><thead><tr><th>Version</th><th>Status</th><th>Size</th><th>Downloads</th><th>Uploaded</th><th><span class="sr">Actions</span></th></tr></thead><tbody>';
    foreach ($rows as $v) {
        echo '<tr><td><span class="named">' . ($v['preview'] !== '' ? '<img src="' . e(url(icon_path($v['preview']))) . '" alt="Preview" width="32" height="32" loading="lazy">' : '')
            . '<strong>' . e($v['version']) . '</strong></span></td><td>' . ($v['live'] ? '<span class="tag live">Live</span>' : '<span class="tag">Not live</span>')
            . '</td><td>' . e(human_size((int) $v['size'])) . '</td><td>' . (int) $v['downloads'] . '</td><td>' . e(human_date((int) $v['created_at'], true)) . '</td><td class="actions">'
            . ($v['live'] ? action_form('undeploy', 'Take offline', [], 'Take ' . $item['name'] . ' offline? Clients will no longer see it.')
                : action_form('deploy', 'Deploy', ['version_id' => $v['id']], '', ''))
            . '<a class="btn small quiet" href="' . e(url('download.php', ['v' => $v['id']])) . '">Download</a>'
            . action_form('delete_version', 'Delete', ['version_id' => $v['id']], 'Delete version ' . $v['version'] . ' and its files? This cannot be undone.', 'danger') . '</td></tr>';
        $details = $v['notes'] !== '' ? '<ul class="notes"><li>' . implode('</li><li>', array_map('e', explode("\n", $v['notes']))) . '</li></ul>' : '';
        if ($item['platform'] === 'windows' && $item['kind'] === 'store') {
            $details .= executable_form($v);
        }
        if ($details !== '') {
            echo '<tr class="detail"><td colspan="6">' . $details . '</td></tr>';
        }
    }
    echo '</tbody></table></div>';
}

function executable_form(array $v): string
{
    try {
        $exes = inspect_windows(data_file($v['source']))['executables'];
    } catch (UserError) {
        return '';
    }
    if (!$exes) {
        return '';
    }
    $id = 'exe-' . $v['id'];
    $out = '<form method="post" class="row">' . csrf_field() . '<input type="hidden" name="do" value="rebuild"><input type="hidden" name="version_id" value="' . (int) $v['id'] . '">'
        . '<label for="' . $id . '">Program to start</label><select id="' . $id . '" name="executable">';
    foreach (array_slice($exes, 0, 200) as $exe) {
        $out .= '<option' . ($exe === $v['executable'] ? ' selected' : '') . '>' . e($exe) . '</option>';
    }
    return $out . '</select><label class="check"><input type="checkbox" name="plain" value="1"' . ($v['layout'] === 'plain' ? ' checked' : '')
        . '> Without launcher</label><button class="btn small quiet">Apply</button></form>';
}

/** Handles deploy, undeploy, delete, rebuild and upload for an entry. */
function handle_versions(array $item, string $do): bool
{
    $own = function () use ($item): array {
        $v = db_row('SELECT * FROM versions WHERE id = ? AND item_id = ?', [(int) post('version_id'), $item['id']]);
        return $v ?? throw new UserError('This version does not exist any more.');
    };
    switch ($do) {
        case 'upload':
            $package = uploaded_package() ?? throw new UserError('Choose a file first.');
            $live = post('live') === '1';
            $id = add_version($item, $package, post('version', 64), post('executable', 300), post('changelog', 5000), $live);
            $v = db_row('SELECT * FROM versions WHERE id = ?', [$id]);
            flash('Version ' . $v['version'] . ($live ? ' is live.' : ' was uploaded. Deploy it when you are ready.'));
            return true;
        case 'deploy':
            $v = $own();
            deploy_version($item, $v);
            audit('Version deployed', $item['ident'] . ' ' . $v['version']);
            flash('Version ' . $v['version'] . ' is live.');
            return true;
        case 'undeploy':
            set_live($item, 0);
            audit('Taken offline', $item['ident']);
            flash($item['name'] . ' is offline.');
            return true;
        case 'delete_version':
            $v = $own();
            db_run('DELETE FROM versions WHERE id = ?', [$v['id']]);
            drop_version_files($v);
            audit('Version deleted', $item['ident'] . ' ' . $v['version']);
            flash('Version ' . $v['version'] . ' was deleted.');
            return true;
        case 'rebuild':
            $v = $own();
            rebuild_version($item, $v, post('executable', 300), post('plain') === '1' ? 'plain' : 'auto');
            audit('Package rebuilt', $item['ident'] . ' ' . $v['version']);
            flash('The package of version ' . $v['version'] . ' was rebuilt.');
            return true;
    }
    return false;
}

function upload_form(array $item): void
{
    $win = $item['platform'] === 'windows';
    $client = $item['kind'] === 'client';
    $title = $client ? 'Upload the latest version' : 'Upload a new version';
    echo '<h3>' . $title . '</h3><form method="post" enctype="multipart/form-data" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="upload"><input type="hidden" name="item_id" value="' . (int) $item['id'] . '">'
        . package_field($win ? 'ZIP file' : 'ZIP or APK file', $win ? '.zip' : '.zip,.apk', match (true) {
            $win && $client => 'The ZIP with suitefish.exe, for example portable_1.1.0_win64.zip.',
            $win => 'The module ZIP, for example ' . $item['ident'] . '-1.1.zip, or any other ZIP of the software.',
            $client => 'The APK, or a ZIP that contains it.',
            default => 'The module ZIP, or just the APK.',
        })
        . '<div class="cols">' . field('Version', 'version', '', ['hint' => 'Leave empty to read it from the file.', 'maxlength' => 64])
        . ($win && !$client ? field('Program to start', 'executable', '', ['hint' => 'Optional, for example app.exe. Found automatically if empty.', 'maxlength' => 300]) : '')
        . '</div>' . field('What is new', 'changelog', '', ['rows' => 3] + ($client ? [] : ['hint' => 'Leave empty to use the text from the _changes folder of the module.']))
        . toggle('Deploy now', 'live', true, 'Clients see this version right after the upload.')
        . '<p><button class="btn">Upload</button></p></form>';
}
