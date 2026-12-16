<?php
/**
 * index.php
 * ---------
 * Public one-page portfolio website.
 * - Does NOT start a PHP session (keeps public pages fast and cache-friendly).
 * - Uses one PDO connection and minimal queries (never selects BLOB `data`).
 * - Uses BASE_URL / url() so links work at both /portfolio/ and domain root /.
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

enable_output_compression();

$pdo      = get_pdo();
$settings = get_settings($pdo);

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

// Load ordered lists in 1 query each (projects LEFT JOINs image dimensions without `data`)
$skills = $pdo->query('SELECT id, name, icon_class FROM skills ORDER BY sort_order ASC, id ASC')->fetchAll();
$projects = $pdo->query(
    'SELECT p.id, p.title, p.description, p.tech_tags, p.image_id, p.image_alt, p.github_url,
            i.width AS image_width, i.height AS image_height
     FROM projects p
     LEFT JOIN images i ON p.image_id = i.id
     ORDER BY p.sort_order ASC, p.id ASC'
)->fetchAll();
$social_links = $pdo->query('SELECT id, platform, icon_class, url FROM social_links ORDER BY sort_order ASC, id ASC')->fetchAll();

// Validate theme colors from the database with safe fallbacks
$theme_navy       = sanitize_hex_color($settings['theme_navy'] ?? '', '#0F172A');
$theme_soft_white = sanitize_hex_color($settings['theme_soft_white'] ?? '', '#F8FAFC');
$theme_accent     = sanitize_hex_color($settings['theme_accent'] ?? '', '#14B8A6');

// Safe hero button URLs and contact details
$btn1_link  = sanitize_url($settings['hero_btn1_link'] ?? '#projects', true) ?: '#projects';
$btn2_link  = sanitize_url($settings['hero_btn2_link'] ?? '#contact', true) ?: '#contact';
$github_url = sanitize_url($settings['contact_github'] ?? '');
$email_raw  = trim((string)($settings['contact_email'] ?? ''));
$phone_raw  = trim((string)($settings['contact_phone'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($settings['site_title']) ?></title>
    <meta name="description" content="<?= e($settings['meta_description']) ?>">

    <!-- Apply saved dark theme only if the visitor explicitly chose it (first visit defaults to light mode) -->
    <script>
        (function () {
            if (localStorage.getItem('portfolio_theme') === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <!-- Preconnect to external font and icon CDNs to speed up initial connection -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>

    <!-- Google Fonts: only the exact weights used (Poppins 600/700, Inter 400/500/600) -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@600;700&display=swap" rel="stylesheet">

    <!-- Font Awesome Icons (loaded once) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">

    <!-- Tailwind CSS via CDN -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Single Tailwind configuration: class-based dark mode + DB-driven custom colors -->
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
        Used only for the scroll-triggered fade-in animation (.reveal) because
        IntersectionObserver toggles a CSS class transition smoothly without a separate CSS file.
    -->
    <style>
        .reveal {
            opacity: 0;
            transform: translateY(18px);
            transition: opacity 0.55s ease-out, transform 0.55s ease-out;
        }
        .reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }
        @media (prefers-reduced-motion: reduce) {
            .reveal {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }
    </style>
</head>
<body id="top" class="bg-softwhite text-navy dark:bg-navy dark:text-softwhite font-sans antialiased transition-colors duration-300">

    <!-- Skip link for keyboard and screen-reader users -->
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2 focus:rounded-lg focus:bg-teal focus:text-white focus:font-medium">
        Skip to main content
    </a>

    <!-- ===================================================================== -->
    <!-- 1. STICKY NAVBAR                                                      -->
    <!-- ===================================================================== -->
    <header class="sticky top-0 z-40 border-b border-slate-200/80 dark:border-slate-800/80 bg-softwhite/90 dark:bg-navy/90 backdrop-blur-md">
        <nav class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between" aria-label="Main navigation">
            <!-- Brand / Logo Text -->
            <a href="#top" class="font-heading font-bold text-lg sm:text-xl tracking-tight text-navy dark:text-softwhite hover:text-teal dark:hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal rounded">
                <?= e($settings['logo_text']) ?>
            </a>

            <!-- Desktop Navigation Links + Dark Mode Toggle -->
            <div class="hidden md:flex items-center gap-8">
                <ul class="flex items-center gap-7 text-sm font-medium text-slate-700 dark:text-slate-300">
                    <li><a href="#about" class="hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal rounded">About</a></li>
                    <li><a href="#skills" class="hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal rounded">Skills</a></li>
                    <li><a href="#projects" class="hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal rounded">Projects</a></li>
                    <li><a href="#contact" class="hover:text-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal rounded">Contact</a></li>
                </ul>

                <button
                    type="button"
                    data-theme-toggle
                    aria-label="Toggle dark mode"
                    class="w-10 h-10 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 hover:border-teal hover:text-teal transition-colors flex items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    <i class="fa-solid fa-moon dark:hidden" aria-hidden="true"></i>
                    <i class="fa-solid fa-sun hidden dark:inline" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Mobile Controls (Theme Toggle + Hamburger Button) -->
            <div class="flex md:hidden items-center gap-2">
                <button
                    type="button"
                    data-theme-toggle
                    aria-label="Toggle dark mode"
                    class="w-10 h-10 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 flex items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    <i class="fa-solid fa-moon dark:hidden" aria-hidden="true"></i>
                    <i class="fa-solid fa-sun hidden dark:inline" aria-hidden="true"></i>
                </button>

                <button
                    type="button"
                    id="mobile-menu-btn"
                    aria-label="Open menu"
                    aria-expanded="false"
                    aria-controls="mobile-menu"
                    class="w-10 h-10 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 flex items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
            </div>
        </nav>

        <!-- Mobile Dropdown Menu (hidden by default) -->
        <div id="mobile-menu" class="hidden md:hidden border-t border-slate-200 dark:border-slate-800 bg-softwhite dark:bg-navy px-4 py-4">
            <ul class="flex flex-col gap-3 text-base font-medium text-slate-700 dark:text-slate-300">
                <li><a href="#about" class="block py-2 px-3 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-teal transition-colors">About</a></li>
                <li><a href="#skills" class="block py-2 px-3 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-teal transition-colors">Skills</a></li>
                <li><a href="#projects" class="block py-2 px-3 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-teal transition-colors">Projects</a></li>
                <li><a href="#contact" class="block py-2 px-3 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-teal transition-colors">Contact</a></li>
            </ul>
        </div>
    </header>

    <main id="main-content">

        <!-- ================================================================= -->
        <!-- 2. HERO SECTION (Intro + Circular Profile Photo)                  -->
        <!-- ================================================================= -->
        <section class="relative overflow-hidden py-12 sm:py-20 lg:py-28">
            <!-- Subtle decorative accent glow -->
            <div class="pointer-events-none absolute -top-24 right-0 w-72 h-72 sm:w-96 sm:h-96 rounded-full bg-teal/10 blur-3xl" aria-hidden="true"></div>

            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-10 lg:gap-12 items-center">
                    <!-- Hero Intro Text -->
                    <div class="md:col-span-7 order-last md:order-first">
                        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs sm:text-sm font-medium bg-teal/10 text-teal border border-teal/25 mb-6">
                            <span class="w-2 h-2 rounded-full bg-teal" aria-hidden="true"></span>
                            Available for Internships &amp; Projects
                        </span>

                        <h1 class="font-heading font-bold text-4xl sm:text-5xl lg:text-6xl tracking-tight text-navy dark:text-softwhite leading-tight">
                            <?= e($settings['hero_name']) ?>
                        </h1>

                        <p class="mt-4 font-heading font-semibold text-xl sm:text-2xl text-teal">
                            <?= e($settings['hero_role']) ?>
                        </p>

                        <p class="mt-5 text-base sm:text-lg text-slate-600 dark:text-slate-300 leading-relaxed max-w-2xl">
                            <?= e($settings['hero_tagline']) ?>
                        </p>

                        <!-- Primary & Secondary Call-to-Action Buttons -->
                        <div class="mt-9 flex flex-wrap items-center gap-4">
                            <a
                                href="<?= e($btn1_link) ?>"
                                class="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl bg-teal text-white font-medium text-sm sm:text-base shadow-sm hover:opacity-90 hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal focus-visible:ring-offset-2 dark:focus-visible:ring-offset-navy"
                            >
                                <span><?= e($settings['hero_btn1_text']) ?></span>
                                <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
                            </a>

                            <a
                                href="<?= e($btn2_link) ?>"
                                class="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800/60 text-navy dark:text-softwhite font-medium text-sm sm:text-base hover:border-teal hover:text-teal hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal focus-visible:ring-offset-2 dark:focus-visible:ring-offset-navy"
                            >
                                <span><?= e($settings['hero_btn2_text']) ?></span>
                            </a>
                        </div>
                    </div>

                    <!-- Circular Profile Photo in Hero Banner (eager load, above the fold) -->
                    <div class="md:col-span-5 order-first md:order-last flex justify-center md:justify-end">
                        <div class="relative w-44 h-44 sm:w-56 sm:h-56 md:w-64 md:h-64 lg:w-72 lg:h-72 rounded-full p-1.5 bg-gradient-to-br from-teal/50 to-slate-200 dark:to-slate-700 shadow-xl">
                            <div class="w-full h-full rounded-full overflow-hidden bg-slate-100 dark:bg-slate-800">
                                <img
                                    src="<?= e($profile_img['src']) ?>"
                                    width="<?= (int)$profile_img['width'] ?>"
                                    height="<?= (int)$profile_img['height'] ?>"
                                    alt="<?= e($settings['profile_image_alt']) ?>"
                                    decoding="async"
                                    fetchpriority="high"
                                    class="w-full h-full rounded-full object-cover"
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- 3. ABOUT SECTION                                                  -->
        <!-- ================================================================= -->
        <section id="about" class="py-16 sm:py-24 border-t border-slate-200/70 dark:border-slate-800/70">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="reveal max-w-3xl mx-auto text-center">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal mb-2">About Me</p>
                    <h2 class="font-heading font-bold text-3xl sm:text-4xl text-navy dark:text-softwhite mb-6">
                        Turning Ideas into Practical Web Systems
                    </h2>
                    <div class="text-base sm:text-lg text-slate-600 dark:text-slate-300 leading-relaxed space-y-4">
                        <p><?= nl2br(e($settings['about_bio'])) ?></p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- 4. SKILLS SECTION                                                 -->
        <!-- ================================================================= -->
        <section id="skills" class="py-16 sm:py-24 border-t border-slate-200/70 dark:border-slate-800/70 bg-white/60 dark:bg-slate-900/40">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="reveal text-center max-w-2xl mx-auto mb-12">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal mb-2">Tech Stack</p>
                    <h2 class="font-heading font-bold text-3xl sm:text-4xl text-navy dark:text-softwhite">
                        Skills &amp; Technologies
                    </h2>
                    <p class="mt-3 text-slate-600 dark:text-slate-300">
                        Core languages and tools I use to build database-driven websites.
                    </p>
                </div>

                <?php if (empty($skills)): ?>
                    <p class="text-center text-slate-500 dark:text-slate-400">No skills added yet.</p>
                <?php else: ?>
                    <div class="reveal grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-5">
                        <?php foreach ($skills as $skill): ?>
                            <div class="group rounded-2xl p-6 bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:shadow-md hover:border-teal/60 hover:-translate-y-1 transition-all text-center flex flex-col items-center justify-center gap-3">
                                <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-2xl group-hover:scale-110 transition-transform">
                                    <i class="<?= e($skill['icon_class']) ?>" aria-hidden="true"></i>
                                </div>
                                <h3 class="font-heading font-semibold text-base text-navy dark:text-softwhite">
                                    <?= e($skill['name']) ?>
                                </h3>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- 5. PROJECTS SECTION                                               -->
        <!-- ================================================================= -->
        <section id="projects" class="py-16 sm:py-24 border-t border-slate-200/70 dark:border-slate-800/70">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="reveal text-center max-w-2xl mx-auto mb-12">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal mb-2">Portfolio</p>
                    <h2 class="font-heading font-bold text-3xl sm:text-4xl text-navy dark:text-softwhite">
                        Featured Projects
                    </h2>
                    <p class="mt-3 text-slate-600 dark:text-slate-300">
                        Practical applications built to solve real-world problems.
                    </p>
                </div>

                <?php if (empty($projects)): ?>
                    <p class="text-center text-slate-500 dark:text-slate-400">No projects added yet.</p>
                <?php else: ?>
                    <div class="reveal grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7">
                        <?php foreach ($projects as $project): ?>
                            <?php
                                $proj_img = build_image_attrs(
                                    $project['image_id'] ? (int)$project['image_id'] : null,
                                    $project['image_width'] ? (int)$project['image_width'] : null,
                                    $project['image_height'] ? (int)$project['image_height'] : null,
                                    DEFAULT_PROJECT_IMAGE,
                                    800,
                                    480
                                );
                                $proj_repo = sanitize_url($project['github_url'] ?? '');
                                $tags      = array_filter(array_map('trim', explode(',', (string)$project['tech_tags'])));
                            ?>
                            <article class="flex flex-col rounded-2xl overflow-hidden bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all">
                                <!-- Fixed 16:9 box with object-contain so no image is cropped and all cards match height -->
                                <div class="aspect-video bg-slate-100 dark:bg-slate-900/90 overflow-hidden flex items-center justify-center">
                                    <img
                                        src="<?= e($proj_img['src']) ?>"
                                        width="<?= (int)$proj_img['width'] ?>"
                                        height="<?= (int)$proj_img['height'] ?>"
                                        alt="<?= e($project['image_alt'] ?: $project['title']) ?>"
                                        loading="lazy"
                                        decoding="async"
                                        class="w-full h-full object-contain"
                                    >
                                </div>

                                <!-- Project Details -->
                                <div class="p-6 flex flex-col flex-1">
                                    <h3 class="font-heading font-bold text-xl text-navy dark:text-softwhite mb-2.5">
                                        <?= e($project['title']) ?>
                                    </h3>

                                    <p class="text-sm sm:text-base text-slate-600 dark:text-slate-300 leading-relaxed mb-5 flex-1">
                                        <?= e($project['description']) ?>
                                    </p>

                                    <!-- Tech Tags -->
                                    <?php if (!empty($tags)): ?>
                                        <div class="flex flex-wrap gap-2 mb-6">
                                            <?php foreach ($tags as $tag): ?>
                                                <span class="px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 dark:bg-slate-700/70 text-slate-700 dark:text-slate-200">
                                                    <?= e($tag) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- GitHub Button -->
                                    <?php if ($proj_repo !== ''): ?>
                                        <a
                                            href="<?= e($proj_repo) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center justify-center gap-2 w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-medium text-navy dark:text-softwhite hover:bg-teal hover:border-teal hover:text-white transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                                        >
                                            <i class="fa-brands fa-github text-base" aria-hidden="true"></i>
                                            <span>GitHub</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ================================================================= -->
        <!-- 6. CONTACT SECTION                                                -->
        <!-- ================================================================= -->
        <section id="contact" class="py-16 sm:py-24 border-t border-slate-200/70 dark:border-slate-800/70 bg-white/60 dark:bg-slate-900/40">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="reveal text-center max-w-2xl mx-auto mb-12">
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal mb-2">Get In Touch</p>
                    <h2 class="font-heading font-bold text-3xl sm:text-4xl text-navy dark:text-softwhite">
                        Contact Me
                    </h2>
                    <p class="mt-3 text-slate-600 dark:text-slate-300">
                        Have an internship opportunity, project idea, or question? Send me a message.
                    </p>
                </div>

                <div class="reveal grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">

                    <!-- Client-side Validated Contact Form (opens pre-filled mailto: link) -->
                    <div class="lg:col-span-7 rounded-2xl p-6 sm:p-8 bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm">
                        <form id="contact-form" data-recipient-email="<?= e($email_raw) ?>" novalidate class="space-y-5">
                            <div>
                                <label for="contact-name" class="block text-sm font-medium text-navy dark:text-softwhite mb-1.5">
                                    Your Name
                                </label>
                                <input
                                    type="text"
                                    id="contact-name"
                                    name="name"
                                    required
                                    placeholder="e.g., Rahim Ahmed"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-navy dark:text-softwhite placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-teal focus:border-transparent"
                                >
                            </div>

                            <div>
                                <label for="contact-email" class="block text-sm font-medium text-navy dark:text-softwhite mb-1.5">
                                    Your Email
                                </label>
                                <input
                                    type="email"
                                    id="contact-email"
                                    name="email"
                                    required
                                    placeholder="you@example.com"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-navy dark:text-softwhite placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-teal focus:border-transparent"
                                >
                            </div>

                            <div>
                                <label for="contact-message" class="block text-sm font-medium text-navy dark:text-softwhite mb-1.5">
                                    Message
                                </label>
                                <textarea
                                    id="contact-message"
                                    name="message"
                                    rows="4"
                                    required
                                    placeholder="Write your message here..."
                                    class="w-full px-4 py-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-softwhite dark:bg-slate-900/70 text-navy dark:text-softwhite placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-teal focus:border-transparent"
                                ></textarea>
                            </div>

                            <!-- Inline validation / status feedback -->
                            <p id="contact-feedback" class="hidden text-sm font-medium rounded-lg px-4 py-2.5" role="status" aria-live="polite"></p>

                            <button
                                type="submit"
                                class="inline-flex items-center justify-center gap-2 w-full sm:w-auto px-6 py-3.5 rounded-xl bg-teal text-white font-medium text-sm sm:text-base shadow-sm hover:opacity-90 transition-opacity focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-800"
                            >
                                <i class="fa-solid fa-paper-plane text-sm" aria-hidden="true"></i>
                                <span>Send via Email App</span>
                            </button>
                        </form>
                    </div>

                    <!-- Contact Cards (Phone, Email, GitHub, + any Extra Social Links) -->
                    <div class="lg:col-span-5 space-y-4">
                        <?php if ($phone_raw !== ''): ?>
                            <a
                                href="tel:<?= e(preg_replace('/[^0-9+\-]/', '', $phone_raw)) ?>"
                                class="flex items-center gap-4 p-5 rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:border-teal/60 hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                            >
                                <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-lg shrink-0">
                                    <i class="fa-solid fa-phone" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Phone</p>
                                    <p class="font-medium text-navy dark:text-softwhite truncate"><?= e($phone_raw) ?></p>
                                </div>
                            </a>
                        <?php endif; ?>

                        <?php if ($email_raw !== ''): ?>
                            <a
                                href="mailto:<?= e($email_raw) ?>"
                                class="flex items-center gap-4 p-5 rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:border-teal/60 hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                            >
                                <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-lg shrink-0">
                                    <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Email</p>
                                    <p class="font-medium text-navy dark:text-softwhite truncate"><?= e($email_raw) ?></p>
                                </div>
                            </a>
                        <?php endif; ?>

                        <?php if ($github_url !== ''): ?>
                            <a
                                href="<?= e($github_url) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex items-center gap-4 p-5 rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:border-teal/60 hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                            >
                                <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-xl shrink-0">
                                    <i class="fa-brands fa-github" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">GitHub</p>
                                    <p class="font-medium text-navy dark:text-softwhite truncate"><?= e($github_url) ?></p>
                                </div>
                            </a>
                        <?php endif; ?>

                        <!-- Extra Social Links added via Admin Panel -->
                        <?php foreach ($social_links as $social): ?>
                            <?php $social_url = sanitize_url($social['url']); ?>
                            <?php if ($social_url !== ''): ?>
                                <a
                                    href="<?= e($social_url) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="flex items-center gap-4 p-5 rounded-2xl bg-white dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:border-teal/60 hover:-translate-y-0.5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                                >
                                    <div class="w-12 h-12 rounded-xl bg-teal/10 text-teal flex items-center justify-center text-xl shrink-0">
                                        <i class="<?= e($social['icon_class']) ?>" aria-hidden="true"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= e($social['platform']) ?></p>
                                        <p class="font-medium text-navy dark:text-softwhite truncate"><?= e($social_url) ?></p>
                                    </div>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                </div>
            </div>
        </section>

    </main>

    <!-- ===================================================================== -->
    <!-- 7. FOOTER                                                             -->
    <!-- ===================================================================== -->
    <footer class="border-t border-slate-200/80 dark:border-slate-800/80 py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
            <p class="text-sm text-slate-600 dark:text-slate-400 text-center sm:text-left">
                <?= e($settings['footer_copyright']) ?>
            </p>

            <div class="flex items-center gap-4">
                <?php if ($github_url !== ''): ?>
                    <a
                        href="<?= e($github_url) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="GitHub profile"
                        class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:text-teal hover:border-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                    >
                        <i class="fa-brands fa-github" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>

                <?php foreach ($social_links as $social): ?>
                    <?php $social_url = sanitize_url($social['url']); ?>
                    <?php if ($social_url !== ''): ?>
                        <a
                            href="<?= e($social_url) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="<?= e($social['platform']) ?>"
                            class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:text-teal hover:border-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                        >
                            <i class="<?= e($social['icon_class']) ?>" aria-hidden="true"></i>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($email_raw !== ''): ?>
                    <a
                        href="mailto:<?= e($email_raw) ?>"
                        aria-label="Send email"
                        class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:text-teal hover:border-teal transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                    >
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>

                <!-- Back to Top Button -->
                <a
                    href="#top"
                    aria-label="Back to top"
                    class="w-9 h-9 rounded-lg bg-teal text-white flex items-center justify-center hover:opacity-90 transition-opacity focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal"
                >
                    <i class="fa-solid fa-arrow-up text-sm" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </footer>

    <!-- Public site JavaScript (deferred so it does not block initial rendering) -->
    <script src="<?= e(url('js/script.js')) ?>" defer></script>
</body>
</html>
