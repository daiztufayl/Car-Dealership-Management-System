<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
$error = '';
$form  = ['vehicle_id' => 0, 'registration_number' => '', 'brand' => '', 'model' => '', 'manufacture_year' => '', 'price' => '', 'status' => 'Available'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login(ROLE_ADMIN); // only administrators change inventory
    $id = input_id('vehicle_id');
    try {
        if (input('action') === 'delete') {
            $deleted = query(db(), 'DELETE FROM Vehicles WHERE vehicle_id = ?', [$id])->rowCount();
            flash($deleted ? 'Vehicle deleted.' : 'Vehicle not found.', $deleted ? 'ok' : 'error');
            redirect('vehicles.php');
        }
        $form = [
            'vehicle_id'          => $id,
            'registration_number' => mb_strtoupper(input('registration_number', 30)),
            'brand'               => input('brand', 50),
            'model'               => input('model', 100),
            'manufacture_year'    => input('manufacture_year', 4),
            'price'               => input_money('price'),
            'status'              => input('status', 10) === 'Reserved' ? 'Reserved' : 'Available',
        ];
        $year = (int) $form['manufacture_year'];
        if (!preg_match('/^[A-Z0-9 ]{2,30}$/', $form['registration_number'])) {
            $error = 'Registration number may contain letters, numbers and spaces only.';
        } elseif ($form['brand'] === '' || $form['model'] === '') {
            $error = 'Brand and model are required.';
        } elseif ($year < 1950 || $year > (int) date('Y') + 1) {
            $error = 'Enter a valid manufacturing year.';
        } elseif ($form['price'] === null) {
            $error = 'Enter a valid price, for example 59900.00.';
        } elseif ($id) {
            // A vehicle with a live sale keeps the status set by that sale
            query(db(), "UPDATE Vehicles v SET registration_number = ?, brand = ?, model = ?, manufacture_year = ?, price = ?,
                    status = IF(EXISTS(SELECT 1 FROM Sales s WHERE s.active_vehicle_id = v.vehicle_id), v.status, ?) WHERE vehicle_id = ?",
                [$form['registration_number'], $form['brand'], $form['model'], $year, $form['price'], $form['status'], $id]);
            flash('Vehicle updated.');
            redirect('vehicles.php');
        } else {
            query(db(), 'INSERT INTO Vehicles (registration_number, brand, model, manufacture_year, price, status) VALUES (?,?,?,?,?,?)',
                [$form['registration_number'], $form['brand'], $form['model'], $year, $form['price'], $form['status']]);
            flash("Vehicle {$form['registration_number']} added.");
            redirect('vehicles.php');
        }
    } catch (PDOException $x) {
        $error = match ($x->errorInfo[1] ?? 0) {
            1062 => 'That registration number already exists.',
            1451 => 'This vehicle has a sales record, so it cannot be deleted.',
            default => throw $x,
        };
    }
} elseif (is_admin() && ($edit = input_id('edit', 'get'))) {
    $form = query(db(), 'SELECT * FROM Vehicles WHERE vehicle_id = ?', [$edit])->fetch() ?: $form;
}

$search = input('q', 100, 'get');
$status = input('status', 10, 'get');
$sorts  = ['year' => 'manufacture_year, brand', 'newest' => 'manufacture_year DESC, brand', 'price' => 'price', 'brand' => 'brand, model'];
$sort   = array_key_exists($k = input('sort', 10, 'get'), $sorts) ? $k : 'year'; // whitelist: ORDER BY cannot be a parameter
$sql    = 'SELECT * FROM Vehicles WHERE 1=1';
$args   = [];
if ($search !== '') {
    $sql .= ' AND (model LIKE ? OR brand LIKE ? OR registration_number LIKE ?)';
    $args = array_fill(0, 3, '%' . addcslashes($search, '%_\\') . '%');
}
if (in_array($status, ['Available', 'Reserved', 'Sold'], true)) {
    $sql .= ' AND status = ?';
    $args[] = $status;
}
$rows = query(db(), "$sql ORDER BY {$sorts[$sort]}", $args)->fetchAll();
page_top('Vehicles', is_admin() ? 'Add, edit, delete and search the inventory' : 'Search the inventory');
if ($error) echo '<div class="flash error" role="alert">', e($error), '</div>';
if (is_admin()): ?>
<form method="post" class="card grid six" id="vehicle-form">
  <h2><?= $form['vehicle_id'] ? 'Edit vehicle' : 'Add vehicle' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="vehicle_id" value="<?= (int) $form['vehicle_id'] ?>">
  <label>Registration no. <input name="registration_number" maxlength="30" required value="<?= e($form['registration_number']) ?>"></label>
  <label>Brand <input name="brand" maxlength="50" required value="<?= e($form['brand']) ?>"></label>
  <label>Model <input name="model" maxlength="100" required value="<?= e($form['model']) ?>"></label>
  <label>Year <input name="manufacture_year" type="number" min="1950" max="<?= date('Y') + 1 ?>" required value="<?= e($form['manufacture_year']) ?>"></label>
  <label>Price (RM) <input name="price" inputmode="decimal" required value="<?= e($form['price']) ?>"></label>
  <?php if ($form['status'] !== 'Sold'): ?><label>Status <select name="status"><?php foreach (['Available', 'Reserved'] as $o): ?>
    <option<?= $form['status'] === $o ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select></label><?php endif ?>
  <div class="actions"><button><?= $form['vehicle_id'] ? 'Save changes' : 'Add vehicle' ?></button>
  <?php if ($form['vehicle_id']): ?><a href="vehicles.php">Cancel</a><?php endif ?></div>
</form>
<?php endif ?>
<section class="card">
<form class="bar" method="get">
  <input name="q" placeholder="Model, brand or registration no." aria-label="Search" value="<?= e($search) ?>">
  <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (['Available', 'Reserved', 'Sold'] as $o): ?>
    <option<?= $status === $o ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select>
  <select name="sort" aria-label="Sort"><?php foreach (['year' => 'Year, oldest first', 'newest' => 'Year, newest first', 'price' => 'Price', 'brand' => 'Brand'] as $k => $l): ?>
    <option value="<?= $k ?>"<?= $sort === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select>
  <button>Search</button><span><?= count($rows) ?> vehicle<?= count($rows) === 1 ? '' : 's' ?></span>
</form>
<table><tr><th>Registration</th><th>Brand</th><th>Model</th><th>Year</th><th class="num">Price</th><th>Status</th><?= is_admin() ? '<th></th>' : '' ?></tr>
<?php foreach ($rows as $v): ?><tr><td><?= plate($v['registration_number']) ?></td><td><?= e($v['brand']) ?></td><td><?= e($v['model']) ?></td>
<td><?= e($v['manufacture_year']) ?></td><td class="num"><?= money($v['price']) ?></td><td><?= badge($v['status']) ?></td>
<?php if (is_admin()): ?><td class="row"><a href="?edit=<?= (int) $v['vehicle_id'] ?>">Edit</a>
<form method="post" data-confirm="Delete <?= e($v['registration_number']) ?>?" data-detail="<?= e("{$v['brand']} {$v['model']}, {$v['manufacture_year']}") ?> will be removed from the inventory. This cannot be undone." data-yes="Delete vehicle" data-danger><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="vehicle_id" value="<?= (int) $v['vehicle_id'] ?>"><button class="link danger">Delete</button></form></td><?php endif ?></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7">No vehicles match this search.</td></tr><?php endif ?></table></section>
<?php page_end();
