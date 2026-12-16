<?php
/**
 * image.php
 * ---------
 * Lightweight endpoint that streams uploaded images stored in MySQL (`images` table).
 *
 * Performance & caching rules:
 * - Does NOT load auth/session code or start a PHP session.
 * - Does NOT enable zlib compression (WebP/JPEG/PNG bytes are already compressed).
 * - Sends immutable 1-year cache headers + an ETag based on the image ID so repeat
 *   visits receive HTTP 304 Not Modified without reading the BLOB data from MySQL.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

// Validate ?id= is a positive integer
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($id === false || $id === null) {
    http_response_code(404);
    exit('Image not found.');
}

// Image rows are never edited in place (replacements get a new ID),
// so the ID alone uniquely identifies the image bytes forever.
$etag = '"img-' . $id . '"';

// Return 304 Not Modified immediately if the browser already has this ETag cached,
// avoiding reading the BLOB `data` column from MySQL.
$if_none_match = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($if_none_match !== '' && ($if_none_match === $etag || str_contains($if_none_match, $etag))) {
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    http_response_code(304);
    exit;
}

$pdo  = get_pdo();
$stmt = $pdo->prepare('SELECT mime_type, data FROM images WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('Image not found.');
}

$allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
$mime_type     = in_array($row['mime_type'], $allowed_mimes, true)
    ? $row['mime_type']
    : 'application/octet-stream';

$bytes = (string)$row['data'];

header('Content-Type: ' . $mime_type);
header('Content-Length: ' . strlen($bytes));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);

echo $bytes;
