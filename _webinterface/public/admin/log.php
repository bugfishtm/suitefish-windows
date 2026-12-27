<?php
/** Who did what, newest first. */
declare(strict_types=1);
const SF_DEPTH = 1;
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin');
$page = max(1, (int) get('page'));
$rows = db_all('SELECT * FROM audit ORDER BY id DESC LIMIT 101 OFFSET ?', [($page - 1) * 100]);
$more = count($rows) > 100;
admin_header('Activity log', 'log');
?>
<div class="scroll"><table><thead><tr><th>Time</th><th>User</th><th>Address</th><th>Action</th><th>Details</th></tr></thead><tbody>
<?php foreach (array_slice($rows, 0, 100) as $r): ?>
<tr><td><?= e(human_date((int) $r['at'], true)) ?></td><td><?= e($r['username']) ?></td><td><?= e($r['ip']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['detail']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<p class="buttons"><?php if ($page > 1): ?><a class="btn quiet" href="?page=<?= $page - 1 ?>">Newer</a><?php endif ?><?php if ($more): ?><a class="btn quiet" href="?page=<?= $page + 1 ?>">Older</a><?php endif ?></p>
<?php admin_footer();
