<?php
/**
 * includes/functions.php
 * ----------------------
 * Reusable helper functions for output escaping, gzip HTML compression,
 * CSRF protection, database settings, safe URLs, flash messages, and
 * GD resizing + MySQL BLOB image storage.
 */

require_once __DIR__ . '/../config.php';

/**
 * Enable gzip output compression for HTML pages if zlib is available and the
 * host is not already compressing responses. Never call this inside image.php
 * because WebP/JPEG/PNG images are already compressed.
 */
function enable_output_compression(): void
{
    if (
        extension_loaded('zlib')
        && !ini_get('zlib.output_compression')
        && !headers_sent()
        && !in_array('ob_gzhandler', ob_list_handlers(), true)
    ) {
        ob_start('ob_gzhandler');
    }
}

/**
 * Escape output for safe HTML display (prevents Cross-Site Scripting / XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Default values for site_settings in case a key is missing in the database.
 */
function default_site_settings(): array
{
    return [
        'logo_text'         => 'Monirul Islam Samir',
        'site_title'        => 'Monirul Islam Samir | Student & Aspiring Full-Stack Web Developer',
        'meta_description'  => 'Portfolio of Monirul Islam Samir, a student and aspiring full-stack web developer.',
        'footer_copyright'  => '© 2026 Monirul Islam Samir. All rights reserved.',
        'hero_name'         => 'Monirul Islam Samir',
        'hero_role'         => 'Student & Aspiring Full-Stack Web Developer',
        'hero_tagline'      => 'Building simple, useful web applications with PHP and MySQL.',
        'hero_btn1_text'    => 'View Projects',
        'hero_btn1_link'    => '#projects',
        'hero_btn2_text'    => 'Contact Me',
        'hero_btn2_link'    => '#contact',
        'about_bio'         => '',
        'profile_image_id'  => '',
        'profile_image_alt' => 'Portrait of Monirul Islam Samir',
        'contact_phone'     => '01234567890',
        'contact_email'     => 'samir.codemaxx@gmail.com',
        'contact_github'    => 'https://github.com/Samir-Codes',
        'theme_navy'        => '#0F172A',
        'theme_soft_white'  => '#F8FAFC',
        'theme_accent'      => '#14B8A6',
    ];
}

/**
 * Load all site settings in one query as an associative array: ['key' => 'value'].
 */
function get_settings(PDO $pdo): array
{
    $settings = default_site_settings();

    $stmt = $pdo->query('SELECT setting_key, setting_value FROM site_settings');
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}

/**
 * Save multiple setting key/value pairs using a prepared statement.
 */
function save_settings(PDO $pdo, array $pairs): void
{
    $sql = 'INSERT INTO site_settings (setting_key, setting_value)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
    $stmt = $pdo->prepare($sql);

    foreach ($pairs as $key => $value) {
        $stmt->execute([
            ':key'   => (string)$key,
            ':value' => (string)$value,
        ]);
    }
}

/**
 * Generate (or return) the session's CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Return a hidden HTML input containing the CSRF token for forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a submitted CSRF token using constant-time comparison (hash_equals).
 */
function verify_csrf(?string $submitted): bool
{
    if (empty($_SESSION['csrf_token']) || !is_string($submitted)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Store a one-time notification message in the session (success or error).
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type === 'success' ? 'success' : 'error',
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the one-time flash message.
 */
function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Validate a CSS hex color (#RRGGBB).
 */
function sanitize_hex_color(?string $color, string $fallback): string
{
    $color = trim((string)$color);
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
        return strtoupper($color);
    }
    return $fallback;
}

/**
 * Validate a URL so only safe http(s) links (and optional #anchors) are allowed.
 */
function sanitize_url(?string $url, bool $allow_anchor = false): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }

    if ($allow_anchor && str_starts_with($url, '#')) {
        return preg_match('/^#[A-Za-z0-9\-_]+$/', $url) ? $url : '#';
    }

    if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
        return $url;
    }

    return '';
}

/**
 * Clean a Font Awesome class string (letters, numbers, spaces, hyphens only).
 */
function sanitize_icon_class(?string $icon, string $fallback = 'fa-solid fa-code'): string
{
    $clean = trim(preg_replace('/[^A-Za-z0-9\-\s]/', '', (string)$icon));
    return $clean !== '' ? $clean : $fallback;
}

/**
 * Fetch image metadata (NEVER selects the heavy BLOB `data` column).
 */
function get_image_meta(PDO $pdo, int $image_id): ?array
{
    if ($image_id <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, mime_type, width, height FROM images WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $image_id]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Build image src, width, and height for an <img> tag, falling back to a static
 * placeholder SVG in assets/ when no database image_id is set.
 *
 * @return array{src: string, width: int, height: int, is_custom: bool}
 */
function build_image_attrs(?int $image_id, ?int $width, ?int $height, string $fallback_asset, int $fallback_w, int $fallback_h): array
{
    if ($image_id !== null && $image_id > 0) {
        return [
            'src'       => url('image.php?id=' . $image_id),
            'width'     => ($width !== null && $width > 0) ? $width : $fallback_w,
            'height'    => ($height !== null && $height > 0) ? $height : $fallback_h,
            'is_custom' => true,
        ];
    }

    return [
        'src'       => url($fallback_asset),
        'width'     => $fallback_w,
        'height'    => $fallback_h,
        'is_custom' => false,
    ];
}

/**
 * Delete an unused row from the `images` table so the database stays clean.
 */
function delete_image_by_id(PDO $pdo, ?int $image_id): void
{
    if ($image_id === null || $image_id <= 0) {
        return;
    }

    $stmt = $pdo->prepare('DELETE FROM images WHERE id = :id');
    $stmt->execute([':id' => $image_id]);
}

/**
 * Validate, resize/re-encode (using GD if available), and store an uploaded
 * image directly into the MySQL `images` table.
 *
 * Why store in MySQL instead of assets/uploads/?
 * Hosts with non-persistent filesystems (like Wasmer) wipe local uploaded files
 * on redeploy. Storing images in MySQL keeps them safe across deploys.
 *
 * Why insert a brand-new row instead of updating an existing row in place?
 * image.php sends immutable 1-year caching headers keyed by ?id=... Inserting a
 * new row gives a fresh ID/URL so visitors immediately see the new image instead
 * of a stale browser-cached version.
 *
 * @param string $mode 'profile' (1:1 square up to 400x400) or 'project' (fit inside 800x450)
 * @return array{ok: bool, image_id?: int, error?: string}
 */
function process_and_store_image(PDO $pdo, array $file, string $mode = 'project'): array
{
    // 1. Verify PHP received the uploaded file without errors
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No file was selected.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed (error code ' . (int)$file['error'] . ').'];
    }

    // 2. Enforce the 2 MB server upload limit even if browser-side checks were bypassed
    if (($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Image is too large. Maximum allowed size is 2 MB.'];
    }

    $tmp_name = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp_name)) {
        return ['ok' => false, 'error' => 'Invalid upload source.'];
    }

    // 3. Inspect real file bytes with finfo (never trust filename extensions)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? finfo_file($finfo, $tmp_name) : '';
    unset($finfo);

    $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed_mimes, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, and WebP images are allowed.'];
    }

    $output_bytes = '';
    $output_mime  = $mime;
    $out_w        = 0;
    $out_h        = 0;

    // 4. Resize & re-encode in memory using GD when available
    if (extension_loaded('gd')) {
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp_name),
            'image/png'  => @imagecreatefrompng($tmp_name),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp_name) : false,
            default      => false,
        };

        if ($src === false) {
            return ['ok' => false, 'error' => 'Could not read the uploaded image. The file may be corrupted.'];
        }

        $src_w = imagesx($src);
        $src_h = imagesy($src);

        if ($src_w <= 0 || $src_h <= 0) {
            return ['ok' => false, 'error' => 'Invalid image dimensions.'];
        }

        $src_x  = 0;
        $src_y  = 0;
        $crop_w = $src_w;
        $crop_h = $src_h;

        if ($mode === 'profile') {
            // Center-crop to a 1:1 square if not already square (e.g. if browser crop was skipped)
            if ($src_w !== $src_h) {
                $side   = min($src_w, $src_h);
                $src_x  = (int)(($src_w - $side) / 2);
                $src_y  = (int)(($src_h - $side) / 2);
                $crop_w = $side;
                $crop_h = $side;
            }
            // Resize up to 400x400, never enlarging smaller images
            $target = min($crop_w, 400);
            $out_w  = $target;
            $out_h  = $target;
        } else {
            // Project image: never crop, keep aspect ratio inside 800x450, never enlarge
            $scale = min(800 / $src_w, 450 / $src_h, 1.0);
            $out_w = max(1, (int)round($src_w * $scale));
            $out_h = max(1, (int)round($src_h * $scale));
        }

        // Build destination canvas and preserve alpha transparency for PNG/WebP
        $dst = imagecreatetruecolor($out_w, $out_h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $out_w, $out_h, $transparent);

        imagecopyresampled($dst, $src, 0, 0, $src_x, $src_y, $out_w, $out_h, $crop_w, $crop_h);

        // Re-encode in memory (never writes a temp file to disk).
        // Security bonus: re-encoding strips hidden EXIF/metadata from the original file.
        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 80);
            $output_mime = 'image/webp';
        } else {
            // Flatten alpha onto white before encoding JPEG if WebP support is absent
            $flat = imagecreatetruecolor($out_w, $out_h);
            $bg   = imagecolorallocate($flat, 255, 255, 255);
            imagefilledrectangle($flat, 0, 0, $out_w, $out_h, $bg);
            imagecopy($flat, $dst, 0, 0, 0, 0, $out_w, $out_h);
            imagejpeg($flat, null, 82);
            $output_mime = 'image/jpeg';
            unset($flat);
        }
        $output_bytes = (string)ob_get_clean();

        unset($src, $dst);

        if ($output_bytes === '') {
            return ['ok' => false, 'error' => 'Failed to encode the processed image.'];
        }
    } else {
        // Fallback when GD is not installed: store the validated original image as is
        $bytes = @file_get_contents($tmp_name);
        if ($bytes === false || $bytes === '') {
            return ['ok' => false, 'error' => 'Could not read the uploaded image.'];
        }
        $info         = @getimagesize($tmp_name);
        $output_bytes = $bytes;
        $out_w        = (int)($info[0] ?? 0);
        $out_h        = (int)($info[1] ?? 0);
    }

    // 5. Insert as a brand-new row in MySQL `images`
    $stmt = $pdo->prepare(
        'INSERT INTO images (mime_type, data, width, height)
         VALUES (:mime, :data, :width, :height)'
    );
    $stmt->bindValue(':mime', $output_mime, PDO::PARAM_STR);
    $stmt->bindValue(':data', $output_bytes, PDO::PARAM_LOB);
    $stmt->bindValue(':width', $out_w, PDO::PARAM_INT);
    $stmt->bindValue(':height', $out_h, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'ok'       => true,
        'image_id' => (int)$pdo->lastInsertId(),
    ];
}

/**
 * Reorder a row up or down in a sortable table (skills, projects, or social_links).
 */
function reorder_table_row(PDO $pdo, string $table, int $id, string $direction): void
{
    $allowed_tables = ['skills', 'projects', 'social_links'];
    if (!in_array($table, $allowed_tables, true)) {
        return;
    }

    $rows = $pdo->query("SELECT id FROM `{$table}` ORDER BY sort_order ASC, id ASC")->fetchAll();
    $ids  = array_map(fn($r) => (int)$r['id'], $rows);

    $index = array_search($id, $ids, true);
    if ($index === false) {
        return;
    }

    $swap_index = ($direction === 'up') ? $index - 1 : $index + 1;
    if ($swap_index < 0 || $swap_index >= count($ids)) {
        return;
    }

    [$ids[$index], $ids[$swap_index]] = [$ids[$swap_index], $ids[$index]];

    $stmt = $pdo->prepare("UPDATE `{$table}` SET sort_order = :order WHERE id = :id");
    foreach ($ids as $pos => $row_id) {
        $stmt->execute([
            ':order' => $pos + 1,
            ':id'    => $row_id,
        ]);
    }
}
