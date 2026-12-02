<?php require 'auth.php'; require '../config/db.php'; require '../config/helpers.php'; require '../config/image.php'; require 'layout.php';
$msg=''; $edit=null; $editGallery=[];
function room_gallery_add($conn, $roomId, $files, &$err) {
  $count=(int)($conn->query("SELECT COUNT(*) c FROM room_images WHERE room_id=".(int)$roomId)->fetch_assoc()['c']);
  $max=(int)($conn->query("SELECT COALESCE(MAX(sort_order),0) m FROM room_images WHERE room_id=".(int)$roomId)->fetch_assoc()['m']);
  $names=(isset($files['name'])&&is_array($files['name']))?$files['name']:[];
  foreach($names as $i=>$n){
    if($n===''||$count>=8) continue;
    $one=['name'=>$n,'type'=>$files['type'][$i]??'','tmp_name'=>$files['tmp_name'][$i]??'','error'=>$files['error'][$i]??UPLOAD_ERR_NO_FILE,'size'=>$files['size'][$i]??0];
    $e2=''; $path=image_store($one,'assets/images/rooms','roomg',$e2,2000);
    if($path){
      $max++; $count++;
      $ins=$conn->prepare("INSERT INTO room_images (room_id,path,sort_order) VALUES (?,?,?)");
      $ins->bind_param('isi',$roomId,$path,$max); $ins->execute(); $ins->close();
    } elseif($e2){ $err=$e2; }
  }
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['action']??'';
  if($action==='create'||$action==='update'){
    $name=trim($_POST['room_name']??''); $color=trim($_POST['color']??'');
    $cap=max(1,(int)($_POST['capacity']??1)); $price=max(0,(float)($_POST['price']??0));
    $desc=trim($_POST['description']??'');
    $bed=trim($_POST['bed_type']??''); $amen=trim($_POST['amenities']??''); $perk=trim($_POST['perk_note']??'');
    if(strlen($name)<2) $msg='Room name is required.';
    else{
      if($action==='create'){
        $img=null;
        if(empty($_FILES['cover']['name'])) $msg='Cover photo is required.';
        if(!$msg) $img=image_store($_FILES['cover'],'assets/images/rooms','room',$msg,2000);
        if($img&&!$msg){
          $st=$conn->prepare("INSERT INTO rooms (room_name,color,capacity,price_per_night,description,image_urls,status,bed_type,amenities,perk_note) VALUES (?,?,?,?,?,?,'pending',?,?,?)");
          $st->bind_param('ssidsssss',$name,$color,$cap,$price,$desc,$img,$bed,$amen,$perk); $st->execute();
          $nid=(int)$conn->insert_id; $st->close();
          room_gallery_add($conn,$nid,$_FILES['gallery']??[],$msg);
          flash('Room added as Pending. It is not visible on the site until you approve it.');
          header('Location: rooms.php?added='.$nid); exit;
        }
      } else {
        $id=(int)($_POST['id']??0);
        $old=$conn->query("SELECT * FROM rooms WHERE id=$id")->fetch_assoc();
        if(!$old) $msg='Room not found.';
        else{
          $img=$old['image_urls'];
          if(!empty($_FILES['cover']['name'])){
            $e2=''; $new=image_store($_FILES['cover'],'assets/images/rooms','room',$e2,2000);
            if($new){ $img=$new; image_delete($old['image_urls']); }
            elseif($e2) $msg=$e2;
          }
          if(!$msg){
            $st=$conn->prepare("UPDATE rooms SET room_name=?,color=?,capacity=?,price_per_night=?,description=?,image_urls=?,bed_type=?,amenities=?,perk_note=? WHERE id=?");
            $st->bind_param('ssidsssssi',$name,$color,$cap,$price,$desc,$img,$bed,$amen,$perk,$id); $st->execute(); $st->close();
            $rm=$_POST['remove_images']??[];
            if($rm){
              $ids=implode(',',array_map('intval',(array)$rm));
              $g=$conn->query("SELECT id,path FROM room_images WHERE room_id=$id AND id IN ($ids)");
              $paths=[]; while($row=$g->fetch_assoc()){ $paths[]=$row['path']; $conn->query("DELETE FROM room_images WHERE id=".(int)$row['id']); }
              foreach($paths as $p) image_delete($p);
            }
            room_gallery_add($conn,$id,$_FILES['gallery']??[],$msg);
            if($msg) flash($msg,'error'); else flash('Room updated.');
            header('Location: rooms.php'); exit;
          }
        }
      }
    }
  } elseif($action==='approve'||$action==='delete'){
    $id=(int)($_POST['id']??0);
    if(!admin_password_ok($conn,(string)($_POST['admin_password']??''))){
      flash('Wrong password — nothing was changed.','error'); header('Location: rooms.php'); exit;
    }
    if($action==='approve'){
      $st=$conn->prepare("UPDATE rooms SET status='active' WHERE id=?"); $st->bind_param('i',$id); $st->execute(); $st->close();
      flash('Room approved — now live on the landing page.'); header('Location: rooms.php'); exit;
    }
    $c=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE room_id=$id AND booking_status IN ('Confirmed','CheckedIn')")->fetch_assoc()['c'];
    if($c>0){ flash("Cannot delete: $c active booking(s) use this room. Cancel or complete them first.",'error'); header('Location: rooms.php'); exit; }
    $paths=[];
    $row=$conn->query("SELECT image_urls FROM rooms WHERE id=$id")->fetch_assoc();
    if($row) $paths[]=$row['image_urls'];
    $g=$conn->query("SELECT path FROM room_images WHERE room_id=$id");
    while($x=$g->fetch_assoc()) $paths[]=$x['path'];
    $st=$conn->prepare("DELETE FROM rooms WHERE id=?"); $st->bind_param('i',$id); $st->execute(); $st->close();
    foreach($paths as $p) image_delete($p);
    flash('Room deleted.'); header('Location: rooms.php'); exit;
  } elseif($action==='deactivate'){
    $id=(int)($_POST['id']??0);
    $st=$conn->prepare("UPDATE rooms SET status='pending' WHERE id=?"); $st->bind_param('i',$id); $st->execute(); $st->close();
    flash('Room hidden from the site. Guests can no longer see it.'); header('Location: rooms.php'); exit;
  }
}
if(isset($_GET['edit'])){ $id=(int)$_GET['edit'];
  $st=$conn->prepare("SELECT * FROM rooms WHERE id=?"); $st->bind_param('i',$id); $st->execute();
  $edit=$st->get_result()->fetch_assoc();
  if($edit){
    $eg=$conn->prepare("SELECT id,path FROM room_images WHERE room_id=? ORDER BY sort_order,id");
    $eg->bind_param('i',$id); $eg->execute();
    $editGallery=$eg->get_result()->fetch_all(MYSQLI_ASSOC);
  }
}
$addedId=(int)($_GET['added']??0); $addedRoom=null;
if($addedId){ $ar=$conn->prepare("SELECT id,room_name FROM rooms WHERE id=?"); $ar->bind_param('i',$addedId); $ar->execute(); $addedRoom=$ar->get_result()->fetch_assoc(); }
// Search (name/color) + filter (created range + status)
$q=trim($_GET['q']??''); $fs=trim($_GET['fstart']??''); $fe=trim($_GET['fend']??''); $fst=$_GET['fstatus']??'all';
if(!in_array($fst,['all','pending','active']))$fst='all';
$where=['1']; $types=''; $params=[];
if($q!==''){$where[]="(room_name LIKE ? OR color LIKE ?)";$types.='ss';$params[]="%$q%";$params[]="%$q%";}
if($fs!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$fs)){$where[]="DATE(created_at)>=?";$types.='s';$params[]=$fs;}
if($fe!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$fe)){$where[]="DATE(created_at)<=?";$types.='s';$params[]=$fe;}
if($fst!=='all'){$where[]="status=?";$types.='s';$params[]=$fst;}
$st=$conn->prepare("SELECT r.*, (SELECT COUNT(*) FROM bookings b WHERE b.room_id=r.id AND b.booking_status IN ('Confirmed','CheckedIn')) AS active_n FROM rooms r WHERE ".implode(' AND ',$where)." ORDER BY id");
if($types)$st->bind_param($types,...$params);
$st->execute(); $rooms=$st->get_result()->fetch_all(MYSQLI_ASSOC);
// Gallery per listed room (one query, used by the rows and the details modals)
$gals=[];
$gq=$conn->query("SELECT room_id,path FROM room_images ORDER BY room_id,sort_order,id");
if($gq)while($g=$gq->fetch_assoc()) $gals[(int)$g['room_id']][]=$g['path'];
// Room KPIs (global inventory — ignore search/filter, they describe the property)
$kUnits=(int)$conn->query("SELECT COUNT(*) c FROM rooms")->fetch_assoc()['c'];
$kLive=(int)$conn->query("SELECT COUNT(*) c FROM rooms WHERE status='active'")->fetch_assoc()['c'];
$kPendAppr=$kUnits-$kLive;
$kToday=date('Y-m-d'); $kTomorrow=date('Y-m-d',strtotime('+1 day'));
$kBusy=$conn->query("SELECT DISTINCT room_id FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in<'$kTomorrow' AND check_out>'$kToday'")->fetch_all(MYSQLI_ASSOC);
$kBusyIds=array_map(fn($x)=>(int)$x['room_id'],$kBusy);
$kRoomsAll=$conn->query("SELECT id,room_name FROM rooms ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$kFreeNames=[]; foreach($kRoomsAll as $kr){ if(!in_array((int)$kr['id'],$kBusyIds))$kFreeNames[]=$kr['room_name']; }
$kFree=count($kFreeNames);
$kActRows=$conn->query("SELECT booking_status,COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out>='$kToday' GROUP BY booking_status")->fetch_all(MYSQLI_ASSOC);
$kActive=0; $kActIn=0; $kActAp=0;
foreach($kActRows as $a){ $kActive+=(int)$a['c']; if($a['booking_status']==='CheckedIn')$kActIn=(int)$a['c']; if($a['booking_status']==='Confirmed')$kActAp=(int)$a['c']; }
$kStayRows=$conn->query("SELECT room_id,COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn','CheckedOut','Completed') GROUP BY room_id")->fetch_all(MYSQLI_ASSOC);
$kStays=[]; foreach($kRoomsAll as $kr)$kStays[$kr['id']]=0;
foreach($kStayRows as $sr){ $kStays[$sr['room_id']]=(int)$sr['c']; }
$kStayTot=array_sum($kStays);
$kStayParts=[]; foreach($kRoomsAll as $kr){ $short=explode(' - ',$kr['room_name'])[0]; $kStayParts[]=esc($short).' · '.($kStays[$kr['id']]??0); }
admin_shell_open('Rooms','rooms',false,true,'ocean');
admin_strip('Rooms','Check, add and edit units', '');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#i-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Units</div><div class="kpi-value"><?php echo $kUnits; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kLive; ?> live · <?php echo $kPendAppr; ?> awaiting approval<span class="kpi-go">View all →</span></div>
    <a class="stretched-link" href="rooms.php" aria-label="View all rooms"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#k-key"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Free Tonight</div><div class="kpi-value"><?php echo $kFree; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kFreeNames ? esc(implode(' · ',$kFreeNames)).' free' : 'Fully booked tonight'; ?><a class="kpi-go" href="dashboard.php">Timeline →</a></div>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#i-book"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Active Stays</div><div class="kpi-value"><?php echo $kActive; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kActIn; ?> checked-in · <?php echo $kActAp; ?> approved<a class="kpi-go" href="bookings.php">Open →</a></div>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#i-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Stays</div><div class="kpi-value"><?php echo $kStayTot; ?></div></div></div>
    <div class="kpi-foot" title="Non-declined stays per unit, all time"><?php echo implode(' · ',$kStayParts); ?></div>
  </div></div>
</div>
<?php if($addedRoom): ?>
<div class="alert alert-warning alert-dismissible d-flex flex-wrap align-items-center gap-2">
  <span><b><?php echo esc($addedRoom['room_name']); ?></b> was added as <b>Pending</b> — it is not visible on the site until you approve it.</span>
  <form method="post" class="act-form ms-auto" data-guard="2" data-guard-title="Approve room" data-guard-msg="Approve <?php echo esc($addedRoom['room_name']); ?>? It will appear on the landing page immediately." data-guard-target="Room: <?php echo esc($addedRoom['room_name']); ?>">
    <input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?php echo (int)$addedRoom['id']; ?>">
    <button class="btn btn-sm btn-ocean">Approve now</button>
  </form>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?php if($msg): ?><div class="alert alert-info"><?php echo esc($msg); ?></div><?php endif; ?>
<div class="ad-card glass tool-card"><div class="toolbelt">
<form method="get" data-toast-form class="tool-left">
<input name="q" class="form-control" placeholder="Search name / color" value="<?php echo esc($q); ?>">
<?php foreach(['fstart'=>$fs,'fend'=>$fe,'fstatus'=>$fst] as $k=>$v): ?><input type="hidden" name="<?php echo $k; ?>" value="<?php echo esc($v); ?>"><?php endforeach; ?>
<button class="icon-btn" title="Search"><svg class="nav-ic"><use href="#i-search"/></svg></button>
<a href="rooms.php" title="Refresh" class="icon-btn"><svg class="nav-ic"><use href="#i-refresh"/></svg></a>
</form>
<div class="tool-right">
<div class="filter-wrap">
<button type="button" class="icon-btn filter-btn" aria-expanded="false" title="Filter"><svg class="nav-ic"><use href="#i-filter"/></svg></button>
<div class="filter-panel"><form method="get" class="row g-2">
<input type="hidden" name="q" value="<?php echo esc($q); ?>">
<div class="col-6"><label class="form-label">Start date</label><input type="date" name="fstart" class="form-control" value="<?php echo esc($fs); ?>"></div>
<div class="col-6"><label class="form-label">End date</label><input type="date" name="fend" class="form-control" value="<?php echo esc($fe); ?>"></div>
<div class="col-12"><label class="form-label">Status</label><select name="fstatus" class="form-select">
<option value="all">All</option><option value="pending" <?php echo $fst==='pending'?'selected':''; ?>>Pending approval</option><option value="active" <?php echo $fst==='active'?'selected':''; ?>>Active (live)</option></select></div>
<div class="col-6"><button class="btn btn-ocean w-100">Apply</button></div>
<div class="col-6"><a href="rooms.php" class="btn btn-secondary w-100">Reset</a></div>
</form></div>
</div>
<button class="btn btn-ocean" data-bs-toggle="modal" data-bs-target="#newRoom"><svg class="nav-ic"><use href="#i-plus"/></svg> New room</button>
</div>
</div></div>
<!-- Add room modal -->
<div class="modal fade" id="newRoom" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Add room</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
<form method="post" enctype="multipart/form-data"><div class="modal-body row g-2">
<input type="hidden" name="action" value="create">
<div class="col-md-6"><label class="form-label">Room name</label><input name="room_name" class="form-control" required placeholder="Room 3 - Green Unit"></div>
<div class="col-md-3"><label class="form-label">Color</label><input name="color" class="form-control" placeholder="Green"></div>
<div class="col-md-3"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control" min="1" max="20" value="6"></div>
<div class="col-md-3"><label class="form-label">Price/night</label><input type="number" step="0.01" name="price" class="form-control" value="3000"></div>
<div class="col-md-5"><label class="form-label">Bed type</label><input name="bed_type" class="form-control" placeholder="Wooden bunk beds"></div>
<div class="col-md-4"><label class="form-label">Cover photo</label><input type="file" name="cover" accept="image/*" class="form-control" required><small class="text-muted">jpg/png/webp, up to 50MB</small></div>
<div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2" placeholder="What makes this unit special"></textarea></div>
<div class="col-md-6"><label class="form-label">Amenities</label><textarea name="amenities" class="form-control" rows="5">Air conditioning
Flat-screen TV
Hot/cold water dispenser
Free Wi-Fi</textarea><small class="text-muted">One per line. Guests see each as a bullet with a matching icon.</small></div>
<div class="col-md-6"><label class="form-label">Package note (optional)</label><input name="perk_note" class="form-control" placeholder="e.g. Includes a FREE 1-day scooter rental"><small class="text-muted">Shown as a highlighted note on the guest room page. Leave blank for none.</small></div>
<div class="col-12"><label class="form-label">Gallery photos (optional)</label><input type="file" name="gallery[]" accept="image/*" class="form-control" multiple><small class="text-muted">Select several at once. Up to 8 photos per room; each up to 50MB.</small></div>
</div><div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Submit for approval</button></div></form>
</div></div></div>
<?php if($edit): ?>
<div class="modal fade" id="editRoom" tabindex="-1" data-auto-open="1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Edit <?php echo esc($edit['room_name']); ?></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
<form method="post" enctype="multipart/form-data"><div class="modal-body row g-2">
<input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>">
<div class="col-md-6"><label class="form-label">Room name</label><input name="room_name" class="form-control" required value="<?php echo esc($edit['room_name']); ?>"></div>
<div class="col-md-3"><label class="form-label">Color</label><input name="color" class="form-control" value="<?php echo esc($edit['color']); ?>"></div>
<div class="col-md-3"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control" min="1" max="20" value="<?php echo (int)$edit['capacity']; ?>"></div>
<div class="col-md-3"><label class="form-label">Price/night</label><input type="number" step="0.01" name="price" class="form-control" value="<?php echo esc($edit['price_per_night']); ?>"></div>
<div class="col-md-5"><label class="form-label">Bed type</label><input name="bed_type" class="form-control" value="<?php echo esc($edit['bed_type']??''); ?>" placeholder="Wooden bunk beds"></div>
<div class="col-md-4"><label class="form-label">Replace cover (optional)</label><input type="file" name="cover" accept="image/*" class="form-control"><small class="text-muted">jpg/png/webp, up to 50MB</small></div>
<div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?php echo esc($edit['description']); ?></textarea></div>
<div class="col-md-6"><label class="form-label">Amenities</label><textarea name="amenities" class="form-control" rows="5"><?php echo esc($edit['amenities']??''); ?></textarea><small class="text-muted">One per line. Guests see each as a bullet with a matching icon.</small></div>
<div class="col-md-6"><label class="form-label">Package note (optional)</label><input name="perk_note" class="form-control" value="<?php echo esc($edit['perk_note']??''); ?>" placeholder="e.g. Includes a FREE 1-day scooter rental"><small class="text-muted">Shown as a highlighted note on the guest room page. Leave blank for none.</small></div>
<div class="col-12"><label class="form-label">Add gallery photos</label><input type="file" name="gallery[]" accept="image/*" class="form-control" multiple <?php echo count($editGallery)>=8?'disabled':''; ?>><small class="text-muted"><?php echo count($editGallery); ?> of 8 photos used<?php echo count($editGallery)>=8?' — remove one below to add more.':'.'; ?> Each up to 50MB.</small></div>
<?php if($editGallery): ?>
<div class="col-12"><label class="form-label">Current gallery <span class="text-muted small">— tick to remove</span></label><div class="row g-2">
<?php foreach($editGallery as $gi): ?>
<div class="col-4 col-md-2"><div class="border rounded p-1"><img src="../<?php echo esc($gi['path']); ?>" alt="" style="width:100%;height:64px;object-fit:cover;border-radius:8px" loading="lazy" decoding="async">
<label class="form-check mb-0 small mt-1"><input class="form-check-input" type="checkbox" name="remove_images[]" value="<?php echo (int)$gi['id']; ?>"> Remove</label></div></div>
<?php endforeach; ?>
</div></div>
<?php endif; ?>
</div><div class="modal-footer"><a href="rooms.php" class="btn btn-secondary">Cancel</a><button class="btn btn-ocean">Save changes</button></div></form>
</div></div></div>
<?php endif; ?>
<div class="ad-card glass book-table"><div class="table-responsive"><table class="table table-sm align-middle book-table">
<thead><tr><th>#</th><th>Cover</th><th>Room</th><th>Cap / Price</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach($rooms as $r): ?><tr>
<td class="text-muted">#<?php echo $r['id']; ?></td>
<td><a href="../<?php echo esc($r['image_urls']); ?>" target="_blank" class="proof-thumb"><img src="../<?php echo esc($r['image_urls']); ?>" alt="cover" loading="lazy" decoding="async"></a></td>
<td><b><?php echo esc($r['room_name']); ?></b> (<?php echo esc($r['color']); ?>)<br><small class="text-muted"><?php echo esc(substr($r['description'],0,120)); ?></small></td>
<td><?php echo (int)$r['capacity']; ?> guests<br><b><?php echo peso($r['price_per_night']); ?></b>/night</td>
<td><span class="nights-chip"><?php echo (int)$r['active_n']; ?> active</span><br><?php echo ($r['status']??'pending')==='active'?'<span class="badge bg-success">Active</span>':'<span class="badge bg-warning text-dark">Pending</span>'; ?></td>
<td><div class="act-row nowrap">
<a class="btn-act a-view" href="#" data-bs-toggle="modal" data-bs-target="#rd<?php echo $r['id']; ?>" title="See details"><svg class="act-icon"><use href="#a-view"/></svg></a>
<a class="btn-act a-dark" title="View guest page" href="../room-details.php?id=<?php echo $r['id']; ?>" target="_blank"><svg class="act-icon"><use href="#a-external"/></svg></a>
<a class="btn-act a-edit" title="Edit room" href="?edit=<?php echo $r['id']; ?>"><svg class="act-icon"><use href="#a-edit"/></svg></a>
<?php if(($r['status']??'pending')==='active'): ?>
<form method="post" class="act-form" data-guard="1" data-guard-title="Hide room" data-guard-msg="Hide <?php echo esc($r['room_name']); ?> from the site? Guests will no longer see it, but bookings and photos are kept.">
<input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?php echo $r['id']; ?>">
<button type="submit" class="btn-act a-warn" title="Hide from guest site"><svg class="act-icon"><use href="#a-hide"/></svg></button>
</form>
<?php else: ?>
<form method="post" class="act-form" data-guard="2" data-guard-title="Approve room" data-guard-msg="Approve <?php echo esc($r['room_name']); ?>? It will appear on the landing page immediately." data-guard-target="Room: <?php echo esc($r['room_name']); ?>">
<input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?php echo $r['id']; ?>">
<button type="submit" class="btn-act a-ok" title="Approve — show on site"><svg class="act-icon"><use href="#a-up"/></svg></button>
</form>
<?php endif; ?>
<form method="post" class="act-form" data-guard="2" data-guard-title="Delete room" data-guard-msg="Delete <?php echo esc($r['room_name']); ?> permanently? Its gallery photos are removed. Blocked if active bookings exist." data-guard-target="Delete: <?php echo esc($r['room_name']); ?>">
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo $r['id']; ?>">
<button type="submit" class="btn-act a-bad" title="Delete room"><svg class="act-icon"><use href="#a-trash"/></svg></button>
</form>
</div></td>
</tr>
<?php endforeach; ?>
</tbody>
</table></div></div>
<?php foreach($rooms as $r): ?>
<!-- See details modal -->
<div class="modal fade" id="rd<?php echo $r['id']; ?>" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif"><?php echo esc($r['room_name']); ?></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
<div class="modal-body">
<img src="../<?php echo esc($r['image_urls']); ?>" alt="cover" style="width:100%;max-height:260px;object-fit:cover;border-radius:12px" loading="lazy" decoding="async">
<div class="d-flex flex-wrap gap-2 my-3">
<span class="nights-chip"><?php echo ($r['status']??'pending')==='active'?'Live on site':'Pending — not on site'; ?></span>
<span class="nights-chip"><?php echo (int)$r['active_n']; ?> active booking<?php echo (int)$r['active_n']===1?'':'s'; ?></span>
<span class="nights-chip"><?php echo count($gals[$r['id']]??[]); ?> gallery photo<?php echo count($gals[$r['id']]??[])===1?'':'s'; ?></span>
</div>
<table class="spec-table mb-3"><tr><td><b>Price</b></td><td><?php echo peso($r['price_per_night']); ?> / night</td></tr>
<tr><td><b>Capacity</b></td><td>Up to <?php echo (int)$r['capacity']; ?> guests</td></tr>
<tr><td><b>Bed</b></td><td><?php echo esc(room_bed_label($r)); ?></td></tr>
<tr><td><b>Color</b></td><td><?php echo esc($r['color']); ?></td></tr>
<tr><td><b>Check-in / out</b></td><td>From <?php echo CHECK_IN_TIME; ?> · by <?php echo CHECK_OUT_TIME; ?></td></tr>
<tr><td><b>Created</b></td><td><small class="text-muted"><?php echo esc(substr($r['created_at'],0,16)); ?></small></td></tr></table>
<p><?php echo esc($r['description']); ?></p>
<?php $ma=room_amenities($r); if($ma): ?><h6 class="serif">Amenities</h6><ul class="mb-3"><?php foreach($ma as $a): ?><li><?php echo room_amenity_icon($a); ?> <?php echo esc($a); ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if(trim($r['perk_note']??'')!==''): ?><div class="alert alert-warning py-2">🎁 <?php echo esc($r['perk_note']); ?></div><?php endif; ?>
<?php $rg=$gals[$r['id']]??[]; if($rg): ?><h6 class="serif">Gallery</h6><div class="row g-1 gallery mb-2"><?php foreach(array_slice($rg,0,8) as $p): ?><div class="col-4"><a href="../<?php echo esc($p); ?>" target="_blank"><img src="../<?php echo esc($p); ?>" alt="room photo" loading="lazy" decoding="async"></a></div><?php endforeach; ?></div><?php endif; ?>
</div>
<div class="modal-footer"><a href="?edit=<?php echo $r['id']; ?>" class="btn btn-secondary">Edit</a><a href="../room-details.php?id=<?php echo $r['id']; ?>" target="_blank" class="btn btn-ocean">View guest page</a><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Close</button></div>
</div></div></div>
<?php endforeach; ?>
<?php admin_shell_close(); ?>
