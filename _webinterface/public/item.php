<?php
/** Details of one catalog entry. */
declare(strict_types=1);
const SF_DEPTH = 0;
require __DIR__ . '/../app/bootstrap.php';

$row = db_row("SELECT platform FROM items WHERE id = ? AND kind = 'store'", [(int) get('id')]);
require_section($row ? 'store_' . $row['platform'] : '');
$item = null;
foreach ($row ? live_items($row['platform'], visitor_lang()) : [] as $i) {
    if ((int) $i['id'] === (int) get('id')) {
        $item = $i;
    }
}
if (!$item) {
    http_response_code(404);
    page_message('Not found', 'This software is not available (any more).');
}
$p = $item['platform'];
$links = json_decode($item['meta'], true)['links'] ?? [];
site_header($item['name'], 'store.php?platform=' . $p);
?>
<article class="wrap page product">
  <header>
    <img<?= $item['icon'] === '' ? ' class="logo"' : '' ?> src="<?= e(url(icon_path($item['icon']))) ?>" alt="">
    <div>
      <h1><?= e($item['name']) ?></h1>
      <p><?= e(implode(' · ', array_filter([$item['category'], $item['author'], $item['license']]))) ?></p>
      <p class="buttons"><a class="btn" href="<?= e(url('download.php', ['v' => $item['version_id']])) ?>">Download version <?= e($item['version']) ?></a></p>
    </div>
  </header>
  <div class="prose"><?= fmt($item['description']) ?></div>
  <p class="tip">Easiest with the <a href="<?= e(url('')) ?>#<?= $p ?>">Suitefish client for <?= e(PLATFORMS[$p]) ?></a>: it installs this for you and tells you about updates.</p>
  <dl class="facts">
    <?php if ($links): ?><div><dt>Links</dt><dd class="links"><?php foreach (array_intersect_key(MODULE_LINKS, $links) as $key => $label): ?><a href="<?= e($links[$key]) ?>" rel="noopener"><?= e($label) ?></a><?php endforeach ?></dd></div><?php endif ?>
    <div><dt><?= $p === 'windows' ? 'Identifier' : 'Package' ?></dt><dd><?= e($item['ident']) ?></dd></div>
    <div><dt>Released</dt><dd><?= e(human_date((int) $item['version_at'])) ?>, <?= e(human_size((int) $item['size'])) ?></dd></div>
    <div><dt>SHA-256</dt><dd><code><?= e($item['sha256']) ?></code></dd></div>
  </dl>
  <?php if ($item['changelog'] !== ''): ?><h2>What is new</h2><div class="prose"><?= fmt($item['changelog']) ?></div><?php endif ?>
</article>
<?php site_footer();
