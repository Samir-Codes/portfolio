<?php
/**
 * admin/dashboard.php
 * -------------------
 * Secure admin panel to edit every section of the public portfolio:
 * General, Hero, About (with Cropper.js circular photo crop), Skills, Projects,
 * Contact & Social Links, and Theme.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

enable_output_compression();

// Security: Redirect logged-out visitors immediately before sending any HTML.
require_login();

$pdo      = get_pdo();
$settings = get_settings($pdo);
$flash    = get_flash();

// Load ordered content without selecting heavy BLOB image `data`
$skills = $pdo->query('SELECT * FROM skills ORDER BY sort_order ASC, id ASC')->fetchAll();
$projects = $pdo->query(
    'SELECT p.*, i.width AS image_width, i.height AS image_height
     FROM projects p
     LEFT JOIN images i ON p.image_id = i.id
     ORDER BY p.sort_order ASC, p.id ASC'
)->fetchAll();
$social_links = $pdo->query('SELECT * FROM social_links ORDER BY sort_order ASC, id ASC')->fetchAll();

// Determine which tab to display initially
$valid_tabs = ['general', 'hero', 'about', 'skills', 'projects', 'contact', 'theme'];
$active_tab = in_array($_GET['tab'] ?? '', $valid_tabs, true) ? $_GET['tab'] : 'general';

$theme_navy       = sanitize_hex_color($settings['theme_navy'] ?? '', '#0F172A');
$theme_soft_white = sanitize_hex_color($settings['theme_soft_white'] ?? '', '#F8FAFC');
$theme_accent     = sanitize_hex_color($settings['theme_accent'] ?? '', '#14B8A6');

// Fetch profile image metadata (id, width, height — never BLOB `data`)
$profile_id   = (int)($settings['profile_image_id'] ?? 0);
$profile_meta = $profile_id > 0 ? get_image_meta($pdo, $profile_id) : null;
$profile_img  = build_image_attrs(
    $profile_meta ? (int)$profile_meta['id'] : null,
    $profile_meta ? (int)$profile_meta['width'] : null,
    $profile_meta ? (int)$profile_meta['height'] : null,
    DEFAULT_PROFILE_IMAGE,
    400,
    400
);

$gd_available = extension_loaded('gd');
$setup_exists = is_file(ROOT_PATH . '/setup.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Tell search engines never to index admin pages -->
    <meta name="robots" content="noindex">
    <title>Admin Dashboard | <?= e($settings['logo_text']) ?></title>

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

    <!--
        Cropper.js 1.6.2 (loaded ONLY on the admin dashboard, never on the public page).
        This is the one external JS library added beyond plain JavaScript because building
        a smooth, touch-capable drag/zoom/resize cropper from scratch is long and error-prone.
    -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>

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

    <!--
        Small inline <style> block:
        Rounds Cropper.js's square selection guide into a circle so the preview matches
        the circular profile photo shown on the public portfolio.
    -->
    <style>
        .cropper-view-box,
        .cropper-face {
            border-radius: 50%;
        }
        .cropper-view-box {
            outline: 2px solid rgba(255, 255, 255, 0.85);
            outline-offset: -1px;
        }
    </style>
</head>
<body class="min-h-screen bg-softwhite text-navy dark:bg-navy dark:text-softwhite font-sans antialiased transition-colors">

    <!-- ===================================================================== -->
    <!-- ADMIN TOP BAR (Always visible with View Site, Theme Toggle, & Logout) -->
    <!-- ===================================================================== -->
    <header class="sticky top-0 z-40 border-b border-slate-200 dark:border-slate-800 bg-white/90 dark:bg-navy/95 backdrop-blur-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-9 h-9 rounded-lg bg-teal/10 text-teal flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <h1 class="font-heading font-bold text-base sm:text-lg truncate">Portfolio Admin</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 truncate">
                        Signed in as <strong><?= e($_SESSION['admin_username']) ?></strong>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a
                    href="<?= e(url()) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-medium hover:border-teal hover:text-teal transition-colors"
                >
                    <i class="fa-solid fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                    <span class="hidden sm:inline">View Site</span>
                </a>

                <button
                    type="button"
                    data-theme-toggle
                    aria-label="Toggle dark mode"
                    class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 flex items-center justify-center hover:border-teal transition-colors"
                >
                    <i class="fa-solid fa-moon dark:hidden" aria-hidden="true"></i>
                    <i class="fa-solid fa-sun hidden dark:inline" aria-hidden="true"></i>
                </button>

                <!-- Always-visible Logout button (CSRF protected via POST form) -->
                <form method="POST" action="<?= e(url('admin/logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 rounded-lg bg-red-600 text-white text-xs sm:text-sm font-medium hover:bg-red-700 transition-colors"
                    >
                        <i class="fa-solid fa-right-from-bracket text-xs" aria-hidden="true"></i>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Security reminder if setup.php is still on the server -->
        <?php if ($setup_exists): ?>
            <div class="rounded-xl bg-amber-50 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-700 p-4 text-sm text-amber-950 dark:text-amber-200 flex items-start gap-3">
                <i class="fa-solid fa-triangle-exclamation mt-0.5 text-amber-600 dark:text-amber-400" aria-hidden="true"></i>
                <div>
                    <strong>Security Reminder:</strong> <code>setup.php</code> still exists in your portfolio folder.
                    Please delete <code>setup.php</code> now that your admin account is created.
                </div>
            </div>
        <?php endif; ?>

        <!-- Warning if PHP GD extension is missing (images are stored without server resizing) -->
        <?php if (!$gd_available): ?>
            <div class="rounded-xl bg-amber-50 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-700 p-4 text-sm text-amber-950 dark:text-amber-200 flex items-start gap-3">
                <i class="fa-solid fa-image mt-0.5 text-amber-600 dark:text-amber-400" aria-hidden="true"></i>
                <div>
                    <strong>Image Resizing Notice:</strong> The PHP <code>gd</code> extension is not enabled on this server,
                    so uploaded images are not being resized on the server.
                </div>
            </div>
        <?php endif; ?>

        <!-- Flash Success / Error Banner -->
        <?php if ($flash): ?>
            <?php
                $is_ok = $flash['type'] === 'success';
                $banner_cls = $is_ok
                    ? 'bg-emerald-50 dark:bg-emerald-900/30 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200'
                    : 'bg-red-50 dark:bg-red-900/30 border-red-200 dark:border-red-800 text-red-800 dark:text-red-200';
            ?>
            <div class="rounded-xl border p-4 text-sm font-medium flex items-center gap-2.5 <?= $banner_cls ?>" role="status">
                <i class="fa-solid <?= $is_ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i>
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <!-- ================================================================= -->
        <!-- TAB NAVIGATION                                                    -->
        <!-- ================================================================= -->
        <nav aria-label="Editor sections" class="flex flex-wrap gap-2 border-b border-slate-200 dark:border-slate-800 pb-4">
            <?php
                $tabs = [
                    'general'  => ['label' => 'General',  'icon' => 'fa-solid fa-gear'],
                    'hero'     => ['label' => 'Hero',     'icon' => 'fa-solid fa-bolt'],
                    'about'    => ['label' => 'About',    'icon' => 'fa-solid fa-user'],
                    'skills'   => ['label' => 'Skills',   'icon' => 'fa-solid fa-code'],
                    'projects' => ['label' => 'Projects', 'icon' => 'fa-solid fa-folder-open'],
                    'contact'  => ['label' => 'Contact',  'icon' => 'fa-solid fa-address-book'],
                    'theme'    => ['label' => 'Theme',    'icon' => 'fa-solid fa-palette'],
                ];
            ?>
            <?php foreach ($tabs as $key => $info): ?>
                <?php $is_active = ($active_tab === $key); ?>
                <button
                    type="button"
                    data-tab-btn="<?= e($key) ?>"
                    aria-selected="<?= $is_active ? 'true' : 'false' ?>"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border transition-colors <?= $is_active ? 'bg-teal text-white border-teal' : 'bg-white dark:bg-slate-800/70 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-teal' ?>"
                >
                    <i class="<?= e($info['icon']) ?> text-xs" aria-hidden="true"></i>
                    <span><?= e($info['label']) ?></span>
                </button>
            <?php endforeach; ?>
        </nav>

        <!-- ================================================================= -->
        <!-- TAB 1: GENERAL                                                    -->
        <!-- ================================================================= -->
        <section data-tab-panel="general" class="<?= $active_tab === 'general' ? '' : 'hidden' ?> rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-sm">
            <h2 class="font-heading font-bold text-xl mb-1">General Settings</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400 mb-6">Edit your navbar logo text, SEO title/description, and footer copyright.</p>

            <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="space-y-5 max-w-2xl">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_general">
                <input type="hidden" name="tab" value="general">

                <div>
                    <label for="logo_text" class="block text-sm font-medium mb-1.5">Logo Text / Navbar Name</label>
                    <input type="text" id="logo_text" name="logo_text" required value="<?= e($settings['logo_text']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                </div>

                <div>
                    <label for="site_title" class="block text-sm font-medium mb-1.5">Browser Page Title (&lt;title&gt;)</label>
                    <input type="text" id="site_title" name="site_title" required value="<?= e($settings['site_title']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                </div>

                <div>
                    <label for="meta_description" class="block text-sm font-medium mb-1.5">SEO Meta Description</label>
                    <textarea id="meta_description" name="meta_description" rows="3" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal"><?= e($settings['meta_description']) ?></textarea>
                </div>

                <div>
                    <label for="footer_copyright" class="block text-sm font-medium mb-1.5">Footer Copyright Text</label>
                    <input type="text" id="footer_copyright" name="footer_copyright" value="<?= e($settings['footer_copyright']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                </div>

                <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                    Save General Settings
                </button>
            </form>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 2: HERO (Intro Text + Circular Profile Photo + Cropper Modal) -->
        <!-- ================================================================= -->
        <section data-tab-panel="hero" class="<?= $active_tab === 'hero' ? '' : 'hidden' ?> rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-sm space-y-6">
            <div>
                <h2 class="font-heading font-bold text-xl mb-1">Hero Section</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400">Edit your headline, role, tagline, action buttons, and circular profile photo.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-8 items-start">
                <!-- Circular Photo Preview + Add/Change & Remove Actions -->
                <div class="md:col-span-4 space-y-3 flex flex-col items-center text-center">
                    <div class="w-48 h-48 rounded-full overflow-hidden border-2 border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 shadow-sm">
                        <img
                            id="profile-preview-img"
                            src="<?= e($profile_img['src']) ?>"
                            width="<?= (int)$profile_img['width'] ?>"
                            height="<?= (int)$profile_img['height'] ?>"
                            alt="<?= e($settings['profile_image_alt']) ?>"
                            decoding="async"
                            class="w-full h-full rounded-full object-cover"
                        >
                    </div>

                    <!--
                        Associated with #hero-save-form via the HTML5 form="..." attribute so the
                        button sits directly under the circle while still submitting with the
                        Hero form when you click "Save Hero Section".
                    -->
                    <div class="w-full flex flex-col items-center gap-2">
                        <button
                            type="button"
                            id="profile-photo-btn"
                            class="hidden inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm font-medium hover:border-teal hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                        >
                            <i class="fa-solid fa-camera text-teal" aria-hidden="true"></i>
                            <span><?= $profile_img['is_custom'] ? 'Change photo' : 'Add photo' ?></span>
                        </button>

                        <input
                            type="file"
                            id="profile_image"
                            name="profile_image"
                            form="hero-save-form"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            class="block w-full max-w-xs text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-teal/10 file:text-teal hover:file:bg-teal/20"
                        >

                        <p id="profile-photo-status" class="hidden text-xs font-medium text-teal" role="status"></p>
                        <p id="profile-photo-error" class="hidden text-xs font-medium text-red-600 dark:text-red-400" role="alert"></p>
                    </div>

                    <?php if ($profile_img['is_custom']): ?>
                        <form method="POST" action="<?= e(url('admin/save.php')) ?>" data-confirm="Remove your uploaded profile photo and revert to the placeholder?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="remove_profile_image">
                            <input type="hidden" name="tab" value="hero">
                            <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-red-600 text-white text-xs font-medium hover:bg-red-700 transition-colors">
                                <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                <span>Remove Photo</span>
                            </button>
                        </form>
                    <?php else: ?>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Currently showing the default placeholder image.</p>
                    <?php endif; ?>
                </div>

                <!-- Edit Hero Text Form -->
                <form id="hero-save-form" method="POST" action="<?= e(url('admin/save.php')) ?>" enctype="multipart/form-data" class="md:col-span-8 space-y-5">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_hero">
                    <input type="hidden" name="tab" value="hero">

                    <div>
                        <label for="hero_name" class="block text-sm font-medium mb-1.5">Display Name</label>
                        <input type="text" id="hero_name" name="hero_name" required value="<?= e($settings['hero_name']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div>
                        <label for="hero_role" class="block text-sm font-medium mb-1.5">Role / Title</label>
                        <input type="text" id="hero_role" name="hero_role" required value="<?= e($settings['hero_role']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div>
                        <label for="hero_tagline" class="block text-sm font-medium mb-1.5">Tagline</label>
                        <textarea id="hero_tagline" name="hero_tagline" rows="2" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal"><?= e($settings['hero_tagline']) ?></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="hero_btn1_text" class="block text-sm font-medium mb-1.5">Primary Button Text</label>
                            <input type="text" id="hero_btn1_text" name="hero_btn1_text" value="<?= e($settings['hero_btn1_text']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                        <div>
                            <label for="hero_btn1_link" class="block text-sm font-medium mb-1.5">Primary Button Link</label>
                            <input type="text" id="hero_btn1_link" name="hero_btn1_link" value="<?= e($settings['hero_btn1_link']) ?>" placeholder="#projects or https://..." class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="hero_btn2_text" class="block text-sm font-medium mb-1.5">Secondary Button Text</label>
                            <input type="text" id="hero_btn2_text" name="hero_btn2_text" value="<?= e($settings['hero_btn2_text']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                        <div>
                            <label for="hero_btn2_link" class="block text-sm font-medium mb-1.5">Secondary Button Link</label>
                            <input type="text" id="hero_btn2_link" name="hero_btn2_link" value="<?= e($settings['hero_btn2_link']) ?>" placeholder="#contact or https://..." class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                    </div>

                    <div>
                        <label for="profile_image_alt" class="block text-sm font-medium mb-1.5">Profile Photo Alt Text (Accessibility)</label>
                        <input type="text" id="profile_image_alt" name="profile_image_alt" value="<?= e($settings['profile_image_alt']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                        Save Hero Section
                    </button>
                </form>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 3: ABOUT                                                      -->
        <!-- ================================================================= -->
        <section data-tab-panel="about" class="<?= $active_tab === 'about' ? '' : 'hidden' ?> rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-sm">
            <h2 class="font-heading font-bold text-xl mb-1">About Section</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400 mb-6">Update your short bio displayed on the public portfolio.</p>

            <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="space-y-5 max-w-2xl">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_about">
                <input type="hidden" name="tab" value="about">

                <div>
                    <label for="about_bio" class="block text-sm font-medium mb-1.5">Short Bio</label>
                    <textarea id="about_bio" name="about_bio" rows="6" required class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal"><?= e($settings['about_bio']) ?></textarea>
                </div>

                <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                    Save About Section
                </button>
            </form>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 4: SKILLS (Add, Edit, Reorder, Delete + Live Icon Preview)    -->
        <!-- ================================================================= -->
        <section data-tab-panel="skills" class="<?= $active_tab === 'skills' ? '' : 'hidden' ?> space-y-6">
            <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                <h2 class="font-heading font-bold text-xl mb-1">Add New Skill</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mb-4">
                    Use any <a href="https://fontawesome.com/search?o=r&m=free" target="_blank" rel="noopener noreferrer" class="text-teal underline">Font Awesome free icon</a> class (e.g., <code>fa-brands fa-php</code> or <code>fa-solid fa-database</code>).
                </p>

                <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_skill">
                    <input type="hidden" name="tab" value="skills">

                    <div class="sm:col-span-4">
                        <label for="new-skill-name" class="block text-sm font-medium mb-1.5">Skill Name</label>
                        <input type="text" id="new-skill-name" name="name" required placeholder="e.g., Git" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div class="sm:col-span-6">
                        <label for="new-skill-icon" class="block text-sm font-medium mb-1.5">Font Awesome Icon Class</label>
                        <div class="flex items-center gap-2.5">
                            <input
                                type="text"
                                id="new-skill-icon"
                                name="icon_class"
                                value="fa-solid fa-code"
                                data-icon-input
                                data-icon-preview-target="#preview-new-skill"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal"
                            >
                            <div class="w-11 h-11 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-xl shrink-0" title="Live icon preview">
                                <i id="preview-new-skill" class="fa-solid fa-code" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                            Add Skill
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 shadow-sm space-y-4">
                <h3 class="font-heading font-bold text-lg">Current Skills</h3>

                <?php if (empty($skills)): ?>
                    <p class="text-sm text-slate-500">No skills added yet.</p>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($skills as $idx => $skill): ?>
                            <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-softwhite/60 dark:bg-slate-900/40 flex flex-col lg:flex-row lg:items-center gap-3">
                                <div class="flex items-center gap-1 shrink-0">
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_skill">
                                        <input type="hidden" name="tab" value="skills">
                                        <input type="hidden" name="id" value="<?= (int)$skill['id'] ?>">
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" <?= $idx === 0 ? 'disabled' : '' ?> aria-label="Move skill up" class="w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 flex items-center justify-center text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_skill">
                                        <input type="hidden" name="tab" value="skills">
                                        <input type="hidden" name="id" value="<?= (int)$skill['id'] ?>">
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" <?= $idx === count($skills) - 1 ? 'disabled' : '' ?> aria-label="Move skill down" class="w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 flex items-center justify-center text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>

                                <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="flex-1 grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_skill">
                                    <input type="hidden" name="tab" value="skills">
                                    <input type="hidden" name="id" value="<?= (int)$skill['id'] ?>">

                                    <div class="sm:col-span-4">
                                        <label class="sr-only" for="skill-name-<?= (int)$skill['id'] ?>">Skill Name</label>
                                        <input type="text" id="skill-name-<?= (int)$skill['id'] ?>" name="name" required value="<?= e($skill['name']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                    </div>

                                    <div class="sm:col-span-6 flex items-center gap-2">
                                        <label class="sr-only" for="skill-icon-<?= (int)$skill['id'] ?>">Icon Class</label>
                                        <input
                                            type="text"
                                            id="skill-icon-<?= (int)$skill['id'] ?>"
                                            name="icon_class"
                                            value="<?= e($skill['icon_class']) ?>"
                                            data-icon-input
                                            data-icon-preview-target="#preview-skill-<?= (int)$skill['id'] ?>"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-teal"
                                        >
                                        <div class="w-9 h-9 rounded-lg bg-teal/10 text-teal flex items-center justify-center text-lg shrink-0" title="Live icon preview">
                                            <i id="preview-skill-<?= (int)$skill['id'] ?>" class="<?= e($skill['icon_class']) ?>" aria-hidden="true"></i>
                                        </div>
                                    </div>

                                    <div class="sm:col-span-2">
                                        <button type="submit" class="w-full px-3 py-2 rounded-lg bg-teal text-white text-xs font-medium hover:opacity-90">
                                            Save
                                        </button>
                                    </div>
                                </form>

                                <form method="POST" action="<?= e(url('admin/save.php')) ?>" data-confirm="Delete skill '<?= e($skill['name']) ?>'?" class="shrink-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_skill">
                                    <input type="hidden" name="tab" value="skills">
                                    <input type="hidden" name="id" value="<?= (int)$skill['id'] ?>">
                                    <button type="submit" class="px-3 py-2 rounded-lg bg-red-600 text-white text-xs font-medium hover:bg-red-700">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 5: PROJECTS (Add, Edit, Upload/Remove Image, Reorder, Delete) -->
        <!-- ================================================================= -->
        <section data-tab-panel="projects" class="<?= $active_tab === 'projects' ? '' : 'hidden' ?> space-y-6">
            <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                <h2 class="font-heading font-bold text-xl mb-1">Add New Project</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mb-5">Add a new project card to your portfolio (images are resized cleanly inside 800x450 without cropping).</p>

                <form method="POST" action="<?= e(url('admin/save.php')) ?>" enctype="multipart/form-data" class="space-y-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_project">
                    <input type="hidden" name="tab" value="projects">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="new-proj-title" class="block text-sm font-medium mb-1.5">Project Title</label>
                            <input type="text" id="new-proj-title" name="title" required placeholder="e.g., Library Management System" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                        <div>
                            <label for="new-proj-github" class="block text-sm font-medium mb-1.5">GitHub Link</label>
                            <input type="url" id="new-proj-github" name="github_url" placeholder="https://github.com/Samir-Codes/..." class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                    </div>

                    <div>
                        <label for="new-proj-desc" class="block text-sm font-medium mb-1.5">Description</label>
                        <textarea id="new-proj-desc" name="description" rows="3" required placeholder="Briefly explain what the project does..." class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal"></textarea>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label for="new-proj-tags" class="block text-sm font-medium mb-1.5">Tech Tags (comma-separated)</label>
                            <input type="text" id="new-proj-tags" name="tech_tags" placeholder="PHP, MySQL, HTML, CSS, JavaScript" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                        <div>
                            <label for="new-proj-alt" class="block text-sm font-medium mb-1.5">Image Alt Text</label>
                            <input type="text" id="new-proj-alt" name="image_alt" placeholder="Screenshot description" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                        </div>
                        <div>
                            <label for="new-proj-img" class="block text-sm font-medium mb-1.5">Project Image (optional, max 2 MB)</label>
                            <input type="file" id="new-proj-img" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-teal/10 file:text-teal">
                        </div>
                    </div>

                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                        Add Project
                    </button>
                </form>
            </div>

            <div class="space-y-4">
                <h3 class="font-heading font-bold text-lg">Current Projects</h3>

                <?php if (empty($projects)): ?>
                    <p class="text-sm text-slate-500">No projects added yet.</p>
                <?php else: ?>
                    <?php foreach ($projects as $idx => $proj): ?>
                        <?php
                            $proj_img = build_image_attrs(
                                $proj['image_id'] ? (int)$proj['image_id'] : null,
                                $proj['image_width'] ? (int)$proj['image_width'] : null,
                                $proj['image_height'] ? (int)$proj['image_height'] : null,
                                DEFAULT_PROJECT_IMAGE,
                                800,
                                480
                            );
                        ?>
                        <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 shadow-sm space-y-5">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-700 pb-4">
                                <div class="flex items-center gap-3">
                                    <span class="px-2.5 py-1 rounded-lg bg-teal/10 text-teal text-xs font-semibold">
                                        #<?= $idx + 1 ?>
                                    </span>
                                    <h4 class="font-heading font-bold text-lg"><?= e($proj['title']) ?></h4>
                                </div>

                                <div class="flex items-center gap-2">
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_project">
                                        <input type="hidden" name="tab" value="projects">
                                        <input type="hidden" name="id" value="<?= (int)$proj['id'] ?>">
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" <?= $idx === 0 ? 'disabled' : '' ?> aria-label="Move project up" class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_project">
                                        <input type="hidden" name="tab" value="projects">
                                        <input type="hidden" name="id" value="<?= (int)$proj['id'] ?>">
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" <?= $idx === count($projects) - 1 ? 'disabled' : '' ?> aria-label="Move project down" class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>" data-confirm="Delete project '<?= e($proj['title']) ?>'?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_project">
                                        <input type="hidden" name="tab" value="projects">
                                        <input type="hidden" name="id" value="<?= (int)$proj['id'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-medium hover:bg-red-700">
                                            Delete Project
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
                                <!-- Image Preview (aspect-video + object-contain) + Remove Image -->
                                <div class="md:col-span-4 space-y-3">
                                    <div class="aspect-video rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 flex items-center justify-center">
                                        <img
                                            src="<?= e($proj_img['src']) ?>"
                                            width="<?= (int)$proj_img['width'] ?>"
                                            height="<?= (int)$proj_img['height'] ?>"
                                            alt="<?= e($proj['image_alt']) ?>"
                                            loading="lazy"
                                            decoding="async"
                                            class="w-full h-full object-contain"
                                        >
                                    </div>
                                    <?php if ($proj_img['is_custom']): ?>
                                        <form method="POST" action="<?= e(url('admin/save.php')) ?>" data-confirm="Remove the uploaded image for '<?= e($proj['title']) ?>'?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove_project_image">
                                            <input type="hidden" name="tab" value="projects">
                                            <input type="hidden" name="id" value="<?= (int)$proj['id'] ?>">
                                            <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-200 dark:bg-slate-700 text-xs font-medium hover:bg-red-600 hover:text-white transition-colors">
                                                <i class="fa-solid fa-image" aria-hidden="true"></i>
                                                <span>Remove Image</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">Using default project placeholder.</p>
                                    <?php endif; ?>
                                </div>

                                <!-- Edit Project Details Form -->
                                <form method="POST" action="<?= e(url('admin/save.php')) ?>" enctype="multipart/form-data" class="md:col-span-8 space-y-4">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_project">
                                    <input type="hidden" name="tab" value="projects">
                                    <input type="hidden" name="id" value="<?= (int)$proj['id'] ?>">

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-xs font-medium mb-1">Title</label>
                                            <input type="text" name="title" required value="<?= e($proj['title']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium mb-1">GitHub Link</label>
                                            <input type="url" name="github_url" value="<?= e($proj['github_url']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-medium mb-1">Description</label>
                                        <textarea name="description" rows="3" required class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal"><?= e($proj['description']) ?></textarea>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-xs font-medium mb-1">Tech Tags (comma-separated)</label>
                                            <input type="text" name="tech_tags" value="<?= e($proj['tech_tags']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium mb-1">Image Alt Text</label>
                                            <input type="text" name="image_alt" value="<?= e($proj['image_alt']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-medium mb-1">Upload / Replace Image (JPG, PNG, WebP — max 2 MB)</label>
                                        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-teal/10 file:text-teal">
                                    </div>

                                    <button type="submit" class="px-5 py-2 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                                        Save Project
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 6: CONTACT & EXTRA SOCIAL LINKS                               -->
        <!-- ================================================================= -->
        <section data-tab-panel="contact" class="<?= $active_tab === 'contact' ? '' : 'hidden' ?> space-y-6">
            <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-sm">
                <h2 class="font-heading font-bold text-xl mb-1">Primary Contact Details</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mb-5">Phone, email (also used by the contact form), and GitHub profile.</p>

                <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="space-y-4 max-w-2xl">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_contact">
                    <input type="hidden" name="tab" value="contact">

                    <div>
                        <label for="contact_phone" class="block text-sm font-medium mb-1.5">Phone Number</label>
                        <input type="text" id="contact_phone" name="contact_phone" value="<?= e($settings['contact_phone']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div>
                        <label for="contact_email" class="block text-sm font-medium mb-1.5">Email Address</label>
                        <input type="email" id="contact_email" name="contact_email" value="<?= e($settings['contact_email']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div>
                        <label for="contact_github" class="block text-sm font-medium mb-1.5">GitHub URL</label>
                        <input type="url" id="contact_github" name="contact_github" value="<?= e($settings['contact_github']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                        Save Contact Details
                    </button>
                </form>
            </div>

            <div class="rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 shadow-sm space-y-5">
                <div>
                    <h3 class="font-heading font-bold text-lg mb-1">Additional Social Links</h3>
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        Add LinkedIn, Facebook, or other links anytime (e.g., icon <code>fa-brands fa-linkedin</code>).
                    </p>
                </div>

                <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_social">
                    <input type="hidden" name="tab" value="contact">

                    <div class="md:col-span-3">
                        <label for="new-social-platform" class="block text-sm font-medium mb-1.5">Platform</label>
                        <input type="text" id="new-social-platform" name="platform" required placeholder="e.g., LinkedIn" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div class="md:col-span-4">
                        <label for="new-social-icon" class="block text-sm font-medium mb-1.5">Icon Class</label>
                        <div class="flex items-center gap-2">
                            <input
                                type="text"
                                id="new-social-icon"
                                name="icon_class"
                                value="fa-brands fa-linkedin"
                                data-icon-input
                                data-icon-preview-target="#preview-new-social"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal"
                            >
                            <div class="w-10 h-10 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-lg shrink-0">
                                <i id="preview-new-social" class="fa-brands fa-linkedin" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>

                    <div class="md:col-span-3">
                        <label for="new-social-url" class="block text-sm font-medium mb-1.5">Profile URL</label>
                        <input type="url" id="new-social-url" name="url" required placeholder="https://linkedin.com/in/..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                    </div>

                    <div class="md:col-span-2">
                        <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                            Add Link
                        </button>
                    </div>
                </form>

                <?php if (empty($social_links)): ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400">No extra social links added yet.</p>
                <?php else: ?>
                    <div class="space-y-3 pt-2">
                        <?php foreach ($social_links as $idx => $social): ?>
                            <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-softwhite/60 dark:bg-slate-900/40 flex flex-col lg:flex-row lg:items-center gap-3">
                                <div class="flex items-center gap-1 shrink-0">
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_social">
                                        <input type="hidden" name="tab" value="contact">
                                        <input type="hidden" name="id" value="<?= (int)$social['id'] ?>">
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" <?= $idx === 0 ? 'disabled' : '' ?> aria-label="Move link up" class="w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 flex items-center justify-center text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= e(url('admin/save.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reorder_social">
                                        <input type="hidden" name="tab" value="contact">
                                        <input type="hidden" name="id" value="<?= (int)$social['id'] ?>">
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" <?= $idx === count($social_links) - 1 ? 'disabled' : '' ?> aria-label="Move link down" class="w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 flex items-center justify-center text-xs disabled:opacity-30 hover:border-teal">
                                            <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>

                                <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="flex-1 grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_social">
                                    <input type="hidden" name="tab" value="contact">
                                    <input type="hidden" name="id" value="<?= (int)$social['id'] ?>">

                                    <div class="sm:col-span-3">
                                        <input type="text" name="platform" required value="<?= e($social['platform']) ?>" aria-label="Platform" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                    </div>

                                    <div class="sm:col-span-4 flex items-center gap-2">
                                        <input
                                            type="text"
                                            name="icon_class"
                                            value="<?= e($social['icon_class']) ?>"
                                            aria-label="Icon class"
                                            data-icon-input
                                            data-icon-preview-target="#preview-social-<?= (int)$social['id'] ?>"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-teal"
                                        >
                                        <div class="w-9 h-9 rounded-lg bg-teal/10 text-teal flex items-center justify-center text-lg shrink-0">
                                            <i id="preview-social-<?= (int)$social['id'] ?>" class="<?= e($social['icon_class']) ?>" aria-hidden="true"></i>
                                        </div>
                                    </div>

                                    <div class="sm:col-span-3">
                                        <input type="url" name="url" required value="<?= e($social['url']) ?>" aria-label="URL" class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-teal">
                                    </div>

                                    <div class="sm:col-span-2">
                                        <button type="submit" class="w-full px-3 py-2 rounded-lg bg-teal text-white text-xs font-medium hover:opacity-90">
                                            Save
                                        </button>
                                    </div>
                                </form>

                                <form method="POST" action="<?= e(url('admin/save.php')) ?>" data-confirm="Delete social link '<?= e($social['platform']) ?>'?" class="shrink-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_social">
                                    <input type="hidden" name="tab" value="contact">
                                    <input type="hidden" name="id" value="<?= (int)$social['id'] ?>">
                                    <button type="submit" class="px-3 py-2 rounded-lg bg-red-600 text-white text-xs font-medium hover:bg-red-700">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- TAB 7: THEME COLORS                                               -->
        <!-- ================================================================= -->
        <section data-tab-panel="theme" class="<?= $active_tab === 'theme' ? '' : 'hidden' ?> rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-sm">
            <h2 class="font-heading font-bold text-xl mb-1">Theme Colors</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400 mb-6">
                Customize the three core colors used by the Tailwind config across the site.
            </p>

            <form method="POST" action="<?= e(url('admin/save.php')) ?>" class="space-y-6 max-w-xl">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_theme">
                <input type="hidden" name="tab" value="theme">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-softwhite/60 dark:bg-slate-900/40">
                        <label for="theme_accent" class="block text-sm font-medium mb-2">Accent Color</label>
                        <div class="flex items-center gap-3">
                            <input type="color" id="theme_accent" name="theme_accent" value="<?= e($theme_accent) ?>" data-color-picker data-default-color="#14B8A6" class="w-12 h-10 rounded cursor-pointer border-0 bg-transparent">
                            <span class="text-xs font-mono uppercase text-slate-600 dark:text-slate-300" data-color-hex><?= e($theme_accent) ?></span>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-softwhite/60 dark:bg-slate-900/40">
                        <label for="theme_navy" class="block text-sm font-medium mb-2">Navy (Dark/Text)</label>
                        <div class="flex items-center gap-3">
                            <input type="color" id="theme_navy" name="theme_navy" value="<?= e($theme_navy) ?>" data-color-picker data-default-color="#0F172A" class="w-12 h-10 rounded cursor-pointer border-0 bg-transparent">
                            <span class="text-xs font-mono uppercase text-slate-600 dark:text-slate-300" data-color-hex><?= e($theme_navy) ?></span>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-softwhite/60 dark:bg-slate-900/40">
                        <label for="theme_soft_white" class="block text-sm font-medium mb-2">Soft White (Light BG)</label>
                        <div class="flex items-center gap-3">
                            <input type="color" id="theme_soft_white" name="theme_soft_white" value="<?= e($theme_soft_white) ?>" data-color-picker data-default-color="#F8FAFC" class="w-12 h-10 rounded cursor-pointer border-0 bg-transparent">
                            <span class="text-xs font-mono uppercase text-slate-600 dark:text-slate-300" data-color-hex><?= e($theme_soft_white) ?></span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-teal text-white font-medium text-sm hover:opacity-90 transition-opacity">
                        Save Theme Colors
                    </button>

                    <button type="button" id="reset-theme-colors" class="px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-medium hover:border-teal transition-colors">
                        Reset to Defaults
                    </button>
                </div>
            </form>
        </section>

    </main>

    <!-- ===================================================================== -->
    <!-- PROFILE PHOTO "ADJUST AND CROP" MODAL (Browser-side via Cropper.js)   -->
    <!-- ===================================================================== -->
    <div
        id="crop-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="crop-modal-title"
        tabindex="-1"
        class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm"
    >
        <div id="crop-modal-panel" class="w-full max-w-lg rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden">
            <!-- Modal Header -->
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                <h2 id="crop-modal-title" class="font-heading font-bold text-lg text-navy dark:text-softwhite">
                    Adjust and crop
                </h2>
                <button
                    type="button"
                    id="crop-close-x"
                    aria-label="Cancel cropping"
                    class="w-8 h-8 rounded-lg text-slate-500 hover:text-navy dark:text-slate-400 dark:hover:text-softwhite flex items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Cropper Canvas Area -->
            <div class="p-5 space-y-4">
                <div class="relative w-full h-72 sm:h-80 bg-slate-900 rounded-xl overflow-hidden">
                    <img id="crop-target-image" src="" alt="Selected profile photo to adjust and crop" class="block max-w-full">
                </div>

                <!-- Zoom Controls (-, Slider, +) -->
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        id="crop-zoom-out"
                        aria-label="Zoom out"
                        class="w-9 h-9 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900 text-navy dark:text-softwhite flex items-center justify-center hover:border-teal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                    >
                        <i class="fa-solid fa-minus text-xs" aria-hidden="true"></i>
                    </button>

                    <input
                        type="range"
                        id="crop-zoom-slider"
                        min="0"
                        max="100"
                        value="0"
                        aria-label="Zoom level"
                        class="flex-1 accent-teal cursor-pointer"
                    >

                    <button
                        type="button"
                        id="crop-zoom-in"
                        aria-label="Zoom in"
                        class="w-9 h-9 rounded-lg border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900 text-navy dark:text-softwhite flex items-center justify-center hover:border-teal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                    >
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 text-center">
                    Drag to position, pinch or scroll to zoom, or drag the circle edges to resize.
                </p>
            </div>

            <!-- Modal Footer Buttons -->
            <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-3 bg-slate-50 dark:bg-slate-900/40">
                <button
                    type="button"
                    id="crop-cancel-btn"
                    class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-medium text-navy dark:text-softwhite hover:border-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    id="crop-done-btn"
                    class="px-5 py-2 rounded-xl bg-teal text-white text-sm font-medium hover:opacity-90 transition-opacity focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    Done
                </button>
            </div>
        </div>
    </div>

    <script src="<?= e(url('js/admin.js')) ?>" defer></script>
</body>
</html>
