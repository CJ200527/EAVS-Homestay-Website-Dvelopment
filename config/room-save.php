<?php
require_once __DIR__ . '/image.php';

function room_save_bytes($value) {
    $value = trim((string)$value);
    if (!preg_match('/^([0-9]+)([KMG]?)$/iD', $value, $m)) return 0;
    return (int)$m[1] * (1024 ** ([''=>0,'K'=>1,'M'=>2,'G'=>3][strtoupper($m[2])]));
}
function room_save_limits() {
    $upload = room_save_bytes(ini_get('upload_max_filesize'));
    return ['files'=>max(0,(int)ini_get('max_file_uploads')), 'post'=>room_save_bytes(ini_get('post_max_size')), 'file'=>$upload ? min(IMAGE_MAX_BYTES,$upload) : IMAGE_MAX_BYTES];
}
function room_save_areas() { return ['outside','room','dining','bathroom','kitchen']; }
function room_save_file_fields() { return array_merge(['profile','cover'], array_map(fn($a)=>'gallery_'.$a,room_save_areas())); }

function room_save_uploads($post, $files, $limits, $contentLength = 0) {
    if ($limits['post'] > 0 && $contentLength > $limits['post']) throw new InvalidArgumentException('The upload exceeds the total server request limit. Choose fewer or smaller files. Nothing was saved.');
    if (($post['room_form_end'] ?? null) !== '1') throw new InvalidArgumentException('The form was incomplete or exceeded the server request limit. Reload and try fewer files or amenity rows. Nothing was saved.');
    $fields = room_save_file_fields(); $out = array_fill_keys($fields, []); $count = 0; $bytes = 0;
    foreach ($files as $field=>$file) {
        if (!in_array($field,$fields,true) || !is_array($file)) throw new InvalidArgumentException('Unknown or malformed room upload field.');
        $multiple = str_starts_with($field,'gallery_');
        foreach (['name','type','tmp_name','error','size'] as $key) {
            if (!array_key_exists($key,$file) || ($multiple !== is_array($file[$key]))) throw new InvalidArgumentException('Malformed room upload.');
            if ($multiple && (array_keys($file[$key]) !== array_keys($file['name']) || !array_is_list($file[$key]))) throw new InvalidArgumentException('Malformed gallery upload list.');
        }
        $rows = [];
        if ($multiple) foreach ($file['name'] as $i=>$name) {
            $one=[]; foreach (['name','type','tmp_name','error','size'] as $key) $one[$key]=$file[$key][$i]; $rows[]=$one;
        } else $rows[]=$file;
        foreach ($rows as $one) {
            foreach (['name','type','tmp_name'] as $key) if (!is_string($one[$key])) throw new InvalidArgumentException('Malformed upload text.');
            if (!is_int($one['error']) || !is_int($one['size']) || $one['size']<0) throw new InvalidArgumentException('Malformed upload metadata.');
            if ($one['error']===UPLOAD_ERR_NO_FILE) {
                if ($one['name']!=='' || $one['tmp_name']!=='' || $one['size']!==0) throw new InvalidArgumentException('An upload was not received completely. Reselect the files.');
                continue;
            }
            $count++; $bytes+=$one['size'];
            if ($one['error']!==UPLOAD_ERR_OK) throw new InvalidArgumentException(image_upload_message($one['error']));
            if ($one['name']==='' || $one['size']===0 || $one['size']>$limits['file']) throw new InvalidArgumentException('Each image must be nonempty and within the displayed file limit.');
            if (!preg_match('/\.(jpe?g|png|webp)$/iD',$one['name'])) throw new InvalidArgumentException('Choose JPG, PNG or WebP images.');
            $out[$field][]=$one;
        }
    }
    $enhanced = ($post['upload_enhanced']??'')==='1';
    if (isset($post['upload_enhanced']) && !in_array($post['upload_enhanced'],['','1'],true)) throw new InvalidArgumentException('Invalid upload integrity marker.');
    if ($enhanced) {
        $expected=$post['upload_expected']??null;
        if (!is_array($expected) || count($expected)!==count($fields) || array_diff(array_keys($expected),$fields)) throw new InvalidArgumentException('Missing upload counts. Reload the form.');
        foreach ($fields as $field) {
            $n=$expected[$field]??null;
            if (!is_string($n) || !preg_match('/^(0|[1-9][0-9]*)$/D',$n) || (int)$n!==count($out[$field])) throw new InvalidArgumentException('The server did not receive every selected file. Reselect fewer files; nothing was saved.');
        }
    }
    if ($count>$limits['files'] || (!$enhanced && $count>0 && $count>=$limits['files'])) throw new InvalidArgumentException('Too many files for one save, or the server may have truncated them. Save fewer than '.$limits['files'].' files without JavaScript. Nothing was saved.');
    if ($limits['post']>0 && $bytes>$limits['post']) throw new InvalidArgumentException('Selected files exceed the total request limit.');
    return $out;
}
function room_save_fields($post) {
    $out=[];
    foreach (['room_name'=>100,'color'=>50,'description'=>65535,'bed_type'=>120,'perk_note'=>160,'capacity'=>10,'price'=>20] as $key=>$max) {
        $v=$post[$key]??'';
        if (!is_string($v) || strlen($v)>$max || !preg_match('//u',$v)) throw new InvalidArgumentException('Invalid or too long '.str_replace('_',' ',$key).'.');
        $out[$key]=trim($v);
    }
    if (strlen($out['room_name'])<2) throw new InvalidArgumentException('Room name needs at least two characters.');
    if (!preg_match('/^[1-9][0-9]*$/D',$out['capacity']) || (int)$out['capacity']>20) throw new InvalidArgumentException('Capacity must be between 1 and 20.');
    if (!preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/D',$out['price'])) throw new InvalidArgumentException('Price must be a nonnegative amount with up to two decimal places.');
    $out['capacity']=(int)$out['capacity']; $out['price']=(float)$out['price'];
    $out['amenities']=room_amenities_encode($post['amenity_label']??[], $post['amenity_icon']??[]);
    if (isset($post['remove_profile']) && $post['remove_profile']!=='1') throw new InvalidArgumentException('Invalid front-photo removal.');
    if (isset($post['gallery_area']) || isset($post['gallery'])) throw new InvalidArgumentException('The room editor changed. Reload it before saving gallery photos.');
    return $out;
}
function room_save_stmt($conn, $sql, $types='', $values=[]) {
    $st=$conn->prepare($sql);
    if (!$st) throw new RuntimeException('Could not prepare room save.');
    if ($types) $st->bind_param($types,...$values);
    if (!$st->execute()) { $st->close(); throw new RuntimeException('Could not complete room save.'); }
    return $st;
}
function room_save_cleanup_old($conn, $paths) {
    foreach (array_unique(array_filter($paths)) as $path) {
        if (!str_starts_with($path,'assets/images/rooms/') || str_contains($path,'..') || str_contains($path,'\\')) continue;
        $st=room_save_stmt($conn,'SELECT id FROM rooms WHERE image_urls=? OR profile_image=? LIMIT 1','ss',[$path,$path]);
        $used=$st->get_result()->num_rows>0; $st->close();
        if ($used) continue;
        $st=room_save_stmt($conn,'SELECT id FROM room_images WHERE path=? LIMIT 1','s',[$path]);
        $used=$st->get_result()->num_rows>0; $st->close();
        if (!$used) image_delete($path);
    }
}
function room_save($conn, $post, $files, $contentLength = 0) {
    $uploads=room_save_uploads($post,$files,room_save_limits(),$contentLength);
    $f=room_save_fields($post); $action=$post['action']??'';
    if (!in_array($action,['create','update'],true)) throw new InvalidArgumentException('Invalid room action.');
    $id=0;
    if ($action==='update') {
        if (!is_string($post['id']??null) || !preg_match('/^[1-9][0-9]*$/D',$post['id']) || filter_var($post['id'],FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Invalid room ID.');
        $id=(int)$post['id'];
    }
    $staged=[]; $oldPaths=[];
    if (!$conn->begin_transaction()) throw new RuntimeException('Could not start room save.');
    try {
        $old=[]; $saved=[];
        if ($id) {
            $st=room_save_stmt($conn,'SELECT * FROM rooms WHERE id=? FOR UPDATE','i',[$id]); $old=$st->get_result()->fetch_assoc(); $st->close();
            if (!$old) throw new InvalidArgumentException('Room not found.');
            $st=room_save_stmt($conn,'SELECT id,path,area,sort_order FROM room_images WHERE room_id=? ORDER BY sort_order,id FOR UPDATE','i',[$id]); $saved=$st->get_result()->fetch_all(MYSQLI_ASSOC); $st->close();
        }
        $removed=$post['remove_images']??[]; $moves=$post['area']??[]; $counts=[];
        foreach (room_save_areas() as $area) $counts[$area]=count($uploads['gallery_'.$area]);
        room_gallery_validate($saved,$removed,$moves,$counts);
        $cover=$old['image_urls']??''; $front=$old['profile_image']??null;
        if (!$cover && !$uploads['cover']) throw new InvalidArgumentException('A fallback cover photo is required.');
        if (!empty($post['remove_profile'])) { $oldPaths[]=$front; $front=null; }
        $new=[];
        foreach ($uploads as $field=>$list) foreach ($list as $file) {
            $error=''; $path=image_store($file,'assets/images/rooms','room',$error,2000);
            if (!$path) throw new InvalidArgumentException($error?:'An image could not be saved.');
            $staged[]=$path; $new[$field][]=$path;
        }
        if (!empty($new['cover'])) { $oldPaths[]=$cover; $cover=$new['cover'][0]; }
        if (!empty($new['profile'])) { $oldPaths[]=$front; $front=$new['profile'][0]; }
        $values=[$f['room_name'],$f['color'],$f['capacity'],$f['price'],$f['description'],$cover,$front,$f['bed_type'],$f['amenities'],$f['perk_note']];
        if ($id) {
            $values[]=$id;
            $st=room_save_stmt($conn,'UPDATE rooms SET room_name=?,color=?,capacity=?,price_per_night=?,description=?,image_urls=?,profile_image=?,bed_type=?,amenities=?,perk_note=? WHERE id=?','ssidssssssi',$values);
        } else {
            $st=room_save_stmt($conn,"INSERT INTO rooms (room_name,color,capacity,price_per_night,description,image_urls,profile_image,bed_type,amenities,perk_note,status) VALUES (?,?,?,?,?,?,?,?,?,?,'pending')",'ssidssssss',$values);
            $id=(int)$conn->insert_id;
        }
        $st->close(); $order=0; $removeMap=array_fill_keys(array_map('intval',$removed),true);
        foreach ($saved as $row) {
            $photoId=(int)$row['id']; $order=max($order,(int)$row['sort_order']);
            if (isset($removeMap[$photoId])) {
                $st=room_save_stmt($conn,'DELETE FROM room_images WHERE id=? AND room_id=?','ii',[$photoId,$id]); $st->close(); $oldPaths[]=$row['path'];
            } elseif (isset($moves[$photoId]) && $moves[$photoId]!==room_photo_area($row)) {
                $st=room_save_stmt($conn,'UPDATE room_images SET area=? WHERE id=? AND room_id=?','sii',[$moves[$photoId],$photoId,$id]); $st->close();
            }
        }
        foreach (room_save_areas() as $area) foreach ($new['gallery_'.$area]??[] as $path) {
            $order++; $st=room_save_stmt($conn,'INSERT INTO room_images (room_id,path,area,sort_order) VALUES (?,?,?,?)','issi',[$id,$path,$area,$order]); $st->close();
        }
        if (!$conn->commit()) throw new RuntimeException('Could not commit room save.');
    } catch (Throwable $e) {
        $conn->rollback();
        foreach ($staged as $path) image_delete($path);
        throw $e;
    }
    // A post-commit cleanup failure must not invite duplicate submissions of a successful save.
    try { room_save_cleanup_old($conn,$oldPaths); } catch (Throwable $e) { error_log('Room old-media cleanup: '.$e->getMessage()); }
    return $id;
}
