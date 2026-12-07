<?php
// config/image.php — one image pipeline for room photos and payment proofs (v0.15).
// Limit: 50MB per file (php.ini upload_max_filesize=50M, post_max_size=256M).
// When GD is loaded (extension=gd) photos are shrunk to a web size so 50MB camera
// files do not stay 50MB on disk. Without GD the original file is kept untouched.
require_once __DIR__ . '/helpers.php';

const IMAGE_MAX_BYTES = 52428800; // 50MB

function image_upload_message($code) {
    return match ((int)$code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The image is larger than the server limit (50MB).',
        UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server upload folder is missing.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not save the file.',
        UPLOAD_ERR_EXTENSION => 'The upload was blocked by the server.',
        default => 'The upload failed. Please try again.',
    };
}

// Save an uploaded image under $relDir and return its web path, or null + $err.
function image_store($file, $relDir, $prefix, &$err, $maxSide = 2000, $quality = 85) {
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $code = (int)($file['error'] ?? UPLOAD_ERR_OK);
    if ($code !== UPLOAD_ERR_OK) { $err = image_upload_message($code); return null; }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $err = 'Image must be a jpg, png or webp file.'; return null; }
    if (($file['size'] ?? 0) <= 0) { $err = 'The image file is empty.'; return null; }
    if (($file['size'] ?? 0) > IMAGE_MAX_BYTES) { $err = 'Image must be 50MB or smaller.'; return null; }
    $relDir = trim(str_replace('\\', '/', $relDir), '/');
    $dir = __DIR__ . '/../' . $relDir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { $err = 'Could not create the image folder.'; return null; }
    $base = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $abs = $dir . '/' . $base . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
    if (!move_uploaded_file($file['tmp_name'], $abs)) { $err = 'Could not save the uploaded image.'; return null; }
    // The bytes must really be an image, not just carry an image extension.
    $info = @getimagesize($abs);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        @unlink($abs); $err = 'That file is not a valid JPG, PNG or WebP image.'; return null;
    }
    $abs = image_shrink($abs, $ext, $maxSide, $quality);
    if ($abs === null) { $err = 'Could not process the image. Please select it again and retry.'; return null; }
    return $relDir . '/' . basename($abs);
}

// Resize in place with GD; re-encodes to .jpg when it scales an image down.
function image_shrink($abs, $ext, $maxSide, $quality) {
    if (!function_exists('imagecreatetruecolor')) return $abs;
    $loaders = ['jpg' => 'imagecreatefromjpeg', 'jpeg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'];
    $load = $loaders[$ext] ?? null;
    if (!$load || !function_exists($load)) return $abs;
    $info = @getimagesize($abs);
    if (!$info) return $abs;
    $w = (int)$info[0]; $h = (int)$info[1];
    if ($w <= 0 || $h <= 0) return $abs;
    if ($w <= $maxSide && $h <= $maxSide && filesize($abs) <= 700 * 1024) return $abs;
    $scale = min(1, $maxSide / max($w, $h));
    $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
    $src = @$load($abs);
    if (!$src) return $abs;
    $dst = imagecreatetruecolor($nw, $nh);
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $out = preg_replace('/\.[a-z]+$/i', '.jpg', $abs);
    $ok = @imagejpeg($dst, $out, $quality);
    imagedestroy($src); imagedestroy($dst);
    if (!$ok) {
        @unlink($out);
        if ($out !== $abs) @unlink($abs);
        return null;
    }
    if ($out !== $abs) @unlink($abs);
    return $out;
}

// Delete an app-uploaded file. Never touches originals in room1/room2/outside.
function image_delete($relPath) {
    $rel = ltrim(str_replace('\\', '/', (string)$relPath), '/');
    if ($rel === '' || strpos($rel, '..') !== false) return false;
    $allowed = ['assets/images/rooms/', 'assets/images/profiles/', 'uploads/proofs/'];
    $ok = false;
    foreach ($allowed as $prefix) if (strpos($rel, $prefix) === 0) { $ok = true; break; }
    if (!$ok) return false;
    $abs = __DIR__ . '/../' . $rel;
    return is_file($abs) ? @unlink($abs) : false;
}
