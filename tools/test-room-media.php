<?php
// Pure tests: no DB connection, uploads, migration or filesystem writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/helpers.php';
$failures = 0;
function media_test($name, $fn) {
    global $failures;
    try { if ($fn() !== true) throw new RuntimeException('assertion failed'); print "PASS $name\n"; }
    catch (Throwable $e) { $failures++; print "FAIL $name: {$e->getMessage()}\n"; }
}
function media_rejects($fn) {
    try { $fn(); } catch (InvalidArgumentException $e) { return true; }
    return false;
}
media_test('explicit icon overrides label inference', function () {
    return room_amenity_icon('Wi-Fi', 'bed') === room_amenity_icon('Bunk beds')
        && room_amenity_icon('Wi-Fi', 'bed') !== room_amenity_icon('Wi-Fi');
});
media_test('catalog includes complete safe SVG for each whitelisted key', function () {
    $catalog = room_amenity_catalog();
    if (array_keys($catalog) !== ['aircon','tv','wifi','water','dining','fridge','scooter','parking','shower','bed','fan','outdoors','check']) return false;
    foreach ($catalog as $item) {
        $doc = new DOMDocument();
        if ($item['label'] === '' || !@$doc->loadXML($item['svg']) || $doc->documentElement->tagName !== 'svg') return false;
    }
    return room_amenity_key('Hot/cold water dispenser') === 'water' && room_amenity_key('Unknown perk') === 'check';
});
media_test('unsafe explicit icon cannot become markup', function () {
    return media_rejects(fn() => room_amenities_encode(['Wi-Fi'], ['<script>alert(1)</script>']))
        && !str_contains(room_amenity_icon('Wi-Fi', '<script>'), '<script>');
});
media_test('legacy newline wording and order survive JSON roundtrip', function () {
    $room = ['amenities' => " Air conditioning \r\n\r\nMini-fridge\nPrivate dining setup\rExtra perk"];
    $entries = room_amenity_entries($room);
    $want = [['label'=>' Air conditioning ','icon'=>'aircon'],['label'=>'Mini-fridge','icon'=>'fridge'],['label'=>'Private dining setup','icon'=>'dining'],['label'=>'Extra perk','icon'=>'check']];
    $json = room_amenities_encode(array_column($entries, 'label'), array_column($entries, 'icon'));
    return $entries === $want && room_amenity_entries(['amenities'=>$json]) === $want
        && room_amenities(['amenities'=>$json]) === array_column($want, 'label');
});
media_test('JSON retains explicit icon and blank form slots skip', function () {
    $json = room_amenities_encode(['Custom wording', '', '  '], ['parking', 'check', 'check']);
    return room_amenity_entries(['amenities'=>$json]) === [['label'=>'Custom wording','icon'=>'parking']];
});
media_test('encoder rejects malformed types, alignment, UTF8 and oversized TEXT', function () {
    foreach ([['Wi-Fi',['wifi']], [[[]],['wifi']], [['x'],[[]]], [['x'],[]], [['x'],['bogus']], [[''],['bogus']], [[str_repeat('x',65536)],['check']], [["\xFF"],['check']]] as [$labels,$icons]) {
        if (!media_rejects(fn() => room_amenities_encode($labels,$icons))) return false;
    }
    return room_amenities_encode([],[]) === '[]';
});
media_test('explicit room defeats filename inference', fn() => room_photo_area(['area'=>'room','path'=>'Kitchen Front View.jpg']) === 'room');
media_test('missing or invalid areas infer filenames', fn() => room_photo_area(['path'=>'Front View.jpg']) === 'outside' && room_photo_area(['area'=>'bogus','path'=>'Kitchen.jpg']) === 'kitchen');
$saved = [['id'=>1,'area'=>'room','path'=>'Dining.jpg'],['id'=>2,'area'=>'outside','path'=>'front.jpg']];
media_test('gallery counts removals moves and uploads in area order', function () use ($saved) {
    return room_gallery_validate($saved, ['2'], ['1'=>'dining'], ['bathroom'=>4]) === ['outside'=>0,'room'=>0,'dining'=>1,'bathroom'=>4,'kitchen'=>0];
});
media_test('gallery rejects foreign removal and move IDs', function () use ($saved) {
    return media_rejects(fn() => room_gallery_validate($saved,[99],[],[])) && media_rejects(fn() => room_gallery_validate($saved,[],[99=>'room'],[]));
});
media_test('gallery rejects invalid areas, counts and malformed IDs', function () use ($saved) {
    return media_rejects(fn() => room_gallery_validate($saved,[],[1=>'unsafe'],[]))
        && media_rejects(fn() => room_gallery_validate($saved,[],[],['unknown'=>1]))
        && media_rejects(fn() => room_gallery_validate($saved,[],[],['room'=>-1]))
        && media_rejects(fn() => room_gallery_validate($saved,[],[],['room'=>'1']))
        && media_rejects(fn() => room_gallery_validate($saved,['1x'],[],[]));
});
media_test('gallery rejects fifth photo in an area', fn() => media_rejects(fn() => room_gallery_validate($saved,[],[],['room'=>4])));
$legacy = [];
for ($id=1; $id<=6; $id++) $legacy[] = ['id'=>$id,'area'=>'room','path'=>"$id.jpg"];
media_test('unchanged legacy excess survives including no-op form area values', fn() => room_gallery_validate($legacy,[],[1=>'room'],['outside'=>0])['room'] === 6);
media_test('any actual change requires resolving every legacy excess', function () use ($legacy) {
    return media_rejects(fn() => room_gallery_validate($legacy,[],[],['outside'=>1]))
        && media_rejects(fn() => room_gallery_validate($legacy,[6],[],[]))
        && room_gallery_validate($legacy,[5,6],[],[])['room'] === 4
        && room_gallery_validate($legacy,[],[5=>'outside',6=>'outside'],[])['outside'] === 2;
});
media_test('cover and fallback stay outside independent of gallery cap', function () {
    return room_media_groups(null,['id'=>1,'profile_image'=>'front.jpg','image_urls'=>'legacy.jpg']) === [
        'outside'=>[['path'=>'front.jpg','area'=>'outside'],['path'=>'legacy.jpg','area'=>'outside']],
        'room'=>[], 'dining'=>[], 'bathroom'=>[], 'kitchen'=>[]
    ] && count(room_media_groups(null,['profile_image'=>'same.jpg','image_urls'=>'same.jpg'])['outside']) === 1;
});
print "$failures failure(s)\n";
exit($failures ? 1 : 0);
