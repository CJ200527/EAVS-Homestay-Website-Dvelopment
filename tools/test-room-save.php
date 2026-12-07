<?php
$testServer = PHP_SAPI === 'cli-server' && getenv('EAV_ROOM_SAVE_TEST_TOKEN') && ($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1';
if (PHP_SAPI !== 'cli' && !$testServer) { http_response_code(403); exit; }
$module = __DIR__ . '/../config/room-save.php';
if (!is_file($module)) { fwrite(STDERR, "FAIL: transactional room save/request validation is missing\n"); exit(1); }
require_once $module;
$checks = 0;
function check($ok, $label) { global $checks; if (!$ok) throw new RuntimeException($label); $checks++; }
function rejects($fn, $label) { try { $fn(); } catch (InvalidArgumentException $e) { check(true, $label); return; } throw new RuntimeException($label); }
function upload_fixture($count) {
    $f = ['name'=>[], 'type'=>[], 'tmp_name'=>[], 'error'=>[], 'size'=>[]];
    for ($i=0; $i<$count; $i++) { $f['name'][]="photo$i.jpg"; $f['type'][]='image/jpeg'; $f['tmp_name'][]='/not-an-upload'; $f['error'][]=0; $f['size'][]=100; }
    return $f;
}
function test_room_tables($conn) {
    $conn->query("CREATE TEMPORARY TABLE rooms (id INT AUTO_INCREMENT PRIMARY KEY,room_name VARCHAR(100),color VARCHAR(50),capacity INT,price_per_night DECIMAL(10,2),description TEXT,image_urls TEXT,profile_image VARCHAR(255),status VARCHAR(20),bed_type VARCHAR(120),amenities TEXT,perk_note VARCHAR(160),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $conn->query("CREATE TEMPORARY TABLE room_images (id INT AUTO_INCREMENT PRIMARY KEY,room_id INT,path VARCHAR(255),area VARCHAR(20),sort_order INT) ENGINE=InnoDB");
    $conn->query("INSERT INTO rooms (id,room_name,color,capacity,price_per_night,description,image_urls,profile_image,status,amenities) VALUES (1,'Original','Blue',10,3000,'Original description','assets/images/room1/original.jpg','assets/images/outside/front.jpg','active','Wi-Fi'),(2,'Other','Red',10,3000,'Other','assets/images/room2/original.jpg',NULL,'pending','')");
    $conn->query("INSERT INTO room_images(id,room_id,path,area,sort_order) VALUES (1,1,'assets/images/room1/one.jpg','room',1),(2,2,'assets/images/room2/two.jpg','room',1)");
}
if ($testServer) {
    $route=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
    if (preg_match('~^/assets/[a-zA-Z0-9_./ -]+\.(css|js|jpg|png|webp)$~D',$route) && !str_contains($route,'..')) return false;
    if (!hash_equals(getenv('EAV_ROOM_SAVE_TEST_TOKEN'),(string)($_GET['token']??''))) { http_response_code(403); exit; }
    require __DIR__.'/../config/db.php';
    test_room_tables($conn);
    if ($route==='/admin/rooms.php') {
        $conn->query("CREATE TEMPORARY TABLE admins (id INT,role VARCHAR(20),active INT,pending INT,name VARCHAR(100),photo VARCHAR(255),reduce_motion INT,chime INT)");
        $conn->query("INSERT INTO admins VALUES (987654,'admin',1,0,'Room editor test','',1,0)");
        $conn->query("CREATE TEMPORARY TABLE bookings (id INT,room_id INT,guest_name VARCHAR(100),check_in DATE,check_out DATE,booking_status VARCHAR(20),created_at DATETIME,payment_verified_at DATETIME)");
        session_id('room-save-test-'.bin2hex(random_bytes(12)));
        require __DIR__.'/../config/session.php';
        $_SESSION=['admin'=>'Room editor test','admin_id'=>987654,'admin_role'=>'admin'];
        // Render only temporary records, with existing local imagery; never update an owner row.
        $photo=$conn->real_escape_string('assets/images/outside/Eavs Homestay Outside View angle 1.jpg');
        $conn->query("UPDATE rooms SET image_urls='$photo',profile_image='$photo'");
        $conn->query("UPDATE room_images SET path='$photo'");
        register_shutdown_function(function() use($conn) {
            $paths=[];
            foreach($conn->query('SELECT image_urls,profile_image FROM rooms')->fetch_all(MYSQLI_ASSOC) as $row) { $paths[]=$row['image_urls']; $paths[]=$row['profile_image']; }
            foreach($conn->query('SELECT path FROM room_images')->fetch_all(MYSQLI_ASSOC) as $row) $paths[]=$row['path'];
            foreach(array_unique(array_filter($paths)) as $path) if(str_starts_with($path,'assets/images/rooms/')) image_delete($path);
        });
        chdir(__DIR__.'/../admin');
        require __DIR__.'/../admin/rooms.php';
        session_destroy(); exit;
    }
    header('Content-Type: application/json');
    $before=glob(__DIR__.'/../assets/images/rooms/room_*')?:[]; $generated=[];
    try {
        $post=['action'=>'update','id'=>'1','room_name'=>'Uploaded title','color'=>'Blue','capacity'=>'10','price'=>'3000','description'=>'Updated','bed_type'=>'Bunks','amenity_label'=>['Custom'],'amenity_icon'=>['wifi'],'perk_note'=>'Note','room_form_end'=>'1'];
        if ($route==='/rollback') {
            $post['remove_images']=['1']; $post['remove_profile']='1';
            rejects(fn()=>room_save($conn,$post,$_FILES,(int)$_SERVER['CONTENT_LENGTH']),'Second invalid image rejects save');
            check($conn->query('SELECT room_name FROM rooms WHERE id=1')->fetch_assoc()['room_name']==='Original','Rollback preserves original room');
            check($conn->query('SELECT COUNT(*) c FROM room_images WHERE room_id=1')->fetch_assoc()['c']==1,'Rollback preserves saved gallery');
            check(!array_diff(glob(__DIR__.'/../assets/images/rooms/room_*')?:[],$before),'Rollback deletes newly staged first image');
        } elseif ($route==='/write-failure') {
            $conn->query("ALTER TABLE room_images ADD CONSTRAINT room_test_failure CHECK (area <> 'kitchen')");
            try { room_save($conn,$post,$_FILES,(int)$_SERVER['CONTENT_LENGTH']); throw new RuntimeException('Expected database failure'); }
            catch(mysqli_sql_exception $e) { check(true,'Gallery write failure propagates'); }
            check($conn->query('SELECT room_name FROM rooms WHERE id=1')->fetch_assoc()['room_name']==='Original','Database failure rolls back room write');
            check($conn->query('SELECT COUNT(*) c FROM room_images WHERE room_id=1')->fetch_assoc()['c']==1,'Database failure rolls back earlier gallery writes');
            check(!array_diff(glob(__DIR__.'/../assets/images/rooms/room_*')?:[],$before),'Database failure cleans all newly staged files');
        } elseif ($route==='/create') {
            $post['action']='create'; $id=room_save($conn,$post,$_FILES,(int)$_SERVER['CONTENT_LENGTH']);
            $row=$conn->query('SELECT * FROM rooms WHERE id='.(int)$id)->fetch_assoc();
            $generated[]=$row['image_urls']; if($row['profile_image']) $generated[]=$row['profile_image'];
            $gallery=$conn->query('SELECT * FROM room_images WHERE room_id='.(int)$id)->fetch_all(MYSQLI_ASSOC);
            foreach($gallery as $g) $generated[]=$g['path'];
            check($row['status']==='pending','Create is always Pending');
            check(count($gallery)===2 && $gallery[0]['area']==='outside' && $gallery[1]['area']==='kitchen','Create stores all uploaded areas');
            foreach($generated as $path) check(is_file(__DIR__.'/../'.$path),'Committed image exists');
            $shared=$row['image_urls'];
            $st=$conn->prepare('UPDATE rooms SET image_urls=? WHERE id=2'); $st->bind_param('s',$shared); $st->execute();
            room_save_cleanup_old($conn,[$shared]); check(is_file(__DIR__.'/../'.$shared),'Referenced main file cannot be deleted');
            $st=$conn->prepare('UPDATE rooms SET image_urls=NULL WHERE image_urls=?'); $st->bind_param('s',$shared); $st->execute();
            $st=$conn->prepare("INSERT INTO room_images(room_id,path,area,sort_order) VALUES (2,?,'room',2)"); $st->bind_param('s',$shared); $st->execute();
            room_save_cleanup_old($conn,[$shared]); check(is_file(__DIR__.'/../'.$shared),'Referenced gallery file cannot be deleted');
            $st=$conn->prepare('DELETE FROM room_images WHERE path=?'); $st->bind_param('s',$shared); $st->execute();
            room_save_cleanup_old($conn,[$shared]); check(!is_file(__DIR__.'/../'.$shared),'Unreferenced app media is deleted');
        } else throw new RuntimeException('Unknown test route');
        print json_encode(['ok'=>true,'checks'=>$checks]);
    } catch(Throwable $e) { http_response_code(500); print json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
    finally { foreach($generated as $path) image_delete($path); $conn->close(); }
    exit;
}
$limits = ['files'=>20, 'post'=>268435456, 'file'=>52428800];
$expected = array_fill_keys(['profile','cover','gallery_outside','gallery_room','gallery_dining','gallery_bathroom','gallery_kitchen'], '0');
$p = ['room_form_end'=>'1', 'upload_enhanced'=>'1', 'upload_expected'=>$expected];
rejects(fn()=>room_save_uploads([], [], $limits, 268435457), 'Oversized empty POST cannot save');
rejects(fn()=>room_save_uploads([], [], $limits, 0), 'Missing end marker cannot save');
$truncated=$p; $truncated['upload_expected']['gallery_room']='2';
rejects(fn()=>room_save_uploads($truncated, ['gallery_room'=>upload_fixture(1)], $limits, 100), 'PHP file truncation cannot silently lose one file');
$atLimit=$p; foreach (['outside','room','dining','bathroom','kitchen'] as $a) { $atLimit['upload_expected']['gallery_'.$a]='4'; $twenty['gallery_'.$a]=upload_fixture(4); }
check(count(room_save_uploads($atLimit,$twenty,$limits,2000)['gallery_room'])===4, 'Enhanced exact file limit is accepted');
rejects(fn()=>room_save_uploads(['room_form_end'=>'1'], $twenty, $limits, 2000), 'Unenhanced exact limit is conservatively rejected');
$over=$atLimit; $over['upload_expected']['profile']='1'; $tooMany=$twenty; $tooMany['profile']=['name'=>'front.jpg','type'=>'image/jpeg','tmp_name'=>'/not-an-upload','error'=>0,'size'=>100];
rejects(fn()=>room_save_uploads($over,$tooMany,$limits,2000), 'Main photos count toward request limit');
rejects(fn()=>room_save_uploads($p,['gallery_attic'=>upload_fixture(1)],$limits,100), 'Unknown gallery field is rejected');
$malformed=upload_fixture(1); $malformed['name'][0]=['nested'];
rejects(fn()=>room_save_uploads($p,['gallery_room'=>$malformed],$limits,100), 'Nested file data is rejected');
$partial=$p; $partial['upload_expected']['gallery_room']='1'; $partialFile=upload_fixture(1); $partialFile['error'][0]=UPLOAD_ERR_PARTIAL;
rejects(fn()=>room_save_uploads($partial,['gallery_room'=>$partialFile],$limits,100), 'Interrupted upload fails atomically');
$ghost=upload_fixture(1); $ghost['error'][0]=UPLOAD_ERR_NO_FILE;
rejects(fn()=>room_save_uploads($p,['gallery_room'=>$ghost],$limits,100), 'A named file cannot silently masquerade as an empty input');
$base=['action'=>'update','id'=>'1','room_name'=>'New title','color'=>'Blue','capacity'=>'10','price'=>'3000.00','description'=>'Changed','bed_type'=>'Bunks','amenity_label'=>['Custom label'],'amenity_icon'=>['wifi'],'perk_note'=>'Note','room_form_end'=>'1'];
check(room_save_fields($base)['amenities']==='[{"label":"Custom label","icon":"wifi"}]', 'Explicit amenity icon survives label changes');
$bad=$base; $bad['capacity']='-1'; rejects(fn()=>room_save_fields($bad), 'Capacity is validated, not clamped');
$bad=$base; $bad['price']='1e100'; rejects(fn()=>room_save_fields($bad), 'Out-of-range price is rejected');
$bad=$base; $bad['room_name']=[]; rejects(fn()=>room_save_fields($bad), 'Array text fields are rejected');
if (in_array('--db', $argv, true)) {
    require __DIR__ . '/../config/db.php';
    // Connection-local tables shadow live names; no owner rows or permanent schema are touched.
    test_room_tables($conn);
    try {
        $bad=$base; $bad['remove_images']=['2']; rejects(fn()=>room_save($conn,$bad,[],0), 'Cannot delete another room photo');
        check($conn->query('SELECT COUNT(*) c FROM room_images')->fetch_assoc()['c']==2,'Foreign photo remains');
        $bad=$base; $bad['remove_profile']='1'; $bad['remove_images']=['1'];
        $broken=['cover'=>['name'=>'broken.jpg','type'=>'image/jpeg','tmp_name'=>'/not-an-upload','error'=>0,'size'=>100]];
        try { room_save($conn,$bad,$broken,100); throw new RuntimeException('Expected upload failure'); }
        catch (InvalidArgumentException $e) { check(true,'Invalid upload rejected'); }
        $row=$conn->query('SELECT * FROM rooms WHERE id=1')->fetch_assoc();
        check($row['room_name']==='Original' && $row['profile_image']==='assets/images/outside/front.jpg','Failed save preserves room and front photo');
        check($conn->query('SELECT COUNT(*) c FROM room_images WHERE room_id=1')->fetch_assoc()['c']==1,'Failed save preserves saved gallery');
        $good=$base; $good['area']=[1=>'outside']; room_save($conn,$good,[],0);
        $row=$conn->query('SELECT * FROM rooms WHERE id=1')->fetch_assoc();
        check($row['room_name']==='New title' && $row['status']==='active','Text update commits without changing approval');
        check($conn->query('SELECT area FROM room_images WHERE id=1')->fetch_assoc()['area']==='outside','Gallery move commits');
        $create=$base; $create['action']='create'; rejects(fn()=>room_save($conn,$create,[],0),'New room requires fallback cover');
        check($conn->query('SELECT COUNT(*) c FROM rooms')->fetch_assoc()['c']==2,'Failed create leaves no partial room');
    } finally { $conn->query('DROP TEMPORARY TABLE room_images'); $conn->query('DROP TEMPORARY TABLE rooms'); $conn->close(); }
}
fwrite(STDOUT,"PASS: $checks room-save checks" . (in_array('--db',$argv,true)?' (including temporary-table transactions)':' (use --db for transaction tests)') . "\n");
