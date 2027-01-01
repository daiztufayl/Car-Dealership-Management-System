<?php
require __DIR__ . '/../src/bootstrap.php';
require_login(ROLE_ADMIN);
$error = '';
$form  = ['user_id' => 0, 'full_name' => '', 'email' => '', 'phone' => '', 'hire_date' => date('Y-m-d'), 'username' => '', 'role_id' => 2, 'is_active' => 1];
$load  = fn (int $id) => query(db(), 'SELECT u.user_id, u.staff_id, u.username, u.role_id, u.is_active, s.full_name, s.email, s.phone, s.hire_date
    FROM Users u JOIN Staff s USING (staff_id) WHERE u.user_id = ?', [$id])->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id   = input_id('user_id');
    $old  = $id ? $load($id) : null;
    $form = ['user_id' => $id, 'full_name' => input('full_name', 100), 'email' => input('email', 100), 'phone' => input('phone', 20),
             'hire_date' => input('hire_date', 10), 'username' => $old['username'] ?? input('username', 50),
             'role_id' => input_id('role_id'), 'is_active' => isset($_POST['is_active']) ? 1 : 0];
    $password = input_password('password');
    $day = DateTime::createFromFormat('!Y-m-d', $form['hire_date']);
    if ($id && !$old) {
        $error = 'Account not found.';
    } elseif ($form['full_name'] === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $form['username'])) {
        $error = 'Enter a full name and a username of 3 or more letters, numbers, dots, dashes or underscores.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (!$day || $day->format('Y-m-d') !== $form['hire_date']) {
        $error = 'Enter a valid hire date.';
    } elseif (!in_array($form['role_id'], [1, 2], true)) {
        $error = 'Choose a role.';
    } elseif ($id === $_SESSION['user_id'] && (!$form['is_active'] || $form['role_id'] !== 1)) {
        $error = 'You cannot disable or demote your own account.';
    } elseif ((!$id || $password !== '') && ($problem = password_problem($password, $form['username']))) {
        $error = $problem;
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($id) {
                query($pdo, 'UPDATE Staff SET full_name=?, email=?, phone=?, hire_date=? WHERE staff_id=?',
                    [$form['full_name'], $form['email'], $form['phone'], $form['hire_date'], $old['staff_id']]);
                query($pdo, 'UPDATE Users SET role_id=?, is_active=? WHERE user_id=?', [$form['role_id'], $form['is_active'], $id]);
                if ($password !== '') {
                    query($pdo, 'UPDATE Users SET password_hash=?, must_change_password=1, failed_attempts=0, locked_until=NULL WHERE user_id=?', [hash_password($password), $id]);
                }
            } else {
                query($pdo, 'INSERT INTO Staff (full_name,email,phone,hire_date) VALUES (?,?,?,?)',
                    [$form['full_name'], $form['email'], $form['phone'], $form['hire_date']]);
                query($pdo, 'INSERT INTO Users (staff_id, role_id, username, password_hash) VALUES (?,?,?,?)',
                    [$pdo->lastInsertId(), $form['role_id'], $form['username'], hash_password($password)]);
            }
            $pdo->commit();
            flash($id ? 'Staff account updated.' : 'Staff account created. The user must change the password at first login.');
            redirect('staff.php');
        } catch (PDOException $x) {
            $pdo->rollBack();
            if (($x->errorInfo[1] ?? 0) !== 1062) throw $x;
            $error = 'That username or email is already in use.';
        }
    }
} elseif ($edit = input_id('edit', 'get')) {
    $form = $load($edit) ?: $form;
}
$rows = query(db(), 'SELECT u.user_id, u.username, u.is_active, u.last_login, u.locked_until > NOW() AS is_locked, r.role_name, s.full_name, s.email
    FROM Users u JOIN Roles r USING (role_id) JOIN Staff s USING (staff_id) ORDER BY s.full_name')->fetchAll();
page_top('Staff accounts', 'Register staff, assign roles and disable accounts');
if ($error) echo '<div class="flash error" role="alert">', e($error), '</div>';
?>
<form method="post" class="card grid" autocomplete="off">
  <h2><?= $form['user_id'] ? 'Edit account' : 'Register staff member' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $form['user_id'] ?>">
  <label>Full name <input name="full_name" maxlength="100" required value="<?= e($form['full_name']) ?>"></label>
  <label>Email <input name="email" type="email" maxlength="100" required value="<?= e($form['email']) ?>"></label>
  <label>Phone <input name="phone" maxlength="20" value="<?= e($form['phone']) ?>"></label>
  <label>Hire date <input name="hire_date" type="date" required value="<?= e($form['hire_date']) ?>"></label>
  <label>Username <input name="username" maxlength="50" required <?= $form['user_id'] ? 'disabled' : '' ?> value="<?= e($form['username']) ?>"></label>
  <label>Role <select name="role_id"><?php foreach ([1 => ROLE_ADMIN, 2 => ROLE_SALES] as $k => $l): ?>
    <option value="<?= $k ?>"<?= (int) $form['role_id'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label>
  <label><?= $form['user_id'] ? 'Reset password (optional)' : 'Temporary password' ?> <input name="password" type="password" maxlength="128" autocomplete="new-password" <?= $form['user_id'] ? '' : 'required' ?>></label>
  <label class="check"><input type="checkbox" name="is_active" <?= $form['is_active'] ? 'checked' : '' ?>> Account active</label>
  <div class="actions"><button><?= $form['user_id'] ? 'Save changes' : 'Create account' ?></button>
  <?php if ($form['user_id']): ?><a href="staff.php">Cancel</a><?php endif ?></div>
</form>
<section class="card"><table><tr><th>Name</th><th>Username</th><th>Role</th><th>Email</th><th>Last login</th><th>Account</th><th></th></tr>
<?php foreach ($rows as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e($u['role_name']) ?></td><td><?= e($u['email']) ?></td>
<td><?= e($u['last_login'] ?? 'Never') ?></td><td><?= badge(!$u['is_active'] ? 'Disabled' : ($u['is_locked'] ? 'Locked' : 'Active')) ?></td>
<td><a href="?edit=<?= (int) $u['user_id'] ?>">Edit</a></td></tr><?php endforeach ?></table></section>
<?php page_end();
