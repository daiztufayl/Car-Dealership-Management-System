<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
audit('LOGOUT');
$_SESSION = [];
session_regenerate_id(true);
flash('You have been logged out.');
redirect('login.php');
