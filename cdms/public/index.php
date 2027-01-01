<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
$count = query(db(), "SELECT COUNT(*) total, COALESCE(SUM(status='Available'),0) available,
    COALESCE(SUM(status='Reserved'),0) reserved, COALESCE(SUM(status='Sold'),0) sold FROM Vehicles")->fetch();
$mine  = is_admin() ? '' : ' AND s.staff_id = ?';
$args  = is_admin() ? [] : [$_SESSION['staff_id']];
$sales = query(db(), "SELECT COUNT(*) FROM Sales s WHERE payment_status <> 'Cancelled'$mine", $args)->fetchColumn();
$recent = query(db(), "SELECT s.sale_date, s.selling_price, s.payment_status, v.brand, v.model, v.registration_number, c.full_name
    FROM Sales s JOIN Vehicles v USING (vehicle_id) JOIN Customers c USING (customer_id) WHERE 1=1$mine
    ORDER BY s.sale_id DESC LIMIT 5", $args)->fetchAll();
$lot = query(db(), "SELECT registration_number, brand, model, manufacture_year, price, status FROM Vehicles
    ORDER BY FIELD(status,'Available','Reserved','Sold'), vehicle_id DESC LIMIT 24")->fetchAll();
page_top('Dashboard', 'Welcome, ' . $_SESSION['name']);
?>
<section class="lot" aria-label="Vehicles">
  <div class="lot-head"><h2>Vehicles</h2>
    <a href="vehicles.php"><b><?= (int) $count['total'] ?></b> in total</a>
    <?php foreach (['Available', 'Reserved', 'Sold'] as $state): ?>
    <a href="vehicles.php?status=<?= $state ?>"><i class="dot <?= strtolower($state) ?>"></i><b><?= (int) $count[strtolower($state)] ?></b> <?= strtolower($state) ?></a><?php endforeach ?>
  </div>
  <ul class="bays"><?php foreach ($lot as $v): ?>
    <li class="<?= strtolower(e($v['status'])) ?>"><?= plate($v['registration_number']) ?><?= badge($v['status']) ?>
      <strong><?= e("{$v['brand']} {$v['model']}") ?></strong><span class="year"><?= e($v['manufacture_year']) ?></span><span class="price"><?= money($v['price']) ?></span></li><?php endforeach ?>
  </ul>
</section>
<section class="card"><h2><?= is_admin() ? 'Recent sales' : 'My recent sales' ?> <small><?= (int) $sales ?> excluding cancelled</small></h2>
<?php if (!$recent): ?><p>No sales recorded yet.</p><?php else: ?>
<table><tr><th>Date</th><th>Vehicle</th><th>Customer</th><th class="num">Price</th><th>Payment</th></tr>
<?php foreach ($recent as $r): ?><tr><td class="nw"><?= e($r['sale_date']) ?></td>
<td><?= plate($r['registration_number']) ?> <?= e("{$r['brand']} {$r['model']}") ?></td><td><?= e($r['full_name']) ?></td>
<td class="num"><?= money($r['selling_price']) ?></td><td><?= badge($r['payment_status']) ?></td></tr><?php endforeach ?></table>
<?php endif ?></section>
<?php page_end();
