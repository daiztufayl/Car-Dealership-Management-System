<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/crypto.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

date_default_timezone_set('Asia/Kuala_Lumpur');
if (PHP_SAPI === 'cli') {
    return;
}

/** Visitors see a generic message; the details go to the server log only. */
set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    fail(500, 'Something went wrong', 'The request could not be completed. Please try again or tell the administrator.');
});

start_session();

/** Escape every value printed in HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = [$type, $message];
}

/** Read one text value from the request; arrays and control characters are rejected. */
function input(string $name, int $max = 255, string $source = 'post'): string
{
    $value = ($source === 'get' ? $_GET : $_POST)[$name] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value)), 0, $max);
}

function input_id(string $name, string $source = 'post'): int
{
    return (int) filter_var(input($name, 12, $source), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647, 'default' => 0]]);
}

/** A password exactly as typed: not trimmed or changed. */
function input_password(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? substr($value, 0, 1024) : '';
}

/** Money with at most two decimals, or null when invalid. */
function input_money(string $name): ?string
{
    $value = str_replace(',', '', input($name, 20));
    return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) ? $value : null;
}

function money(mixed $value): string
{
    return 'RM ' . number_format((float) $value, 2);
}
