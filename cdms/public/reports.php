<?php
require __DIR__ . '/../src/bootstrap.php';
require_login(ROLE_ADMIN);
$reports = [
    'Sales by month' => [['Month', 'Paid sales', 'Revenue'], query(db(), "SELECT DATE_FORMAT(sale_date,'%Y-%m') m, COUNT(*), SUM(selling_price)
        FROM Sales WHERE payment_status='Paid' GROUP BY m ORDER BY m DESC LIMIT 12")->fetchAll(PDO::FETCH_NUM)],
    'Sales by staff member' => [['Staff', 'Paid sales', 'Revenue'], query(db(), "SELECT st.full_name, COUNT(*), SUM(s.selling_price) t
        FROM Sales s JOIN Staff st USING (staff_id) WHERE payment_status='Paid' GROUP BY st.staff_id, st.full_name ORDER BY t DESC")->fetchAll(PDO::FETCH_NUM)],
    'Unsold inventory by brand' => [['Brand', 'Vehicles', 'Listed value'], query(db(), "SELECT brand, COUNT(*), SUM(price) t
        FROM Vehicles WHERE status<>'Sold' GROUP BY brand ORDER BY t DESC")->fetchAll(PDO::FETCH_NUM)],
];
page_top('Reports', 'Sales and inventory summary');
foreach ($reports as $title => [$head, $rows]): ?>
<section class="card"><h2><?= $title ?></h2><table><tr><th><?= $head[0] ?></th><th class="num"><?= $head[1] ?></th><th class="num"><?= $head[2] ?></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r[0]) ?></td><td class="num"><?= (int) $r[1] ?></td><td class="num"><?= money($r[2]) ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="3">No data yet.</td></tr><?php endif ?></table></section>
<?php endforeach; page_end();
