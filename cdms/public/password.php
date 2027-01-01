<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo  = db_as('auth');
    $hash = query($pdo, 'SELECT password_hash FROM Users WHERE user_id = ?', [$_SESSION['user_id']])->fetchColumn();
    $old  = input_password('current');
    $new  = input_password('new');
    if (!password_verify($old, $hash)) {
        $error = 'The current password is not correct.';
    } elseif ($new !== input_password('repeat')) {
        $error = 'The new passwords do not match.';
    } elseif ($new === $old) {
        $error = 'Choose a password that is different from the current one.';
    } elseif (!($error = password_problem($new, $_SESSION['username']) ?? '')) {
        $newHash = hash_password($new);
        query($pdo, 'UPDATE Users SET password_hash = ?, must_change_password = 0 WHERE user_id = ?', [$newHash, $_SESSION['user_id']]);
        $_SESSION['must_change'] = false;
        $_SESSION['pw'] = hash('sha256', $newHash);
        session_regenerate_id(true);
        flash('Password changed.');
        redirect('index.php');
    }
}
page_top('Change password', $_SESSION['must_change'] ? 'Set your own password before continuing.' : '');
?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif ?>
  <label>Current password <input type="password" name="current" required></label>
  <label>New password <input type="password" name="new" minlength="12" maxlength="128" required>
    <small>At least 12 characters with upper case, lower case, a number and a symbol.</small></label>
  <label>Repeat new password <input type="password" name="repeat" required></label>
  <button>Save password</button>
</form>
<?php page_end();
