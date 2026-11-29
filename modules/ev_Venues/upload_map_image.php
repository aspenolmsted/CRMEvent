<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $current_user;
header('Content-Type: application/json; charset=UTF-8');

if (empty($current_user) || empty($current_user->id)) {
    http_response_code(403);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['map_image'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No image file uploaded']);
    exit;
}

$file = $_FILES['map_image'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload error code: ' . (int) $file['error']]);
    exit;
}

$allowedMimes = [
    'image/png'     => 'png',
    'image/jpeg'    => 'jpg',
    'image/webp'    => 'webp',
    'image/svg+xml' => 'svg',
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($file['tmp_name']);
if (!isset($allowedMimes[$mime])) {
    http_response_code(415);
    echo json_encode(['error' => 'Unsupported image type. Use PNG, JPG, WebP, or SVG.']);
    exit;
}

$ext       = $allowedMimes[$mime];
$suiteRoot = rtrim(dirname(__DIR__, 2), '/\\');
$uploadDir = $suiteRoot . '/custom/venue_maps';

if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to create custom/venue_maps directory']);
    exit;
}
@chmod($uploadDir, 0755);

$safeName = 'venue_' . bin2hex(random_bytes(8)) . '.' . $ext;
$destPath = $uploadDir . '/' . $safeName;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to move uploaded file']);
    exit;
}
@chmod($destPath, 0644);

$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$publicUrl = $scriptDir . '/custom/venue_maps/' . $safeName;

echo json_encode([
    'success' => true,
    'url'     => $publicUrl,
]);
exit;