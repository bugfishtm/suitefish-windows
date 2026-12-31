<?php
/** One module or app: versions, details and translations. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin', 'editor');
$item = find_item((int) get('id'));
if ($item['kind'] === 'client') {
    redirect('admin/clients.php');
}
$win = $item['platform'] === 'windows';

handle_post(function (string $do) use ($item, $win): void {
    if (handle_versions($item, $do)) {
        redirect('admin/item.php', ['id' => $item['id']]);
    }
    if ($do === 'save') {
        $name = post('name', 200);
        if ($name === '') {
            throw new UserError('Enter a name.');
        }
        $old = ['icon' => $item['icon']];
        $pictures = images_from_form($old);
        db_run('UPDATE items SET name = ?, category = ?, description = ?, author = ?, license = ?, icon = ?, published = ?, featured = ? WHERE id = ?', [
            $name, post('category', 80), post('description', 10000), post('author', 200), post('license', 100),
            $pictures['icon'], (int) (post('published') === '1'), (int) (post('featured') === '1'), $item['id'],
        ]);
        drop_replaced($old, $pictures);
        // The Windows library shows the details from inside the package, so they must match.
        $new = find_item((int) $item['id']);
        $v = db_row('SELECT * FROM versions WHERE item_id = ? AND live = 1', [$item['id']]);
        $changed = array_filter(['name', 'description', 'author', 'license'], fn ($k) => $new[$k] !== $item[$k]);
        if ($win && $v && $changed) {
            rebuild_version($new, $v, $v['executable'], $v['layout']);
        }
        audit('Details changed', $item['ident']);
        flash('Saved.');
        redirect('admin/item.php', ['id' => $item['id']]);
    }
    if ($do === 'i18n') {
        $i18n = [];
        foreach (array_keys(LANGS) as $lang) {
            $i18n[$lang] = ['name' => post('name_' . $lang, 200), 'description' => post('description_' . $lang, 10000)];
        }
        db_tx(fn () => save_translations((int) $item['id'], $i18n));
        audit('Translations changed', $item['ident']);
        flash('Translations saved.');
        redirect('admin/item.php', ['id' => $item['id']]);
    }
    if ($do === 'delete') {
        delete_item($item);
        flash($item['name'] . ' was deleted.');
        redirect('admin/items.php', ['platform' => $item['platform']]);
    }
});

$i18n = [];
foreach (db_all('SELECT * FROM item_i18n WHERE item_id = ?', [$item['id']]) as $t) {
    $i18n[$t['lang']] = $t;
}
$preview = item_preview((int) $item['id']);
admin_header($item['name'], $item['platform']);
?>
<p class="sub entry"><img src="<?= e(url(icon_path($item['icon'] ?: $preview))) ?>" alt=""><span><?= $win ? 'Windows module' : 'Android app' ?> <code><?= e($item['ident']) ?></code></span></p>
<section><h2>Versions</h2>
<?php versions_table($item) ?>
</section>
<section class="panel"><?php upload_form($item) ?></section>
<section class="panel"><h2>Details</h2>
  <?php if ($preview !== ''): ?><p>These come from the module and follow each version you deploy. What you change here stays as you wrote it.</p><?php endif ?>
  <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="save">
    <div class="cols">
      <?= field('Name', 'name', $item['name'], ['required' => true, 'maxlength' => 200]) ?>
      <?= field('Category', 'category', $item['category'], ['maxlength' => 80]) ?>
      <?= field('Author', 'author', $item['author'], ['maxlength' => 200]) ?>
      <?= field('License', 'license', $item['license'], ['maxlength' => 100]) ?>
    </div>
    <?= field('Description', 'description', $item['description'], ['rows' => 5]) ?>
    <?= image_field('Picture', 'icon', $item['icon'], $preview !== '' ? 'The preview.jpg of the module is used. Upload a picture only to replace it.' : 'Square, for example 512 x 512 pixels. Modules bring their own preview.jpg.', $preview) ?>
    <?= toggle('Published', 'published', (bool) $item['published'], 'Off hides it from the website and from all clients.') ?>
    <?= toggle('Show first', 'featured', (bool) $item['featured'], 'Puts it at the top of the catalog and the home page.') ?>
    <p><button class="btn">Save</button></p>
  </form>
</section>
<section class="panel"><h2>Translations</h2>
  <p>For the website and the <?= $win ? 'Windows client (from version 1.1.0 on)' : 'Android app' ?>, in the language of the visitor or device. Empty fields use the name and description above.</p>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="i18n">
    <?php foreach (LANGS as $code => $label): ?>
    <details><summary><?= e($label) ?><?= isset($i18n[$code]) ? ' <small>' . e(cut($i18n[$code]['name'] ?: $i18n[$code]['description'], 60)) . '</small>' : '' ?></summary>
      <?= field('Name', 'name_' . $code, $i18n[$code]['name'] ?? '', ['maxlength' => 200]) ?>
      <?= field('Description', 'description_' . $code, $i18n[$code]['description'] ?? '', ['rows' => 3]) ?>
    </details>
    <?php endforeach ?>
    <p><button class="btn">Save translations</button></p>
  </form>
</section>
<section class="panel"><h2>Delete</h2>
  <p>Removes this entry with all versions and files. Software that is already installed stays on the devices.</p>
  <?= action_form('delete', 'Delete ' . $item['name'], [], 'Delete ' . $item['name'] . ' with all versions? This cannot be undone.', 'danger') ?>
</section>
<?php admin_footer();
