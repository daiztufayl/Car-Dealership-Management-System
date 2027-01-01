<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
$error = '';
$form  = ['customer_id' => 0, 'full_name' => '', 'email' => '', 'phone' => '', 'address' => ''];
$open  = fn (array $c): array => [
    'customer_id' => $c['customer_id'],
    'full_name'   => $c['full_name'],
    'email'       => decrypt_field($c['email'], 'Customers.email'),
    'phone'       => decrypt_field($c['phone'], 'Customers.phone'),
    'address'     => decrypt_field($c['address'], 'Customers.address'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = input_id('customer_id');
    if (input('action') === 'delete') {
        require_login(ROLE_ADMIN);
        try {
            $deleted = query(db(), 'DELETE FROM Customers WHERE customer_id = ?', [$id])->rowCount();
            flash($deleted ? 'Customer deleted.' : 'Customer not found.', $deleted ? 'ok' : 'error');
        } catch (PDOException $x) {
            if (($x->errorInfo[1] ?? 0) !== 1451) throw $x;
            flash('This customer has a sales record, so it cannot be deleted.', 'error');
        }
        redirect('customers.php');
    }
    $form = ['customer_id' => $id, 'full_name' => input('full_name', 100), 'email' => input('email', 100),
             'phone' => input('phone', 20), 'address' => input('address', 255)];
    if ($form['full_name'] === '') {
        $error = 'Full name is required.';
    } elseif (!preg_match('/^\+?[0-9][0-9 \-]{7,18}$/', $form['phone'])) {
        $error = 'Enter a valid phone number.';
    } elseif ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } else {
        $values = [$form['full_name'], encrypt_field($form['email'], 'Customers.email'), encrypt_field($form['phone'], 'Customers.phone'),
                   encrypt_field($form['address'], 'Customers.address'), search_index($form['email']), search_index($form['phone'])];
        if ($id) {
            query(db(), 'UPDATE Customers SET full_name=?, email=?, phone=?, address=?, email_index=?, phone_index=? WHERE customer_id=?', [...$values, $id]);
            flash('Customer updated.');
        } else {
            query(db(), 'INSERT INTO Customers (full_name,email,phone,address,email_index,phone_index) VALUES (?,?,?,?,?,?)', $values);
            flash('Customer registered.');
        }
        redirect('customers.php');
    }
} elseif ($edit = input_id('edit', 'get')) {
    $found = query(db(), 'SELECT * FROM Customers WHERE customer_id = ?', [$edit])->fetch();
    $form  = $found ? $open($found) : $form;
}

$search = input('q', 100, 'get');
$rows = $search === ''
    ? query(db(), 'SELECT * FROM Customers ORDER BY full_name')->fetchAll()
    : query(db(), 'SELECT * FROM Customers WHERE full_name LIKE ? OR phone_index = ? OR email_index = ? ORDER BY full_name',
        ['%' . addcslashes($search, '%_\\') . '%', search_index($search), search_index($search)])->fetchAll();
page_top('Customers', 'Phone, email and address are encrypted in the database');
if ($error) echo '<div class="flash error" role="alert">', e($error), '</div>';
?>
<form method="post" class="card grid">
  <h2><?= $form['customer_id'] ? 'Edit customer' : 'Register customer' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int) $form['customer_id'] ?>">
  <label>Full name <input name="full_name" maxlength="100" required value="<?= e($form['full_name']) ?>"></label>
  <label>Phone <input name="phone" maxlength="20" required value="<?= e($form['phone']) ?>"></label>
  <label>Email <input name="email" type="email" maxlength="100" value="<?= e($form['email']) ?>"></label>
  <label class="wide">Address <input name="address" maxlength="255" value="<?= e($form['address']) ?>"></label>
  <div class="actions"><button><?= $form['customer_id'] ? 'Save changes' : 'Register customer' ?></button>
  <?php if ($form['customer_id']): ?><a href="customers.php">Cancel</a><?php endif ?></div>
</form>
<section class="card">
<form class="bar" method="get"><input name="q" placeholder="Name, full phone no. or full email" aria-label="Search" value="<?= e($search) ?>">
<button>Search</button><span><?= count($rows) ?> customer<?= count($rows) === 1 ? '' : 's' ?></span></form>
<table><tr><th>Name</th><th>Phone</th><th>Registered</th><th></th></tr>
<?php foreach ($rows as $c): ?><tr><td><?= e($c['full_name']) ?></td><td><?= e(mask_phone(decrypt_field($c['phone'], 'Customers.phone'))) ?></td>
<td><?= e(substr($c['created_at'], 0, 10)) ?></td><td class="row"><a href="?edit=<?= (int) $c['customer_id'] ?>">View / edit</a>
<?php if (is_admin()): ?><form method="post" data-confirm="Delete <?= e($c['full_name']) ?>?" data-detail="This customer's details will be removed. This cannot be undone." data-yes="Delete customer" data-danger><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="customer_id" value="<?= (int) $c['customer_id'] ?>"><button class="link danger">Delete</button></form><?php endif ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4">No customers found.</td></tr><?php endif ?></table></section>
<?php page_end();
