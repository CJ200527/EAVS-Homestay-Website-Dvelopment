<?php
if (PHP_SAPI !== 'cli') exit(1);
if (!str_contains((string)ini_get('disable_functions'), 'imagejpeg')) {
    fwrite(STDERR, "Run php -d disable_functions=imagejpeg tools/test-image-failure.php\n"); exit(1);
}
if (!function_exists('imagejpeg')) {
    function imagejpeg($image, $path, $quality) { file_put_contents($path, 'partial encoding'); return false; }
}
require_once __DIR__.'/../config/image.php';
$path = tempnam(sys_get_temp_dir(), 'eavs-image-');
try {
    copy(__DIR__.'/../assets/images/room1/Room 1 Front View.jpg', $path);
    $jpg = $path.'.jpg';
    rename($path, $jpg); $path = $jpg;
    $result = image_shrink($path, 'jpg', 1, 85);
    if ($result !== null) throw new RuntimeException('Failed encoder returned a usable-looking path');
    if (is_file($path)) throw new RuntimeException('Failed staged image remains');
    print "PASS JPEG processing failure returns null and cleans its partial file\n";
} finally { if (is_file($path)) unlink($path); }
