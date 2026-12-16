<?php
/**
 * includes/auth.php
 * -----------------
 * MySQL-backed PHP session handler, session security, authentication guards,
 * and database-backed brute-force login protection.
 *
 * Storing sessions and login attempts in MySQL ensures nothing depends on a
 * writable or persistent local filesystem (ideal for hosts like Wasmer).
 */

require_once __DIR__ . '/db.php';

/**
 * Custom PHP session handler backed by the MySQL `sessions` table.
 * Implements SessionHandlerInterface so PHP automatically reads/writes
 * session data to MySQL instead of temporary files on disk.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Called when PHP opens a session. No file directory is needed because we use PDO.
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * Called when PHP finishes the session for the current request.
     */
    public function close(): bool
    {
        return true;
    }

    /**
     * Load serialized session data from MySQL for the given session ID.
     * Ignores expired rows so stale sessions are treated as logged out.
     */
    public function read(string $id): string|false
    {
        $cutoff = time() - SESSION_LIFETIME;
        $stmt   = $this->pdo->prepare(
            'SELECT data FROM sessions WHERE id = :id AND last_activity >= :cutoff LIMIT 1'
        );
        $stmt->execute([
            ':id'     => $id,
            ':cutoff' => $cutoff,
        ]);
        $row = $stmt->fetch();

        return $row ? (string)$row['data'] : '';
    }

    /**
     * Save or update session data and refresh the last_activity timestamp.
     */
    public function write(string $id, string $data): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions (id, data, last_activity)
             VALUES (:id, :data, :last_activity)
             ON DUPLICATE KEY UPDATE
               data = VALUES(data),
               last_activity = VALUES(last_activity)'
        );

        return $stmt->execute([
            ':id'            => $id,
            ':data'          => $data,
            ':last_activity' => time(),
        ]);
    }

    /**
     * Remove a session row immediately (called on logout or session_regenerate_id(true)).
     */
    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Garbage collection: deletes expired sessions so the `sessions` table
     * does not grow forever. Returns the number of deleted rows.
     */
    public function gc(int $max_lifetime): int|false
    {
        $cutoff = time() - $max_lifetime;
        $stmt   = $this->pdo->prepare('DELETE FROM sessions WHERE last_activity < :cutoff');
        $stmt->execute([':cutoff' => $cutoff]);

        return $stmt->rowCount();
    }
}

/**
 * Start a PHP session stored in MySQL with hardened cookie settings.
 * Only admin pages and setup.php call this — the public index.php and image.php
 * never start a session so they stay fast and cache-friendly.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Detect HTTPS directly or behind an edge reverse proxy (such as Wasmer Edge)
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on');

    $cookie_path = parse_url(BASE_URL, PHP_URL_PATH) ?: '/';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookie_path,
        'domain'   => '',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $handler = new DbSessionHandler(get_pdo());
    session_set_save_handler($handler, true);

    session_start();
}

/**
 * Check whether an admin is currently logged in.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_username']);
}

/**
 * Protect an admin page by redirecting logged-out visitors to the login page.
 */
function require_login(): void
{
    start_secure_session();

    if (!is_logged_in()) {
        header('Location: ' . url('admin/'));
        exit;
    }
}

/**
 * Get the visitor's IP address for rate-limiting failed login attempts.
 */
function get_client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * Clean up login_attempts rows older than 24 hours automatically.
 */
function cleanup_old_login_attempts(PDO $pdo): void
{
    $pdo->exec('DELETE FROM login_attempts WHERE last_attempt_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
}

/**
 * Check if this IP is temporarily locked out due to too many failed logins.
 * Returns remaining lockout seconds (0 if allowed to try).
 */
function check_login_lockout(PDO $pdo, string $ip): int
{
    cleanup_old_login_attempts($pdo);

    $stmt = $pdo->prepare(
        'SELECT attempts, TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS remaining_seconds
         FROM login_attempts
         WHERE ip_address = :ip
         LIMIT 1'
    );
    $stmt->execute([':ip' => $ip]);
    $row = $stmt->fetch();

    if (!$row) {
        return 0;
    }

    $remaining = (int)($row['remaining_seconds'] ?? 0);
    return $remaining > 0 ? $remaining : 0;
}

/**
 * Record a failed login attempt (IP + attempted username) and lock after 5 failures.
 */
function record_failed_login(PDO $pdo, string $ip, string $username): void
{
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip_address = :ip LIMIT 1');
    $stmt->execute([':ip' => $ip]);
    $row = $stmt->fetch();

    $attempts = $row ? ((int)$row['attempts'] + 1) : 1;

    // If a previous lockout already expired, restart the counter at 1.
    if ($row && !empty($row['locked_until']) && strtotime($row['locked_until']) <= time()) {
        $attempts = 1;
    }

    $locked_until = null;
    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $locked_until = date('Y-m-d H:i:s', time() + LOGIN_LOCKOUT_SECONDS);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO login_attempts (ip_address, username, attempts, locked_until)
         VALUES (:ip, :username, :attempts, :locked_until)
         ON DUPLICATE KEY UPDATE
           username = VALUES(username),
           attempts = VALUES(attempts),
           locked_until = VALUES(locked_until)'
    );
    $upsert->execute([
        ':ip'           => $ip,
        ':username'     => substr(trim($username), 0, 50),
        ':attempts'     => $attempts,
        ':locked_until' => $locked_until,
    ]);
}

/**
 * Reset failed login tracking after a successful sign-in.
 */
function clear_login_attempts(PDO $pdo, string $ip): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = :ip');
    $stmt->execute([':ip' => $ip]);
}

/**
 * Attempt to authenticate an admin user.
 *
 * @return array{ok: bool, error?: string}
 */
function attempt_login(PDO $pdo, string $username, string $password): array
{
    $ip        = get_client_ip();
    $remaining = check_login_lockout($pdo, $ip);

    if ($remaining > 0) {
        $minutes = (int)ceil($remaining / 60);
        return [
            'ok'    => false,
            'error' => "Too many failed login attempts. Please wait about {$minutes} minute(s) and try again.",
        ];
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => trim($username)]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        record_failed_login($pdo, $ip, $username);
        return [
            'ok'    => false,
            'error' => 'Invalid username or password.',
        ];
    }

    // Security: Regenerate the session ID on login to prevent session fixation attacks.
    session_regenerate_id(true);

    $_SESSION['admin_id']       = (int)$admin['id'];
    $_SESSION['admin_username'] = $admin['username'];

    clear_login_attempts($pdo, $ip);

    return ['ok' => true];
}
