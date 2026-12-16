<?php
/**
 * admin/save.php
 * --------------
 * Handles all POST actions from the admin dashboard (updates, additions,
 * reordering, MySQL BLOB image uploads/removals, and deletions).
 *
 * Security checks on every request:
 * 1. require_login() ensures only a logged-in admin can run this file.
 * 2. Only POST requests are accepted.
 * 3. CSRF token must match the session token.
 * 4. All database queries use PDO prepared statements.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Block logged-out visitors immediately
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('admin/dashboard.php'));
    exit;
}

$tab = preg_replace('/[^a-z]/', '', (string)($_POST['tab'] ?? 'general')) ?: 'general';

/**
 * Helper to redirect back to the active admin tab with a flash message.
 */
function redirect_to_tab(string $tab, string $type, string $message): void
{
    set_flash($type, $message);
    header('Location: ' . url('admin/dashboard.php?tab=' . urlencode($tab)));
    exit;
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    redirect_to_tab($tab, 'error', 'Invalid security token. Please refresh the page and try again.');
}

$pdo    = get_pdo();
$action = (string)($_POST['action'] ?? '');

switch ($action) {
    // -------------------------------------------------------------------------
    // 1. General Settings
    // -------------------------------------------------------------------------
    case 'save_general':
        $logo_text        = trim((string)($_POST['logo_text'] ?? ''));
        $site_title       = trim((string)($_POST['site_title'] ?? ''));
        $meta_description = trim((string)($_POST['meta_description'] ?? ''));
        $footer_copyright = trim((string)($_POST['footer_copyright'] ?? ''));

        if ($logo_text === '' || $site_title === '') {
            redirect_to_tab('general', 'error', 'Logo text and Page title cannot be empty.');
        }

        save_settings($pdo, [
            'logo_text'        => $logo_text,
            'site_title'       => $site_title,
            'meta_description' => $meta_description,
            'footer_copyright' => $footer_copyright,
        ]);

        redirect_to_tab('general', 'success', 'General settings saved successfully.');

    // -------------------------------------------------------------------------
    // 2. Hero Section (Text, Buttons, + Profile Photo stored in MySQL `images`)
    // -------------------------------------------------------------------------
    case 'save_hero':
        $settings          = get_settings($pdo);
        $hero_name         = trim((string)($_POST['hero_name'] ?? ''));
        $hero_role         = trim((string)($_POST['hero_role'] ?? ''));
        $hero_tagline      = trim((string)($_POST['hero_tagline'] ?? ''));
        $hero_btn1_text    = trim((string)($_POST['hero_btn1_text'] ?? ''));
        $hero_btn1_link    = sanitize_url($_POST['hero_btn1_link'] ?? '', true);
        $hero_btn2_text    = trim((string)($_POST['hero_btn2_text'] ?? ''));
        $hero_btn2_link    = sanitize_url($_POST['hero_btn2_link'] ?? '', true);
        $profile_image_alt = trim((string)($_POST['profile_image_alt'] ?? 'Profile photo'));
        $old_image_id      = (int)($settings['profile_image_id'] ?? 0);
        $new_image_id      = null;

        if ($hero_name === '' || $hero_role === '') {
            redirect_to_tab('hero', 'error', 'Name and role are required.');
        }

        if ($hero_btn1_link === '' || $hero_btn2_link === '') {
            redirect_to_tab('hero', 'error', 'Button links must start with #, http://, or https://.');
        }

        $updates = [
            'hero_name'         => $hero_name,
            'hero_role'         => $hero_role,
            'hero_tagline'      => $hero_tagline,
            'hero_btn1_text'    => $hero_btn1_text,
            'hero_btn1_link'    => $hero_btn1_link,
            'hero_btn2_text'    => $hero_btn2_text,
            'hero_btn2_link'    => $hero_btn2_link,
            'profile_image_alt' => $profile_image_alt,
        ];

        // Insert a brand-new row in `images`, point profile_image_id to it, then delete the old row
        if (!empty($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = process_and_store_image($pdo, $_FILES['profile_image'], 'profile');
            if (!$upload['ok']) {
                redirect_to_tab('hero', 'error', $upload['error']);
            }
            $new_image_id                = (int)$upload['image_id'];
            $updates['profile_image_id'] = (string)$new_image_id;
        }

        save_settings($pdo, $updates);

        if ($new_image_id !== null && $old_image_id > 0) {
            delete_image_by_id($pdo, $old_image_id);
        }

        redirect_to_tab('hero', 'success', 'Hero section updated successfully.');

    case 'remove_profile_image':
        $settings     = get_settings($pdo);
        $old_image_id = (int)($settings['profile_image_id'] ?? 0);

        save_settings($pdo, ['profile_image_id' => '']);
        delete_image_by_id($pdo, $old_image_id);

        redirect_to_tab($tab, 'success', 'Profile photo removed. Placeholder image is now active.');

    // -------------------------------------------------------------------------
    // 3. About Section (Bio text)
    // -------------------------------------------------------------------------
    case 'save_about':
        $about_bio = trim((string)($_POST['about_bio'] ?? ''));

        save_settings($pdo, [
            'about_bio' => $about_bio,
        ]);

        redirect_to_tab('about', 'success', 'About section saved successfully.');

    // -------------------------------------------------------------------------
    // 4. Skills (Add, Edit, Delete, Reorder)
    // -------------------------------------------------------------------------
    case 'add_skill':
        $name       = trim((string)($_POST['name'] ?? ''));
        $icon_class = sanitize_icon_class($_POST['icon_class'] ?? '', 'fa-solid fa-code');

        if ($name === '') {
            redirect_to_tab('skills', 'error', 'Skill name cannot be empty.');
        }

        $next_order = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skills')->fetchColumn();
        $stmt       = $pdo->prepare('INSERT INTO skills (name, icon_class, sort_order) VALUES (:name, :icon, :order)');
        $stmt->execute([
            ':name'  => $name,
            ':icon'  => $icon_class,
            ':order' => $next_order,
        ]);

        redirect_to_tab('skills', 'success', 'Skill "' . $name . '" added.');

    case 'update_skill':
        $id         = (int)($_POST['id'] ?? 0);
        $name       = trim((string)($_POST['name'] ?? ''));
        $icon_class = sanitize_icon_class($_POST['icon_class'] ?? '', 'fa-solid fa-code');

        if ($id <= 0 || $name === '') {
            redirect_to_tab('skills', 'error', 'Skill name is required.');
        }

        $stmt = $pdo->prepare('UPDATE skills SET name = :name, icon_class = :icon WHERE id = :id');
        $stmt->execute([
            ':name' => $name,
            ':icon' => $icon_class,
            ':id'   => $id,
        ]);

        redirect_to_tab('skills', 'success', 'Skill updated.');

    case 'delete_skill':
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM skills WHERE id = :id');
        $stmt->execute([':id' => $id]);

        redirect_to_tab('skills', 'success', 'Skill deleted.');

    case 'reorder_skill':
        $id        = (int)($_POST['id'] ?? 0);
        $direction = ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down';
        reorder_table_row($pdo, 'skills', $id, $direction);

        redirect_to_tab('skills', 'success', 'Skill order updated.');

    // -------------------------------------------------------------------------
    // 5. Projects (Add, Edit, Delete, Remove Image, Reorder)
    // -------------------------------------------------------------------------
    case 'add_project':
        $title       = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $tech_tags   = trim((string)($_POST['tech_tags'] ?? ''));
        $image_alt   = trim((string)($_POST['image_alt'] ?? ''));
        $github_url  = trim((string)($_POST['github_url'] ?? ''));

        if ($title === '' || $description === '') {
            redirect_to_tab('projects', 'error', 'Project title and description are required.');
        }

        $safe_github = '';
        if ($github_url !== '') {
            $safe_github = sanitize_url($github_url);
            if ($safe_github === '') {
                redirect_to_tab('projects', 'error', 'GitHub URL must be a valid http:// or https:// link.');
            }
        }

        $image_id = null;
        if (!empty($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = process_and_store_image($pdo, $_FILES['image'], 'project');
            if (!$upload['ok']) {
                redirect_to_tab('projects', 'error', $upload['error']);
            }
            $image_id = (int)$upload['image_id'];
        }

        $next_order = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM projects')->fetchColumn();
        $stmt       = $pdo->prepare(
            'INSERT INTO projects (title, description, tech_tags, image_id, image_alt, github_url, sort_order)
             VALUES (:title, :description, :tech_tags, :image_id, :image_alt, :github_url, :sort_order)'
        );
        $stmt->bindValue(':title', $title, PDO::PARAM_STR);
        $stmt->bindValue(':description', $description, PDO::PARAM_STR);
        $stmt->bindValue(':tech_tags', $tech_tags, PDO::PARAM_STR);
        $stmt->bindValue(':image_id', $image_id, $image_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':image_alt', $image_alt !== '' ? $image_alt : ($title . ' preview image'), PDO::PARAM_STR);
        $stmt->bindValue(':github_url', $safe_github, PDO::PARAM_STR);
        $stmt->bindValue(':sort_order', $next_order, PDO::PARAM_INT);
        $stmt->execute();

        redirect_to_tab('projects', 'success', 'Project "' . $title . '" added.');

    case 'update_project':
        $id          = (int)($_POST['id'] ?? 0);
        $title       = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $tech_tags   = trim((string)($_POST['tech_tags'] ?? ''));
        $image_alt   = trim((string)($_POST['image_alt'] ?? ''));
        $github_url  = trim((string)($_POST['github_url'] ?? ''));

        if ($id <= 0 || $title === '' || $description === '') {
            redirect_to_tab('projects', 'error', 'Project title and description are required.');
        }

        $safe_github = '';
        if ($github_url !== '') {
            $safe_github = sanitize_url($github_url);
            if ($safe_github === '') {
                redirect_to_tab('projects', 'error', 'GitHub URL must be a valid http:// or https:// link.');
            }
        }

        $existing = $pdo->prepare('SELECT image_id FROM projects WHERE id = :id');
        $existing->execute([':id' => $id]);
        $row = $existing->fetch();

        if (!$row) {
            redirect_to_tab('projects', 'error', 'Project not found.');
        }

        $old_image_id = $row['image_id'] ? (int)$row['image_id'] : null;
        $new_image_id = $old_image_id;
        $replaced     = false;

        if (!empty($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = process_and_store_image($pdo, $_FILES['image'], 'project');
            if (!$upload['ok']) {
                redirect_to_tab('projects', 'error', $upload['error']);
            }
            $new_image_id = (int)$upload['image_id'];
            $replaced     = true;
        }

        $stmt = $pdo->prepare(
            'UPDATE projects
             SET title = :title, description = :description, tech_tags = :tech_tags,
                 image_id = :image_id, image_alt = :image_alt, github_url = :github_url
             WHERE id = :id'
        );
        $stmt->bindValue(':title', $title, PDO::PARAM_STR);
        $stmt->bindValue(':description', $description, PDO::PARAM_STR);
        $stmt->bindValue(':tech_tags', $tech_tags, PDO::PARAM_STR);
        $stmt->bindValue(':image_id', $new_image_id, $new_image_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':image_alt', $image_alt !== '' ? $image_alt : ($title . ' preview image'), PDO::PARAM_STR);
        $stmt->bindValue(':github_url', $safe_github, PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        // Delete the old image row only after the project points to the new image ID
        if ($replaced && $old_image_id !== null) {
            delete_image_by_id($pdo, $old_image_id);
        }

        redirect_to_tab('projects', 'success', 'Project "' . $title . '" saved.');

    case 'remove_project_image':
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT image_id FROM projects WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row && !empty($row['image_id'])) {
            $old_image_id = (int)$row['image_id'];
            $upd          = $pdo->prepare('UPDATE projects SET image_id = NULL WHERE id = :id');
            $upd->execute([':id' => $id]);
            delete_image_by_id($pdo, $old_image_id);
        }

        redirect_to_tab('projects', 'success', 'Project image removed. Placeholder image is now active.');

    case 'delete_project':
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT image_id FROM projects WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        $old_image_id = ($row && !empty($row['image_id'])) ? (int)$row['image_id'] : null;

        $del = $pdo->prepare('DELETE FROM projects WHERE id = :id');
        $del->execute([':id' => $id]);

        delete_image_by_id($pdo, $old_image_id);

        redirect_to_tab('projects', 'success', 'Project deleted.');

    case 'reorder_project':
        $id        = (int)($_POST['id'] ?? 0);
        $direction = ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down';
        reorder_table_row($pdo, 'projects', $id, $direction);

        redirect_to_tab('projects', 'success', 'Project order updated.');

    // -------------------------------------------------------------------------
    // 6. Contact & Extra Social Links
    // -------------------------------------------------------------------------
    case 'save_contact':
        $phone  = trim((string)($_POST['contact_phone'] ?? ''));
        $email  = trim((string)($_POST['contact_email'] ?? ''));
        $github = trim((string)($_POST['contact_github'] ?? ''));

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirect_to_tab('contact', 'error', 'Please enter a valid email address.');
        }

        $safe_github = '';
        if ($github !== '') {
            $safe_github = sanitize_url($github);
            if ($safe_github === '') {
                redirect_to_tab('contact', 'error', 'GitHub URL must start with http:// or https://.');
            }
        }

        save_settings($pdo, [
            'contact_phone'  => $phone,
            'contact_email'  => $email,
            'contact_github' => $safe_github,
        ]);

        redirect_to_tab('contact', 'success', 'Contact information saved.');

    case 'add_social':
        $platform   = trim((string)($_POST['platform'] ?? ''));
        $icon_class = sanitize_icon_class($_POST['icon_class'] ?? '', 'fa-solid fa-link');
        $url        = sanitize_url($_POST['url'] ?? '');

        if ($platform === '' || $url === '') {
            redirect_to_tab('contact', 'error', 'Platform name and a valid http(s) URL are required.');
        }

        $next_order = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM social_links')->fetchColumn();
        $stmt       = $pdo->prepare(
            'INSERT INTO social_links (platform, icon_class, url, sort_order)
             VALUES (:platform, :icon, :url, :order)'
        );
        $stmt->execute([
            ':platform' => $platform,
            ':icon'     => $icon_class,
            ':url'      => $url,
            ':order'    => $next_order,
        ]);

        redirect_to_tab('contact', 'success', 'Social link "' . $platform . '" added.');

    case 'update_social':
        $id         = (int)($_POST['id'] ?? 0);
        $platform   = trim((string)($_POST['platform'] ?? ''));
        $icon_class = sanitize_icon_class($_POST['icon_class'] ?? '', 'fa-solid fa-link');
        $url        = sanitize_url($_POST['url'] ?? '');

        if ($id <= 0 || $platform === '' || $url === '') {
            redirect_to_tab('contact', 'error', 'Platform name and a valid http(s) URL are required.');
        }

        $stmt = $pdo->prepare(
            'UPDATE social_links SET platform = :platform, icon_class = :icon, url = :url WHERE id = :id'
        );
        $stmt->execute([
            ':platform' => $platform,
            ':icon'     => $icon_class,
            ':url'      => $url,
            ':id'       => $id,
        ]);

        redirect_to_tab('contact', 'success', 'Social link updated.');

    case 'delete_social':
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM social_links WHERE id = :id');
        $stmt->execute([':id' => $id]);

        redirect_to_tab('contact', 'success', 'Social link deleted.');

    case 'reorder_social':
        $id        = (int)($_POST['id'] ?? 0);
        $direction = ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down';
        reorder_table_row($pdo, 'social_links', $id, $direction);

        redirect_to_tab('contact', 'success', 'Social link order updated.');

    // -------------------------------------------------------------------------
    // 7. Theme Colors
    // -------------------------------------------------------------------------
    case 'save_theme':
        $navy       = sanitize_hex_color($_POST['theme_navy'] ?? '', '#0F172A');
        $soft_white = sanitize_hex_color($_POST['theme_soft_white'] ?? '', '#F8FAFC');
        $accent     = sanitize_hex_color($_POST['theme_accent'] ?? '', '#14B8A6');

        save_settings($pdo, [
            'theme_navy'       => $navy,
            'theme_soft_white' => $soft_white,
            'theme_accent'     => $accent,
        ]);

        redirect_to_tab('theme', 'success', 'Theme colors updated! Refresh the public site to see them.');

    default:
        redirect_to_tab($tab, 'error', 'Unknown action.');
}
