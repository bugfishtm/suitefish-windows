<?php
/** Public home page. */
declare(strict_types=1);
const SF_DEPTH = 0;
require __DIR__ . '/../app/bootstrap.php';
require_section();

$clients = [];
foreach (array_keys(PLATFORMS) as $p) {
    if (setting_on('home_' . $p)) {
        $clients[$p] = live_client($p);
    }
}
site_header('');
?>
<section class="hero">
  <div class="wrap">
    <div>
      <h1><?= e(setting('hero_title')) ?></h1>
      <?= fmt(setting('hero_text')) ?>
      <?php if ($clients): ?>
      <p class="buttons">
        <?php foreach ($clients as $p => $c): ?>
        <a class="btn <?= $p === array_key_first($clients) ? '' : 'quiet' ?>" href="#<?= $p ?>">Get it for <?= e(PLATFORMS[$p]) ?></a>
        <?php endforeach ?>
      </p>
      <?php endif ?>
    </div>
    <img class="<?= setting('hero_image') === '' ? 'fish' : 'photo' ?>" src="<?= e(url(icon_path(setting('hero_image') ?: setting('logo')))) ?>" alt="">
  </div>
</section>

<?php foreach ($clients as $p => $c): ?>
<section class="client <?= $p ?>" id="<?= $p ?>">
  <div class="wrap">
    <img class="shot" src="<?= e(url(setting($p . '_image') !== '' ? icon_path(setting($p . '_image')) : 'assets/' . $p . '.png')) ?>" alt="Screenshot of <?= e(setting($p . '_title')) ?>" loading="lazy">
    <div>
      <h2><?= e(setting($p . '_title')) ?></h2>
      <?= fmt(setting($p . '_text')) ?>
      <?php if ($c): ?>
      <p class="buttons">
        <a class="btn" href="<?= e(url('download.php', ['v' => $c['version_id']])) ?>">Download version <?= e($c['version']) ?></a>
        <?php if ($c['source'] !== ''): ?>
        <a class="btn quiet" href="<?= e(url('download.php', ['v' => $c['version_id'], 'zip' => 1])) ?>">As ZIP</a>
        <?php endif ?>
      </p>
      <?php else: ?>
      <p class="empty">No download is available yet.</p>
      <?php endif ?>
      <dl class="facts">
        <?php if (setting($p . '_requirements') !== ''): ?><div><dt>Needs</dt><dd><?= e(setting($p . '_requirements')) ?></dd></div><?php endif ?>
        <?php if ($c): ?>
        <div><dt>Released</dt><dd><?= e(human_date((int) $c['version_at'])) ?>, <?= e(human_size((int) $c['size'])) ?></dd></div>
        <div><dt>SHA-256</dt><dd><code><?= e($c['sha256']) ?></code></dd></div>
        <?php endif ?>
      </dl>
      <?php if ($c && $c['changelog'] !== ''): ?>
      <details><summary>What is new in <?= e($c['version']) ?></summary><?= fmt($c['changelog']) ?></details>
      <?php endif ?>
    </div>
  </div>
</section>
<?php endforeach ?>

<?php
$lists = [];
if (setting_on('home_featured')) {
    foreach (PLATFORMS as $p => $label) {
        if (user() || section_open('store_' . $p)) {
            $lists[$p] = array_slice(live_items($p, visitor_lang()), 0, 6);
        }
    }
}
if (array_filter($lists)): ?>
<section class="shelf">
  <div class="wrap">
    <h2><?= e(setting('featured_title')) ?></h2>
    <div class="shelves">
    <?php foreach (array_filter($lists) as $p => $items): ?>
      <div>
        <h3><?= e(PLATFORMS[$p]) ?></h3>
        <ul class="items"><?php foreach ($items as $i) { echo item_card($i); } ?></ul>
        <p><a href="<?= e(url('store.php', ['platform' => $p])) ?>">All <?= $p === 'windows' ? 'Windows software' : 'Android apps' ?></a></p>
      </div>
    <?php endforeach ?>
    </div>
  </div>
</section>
<?php endif;
site_footer();
