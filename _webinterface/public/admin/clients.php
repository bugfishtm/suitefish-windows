<?php
/** The Suitefish clients themselves: the downloads on the home page. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin', 'editor');
$clients = db_all("SELECT * FROM items WHERE kind = 'client' ORDER BY platform DESC");

// The version buttons do not send the entry, so it is found through the version.
handle_post(function (string $do) use ($clients): void {
    $id = (int) post('item_id') ?: (int) db_value('SELECT item_id FROM versions WHERE id = ?', [(int) post('version_id')]);
    foreach ($clients as $c) {
        if ((int) $c['id'] === $id && handle_versions($c, $do)) {
            redirect('admin/clients.php');
        }
    }
});
admin_header('Suitefish clients', 'clients');
?>
<p class="sub">These are the downloads on the home page. Installed clients update to the live version. Windows clients do this themselves from version 1.1.0 on.</p>
<?php foreach ($clients as $c): ?>
<section class="panel"><h2><?= e(PLATFORMS[$c['platform']]) ?></h2>
  <?php if (!setting_on($c['platform'] . '_self_update')): ?><p><?= $c['platform'] === 'android' ? 'Phones' : 'Installed clients' ?> are not told about new versions, because this is switched off in the settings.</p><?php endif ?>
  <?php versions_table($c); upload_form($c); ?>
</section>
<?php endforeach;
admin_footer();
