<?php
require __DIR__ . '/../src/bootstrap.php';
require_login(ROLE_ADMIN);
$search = input('q', 50, 'get');
$sql  = 'SELECT * FROM AuditLogs';
$args = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $sql .= ' WHERE action LIKE ? OR app_user LIKE ? OR table_name LIKE ?';
    $args = [$like, $like, $like];
}
$rows = query(db(), "$sql ORDER BY log_id DESC LIMIT 100", $args)->fetchAll();
page_top('Audit log', 'Latest 100 events. Entries cannot be edited or deleted.');
?>
<section class="card"><form class="bar" method="get"><input name="q" placeholder="Action, user or table" aria-label="Search" value="<?= e($search) ?>"><button>Filter</button></form>
<table class="small"><tr><th>Time</th><th>User</th><th>Database account</th><th>IP</th><th>Action</th><th>Table</th><th>ID</th><th>Details</th></tr>
<?php foreach ($rows as $r): ?><tr><td class="nw"><?= e(substr($r['event_time'], 0, 19)) ?></td><td><?= e($r['app_user'] ?? '-') ?></td><td><?= e($r['db_user']) ?></td>
<td><?= e($r['ip_address'] ?? '-') ?></td><td><?= e($r['action']) ?></td><td><?= e($r['table_name']) ?></td><td><?= e($r['record_id']) ?></td><td><?= e($r['details']) ?></td></tr>
<?php endforeach ?></table></section>
<?php page_end();
