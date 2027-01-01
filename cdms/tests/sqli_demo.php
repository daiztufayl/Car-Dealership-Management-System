<?php
// Shows the same attack against an unsafe query and against the query style used by the application.
// Command line only: the unsafe version exists nowhere in the web application.
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
PHP_SAPI === 'cli' || exit(1);
$_SESSION = ['username' => 'tester'];
$pdo    = db_as('auth');
$attack = "' OR '1'='1' -- ";
echo "Attacker types this username:  $attack\n\n";

$unsafe = "SELECT username FROM Users WHERE username = '$attack' AND password_hash = 'x'";
echo "UNSAFE (string concatenation)\n  $unsafe\n";
$rows = $pdo->query($unsafe)->fetchAll(PDO::FETCH_COLUMN);
echo '  Rows returned: ', count($rows), '  -> ', implode(', ', $rows), "   LOGIN BYPASSED\n\n";

$safe = 'SELECT username FROM Users WHERE username = ? AND password_hash = ?';
echo "SAFE (prepared statement, as used in the application)\n  $safe\n";
$rows = query($pdo, $safe, [$attack, 'x'])->fetchAll();
echo '  Rows returned: ', count($rows), '  -> attack treated as plain text   ', $rows ? 'FAILED' : 'BLOCKED', "\n";
