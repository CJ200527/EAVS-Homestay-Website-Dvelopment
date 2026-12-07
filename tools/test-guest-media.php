<?php
if (PHP_SAPI !== 'cli' || strcasecmp(str_replace('\\','/', PHP_BINARY), 'C:/xampp/php/php.exe') !== 0) exit(1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', 'root', '', 'eavs_homestay');
$db->set_charset('utf8mb4');
$name = 'QA-media-' . bin2hex(random_bytes(6));
$id = 0;
$checks = 0;
function verify_media($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
    print "PASS $message\n";
}
function guest_page($page) {
    $html = file_get_contents('http://localhost/EAVS%20Homestay%20Website%20Development/' . $page);
    if ($html === false) throw new RuntimeException('Local page failed: ' . $page);
    if (preg_match('/Warning:|Fatal error:|Notice:/', $html)) throw new RuntimeException('PHP output error: ' . $page);
    return $html;
}
try {
    $amenities = '[{"label":"QA custom comfort","icon":"fan"}]';
    $st = $db->prepare("INSERT INTO rooms(room_name,color,capacity,price_per_night,description,image_urls,amenities,status) VALUES(?,'QA',2,3000,'Disposable automated media fixture','',?,'pending')");
    $st->bind_param('ss', $name, $amenities);
    $st->execute(); $id = $db->insert_id;
    verify_media(!str_contains(guest_page('index.php'), $name), 'Pending fixture is absent from landing');
    $db->query("UPDATE rooms SET status='active' WHERE id=$id");
    $home = guest_page('index.php');
    verify_media(str_contains($home, 'data-room-gallery="'.$id.'"'), 'Approved fixture joins landing gallery');
    verify_media(str_contains($home, 'data-room-id="'.$id.'"'), 'Approved fixture joins offers');
    verify_media(str_contains($home, 'room-details.php?id='.$id), 'Approved fixture joins room cards');
    verify_media(str_contains($home, 'QA custom comfort'), 'Explicit custom amenity reaches landing');
    foreach (['rooms.php','booking.php?room_id='.$id,'room-details.php?id='.$id] as $page) {
        $html = guest_page($page);
        verify_media(str_contains($html, $name), 'Active fixture appears on '.$page);
        verify_media(!preg_match('/<img\b[^>]*\bsrc=""/i', $html), 'No empty image source on '.$page);
        verify_media(str_contains($html, 'Photo coming soon') || str_contains($html, 'No front photo added yet.'), 'Missing-photo message on '.$page);
    }
    $db->query("UPDATE rooms SET status='pending' WHERE id=$id");
    $hidden = guest_page('index.php');
    verify_media(!str_contains($hidden, $name) && !str_contains($hidden, 'data-room-id="'.$id.'"') && !str_contains($hidden, 'data-room-gallery="'.$id.'"'), 'Hidden fixture leaves galleries, cards, and offer rotation');
    $db->query("UPDATE rooms SET status='active' WHERE id=$id");
    verify_media(str_contains(guest_page('index.php'), 'data-room-gallery="'.$id.'"'), 'Reactivated fixture restores its gallery');
    print "$checks checks passed.\n";
} finally {
    if ($id) {
        $st = $db->prepare('DELETE FROM rooms WHERE id=? AND room_name=?');
        $st->bind_param('is', $id, $name); $st->execute();
    }
    $db->close();
}
