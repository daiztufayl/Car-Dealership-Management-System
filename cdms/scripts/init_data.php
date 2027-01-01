<?php
// Run by setup.sh: creates the first two accounts and fictional sample customers.
// Usage: ADMIN_PASSWORD=... STAFF_PASSWORD=... php init_data.php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
PHP_SAPI === 'cli' || exit(1);
$_SESSION = ['username' => 'setup'];
$pdo = db_as('Administrator');
$people = [
    ['Aisyah Rahman', 'aisyah@cardealership.test', '03-5550 1001', '2022-03-01', 'admin',  1, getenv('ADMIN_PASSWORD')],
    ['Daniel Lim',    'daniel@cardealership.test', '03-5550 1002', '2024-07-15', 'daniel', 2, getenv('STAFF_PASSWORD')],
];
foreach ($people as [$name, $email, $phone, $hired, $username, $role, $password]) {
    if ($problem = password_problem((string) $password, $username)) {
        fwrite(STDERR, "$username: $problem\n");
        exit(1);
    }
    query($pdo, 'INSERT INTO Staff (full_name,email,phone,hire_date) VALUES (?,?,?,?)', [$name, $email, $phone, $hired]);
    query($pdo, 'INSERT INTO Users (staff_id,role_id,username,password_hash) VALUES (?,?,?,?)',
        [$pdo->lastInsertId(), $role, $username, hash_password($password)]);
}
$customers = [
    ['Farah Nordin', 'farah@example.com', '012-555 0143', '12 Jalan Contoh 3, 75450 Melaka'],
    ['Kumar Selvam', 'kumar@example.com', '016-555 0178', '8 Jalan Contoh 9, 63000 Cyberjaya'],
    ['Tan Mei Ling', 'meiling@example.com', '017-555 0196', '27 Lorong Contoh 1, 50480 Kuala Lumpur'],
];
foreach ($customers as [$name, $email, $phone, $address]) {
    query($pdo, 'INSERT INTO Customers (full_name,email,phone,address,email_index,phone_index) VALUES (?,?,?,?,?,?)',
        [$name, encrypt_field($email, 'Customers.email'), encrypt_field($phone, 'Customers.phone'),
         encrypt_field($address, 'Customers.address'), search_index($email), search_index($phone)]);
}
echo "Created 2 accounts and 3 sample customers.\n";
