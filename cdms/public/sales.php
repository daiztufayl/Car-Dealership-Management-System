<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (input('action') === 'payment') {
            $sale  = input_id('sale_id');
            $owner = query(db(), 'SELECT staff_id FROM Sales WHERE sale_id = ?', [$sale])->fetchColumn();
            if (!is_admin() && (int) $owner !== $_SESSION['staff_id']) {
                audit('ACCESS_DENIED', "Payment change on sale $sale owned by another staff member");
                fail(403, 'Access denied', 'You can only change your own sales. The attempt has been logged.');
            }
            query(db(), 'CALL sp_update_payment(?, ?)', [$sale, input('payment', 10)]);
            flash('Payment status updated.');
            redirect('sales.php');
        }
        $price = input_money('selling_price');
        if (!($customer = input_id('customer_id')) || !($vehicle = input_id('vehicle_id')) || $price === null) {
            $error = 'Choose a customer and a vehicle, and enter a valid price.';
        } else {
            // Staff ID comes from the session, never from the form
            query(db(), 'CALL sp_record_sale(?, ?, ?, ?, ?)', [$customer, $vehicle, $_SESSION['staff_id'], $price, input('payment', 10)]);
            flash('Sale recorded.');
            redirect('sales.php');
        }
    } catch (PDOException $x) {
        if ($x->getCode() !== '45000' && !in_array($x->errorInfo[1] ?? 0, [1062, 1452], true)) throw $x;
        $error = $x->getCode() === '45000' ? $x->errorInfo[2] . '.' : 'The sale could not be saved. Reload and try again.';
    }
}
$customers = query(db(), 'SELECT customer_id, full_name FROM Customers ORDER BY full_name')->fetchAll();
$vehicles  = query(db(), "SELECT vehicle_id, registration_number, brand, model, price FROM Vehicles WHERE status = 'Available' ORDER BY brand, model")->fetchAll();
$rows = query(db(), 'SELECT s.*, v.brand, v.model, v.registration_number, c.full_name customer, st.full_name staff
    FROM Sales s JOIN Vehicles v USING (vehicle_id) JOIN Customers c USING (customer_id) JOIN Staff st ON st.staff_id = s.staff_id'
    . (is_admin() ? '' : ' WHERE s.staff_id = ?') . ' ORDER BY s.sale_id DESC', is_admin() ? [] : [$_SESSION['staff_id']])->fetchAll();
page_top('Sales', is_admin() ? 'All sales transactions' : 'Record a sale and view your own transactions');
if ($error) echo '<div class="flash error" role="alert">', e($error), '</div>';
?>
<form method="post" class="card grid four">
  <h2>Record sale</h2><?= csrf_field() ?>
  <label>Customer <select name="customer_id" required><option value="">Choose…</option><?php foreach ($customers as $c): ?>
    <option value="<?= (int) $c['customer_id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach ?></select></label>
  <label>Vehicle <select name="vehicle_id" id="vehicle" required><option value="">Choose…</option><?php foreach ($vehicles as $v): ?>
    <option value="<?= (int) $v['vehicle_id'] ?>" data-price="<?= e($v['price']) ?>"><?= e("{$v['registration_number']} - {$v['brand']} {$v['model']}") ?></option><?php endforeach ?></select></label>
  <label>Selling price (RM) <input name="selling_price" id="selling_price" inputmode="decimal" required></label>
  <label>Payment <select name="payment"><option>Pending</option><option>Paid</option></select></label>
  <div class="actions"><button>Record sale</button></div>
</form>
<section class="card"><h2><?= is_admin() ? 'Sales records' : 'My sales records' ?></h2>
<table><tr><th>No.</th><th>Date</th><th>Vehicle</th><th>Customer</th><th>Staff</th><th class="num">Price</th><th>Payment</th><th></th></tr>
<?php foreach ($rows as $s): ?><tr><td><?= (int) $s['sale_id'] ?></td><td class="nw"><?= e($s['sale_date']) ?></td>
<td><?= plate($s['registration_number']) ?> <?= e("{$s['brand']} {$s['model']}") ?></td><td><?= e($s['customer']) ?></td><td><?= e($s['staff']) ?></td>
<td class="num"><?= money($s['selling_price']) ?></td><td><?= badge($s['payment_status']) ?></td><td class="row">
<?php if ($s['payment_status'] === 'Pending'): foreach (['Paid' => 'Mark paid', 'Cancelled' => 'Cancel'] as $to => $label): ?>
<form method="post" <?= $to === 'Paid'
    ? 'data-confirm="Mark sale ' . (int) $s['sale_id'] . ' as paid?" data-detail="The vehicle will be recorded as sold." data-yes="Mark as paid"'
    : 'data-confirm="Cancel sale ' . (int) $s['sale_id'] . '?" data-detail="The vehicle will become available again. The sale stays in the records as cancelled." data-yes="Cancel sale" data-danger' ?>><?= csrf_field() ?><input type="hidden" name="action" value="payment">
<input type="hidden" name="sale_id" value="<?= (int) $s['sale_id'] ?>"><input type="hidden" name="payment" value="<?= $to ?>">
<button class="link<?= $to === 'Cancelled' ? ' danger' : '' ?>"><?= $label ?></button></form><?php endforeach; endif ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8">No sales recorded yet.</td></tr><?php endif ?></table></section>
<?php page_end();
