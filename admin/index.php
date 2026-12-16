<?php
/**
 * admin/index.php
 * ---------------
 * Admin Login Page (reachable at /admin).
 * - If already logged in, redirects straight to admin/dashboard.php.
 * - Includes <meta name="robots" content="noindex">.
 * - Uses BASE_URL / url() so links work at /portfolio/ or domain root /.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

enable_output_compression();
start_secure_session();

// Already logged in? Send straight to the dashboard.
if (is_logged_in()) {
    header('Location: ' . url('admin/dashboard.php'));
    exit;
}

$pdo      = get_pdo();
$settings = get_settings($pdo);
$error    = '';

// Check if there are zero admin accounts yet so we can guide the user to setup.php
$admin_count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            $result = attempt_login($pdo, $username, $password);
            if ($result['ok']) {
                header('Location: ' . url('admin/dashboard.php'));
                exit;
            }
            $error = $result['error'] ?? 'Login failed.';
        }
    }
}

$theme_navy       = sanitize_hex_color($settings['theme_navy'] ?? '', '#0F172A');
$theme_soft_white = sanitize_hex_color($settings['theme_soft_white'] ?? '', '#F8FAFC');
$theme_accent     = sanitize_hex_color($settings['theme_accent'] ?? '', '#14B8A6');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Tell search engines never to index admin pages -->
    <meta name="robots" content="noindex">
    <title>Admin Login | <?= e($settings['logo_text']) ?></title>

    <script>
        (function () {
            if (localStorage.getItem('portfolio_theme') === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        navy: '<?= e($theme_navy) ?>',
                        softwhite: '<?= e($theme_soft_white) ?>',
                        teal: '<?= e($theme_accent) ?>'
                    },
                    fontFamily: {
                        heading: ['Poppins', 'sans-serif'],
                        sans: ['Inter', 'sans-serif']
                    }
                }
            }
        };
    </script>
</head>
<body class="min-h-screen bg-softwhite text-navy dark:bg-navy dark:text-softwhite font-sans flex flex-col items-center justify-center p-4 transition-colors">

    <div class="w-full max-w-md">
        <!-- Top bar with back link and dark mode toggle -->
        <div class="flex items-center justify-between mb-5">
            <a href="<?= e(url()) ?>" class="inline-flex items-center gap-2 text-sm font-medium text-slate-600 dark:text-slate-300 hover:text-teal transition-colors">
                <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                <span>Back to Portfolio</span>
            </a>

            <button
                type="button"
                data-theme-toggle
                aria-label="Toggle dark mode"
                class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 flex items-center justify-center hover:border-teal transition-colors"
            >
                <i class="fa-solid fa-moon dark:hidden" aria-hidden="true"></i>
                <i class="fa-solid fa-sun hidden dark:inline" aria-hidden="true"></i>
            </button>
        </div>

        <main class="rounded-2xl bg-white dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 shadow-lg p-6 sm:p-8">
            <div class="mb-6">
                <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-xl mb-4">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                </div>
                <h1 class="font-heading font-bold text-2xl text-navy dark:text-softwhite">Admin Login</h1>
                <p class="text-sm text-slate-600 dark:text-slate-300 mt-1">
                    Sign in to edit your portfolio content and theme.
                </p>
            </div>

            <?php if ($admin_count === 0): ?>
                <div class="mb-5 rounded-xl bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-700 p-4 text-sm text-amber-900 dark:text-amber-200">
                    No admin account exists yet. Please run
                    <a href="<?= e(url('setup.php')) ?>" class="font-semibold underline">setup.php</a> once to create your login.
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="mb-5 rounded-xl bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 p-3.5 text-sm text-red-700 dark:text-red-300" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('admin/')) ?>" class="space-y-4">
                <?= csrf_field() ?>

                <div>
                    <label for="username" class="block text-sm font-medium text-navy dark:text-softwhite mb-1.5">
                        Username
                    </label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        required
                        autocomplete="username"
                        value="<?= e($_POST['username'] ?? '') ?>"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-navy dark:text-softwhite focus:outline-none focus:ring-2 focus:ring-teal"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-navy dark:text-softwhite mb-1.5">
                        Password
                    </label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-navy dark:text-softwhite focus:outline-none focus:ring-2 focus:ring-teal"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full px-4 py-3 rounded-xl bg-teal text-white font-semibold hover:opacity-90 transition-opacity focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    Sign In
                </button>
            </form>
        </main>
    </div>

    <script>
        document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const isDark = document.documentElement.classList.toggle('dark');
                localStorage.setItem('portfolio_theme', isDark ? 'dark' : 'light');
            });
        });
    </script>
</body>
</html>
