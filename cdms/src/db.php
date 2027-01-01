<?php
declare(strict_types=1);

function config(): array
{
    static $config = null;
    return $config ??= require (getenv('CDMS_CONFIG') ?: '/etc/cdms/config.php');
}

/**
 * Connect with the MySQL account that belongs to the given application role.
 * A Sales Staff request therefore cannot do more than cdms_sales is granted,
 * even if a page forgets a permission check.
 */
function db_as(string $account): PDO
{
    static $pool = [];
    if (isset($pool[$account])) {
        return $pool[$account];
    }
    $c = config()['db'];
    [$user, $password] = $c['accounts'][$account];
    $pdo = new PDO(
        "mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE                      => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE           => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES             => false, // real server-side prepared statements
            PDO::MYSQL_ATTR_MULTI_STATEMENTS       => false, // no stacked queries
            PDO::MYSQL_ATTR_SSL_CA                 => $c['ca'],
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,  // TLS with certificate check
        ]
    );
    // The audit triggers read these two session variables
    $pdo->prepare('SET @app_user = ?, @app_ip = ?')
        ->execute([$_SESSION['username'] ?? null, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
    return $pool[$account] = $pdo;
}

/** Connection for the logged-in user's role. */
function db(): PDO
{
    return db_as($_SESSION['role'] ?? 'auth');
}

/** Every query goes through here: SQL text and values are always sent separately. */
function query(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function audit(string $action, ?string $details = null, ?string $username = null): void
{
    query(
        db_as('auth'),
        'INSERT INTO AuditLogs (app_user, db_user, ip_address, action, details) VALUES (?, USER(), ?, ?, ?)',
        [
            $username ?? $_SESSION['username'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? 'cli',
            $action,
            $details === null ? null : mb_substr($details, 0, 500),
        ]
    );
}
