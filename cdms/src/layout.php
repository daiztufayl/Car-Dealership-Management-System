<?php
declare(strict_types=1);

function page_top(string $title, string $subtitle = ''): void
{
    $menu = ['index.php' => 'Dashboard', 'vehicles.php' => 'Vehicles', 'customers.php' => 'Customers', 'sales.php' => 'Sales'];
    if (is_admin()) {
        $menu += ['staff.php' => 'Staff accounts', 'reports.php' => 'Reports', 'audit.php' => 'Audit log'];
    }
    $current = basename($_SERVER['SCRIPT_NAME']);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">',
         '<meta name="viewport" content="width=device-width, initial-scale=1">',
         '<title>', e($title), ' | Car Dealership Management System</title>',
         '<link rel="stylesheet" href="assets/style.css?v=', filemtime(__DIR__ . '/../public/assets/style.css'), '">',
         '<link rel="icon" href="assets/icon.svg" type="image/svg+xml"><script src="assets/app.js?v=', filemtime(__DIR__ . '/../public/assets/app.js'), '" defer></script></head>';
    if (isset($_SESSION['user_id'])) {
        echo '<body><div class="topbar"><a class="brand" href="index.php">', plate('CDMS'), '<span>Car Dealership<br>Management System</span></a><nav aria-label="Main">';
        foreach ($menu as $file => $label) {
            echo '<a href="', $file, '"', $file === $current ? ' class="on" aria-current="page"' : '', '>', $label, '</a>';
        }
        echo '</nav><div class="who"><span><strong>', e($_SESSION['name']), '</strong>', e($_SESSION['role']), '</span>',
             '<a href="password.php">Change password</a>',
             '<form method="post" action="logout.php">', csrf_field(), '<button class="link">Log out</button></form></div></div><main>';
    } else {
        echo '<body class="signed-out"><main><div class="sign">', plate('CDMS'), '<span>Car Dealership<br>Management System</span></div>';
    }
    echo '<header><h1>', e($title), '</h1>', $subtitle ? '<p>' . e($subtitle) . '</p>' : '', '</header>';
    if (isset($_SESSION['flash'])) {
        [$type, $message] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="flash ', e($type), '" role="status">', e($message), '</div>';
    }
}

function page_end(): void
{
    echo '</main></body></html>';
}

/** Registration number drawn as a Malaysian number plate. */
function plate(string $number): string
{
    return '<span class="plate">' . e($number) . '</span>';
}

function badge(string $status): string
{
    return '<span class="badge ' . strtolower(e($status)) . '">' . e($status) . '</span>';
}

function fail(int $code, string $title, string $message): never
{
    http_response_code($code);
    if (ob_get_level()) {
        ob_clean();
    }
    page_top($title);
    echo '<div class="card"><p>', e($message), '</p><p><a href="index.php">Back to the dashboard</a></p></div>';
    page_end();
    exit;
}
