<?php
/** Access, legal links, branding and security. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
$me = require_role('admin');

handle_post(function (string $do) use ($me): void {
    if ($do !== 'save') {
        return;
    }
    $new = [];
    foreach (['site_public', 'store_windows', 'store_android', 'api_windows', 'api_android', 'windows_self_update', 'android_self_update', 'noindex', 'trust_proxy', 'force_https', 'require_2fa'] as $k) {
        $new[$k] = post($k) === '1' ? '1' : '0';
    }
    foreach (['site_name', 'impressum_label', 'privacy_label', 'internal_title'] as $k) {
        $new[$k] = post($k, 200) ?: SF_DEFAULTS[$k];
    }
    $new['internal_text'] = post('internal_text', 5000);
    $new['impressum_url'] = clean_url(post('impressum_url', 1000), 'The Impressum address');
    $new['privacy_url'] = clean_url(post('privacy_url', 1000), 'The privacy address');
    $new['site_url'] = rtrim(clean_url(post('site_url', 300), 'The site address'), '/');
    if (preg_match('/[?#]/', $new['site_url'])) {
        throw new UserError('The site address must not contain ? or #.');
    }
    $new['accent'] = preg_match('/^#[0-9a-f]{6}$/i', post('accent')) ? post('accent') : SF_DEFAULTS['accent'];
    $new['session_minutes'] = max(5, min(1440, (int) post('session_minutes')));
    $new['max_upload_mb'] = max(1, min(20480, (int) post('max_upload_mb')));
    if ($new['require_2fa'] === '1' && !$me['totp_enabled']) {
        throw new UserError('Set up two-factor authentication for your own account before you require it for everyone.');
    }
    if ($new['force_https'] === '1' && !is_https($new['trust_proxy'] === '1')) {
        throw new UserError('Open this page over https first. Otherwise "Always use https" could lock you out.');
    }
    $old = ['logo' => setting('logo')];
    $pictures = images_from_form($old);
    settings_save($new + $pictures);
    drop_replaced($old, $pictures);
    audit('Settings changed');
    flash('Settings saved.');
    redirect('admin/settings.php');
});
admin_header('Settings', 'settings');
?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="do" value="save">
  <section class="panel stack"><h2>Who can see the website</h2>
    <?= toggle('Public website', 'site_public', setting_on('site_public'), 'Off: visitors only see the "internal" page and the sign-in.') ?>
    <?= toggle('Public list of Windows software', 'store_windows', setting_on('store_windows')) ?>
    <?= toggle('Public list of Android apps', 'store_android', setting_on('store_android')) ?>
    <?= field('Heading of the internal page', 'internal_title', setting('internal_title')) ?>
    <?= field('Text of the internal page', 'internal_text', setting('internal_text'), ['rows' => 3]) ?>
    <?= toggle('Hide from search engines', 'noindex', setting_on('noindex')) ?>
  </section>
  <section class="panel stack"><h2>What the clients can load</h2>
    <p>The Suitefish clients cannot sign in. While a store is on, anyone who knows this address can load its list and files, even if the website is internal.</p>
    <?= toggle('Windows store', 'api_windows', setting_on('api_windows')) ?>
    <?= toggle('Android store', 'api_android', setting_on('api_android')) ?>
    <?= toggle('Offer updates of the Windows client itself', 'windows_self_update', setting_on('windows_self_update'), 'Tells Windows clients about the live version. From 1.1.0 on they install it themselves, if this site uses https.') ?>
    <?= toggle('Offer updates of the Android app itself', 'android_self_update', setting_on('android_self_update'), 'Lists the live Android client in the Android store, so phones see new versions.') ?>
  </section>
  <section class="panel stack" id="legal"><h2>Impressum and privacy</h2>
    <p>The footer links lead to these addresses. A link only shows when its address is set.</p>
    <div class="cols">
      <?= field('Impressum address', 'impressum_url', setting('impressum_url'), ['type' => 'url', 'placeholder' => 'https://']) ?>
      <?= field('Impressum link text', 'impressum_label', setting('impressum_label')) ?>
      <?= field('Privacy address', 'privacy_url', setting('privacy_url'), ['type' => 'url', 'placeholder' => 'https://']) ?>
      <?= field('Privacy link text', 'privacy_label', setting('privacy_label')) ?>
    </div>
  </section>
  <section class="panel stack"><h2>Branding</h2>
    <div class="cols"><?= field('Site name', 'site_name', setting('site_name'), ['required' => true]) ?><?= field('Accent colour', 'accent', setting('accent'), ['type' => 'color']) ?></div>
    <?= image_field('Logo', 'logo', setting('logo')) ?>
  </section>
  <section class="panel stack"><h2>Security and server</h2>
    <?= toggle('Require two-factor authentication', 'require_2fa', setting_on('require_2fa'), 'Everyone who signs in must set it up first.') ?>
    <?= toggle('Always use https', 'force_https', setting_on('force_https'), 'Visitors who come over http are sent to https, so passwords are never sent unprotected. Browsers remember this for 30 days.') ?>
    <div class="cols">
      <?= field('Sign out after inactivity (minutes)', 'session_minutes', setting('session_minutes'), ['type' => 'number', 'min' => 5, 'max' => 1440]) ?>
      <?= field('Largest package (MB)', 'max_upload_mb', setting('max_upload_mb'), ['type' => 'number', 'min' => 1, 'max' => 20480]) ?>
    </div>
    <?= field('Site address', 'site_url', setting('site_url'), ['type' => 'url', 'placeholder' => site_url(), 'hint' => 'Used in the data for the clients. Leave empty to detect it.']) ?>
    <?= toggle('Behind a reverse proxy', 'trust_proxy', setting_on('trust_proxy'), 'Only switch on if a proxy you control sets X-Forwarded-For and X-Forwarded-Proto. Otherwise visitors can fake their address.') ?>
  </section>
  <p class="save"><button class="btn">Save settings</button></p>
</form>
<?php admin_footer();
