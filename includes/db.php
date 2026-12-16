<?php
/**
 * includes/db.php
 * ---------------
 * Creates and returns a single reusable PDO database connection.
 * PDO (PHP Data Objects) lets us use prepared statements, which separate SQL
 * commands from user input and protect the app against SQL injection attacks.
 */

require_once __DIR__ . '/../config.php';

/**
 * Get the shared PDO instance.
 *
 * @return PDO
 */
function get_pdo(): PDO
{
    // Static variable keeps one connection open per request instead of reconnecting.
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        // Throw exceptions on database errors so we can handle them cleanly.
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        // Return rows as associative arrays (e.g., $row['title']) by default.
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Security: force real MySQL prepared statements instead of PHP emulation.
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Never leak database passwords or stack traces to visitors.
        http_response_code(500);
        exit('Database connection failed. Please check config.php and verify MySQL is running and schema.sql has been imported.');
    }

    return $pdo;
}
