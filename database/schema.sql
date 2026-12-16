-- ============================================================================
-- database/schema.sql
-- Fresh-install database schema and starter content for Monirul Islam Samir.
-- Includes MySQL BLOB image storage and MySQL-backed PHP sessions so the app
-- has zero dependency on a persistent local filesystem.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `portfolio_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `portfolio_db`;

-- ----------------------------------------------------------------------------
-- 1. images: Stores all uploaded profile & project images as binary BLOBs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `mime_type` VARCHAR(50) NOT NULL,
  `data` MEDIUMBLOB NOT NULL,
  `width` INT UNSIGNED NOT NULL DEFAULT 0,
  `height` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. site_settings: Key-value pairs for General, Hero, About, Contact, & Theme
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `site_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. skills: Editable list of technical skills with Font Awesome icon classes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `skills` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `icon_class` VARCHAR(100) NOT NULL DEFAULT 'fa-solid fa-code',
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_skills_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. projects: Editable portfolio projects referencing images(id)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `tech_tags` VARCHAR(255) NOT NULL DEFAULT '',
  `image_id` INT UNSIGNED DEFAULT NULL,
  `image_alt` VARCHAR(255) NOT NULL DEFAULT 'Project preview image',
  `github_url` VARCHAR(255) NOT NULL DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_projects_sort_order` (`sort_order`),
  KEY `idx_projects_image_id` (`image_id`),
  CONSTRAINT `fk_projects_image`
    FOREIGN KEY (`image_id`) REFERENCES `images` (`id`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. social_links: Optional extra social profiles (LinkedIn, Facebook, etc.)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `social_links` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `platform` VARCHAR(100) NOT NULL,
  `icon_class` VARCHAR(100) NOT NULL DEFAULT 'fa-solid fa-link',
  `url` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_social_links_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. admins: Stores admin login accounts (populated once by setup.php)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. sessions: Stores PHP admin sessions in MySQL instead of local temp files
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sessions` (
  `id` VARCHAR(128) NOT NULL,
  `data` MEDIUMBLOB NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. login_attempts: Tracks failed login attempts by IP/username in MySQL
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(50) NOT NULL DEFAULT '',
  `attempts` INT NOT NULL DEFAULT 0,
  `locked_until` DATETIME DEFAULT NULL,
  `last_attempt_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ip_address` (`ip_address`),
  KEY `idx_login_attempts_last_attempt` (`last_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Starter Content (Monirul Islam Samir)
-- Using INSERT IGNORE so re-importing won't overwrite your later edits.
-- ============================================================================

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
  -- General
  ('logo_text', 'Monirul Islam Samir'),
  ('site_title', 'Monirul Islam Samir | Student & Aspiring Full-Stack Web Developer'),
  ('meta_description', 'Portfolio of Monirul Islam Samir, a student and aspiring full-stack web developer building practical web applications with PHP and MySQL.'),
  ('footer_copyright', '© 2026 Monirul Islam Samir. All rights reserved.'),

  -- Hero
  ('hero_name', 'Monirul Islam Samir'),
  ('hero_role', 'Student & Aspiring Full-Stack Web Developer'),
  ('hero_tagline', 'Building simple, useful web applications with PHP and MySQL.'),
  ('hero_btn1_text', 'View Projects'),
  ('hero_btn1_link', '#projects'),
  ('hero_btn2_text', 'Contact Me'),
  ('hero_btn2_link', '#contact'),

  -- About
  ('about_bio', 'I''m a student passionate about web development, with a focus on building practical, database-driven applications using PHP and MySQL. I enjoy turning real-world needs, like healthcare access and education management, into clean, user-friendly systems. I''m constantly learning and improving my front-end and back-end skills, and I''m looking for opportunities to grow through internships and collaborative projects.'),
  ('profile_image_id', ''),
  ('profile_image_alt', 'Portrait of Monirul Islam Samir'),

  -- Contact
  ('contact_phone', '01234567890'),
  ('contact_email', 'samir.codemaxx@gmail.com'),
  ('contact_github', 'https://github.com/Samir-Codes'),

  -- Theme (Default palette: Deep Navy, Soft White, Teal Accent)
  ('theme_navy', '#0F172A'),
  ('theme_soft_white', '#F8FAFC'),
  ('theme_accent', '#14B8A6');

-- Starter Skills (only inserted if the skills table is empty)
INSERT INTO `skills` (`name`, `icon_class`, `sort_order`)
SELECT * FROM (
  SELECT 'HTML' AS name, 'fa-brands fa-html5' AS icon_class, 1 AS sort_order
  UNION ALL SELECT 'CSS', 'fa-brands fa-css3-alt', 2
  UNION ALL SELECT 'JavaScript', 'fa-brands fa-js', 3
  UNION ALL SELECT 'PHP', 'fa-brands fa-php', 4
  UNION ALL SELECT 'MySQL', 'fa-solid fa-database', 5
) AS starter_skills
WHERE NOT EXISTS (SELECT 1 FROM `skills`);

-- Starter Projects (only inserted if the projects table is empty)
INSERT INTO `projects` (`title`, `description`, `tech_tags`, `image_id`, `image_alt`, `github_url`, `sort_order`)
SELECT * FROM (
  SELECT
    'Blood Donation System' AS title,
    'A web application that connects blood donors with people in need. Features include donor registration, searching donors by blood group, and an admin panel to manage records.' AS description,
    'PHP, MySQL, HTML, CSS, JavaScript' AS tech_tags,
    NULL AS image_id,
    'Blood Donation System application preview' AS image_alt,
    'https://github.com/Samir-Codes' AS github_url,
    1 AS sort_order
  UNION ALL
  SELECT
    'Doctor Appointment System',
    'A platform where patients can browse doctors and book appointments online, while admins manage doctors and schedules.',
    'PHP, MySQL, HTML, CSS, JavaScript',
    NULL,
    'Doctor Appointment System application preview',
    'https://github.com/Samir-Codes',
    2
  UNION ALL
  SELECT
    'Student Admission System',
    'A system that lets students apply online and lets administrators review, approve, and manage admission applications.',
    'PHP, MySQL, HTML, CSS, JavaScript',
    NULL,
    'Student Admission System application preview',
    'https://github.com/Samir-Codes',
    3
) AS starter_projects
WHERE NOT EXISTS (SELECT 1 FROM `projects`);
