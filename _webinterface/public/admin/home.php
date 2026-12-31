<?php
/** Texts and pictures of the public home page. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin');

$toggles = ['home_windows', 'home_android', 'home_featured'];
$texts = ['notice', 'hero_title', 'hero_text', 'windows_title', 'windows_text', 'windows_requirements', 'android_title', 'android_text', 'android_requirements', 'featured_title', 'footer_text'];
$images = ['hero_image', 'windows_image', 'android_image'];
handle_post(function (string $do) use ($toggles, $texts, $images): void {
    if ($do !== 'save') {
        return;
    }
    $new = [];
    foreach ($toggles as $k) {
        $new[$k] = post($k) === '1' ? '1' : '0';
    }
    foreach ($texts as $k) {
        $new[$k] = post($k, 5000);
    }
    $old = [];
    foreach ($images as $k) {
        $old[$k] = setting($k);
    }
    $pictures = images_from_form($old);
    settings_save($new + $pictures);
    drop_replaced($old, $pictures);
    audit('Home page changed');
    flash('The home page was saved.');
    redirect('admin/home.php');
});
$format = 'Empty line = new paragraph. **bold** and [link](https://...) work.';
admin_header('Home page', 'home');
?>
<p class="sub"><a href="<?= e(url('')) ?>">Open the home page</a></p>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="do" value="save">
  <section class="panel stack"><h2>Top of the page</h2>
    <?= field('Notice bar', 'notice', setting('notice'), ['hint' => 'Shown on every page above the content. Leave empty for none.']) ?>
    <?= field('Heading', 'hero_title', setting('hero_title')) ?>
    <?= field('Text', 'hero_text', setting('hero_text'), ['rows' => 3, 'hint' => $format]) ?>
    <?= image_field('Picture', 'hero_image', setting('hero_image'), 'Without one, your logo is shown.') ?>
  </section>
  <?php foreach (PLATFORMS as $p => $label): ?>
  <section class="panel stack"><h2><?= e($label) ?> section</h2>
    <?= toggle('Show this section', 'home_' . $p, setting_on('home_' . $p), 'Off removes this client from the website. Installed clients still get updates, as long as that is on in the settings.') ?>
    <?= field('Heading', $p . '_title', setting($p . '_title')) ?>
    <?= field('Text', $p . '_text', setting($p . '_text'), ['rows' => 5, 'hint' => $format]) ?>
    <?= field('Requirements', $p . '_requirements', setting($p . '_requirements')) ?>
    <?= image_field('Screenshot', $p . '_image', setting($p . '_image'), 'Without one, the original screenshot is shown.') ?>
  </section>
  <?php endforeach ?>
  <section class="panel stack"><h2>Software list</h2>
    <?= toggle('Show software on the home page', 'home_featured', setting_on('home_featured'), 'Up to six entries per platform. Entries marked "Show first" come first.') ?>
    <?= field('Heading', 'featured_title', setting('featured_title')) ?>
  </section>
  <section class="panel stack"><h2>Footer</h2>
    <?= field('Footer text', 'footer_text', setting('footer_text'), ['rows' => 2, 'hint' => 'Impressum and privacy links are under Settings.']) ?>
  </section>
  <p class="save"><button class="btn">Save home page</button></p>
</form>
<?php admin_footer();
