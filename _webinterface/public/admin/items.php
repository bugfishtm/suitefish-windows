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

$rows = db_all("SELECT i.*, v.version,
        " . PICTURE_SQL . " AS picture,
        (SELECT COUNT(*) FROM versions x WHERE x.item_id = i.id) AS versions,
        (SELECT COALESCE(SUM(downloads), 0) FROM versions x WHERE x.item_id = i.id) AS downloads
    FROM items i LEFT JOIN versions v ON v.item_id = i.id AND v.live = 1
    WHERE i.kind = 'store' AND i.platform = ? ORDER BY i.name COLLATE NOCASE", [$platform]);
$categories = db_all("SELECT DISTINCT category FROM items WHERE platform = ? AND category <> ''", [$platform]);
admin_header($win ? 'Windows modules' : 'Android apps', $platform);
if ($rows): ?>
<div class="scroll"><table><thead><tr><th>Name</th><th><?= $win ? 'Identifier' : 'Package' ?></th><th>Live version</th><th>Versions</th><th>Downloads</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td><a class="named" href="<?= e(url('admin/item.php', ['id' => $r['id']])) ?>"><img src="<?= e(url(icon_path($r['picture']))) ?>" alt="" width="32" height="32"><?= e($r['name']) ?></a></td>
    <td><code><?= e($r['ident']) ?></code></td>
    <td><?= $r['version'] !== null && $r['published'] ? '<span class="tag live">' . e($r['version']) . '</span>' : '<span class="tag">' . ($r['published'] ? 'None' : 'Hidden') . '</span>' ?></td>
    <td><?= (int) $r['versions'] ?></td><td><?= (int) $r['downloads'] ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php else: ?><p class="empty"><?= $win ? 'No Windows modules yet.' : 'No Android apps yet.' ?></p><?php endif ?>
<section class="panel">
  <h2><?= $win ? 'Add a Windows module' : 'Add an Android app' ?></h2>
  <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <?= package_field($win ? 'Module ZIP' : 'Module ZIP or APK', $win ? '.zip' : '.zip,.apk', $win
        ? 'For example _swhash-1.0.zip from the _releases folder. Preview picture, name, version and all other details are read from it.'
        : 'For example _android-1.0.2.zip from the _releases folder. Preview picture, name, version and translations are read from it.', false) ?>
    <?= field('Category', 'category', post('category', 80), ['list' => 'categories', 'maxlength' => 80, 'hint' => 'Optional. For the search on the website' . ($win ? '.' : ' and in the app.')]) ?>
    <details<?= is_post() ? ' open' : '' ?>><summary>Enter details by hand</summary>
    <p>Only needed for files that are not Suitefish modules. Empty fields are read from the file.</p>
    <div class="cols">
      <?= field($win ? 'Identifier' : 'Package name', 'ident', post('ident', 200), ['hint' => $win ? 'Short and permanent, for example mytool.' : 'For example com.example.app.', 'maxlength' => 200]) ?>
      <?= field('Name', 'name', post('name', 200), ['maxlength' => 200]) ?>
      <?= field('Version', 'version', post('version', 64), ['maxlength' => 64]) ?>
      <?= field('Author', 'author', post('author', 200), ['maxlength' => 200]) ?>
      <?= field('License', 'license', post('license', 100), ['maxlength' => 100]) ?>
      <?= $win ? field('Program to start', 'executable', post('executable', 300), ['hint' => 'Found automatically if empty.', 'maxlength' => 300]) : '' ?>
    </div>
    <datalist id="categories"><?php foreach ($categories as $c): ?><option value="<?= e($c['category']) ?>"><?php endforeach ?></datalist>
    <?= field('Description', 'description', post('description', 10000), ['rows' => 4]) ?>
    </details>
    <?= toggle('Deploy now', 'live', true, 'Clients see it right after the upload.') ?>
    <p><button class="btn">Add</button></p>
  </form>
</section>
<?php admin_footer();
