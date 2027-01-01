<?php
declare(strict_types=1);

const MAX_ATTEMPTS    = 5;
const LOCK_MINUTES    = 15;
const IDLE_SECONDS    = 900;
const MAX_SESSION     = 28800;
const ROLE_ADMIN      = 'Administrator';
const ROLE_SALES      = 'Sales Staff';

function start_session(): void
{
    session_name('__Host-cdms');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    $now = time();
    if (isset($_SESSION['user_id'])
        && ($now - $_SESSION['seen'] > IDLE_SECONDS || $now - $_SESSION['started'] > MAX_SESSION)) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('Your session expired. Please log in again.', 'error');
    }
    $_SESSION['seen'] = $now;
}

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]);
}

function password_problem(string $password, string $username): ?string
{
    if (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
        return 'Password must be 12 to 128 characters long.';
    }
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)
        || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password needs an upper-case letter, a lower-case letter, a number and a symbol.';
    }
    if ($username !== '' && stripos($password, $username) !== false) {
        return 'Password must not contain the username.';
    }
    return null;
}

/** Returns true on success. The caller shows one generic message for every failure. */
function login(string $username, string $password): bool
{
    $pdo  = db_as('auth');
    $find = fn () => query($pdo,
        'SELECT u.user_id, u.staff_id, u.username, u.password_hash, u.is_active, u.must_change_password,
                u.locked_until > NOW() AS is_locked, r.role_name, s.full_name
           FROM Users u JOIN Roles r USING (role_id) JOIN Staff s USING (staff_id)
          WHERE u.username = ?', [$username])->fetch();
    $user = $find();

    if ($user) {
        // One login attempt per account at a time. Without this, many guesses sent at the same moment
        // are all checked before the lockout starts. MySQL frees the lock when the request ends.
        if (!query($pdo, 'SELECT GET_LOCK(?, 5)', ['cdms_login_' . $user['user_id']])->fetchColumn()) {
            audit('LOGIN_BLOCKED', 'Too many attempts at the same time', $user['username']);
            return false;
        }
        $user = $find(); // read again: the previous attempt may have locked the account
    }

    // Always verify something so response time does not reveal whether a username exists
    $dummy = '$argon2id$v=19$m=65536,t=4,p=1$N2VFOXJKTWpKYjE4bG94SQ$v/gipUuv3uHPk9ecZJOH3cNXe/xs2EwDSOdAjQBGtSE';
    $valid = password_verify($password, $user['password_hash'] ?? $dummy);

    if (!$user) {
        audit('LOGIN_FAILED', 'Unknown username', mb_substr($username, 0, 50));
        return false;
    }
    if ($user['is_locked'] || !$user['is_active']) {
        audit('LOGIN_BLOCKED', $user['is_locked'] ? 'Account locked' : 'Account disabled', $user['username']);
        return false;
    }
    if (!$valid) {
        // failed_attempts is assigned last: MySQL evaluates SET clauses left to right
        query($pdo,
            'UPDATE Users SET locked_until = IF(failed_attempts + 1 >= ?, NOW() + INTERVAL ? MINUTE, locked_until),
                    failed_attempts = IF(failed_attempts + 1 >= ?, 0, failed_attempts + 1) WHERE user_id = ?',
            [MAX_ATTEMPTS, LOCK_MINUTES, MAX_ATTEMPTS, $user['user_id']]);
        audit('LOGIN_FAILED', 'Wrong password', $user['username']);
        if (query($pdo, 'SELECT locked_until > NOW() FROM Users WHERE user_id = ?', [$user['user_id']])->fetchColumn()) {
            audit('ACCOUNT_LOCKED', MAX_ATTEMPTS . ' failed logins, locked for ' . LOCK_MINUTES . ' minutes', $user['username']);
        }
        return false;
    }

    query($pdo, 'UPDATE Users SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE user_id = ?', [$user['user_id']]);
    session_regenerate_id(true); // stops session fixation
    $_SESSION = [
        'user_id'  => (int) $user['user_id'],
        'staff_id' => (int) $user['staff_id'],
        'username' => $user['username'],
        'name'     => $user['full_name'],
        'role'     => $user['role_name'],
        'must_change' => (bool) $user['must_change_password'],
        'csrf'     => bin2hex(random_bytes(32)),
        'pw'       => hash('sha256', $user['password_hash']),
        'started'  => time(),
        'seen'     => time(),
    ];
    audit('LOGIN_SUCCESS', 'Role: ' . $user['role_name']);
    return true;
}

/** Call at the top of every protected page. With no roles given, any logged-in user may enter. */
function require_login(string ...$roles): void
{
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }
    // Re-check on every request, so a disabled, demoted or reset account loses access at once
    $row = query(db_as('auth'),
        'SELECT u.is_active, u.password_hash, r.role_name FROM Users u JOIN Roles r USING (role_id) WHERE u.user_id = ?',
        [$_SESSION['user_id']])->fetch();
    if (!$row || !$row['is_active'] || $row['role_name'] !== $_SESSION['role']
        || !hash_equals($_SESSION['pw'], hash('sha256', $row['password_hash']))) {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('login.php');
    }
    if ($_SESSION['must_change'] && basename($_SERVER['SCRIPT_NAME']) !== 'password.php') {
        redirect('password.php');
    }
    if ($roles && !in_array($_SESSION['role'], $roles, true)) {
        audit('ACCESS_DENIED', basename($_SERVER['SCRIPT_NAME']));
        fail(403, 'Access denied', 'Your role does not have permission to open this page. The attempt has been logged.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
    }
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === ROLE_ADMIN;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        audit('CSRF_REJECTED', basename($_SERVER['SCRIPT_NAME']));
        fail(403, 'Request rejected', 'The form token was missing or invalid. Go back, reload the page and try again.');
    }
}
