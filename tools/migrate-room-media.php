<?php
// Development XAMPP only. CLI dry-run by default; --apply explicitly writes.
// Never run on production. No schema changes, image operations or deletions.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$args = array_slice($argv, 1);
if ($args !== [] && $args !== ['--apply'] && $args !== ['--dry-run']) {
    fwrite(STDERR, "Usage: php tools/migrate-room-media.php [--dry-run|--apply]\n");
    exit(1);
}
$apply = $args === ['--apply'];
// Intentionally do not load deployment DB configuration or accept remote hosts.
$xamppPhp = realpath('C:/xampp/php/php.exe');
if (!$xamppPhp || strcasecmp(str_replace('\\','/', PHP_BINARY), str_replace('\\','/', $xamppPhp)) !== 0
    || !is_file(__DIR__ . '/../install.php') || !is_file(__DIR__ . '/../database.sql')) {
    fwrite(STDERR, "Refusing: use the local C:/xampp/php/php.exe development checkout only.\n");
    exit(1);
}
require_once __DIR__ . '/../config/helpers.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = null;
$inTransaction = false;
try {
    $db = new mysqli('localhost', 'root', '', 'eavs_homestay');
    $db->set_charset('utf8mb4');
    foreach ($db->query("SHOW TABLE STATUS WHERE Name IN ('rooms','room_images')")->fetch_all(MYSQLI_ASSOC) as $table) {
        if (strcasecmp($table['Engine'], 'InnoDB') !== 0) throw new RuntimeException('Transactional InnoDB tables are required. No schema was changed.');
    }
    $rooms = $db->query('SELECT id,amenities FROM rooms ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    $roomChanges = [];
    foreach ($rooms as $row) {
        $raw = $row['amenities'];
        if ($raw === null || trim($raw) === '') continue;
        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && array_is_list($decoded)) {
            // Validate existing JSON without rewriting it (including formatting).
            foreach ($decoded as $entry) {
                if (!is_array($entry) || !array_key_exists('label', $entry) || !array_key_exists('icon', $entry)) {
                    throw new RuntimeException('Malformed amenity JSON in room ' . $row['id']);
                }
                room_amenities_encode([$entry['label']], [$entry['icon']]);
            }
            continue;
        }
        $entries = room_amenity_entries($row);
        $json = room_amenities_encode(array_column($entries, 'label'), array_column($entries, 'icon'));
        $roomChanges[] = ['original'=>$row, 'amenities'=>$json];
    }
    print ($apply ? 'APPLY' : 'DRY RUN') . ': ' . count($roomChanges) . " amenity conversion(s).\n";
    foreach ($roomChanges as $change) print 'Room ' . $change['original']['id'] . ': ' . $change['amenities'] . "\n";
    if (!$apply) { print "No writes. Review this plan, then explicitly use --apply on local development only.\n"; exit(0); }
    if (!$roomChanges) { print "Nothing to migrate.\n"; exit(0); }

    // Save exact original DB values BEFORE opening the write transaction.
    $backup = __DIR__ . '/room-media-originals-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
    $payload = json_encode([
        'created_at'=>gmdate('c'), 'database'=>'eavs_homestay',
        'rooms'=>array_column($roomChanges, 'original'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $file = fopen($backup, 'xb');
    if (!$file) throw new RuntimeException('Cannot create original-value backup; nothing changed.');
    $written = fwrite($file, $payload);
    $flushed = fflush($file);
    $synced = function_exists('fsync') ? fsync($file) : true;
    fclose($file);
    if ($written !== strlen($payload) || !$flushed || !$synced) throw new RuntimeException('Backup incomplete; nothing changed. Inspect ' . $backup);
    print 'Original-value backup: ' . $backup . "\n";

    $db->begin_transaction();
    $inTransaction = true;
    $roomLock = $db->prepare('SELECT id,amenities FROM rooms WHERE id=? FOR UPDATE');
    $roomUpdate = $db->prepare('UPDATE rooms SET amenities=? WHERE id=?');
    foreach ($roomChanges as $change) {
        $id = (int)$change['original']['id'];
        $roomLock->bind_param('i', $id); $roomLock->execute();
        $current = $roomLock->get_result()->fetch_assoc();
        if (!$current || $current['amenities'] !== $change['original']['amenities']) throw new RuntimeException('Room changed after backup; rolled back. Run a fresh dry-run.');
        $json = $change['amenities'];
        $roomUpdate->bind_param('si', $json, $id); $roomUpdate->execute();
    }
    $db->commit();
    $inTransaction = false;
    print "Migration committed. No media files or schema were changed. Retain the backup.\n";
} catch (Throwable $e) {
    if ($inTransaction && $db) $db->rollback();
    fwrite(STDERR, 'Migration stopped: ' . $e->getMessage() . "\n");
    exit(1);
}
