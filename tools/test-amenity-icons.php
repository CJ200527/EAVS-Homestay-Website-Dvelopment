<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/helpers.php';
$failures = 0;
$labels = ['Air conditioning', 'Flat-screen TV', 'Free Wi-Fi', 'Hot/cold water dispenser', 'Private dining setup', 'Mini-fridge', 'Free scooter', 'Parking', 'Hot shower', 'Bunk beds', 'Electric fan', 'Oceanfront lawn', 'Extra perk'];
foreach ($labels as $label) {
    $icon = room_amenity_icon($label);
    $doc = new DOMDocument();
    $valid = str_starts_with($icon, '<svg ') && @$doc->loadXML($icon);
    $svg = $valid ? $doc->documentElement : null;
    $ok = $svg && $svg->getAttribute('viewBox') === '0 0 24 24'
        && $svg->getAttribute('stroke') === 'currentColor'
        && $svg->getAttribute('fill') === 'none'
        && $svg->getAttribute('aria-hidden') === 'true'
        && $svg->getAttribute('focusable') === 'false'
        && $svg->getAttribute('width') !== '' && $svg->getAttribute('height') !== ''
        && $svg->textContent === '';
    if (!$ok) $failures++;
    print ($ok ? 'PASS ' : 'FAIL ') . $label . ' uses a sized, decorative theme SVG' . PHP_EOL;
}
$injected = room_amenity_icon('Air conditioning <script>alert(1)</script>');
$safe = $injected === room_amenity_icon('Air conditioning') && !str_contains($injected, '<script');
if (!$safe) $failures++;
print ($safe ? 'PASS ' : 'FAIL ') . 'Amenity input selects trusted geometry, never becomes SVG markup' . PHP_EOL;
$aliases = room_amenity_icon('Internet') === room_amenity_icon('Wi-Fi')
    && room_amenity_icon('Television') === room_amenity_icon('TV')
    && room_amenity_icon('Unknown extra') === room_amenity_icon('Extra perk');
if (!$aliases) $failures++;
print ($aliases ? 'PASS ' : 'FAIL ') . 'Amenity aliases and unknown-item fallback remain consistent' . PHP_EOL;
exit($failures ? 1 : 0);
