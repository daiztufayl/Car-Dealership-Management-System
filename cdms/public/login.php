<?php
require __DIR__ . '/../src/bootstrap.php';
if (isset($_SESSION['user_id'])) {
    redirect('index.php');
}
$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = input('username', 50);
    $password = input_password('password');
    if ($username !== '' && $password !== '' && login($username, $password)) {
        redirect('index.php');
    }
    http_response_code(401);
    $error = 'Login failed. Check your username and password. Accounts lock for 15 minutes after 5 failed attempts.';
}
page_top('Staff login', 'Use your staff account to continue.');
?>
<form method="post" class="card form" autocomplete="off">
  <?= csrf_field() ?>
  <?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif ?>
  <label>Username <input name="username" maxlength="50" required autofocus value="<?= e($username) ?>"></label>
  <label>Password <input name="password" type="password" maxlength="128" required></label>
  <button>Log in</button>
</form>
<?php page_end();
