<?php
/** How to point the clients at this server, and what they receive. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin', 'editor');

$base = site_url();
$parts = parse_url($base);
$host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
$androidProblems = [];
if (($parts['scheme'] ?? '') !== 'https') {
    $androidProblems[] = 'This site is reached over http. The Android app only accepts https.';
}
if (($parts['path'] ?? '') !== '') {
    $androidProblems[] = 'This site runs in a folder (' . $parts['path'] . '). The Android app only finds a store at the top of a domain.';
}
// Same rule as HOST_PATTERN in ServerConfig.java
if (!preg_match('/^((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}|(?:\d{1,3}\.){3}\d{1,3})(:\d{1,5})?$/i', $host)) {
    $androidProblems[] = 'The Android app does not accept "' . $host . '" as a server. Use a domain name or an IP address.';
}
$show = fn (array $rows): string => e(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
admin_header('Connect devices', 'connect');
?>
<p class="sub">Neither client needs to be changed. Enter these addresses once in its settings.</p>
<section class="panel"><h2>Windows client</h2>
  <?php if (!setting_on('api_windows')): ?><p class="flash error">The Windows store is switched off in the settings, so clients get an error.</p><?php endif ?>
  <?php if (($parts['scheme'] ?? '') !== 'https'): ?><p class="flash error">This site is reached over http. The Windows client works, but warns about it and does not update itself. That needs https.</p><?php endif ?>
  <p>Open Settings in Suitefish, enter this address in both fields and save.</p>
  <dl class="facts"><div><dt>Software Store Server</dt><dd><code><?= e($base) ?></code></dd></div><div><dt>Client Update Server</dt><dd><code><?= e($base) ?></code></dd></div></dl>
  <details><summary>What the client receives</summary>
    <p><a href="<?= e(url('_api/_windows/fetch.php')) ?>">/_api/_windows/fetch.php</a></p><pre><?= $show(windows_catalog()) ?></pre>
    <p><a href="<?= e(url('_api/_windows/update.php')) ?>">/_api/_windows/update.php</a></p><pre><?= $show(windows_update()) ?></pre></details>
</section>
<section class="panel"><h2>Android app</h2>
  <?php if (!setting_on('api_android')): ?><p class="flash error">The Android store is switched off in the settings, so the app gets an error.</p><?php endif ?>
  <?php foreach ($androidProblems as $problem): ?><p class="flash error"><?= e($problem) ?></p><?php endforeach ?>
  <p>Choose "Custom server" at the first start, or change the server in the settings of the app.</p>
  <dl class="facts"><div><dt>Server</dt><dd><code><?= e($host) ?></code></dd></div></dl>
  <details><summary>What the app receives</summary><p><a href="<?= e(url('_api/_android/fetch.php?lang=en')) ?>">/_api/_android/fetch.php?lang=en</a></p><pre><?= $show(android_catalog('en')) ?></pre></details>
</section>
<?php admin_footer();
