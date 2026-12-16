<?php
/**
 * admin/logout.php
 * ----------------
 * Logs the admin out safely by clearing session data, expiring the session cookie,
 * and destroying the MySQL-backed session row.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

start_secure_session();

// Only process logout on POST with a valid CSRF token so external links cannot force-log-out the admin.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

header('Location: ' . url('admin/'));
exit;
