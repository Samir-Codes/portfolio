<?php
/**
 * setup.php
 * ---------
 * One-time installer script to create your initial admin account.
 * No default username or password is ever hard-coded in the codebase.
 *
 * IMPORTANT: Delete this file from your server immediately after creating your account!
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

enable_output_compression();
start_secure_session();

$pdo = get_pdo();

// Check whether an admin account already exists in the database
$admin_count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();

$error   = '';
$created = false;

if ($admin_count === 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security token mismatch. Please refresh the page and try again.';
    } else {
        $username         = trim((string)($_POST['username'] ?? ''));
        $password         = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_\-]{3,50}$/', $username)) {
            $error = 'Username must be 3–50 characters (letters, numbers, underscores, or hyphens).';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif ($password !== $confirm_password) {
            $error = 'Passwords do not match.';
        } else {
            // Security: Hash the password using PHP's strong one-way password_hash()
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :hash)');
            $stmt->execute([
                ':username' => $username,
                ':hash'     => $hash,
            ]);

            $created     = true;
            $admin_count = 1;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Portfolio Admin Setup</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        navy: '#0F172A',
                        softwhite: '#F8FAFC',
                        teal: '#14B8A6'
                    }
                }
            }
        };
    </script>
</head>
<body class="min-h-screen bg-softwhite text-navy flex items-center justify-center p-4">
    <main class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg p-6 sm:p-8">
        <div class="mb-6">
            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-teal/10 text-teal mb-3">
                One-Time Setup
            </span>
            <h1 class="text-2xl font-bold text-navy">Create Admin Account</h1>
            <p class="text-sm text-slate-600 mt-1">
                Choose your personal username and password to manage your portfolio.
            </p>
        </div>

        <?php if ($created): ?>
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-emerald-900 space-y-3">
                <p class="font-semibold">Admin account created successfully!</p>
                <div class="rounded-lg bg-amber-100 border border-amber-300 p-3 text-amber-950 text-sm">
                    <strong>Security Action Required:</strong> Delete <code>setup.php</code> from your
                    project folder right now so nobody else can access it.
                </div>
                <a
                    href="<?= e(url('admin/')) ?>"
                    class="inline-flex items-center justify-center w-full px-4 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity"
                >
                    Go to Admin Login
                </a>
            </div>

        <?php elseif ($admin_count > 0): ?>
            <div class="rounded-xl bg-amber-50 border border-amber-300 p-4 text-amber-950 space-y-3">
                <p class="font-semibold">Setup is already complete.</p>
                <p class="text-sm">
                    An admin account already exists in the database. For your security, please delete
                    <code>setup.php</code> from your server immediately.
                </p>
                <a
                    href="<?= e(url('admin/')) ?>"
                    class="inline-flex items-center justify-center w-full px-4 py-2.5 rounded-xl bg-navy text-white font-medium text-sm hover:opacity-90 transition-opacity"
                >
                    Go to Admin Login
                </a>
            </div>

        <?php else: ?>
            <?php if ($error !== ''): ?>
                <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-3.5 text-sm text-red-700" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('setup.php')) ?>" class="space-y-4">
                <?= csrf_field() ?>

                <div>
                    <label for="username" class="block text-sm font-medium text-navy mb-1.5">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        required
                        minlength="3"
                        maxlength="50"
                        value="<?= e($_POST['username'] ?? '') ?>"
                        placeholder="e.g., samir_admin"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-navy mb-1.5">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        minlength="8"
                        placeholder="At least 8 characters"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal"
                    >
                </div>

                <div>
                    <label for="confirm_password" class="block text-sm font-medium text-navy mb-1.5">Confirm Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        required
                        minlength="8"
                        placeholder="Repeat your password"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full px-4 py-3 rounded-xl bg-teal text-white font-semibold hover:opacity-90 transition-opacity"
                >
                    Create Admin Account
                </button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>
