<?php
/** List of Windows modules or Android apps, and the form to add one. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin', 'editor');
$platform = isset(PLATFORMS[get('platform')]) ? get('platform') : 'windows';
$win = $platform === 'windows';

handle_post(function (string $do) use ($platform): void {
    if ($do !== 'create') {
        return;
    }
    $package = uploaded_package();
    $id = 0;
    try {
        $id = create_item($platform, [
            'ident' => post('ident', 200), 'name' => post('name', 200), 'category' => post('category', 80),
            'description' => post('description', 10000), 'author' => post('author', 200), 'license' => post('license', 100),
        ], $package);
        if ($package) {
            $live = post('live') === '1';
            add_version(find_item($id), $package, post('version', 64), post('executable', 300), '', $live);
            flash($live ? 'Added and live.' : 'Added. Deploy it when you are ready.');
        } else {
            flash('Added. Upload a version to publish it.');
        }
    } catch (Throwable $e) {
        // Do not leave an empty entry behind if its package was refused.
        if ($id) {
            db_run('DELETE FROM items WHERE id = ?', [$id]);
        }
        if ($package) {
            @unlink($package[0]);
        }
        throw $e;
    }
    redirect('admin/item.php', ['id' => $id]);
});

$rows = db_all("SELECT i.*, v.version, (SELECT COUNT(*) FROM versions x WHERE x.item_id = i.id) AS versions,
        (SELECT COALESCE(SUM(downloads), 0) FROM versions x WHERE x.item_id = i.id) AS downloads
    FROM items i LEFT JOIN versions v ON v.item_id = i.id AND v.live = 1
    WHERE i.kind = 'store' AND i.platform = ? ORDER BY i.name COLLATE NOCASE", [$platform]);
$categories = db_all("SELECT DISTINCT category FROM items WHERE platform = ? AND category <> ''", [$platform]);
admin_header($win ? 'Windows modules' : 'Android apps', $platform);
if ($rows): ?>
<div class="scroll"><table><thead><tr><th>Name</th><th><?= $win ? 'Identifier' : 'Package' ?></th><th>Live version</th><th>Versions</th><th>Downloads</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td><a class="named" href="<?= e(url('admin/item.php', ['id' => $r['id']])) ?>"><img src="<?= e(url(icon_path($r['icon']))) ?>" alt="" width="32" height="32"><?= e($r['name']) ?></a></td>
    <td><code><?= e($r['ident']) ?></code></td>
    <td><?= $r['version'] !== null && $r['published'] ? '<span class="tag live">' . e($r['version']) . '</span>' : '<span class="tag">' . ($r['published'] ? 'None' : 'Hidden') . '</span>' ?></td>
    <td><?= (int) $r['versions'] ?></td><td><?= (int) $r['downloads'] ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php else: ?><p class="empty"><?= $win ? 'No Windows modules yet.' : 'No Android apps yet.' ?></p><?php endif ?>
<section class="panel">
  <h2><?= $win ? 'Add a Windows module' : 'Add an Android app' ?></h2>
  <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <?= package_field($win ? 'ZIP file' : 'APK file, or a ZIP with the APK', $win ? '.zip' : '.apk,.zip', $win
        ? 'Any ZIP of the software. Details are read from its version.php if there is one.'
        : 'Package name and version are read from the app.', false) ?>
    <div class="cols">
      <?= field($win ? 'Identifier' : 'Package name', 'ident', post('ident', 200), ['hint' => $win ? 'Short and permanent, for example bookstack.' : 'Leave empty to read it from the app.', 'maxlength' => 200]) ?>
      <?= field('Name', 'name', post('name', 200), ['maxlength' => 200]) ?>
      <?= field('Version', 'version', post('version', 64), ['hint' => 'Leave empty to read it from the file.', 'maxlength' => 64]) ?>
      <?= field('Category', 'category', post('category', 80), ['list' => 'categories', 'maxlength' => 80]) ?>
      <?= field('Author', 'author', post('author', 200), ['maxlength' => 200]) ?>
      <?= field('License', 'license', post('license', 100), ['maxlength' => 100]) ?>
      <?= $win ? field('Program to start', 'executable', post('executable', 300), ['hint' => 'Optional. Found automatically if empty.', 'maxlength' => 300]) : '' ?>
    </div>
    <datalist id="categories"><?php foreach ($categories as $c): ?><option value="<?= e($c['category']) ?>"><?php endforeach ?></datalist>
    <?= field('Description', 'description', post('description', 10000), ['rows' => 4]) ?>
    <?= toggle('Deploy now', 'live', true, 'Clients see it right after the upload.') ?>
    <p><button class="btn">Add</button></p>
  </form>
</section>
<?php admin_footer();
