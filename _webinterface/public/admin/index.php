<?php
/** Overview: what is live, and what still needs attention. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
$me = require_role();
if (!is_staff()) {
    redirect('admin/account.php');
}
clean_uploads();

$todo = [];
$add = function (bool $needed, string $text, string $href, string $label) use (&$todo): void {
    if ($needed) {
        $todo[] = e($text) . ' <a href="' . e(url($href)) . '">' . e($label) . '</a>';
    }
};
$admin = $me['role'] === 'admin';
$add(!$me['totp_enabled'], 'Your account has no two-factor authentication.', 'admin/account.php', 'Set it up');
foreach (PLATFORMS as $p => $label) {
    $add(setting_on('home_' . $p) && !live_client($p), 'The home page offers the ' . $label . ' client, but none is uploaded.', 'admin/clients.php', 'Upload it');
}
if ($admin) {
    $add(setting('impressum_url') === '', 'No address is set for the Impressum, so the footer does not show it.', 'admin/settings.php#legal', 'Set address');
    $add(setting('privacy_url') === '', 'No address is set for the privacy policy, so the footer does not show it.', 'admin/settings.php#legal', 'Set address');
}
$proxied = !setting_on('trust_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
if ($admin) {
    $add($proxied, 'This site seems to run behind a proxy that handles https. Switch on "Behind a reverse proxy".', 'admin/settings.php', 'Open settings');
}
$add(!$proxied && !str_starts_with(site_url(), 'https://'), 'This site is not reached over https. The Android app only connects over https, and the Windows client only updates itself over https.', 'admin/connect.php', 'Details');

if ($admin) {
    $add(is_https() && !setting_on('force_https'), 'This site can also be opened over http, where passwords are sent unprotected. Switch on "Always use https".', 'admin/settings.php', 'Open settings');
}

admin_header('Overview', 'index');
if ($todo): ?>
<section class="todo"><h2>To do</h2><ul><li><?= implode('</li><li>', $todo) ?></li></ul></section>
<?php endif ?>
<dl class="stats">
<?php foreach ([
    'Windows modules live' => count(live_items('windows')),
    'Android apps live' => count(live_items('android')),
    'Downloads' => (int) db_value('SELECT COALESCE(SUM(downloads), 0) FROM versions'),
    'Free space' => function_exists('disk_free_space') ? human_size((int) @disk_free_space(SF_DATA)) : 'unknown',
] as $label => $value): ?>
  <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
<?php endforeach ?>
</dl>
<section>
  <h2>Suitefish clients</h2>
  <div class="scroll"><table><thead><tr><th>Client</th><th>Live version</th><th>On home page</th></tr></thead><tbody>
  <?php foreach (PLATFORMS as $p => $label): $c = live_client($p); ?>
    <tr><td><?= e($label) ?></td><td><?= $c ? e($c['version']) : 'None' ?></td><td><?= section_open('home_' . $p) ? 'Yes' : 'No' ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
</section>
<section>
  <h2>Recent uploads</h2>
  <?php $recent = db_all('SELECT v.*, i.name, i.platform, i.kind, i.id AS iid FROM versions v JOIN items i ON i.id = v.item_id ORDER BY v.id DESC LIMIT 8'); ?>
  <?php if ($recent): ?>
  <div class="scroll"><table><thead><tr><th>Software</th><th>Platform</th><th>Version</th><th>Status</th><th>Downloads</th></tr></thead><tbody>
    <?php foreach ($recent as $v): ?>
    <tr><td><a href="<?= e(url($v['kind'] === 'client' ? 'admin/clients.php' : 'admin/item.php?id=' . $v['iid'])) ?>"><?= e($v['name']) ?></a></td><td><?= e(PLATFORMS[$v['platform']]) ?></td><td><?= e($v['version']) ?></td>
      <td><?= $v['live'] ? '<span class="tag live">Live</span>' : '<span class="tag">Not live</span>' ?></td><td><?= (int) $v['downloads'] ?></td></tr>
    <?php endforeach ?>
  </tbody></table></div>
  <?php else: ?><p class="empty">Nothing uploaded yet. Start with the <a href="<?= e(url('admin/clients.php')) ?>">Suitefish clients</a> or your first <a href="<?= e(url('admin/items.php?platform=windows')) ?>">Windows module</a>.</p><?php endif ?>
</section>
<?php admin_footer();
