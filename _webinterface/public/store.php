<?php
/** Catalog of one platform, with search and categories. */
declare(strict_types=1);
const SF_DEPTH = 0;
require __DIR__ . '/../app/bootstrap.php';

$platform = isset(PLATFORMS[get('platform')]) ? get('platform') : 'windows';
require_section('store_' . $platform);
$title = $platform === 'windows' ? 'Windows software' : 'Android apps';

$all = live_items($platform, visitor_lang());
$categories = array_unique(array_filter(array_column($all, 'category')));
sort($categories);
$q = cut(get('q'), 100);
$cat = get('category');
$items = array_filter($all, fn (array $i): bool => ($cat === '' || $i['category'] === $cat)
    && ($q === '' || preg_match('/' . preg_quote($q, '/') . '/iu', $i['name'] . ' ' . $i['description'] . ' ' . $i['ident']) === 1));

site_header($title, 'store.php?platform=' . $platform);
?>
<div class="wrap page">
  <h1><?= e($title) ?></h1>
  <?php if ($all): ?>
  <form class="search" role="search">
    <input type="hidden" name="platform" value="<?= $platform ?>">
    <label class="sr" for="q">Search</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name">
    <?php if ($categories): ?>
    <label class="sr" for="category">Category</label>
    <select id="category" name="category"><option value="">All categories</option>
      <?php foreach ($categories as $c): ?><option<?= $c === $cat ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach ?>
    </select>
    <?php endif ?>
    <button class="btn">Search</button>
  </form>
  <?php endif ?>
  <?php if ($items): ?>
  <ul class="items grid"><?php foreach ($items as $i) { echo item_card($i); } ?></ul>
  <?php else: ?>
  <p class="empty"><?= $all ? 'Nothing matches your search.' : 'Nothing has been published here yet.' ?></p>
  <?php endif ?>
</div>
<?php site_footer();
