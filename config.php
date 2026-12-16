<?php
/**
 * config.php
 * ----------
 * Central configuration file for the portfolio website.
 * Reads database credentials and BASE_URL from environment variables first
 * (for live hosts like Wasmer), falling back to local XAMPP/Laragon defaults.
 */

// Prevent direct access to this file in the browser if someone tries to open config.php directly.
if (basename($_SERVER['PHP_SELF'] ?? '') === 'config.php') {
    http_response_code(403);
    exit('Direct access is not allowed.');
}

/**
 * Helper to read an environment variable with a fallback default.
 * Checks getenv(), $_ENV, and $_SERVER so it works across different PHP hosts.
 */
function env_value(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    if (!empty($_ENV[$key])) {
        return (string)$_ENV[$key];
    }
    if (!empty($_SERVER[$key])) {
        return (string)$_SERVER[$key];
    }
    return $default;
}

// -----------------------------------------------------------------------------
// 1. Database Connection Settings (Env vars first, XAMPP/Laragon fallbacks)
// -----------------------------------------------------------------------------
define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_PORT', env_value('DB_PORT', '3306'));
define('DB_NAME', env_value('DB_NAME', 'portfolio_db'));
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

// -----------------------------------------------------------------------------
// 2. Application Root & Auto-Detected BASE_URL
// -----------------------------------------------------------------------------
define('ROOT_PATH', __DIR__);

/**
 * Detect the web base URL (e.g., '/portfolio/' locally or '/' at domain root).
 * Can be overridden with the BASE_URL environment variable on any host.
 */
function detect_base_url(): string
{
    $override = env_value('BASE_URL', '');
    if ($override !== '') {
        $trimmed = rtrim($override, '/') . '/';
        return str_starts_with($trimmed, 'http') ? $trimmed : '/' . ltrim($trimmed, '/');
    }

    $doc_root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $app_root = realpath(ROOT_PATH);

    if ($doc_root && $app_root) {
        $doc_norm = rtrim(str_replace('\\', '/', $doc_root), '/');
        $app_norm = rtrim(str_replace('\\', '/', $app_root), '/');

        if (stripos($app_norm, $doc_norm) === 0) {
            $relative = substr($app_norm, strlen($doc_norm));
            $relative = '/' . trim($relative, '/');
            return $relative === '/' ? '/' : $relative . '/';
        }
    }

    // Fallback: strip '/admin' if running inside /admin/ when DOCUMENT_ROOT is unavailable
    $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $script_dir = preg_replace('#/admin$#', '', rtrim($script_dir, '/'));
    return ($script_dir === '' ? '' : $script_dir) . '/';
}

define('BASE_URL', detect_base_url());

/**
 * Build a full path relative to the site root (works at /portfolio/ or /).
 */
function url(string $path = ''): string
{
    return BASE_URL . ltrim($path, '/');
}

// Static placeholder images (stored in assets/, never in a user-uploads folder)
define('DEFAULT_PROFILE_IMAGE', 'assets/placeholder-profile.svg');
define('DEFAULT_PROJECT_IMAGE', 'assets/placeholder-project.svg');

// Maximum uploaded image file size accepted by the server: 2 MB
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);

// -----------------------------------------------------------------------------
// 3. Security Settings
// -----------------------------------------------------------------------------
// Brute-force login protection: lock out after 5 failed attempts for 10 minutes
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 10 * 60);

// Session lifetime in seconds (2 hours)
define('SESSION_LIFETIME', 7200);
