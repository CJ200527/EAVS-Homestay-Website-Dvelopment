<?php require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/image.php'; require_once 'layout.php';
require_admin(); // Rooms inventory is Admin/Owner territory; staff run bookings.
$msg=''; $edit=null; $editGallery=[];
function room_gallery_add($conn, $roomId, $files, &$err, $area='room') {
  if(!in_array($area, array_keys(room_area_options()), true)) $area='room';
  $count=(int)($conn->query("SELECT COUNT(*) c FROM room_images WHERE room_id=".(int)$roomId)->fetch_assoc()['c']);
  $max=(int)($conn->query("SELECT COALESCE(MAX(sort_order),0) m FROM room_images WHERE room_id=".(int)$roomId)->fetch_assoc()['m']);
  $names=(isset($files['name'])&&is_array($files['name']))?$files['name']:[];
  foreach($names as $i=>$n){
    if($n===''||$count>=8) continue;
    $one=['name'=>$n,'type'=>$files['type'][$i]??'','tmp_name'=>$files['tmp_name'][$i]??'','error'=>$files['error'][$i]??UPLOAD_ERR_NO_FILE,'size'=>$files['size'][$i]??0];
    $e2=''; $path=image_store($one,'assets/images/rooms','roomg',$e2,2000);
    if($path){
      $max++; $count++;
      $ins=$conn->prepare("INSERT INTO room_images (room_id,path,area,sort_order) VALUES (?,?,?,?)");
      $ins->bind_param('issi',$roomId,$path,$area,$max); $ins->execute(); $ins->close();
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
        $prof=null;
        if(!$msg&&!empty($_FILES['profile']['name'])){ $e3=''; $prof=image_store($_FILES['profile'],'assets/images/rooms','prof',$e3,2000); if($e3)$msg=$e3; }
        if($img&&!$msg){
          $st=$conn->prepare("INSERT INTO rooms (room_name,color,capacity,price_per_night,description,image_urls,profile_image,status,bed_type,amenities,perk_note) VALUES (?,?,?,?,?,?,?,'pending',?,?,?)");
          $st->bind_param('ssidssssss',$name,$color,$cap,$price,$desc,$img,$prof,$bed,$amen,$perk); $st->execute();
          $nid=(int)$conn->insert_id; $st->close();
          room_gallery_add($conn,$nid,$_FILES['gallery']??[],$msg,(string)($_POST['gallery_area']??'room'));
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
          $prof=$old['profile_image'] ?? null;
          if(!empty($_FILES['profile']['name'])){
            $e3=''; $newProf=image_store($_FILES['profile'],'assets/images/rooms','prof',$e3,2000);
            if($newProf){ if($prof && $prof!==$newProf) image_delete($prof); $prof=$newProf; }
            elseif($e3) $msg=$e3;
          }
          if(!$msg){
            $st=$conn->prepare("UPDATE rooms SET room_name=?,color=?,capacity=?,price_per_night=?,description=?,image_urls=?,profile_image=?,bed_type=?,amenities=?,perk_note=? WHERE id=?");
            $st->bind_param('ssidssssssi',$name,$color,$cap,$price,$desc,$img,$prof,$bed,$amen,$perk,$id); $st->execute(); $st->close();
            $rm=$_POST['remove_images']??[];
            if($rm){
              $ids=implode(',',array_map('intval',(array)$rm));
              $g=$conn->query("SELECT id,path FROM room_images WHERE room_id=$id AND id IN ($ids)");
              $paths=[]; while($row=$g->fetch_assoc()){ $paths[]=$row['path']; $conn->query("DELETE FROM room_images WHERE id=".(int)$row['id']); }
              foreach($paths as $p) image_delete($p);
            }
            if(!empty($_POST['area']) && is_array($_POST['area'])){
              $valid=array_keys(room_area_options());
              $up=$conn->prepare("UPDATE room_images SET area=? WHERE id=? AND room_id=?");
              foreach($_POST['area'] as $imgId=>$areaVal){
                $imgId=(int)$imgId; $areaVal=(string)$areaVal;
                if($imgId<=0 || !in_array($areaVal,$valid,true)) continue;
                $up->bind_param('sii',$areaVal,$imgId,$id); $up->execute();
              }
              $up->close();
            }
            room_gallery_add($conn,$id,$_FILES['gallery']??[],$msg,(string)($_POST['gallery_area']??'room'));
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
    $row=$conn->query("SELECT image_urls,profile_image FROM rooms WHERE id=$id")->fetch_assoc();
    if($row){ if($row['image_urls']) $paths[]=$row['image_urls']; if($row['profile_image']) $paths[]=$row['profile_image']; }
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
    $eg=$conn->prepare("SELECT id,path,area FROM room_images WHERE room_id=? ORDER BY sort_order,id");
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
$kTonightRows=$conn->query("SELECT b.room_id,b.guest_name,b.check_in,b.check_out,b.booking_status FROM bookings b WHERE b.booking_status IN ('Confirmed','CheckedIn') AND b.check_in<'$kTomorrow' AND b.check_out>'$kToday' ORDER BY b.check_in")->fetch_all(MYSQLI_ASSOC);
$kTonightByRoom=[]; foreach($kTonightRows as $tr) $kTonightByRoom[(int)$tr['room_id']]=$tr;
$kRoomsAll=$conn->query("SELECT id,room_name,capacity,price_per_night,status FROM rooms ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$kFree=0; foreach($kRoomsAll as $kr) if(!isset($kTonightByRoom[(int)$kr['id']])) $kFree++;
$kActRows=$conn->query("SELECT booking_status,COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out>='$kToday' GROUP BY booking_status")->fetch_all(MYSQLI_ASSOC);
$kActive=0; $kActIn=0; $kActAp=0;
foreach($kActRows as $a){ $kActive+=(int)$a['c']; if($a['booking_status']==='CheckedIn')$kActIn=(int)$a['c']; if($a['booking_status']==='Confirmed')$kActAp=(int)$a['c']; }
$kStayTot=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status<>'Declined'")->fetch_assoc()['c'];
$kActList=$conn->query("SELECT b.id,b.guest_name,b.room_id,b.check_in,b.check_out,b.booking_status,r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.booking_status IN ('Confirmed','CheckedIn') AND b.check_out>='$kToday' ORDER BY b.check_in,b.id")->fetch_all(MYSQLI_ASSOC);
admin_shell_open('Rooms','rooms',false,false,'paper');
admin_strip('Rooms','Check, add and edit units', '');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#i-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Units</div><div class="kpi-value"><?php echo $kUnits; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kLive; ?> live · <?php echo $kPendAppr; ?> awaiting approval<span class="kpi-go">View all →</span></div>
    <a class="stretched-link" href="rooms.php" aria-label="View all rooms"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#k-key"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Free Tonight</div><div class="kpi-value"><?php echo $kFree; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kFree; ?> of <?php echo $kUnits; ?> units open tonight<span class="kpi-go">Timeline →</span></div>
    <button type="button" class="kpi-hit" data-bs-toggle="modal" data-bs-target="#freeTonightModal" aria-label="See which rooms are free tonight"></button>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#i-book"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Active Stays</div><div class="kpi-value"><?php echo $kActive; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kActIn; ?> checked-in · <?php echo $kActAp; ?> confirmed<span class="kpi-go">Summary →</span></div>
    <button type="button" class="kpi-hit" data-bs-toggle="modal" data-bs-target="#activeStaysModal" aria-label="See active stays summary"></button>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#i-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Stays</div><div class="kpi-value"><?php echo $kStayTot; ?></div></div></div>
    <div class="kpi-foot">Every booking ever made, all rooms combined</div>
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
<?php echo toast_script($msg); ?>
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
<div class="modal fade" id="newRoom" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#i-plus"/></svg></span>
  <div class="eavm-head__text">
    <span class="eavm-eyebrow">Rooms</span>
    <h5 class="modal-title serif">Add a room</h5>
    <p class="eavm-sub">Create a unit for the guest site. It stays hidden until you approve it.</p>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" enctype="multipart/form-data" class="eavm-form"><div class="modal-body eavm-body">
<input type="hidden" name="action" value="create">
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Unit details</h6><p class="eavm-sec__hint">Name, colour and sleeping capacity.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="nr_name">Room name</label><input id="nr_name" name="room_name" class="form-control" required placeholder="Room 3 - Green Unit"></div>
    <div class="eavm-field span-3"><label class="form-label" for="nr_color">Colour</label><input id="nr_color" name="color" class="form-control" placeholder="Green"></div>
    <div class="eavm-field span-3"><label class="form-label" for="nr_cap">Capacity</label><input id="nr_cap" type="number" name="capacity" class="form-control" min="1" max="20" value="10"></div>
    <div class="eavm-field span-4"><label class="form-label" for="nr_price">Price per night</label><input id="nr_price" type="number" step="0.01" name="price" class="form-control" value="3000"></div>
    <div class="eavm-field span-8"><label class="form-label" for="nr_bed">Bed type</label><input id="nr_bed" name="bed_type" class="form-control" placeholder="Wooden bunk beds"><small class="eavm-hint">Shown on the guest room cards.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Photos</h6><p class="eavm-sec__hint">The front photo is what guests see first; the cover is the fallback.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6 eavm-field--file"><label class="form-label" for="nr_prof">Front photo <span class="eavm-opt">Room profile</span></label><input id="nr_prof" type="file" name="profile" accept="image/*" class="form-control"><small class="eavm-hint">Outside / front-door view. Used as the thumbnail in Rooms and on guest cards. Falls back to the cover.</small></div>
    <div class="eavm-field span-6 eavm-field--file"><label class="form-label" for="nr_cover">Cover photo</label><input id="nr_cover" type="file" name="cover" accept="image/*" class="form-control" required><small class="eavm-hint">jpg / png / webp, up to 50MB.</small></div>
    <div class="eavm-field span-12 eavm-field--file"><label class="form-label" for="nr_gal">Gallery photos <span class="eavm-opt">Optional</span></label><input id="nr_gal" type="file" name="gallery[]" accept="image/*" class="form-control" multiple><small class="eavm-hint">Select several at once — up to 8 photos per room, each up to 50MB.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="nr_gal_area">Area for new gallery photos</label><select id="nr_gal_area" name="gallery_area" class="form-select"><?php foreach(room_area_options() as $ak=>$av): ?><option value="<?php echo esc($ak); ?>"><?php echo esc($av); ?></option><?php endforeach; ?></select><small class="eavm-hint">Feeds the Room tour section on the guest page.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Description &amp; amenities</h6><p class="eavm-sec__hint">Plain-language details guests will read on the site.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-12"><label class="form-label" for="nr_desc">Description</label><textarea id="nr_desc" name="description" class="form-control" rows="2" placeholder="What makes this unit special"></textarea></div>
    <div class="eavm-field span-6"><label class="form-label" for="nr_amen">Amenities</label><textarea id="nr_amen" name="amenities" class="form-control" rows="5">Air conditioning
Flat-screen TV
Hot/cold water dispenser
Free Wi-Fi</textarea><small class="eavm-hint">One per line. Guests see each as a bullet with a matching icon.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="nr_perk">Package note <span class="eavm-opt">Optional</span></label><input id="nr_perk" name="perk_note" class="form-control" placeholder="e.g. Includes a FREE 1-day scooter rental"><small class="eavm-hint">Shown as a highlighted note on the guest room page. Leave blank for none.</small></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">New rooms start as <b>Pending</b> until you approve them.</p>
  <div class="eavm-actions"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Submit for approval</button></div>
</div></form>
</div></div></div>
<?php if($edit): ?>
<div class="modal fade" id="editRoom" tabindex="-1" data-auto-open="1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-edit"/></svg></span>
  <div class="eavm-head__text">
    <span class="eavm-eyebrow">Rooms · #<?php echo (int)$edit['id']; ?></span>
    <h5 class="modal-title serif">Edit room</h5>
    <p class="eavm-sub"><?php echo esc($edit['room_name']); ?> — changes appear on the guest site as soon as you save.</p>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" enctype="multipart/form-data" class="eavm-form"><div class="modal-body eavm-body">
<input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>">
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Unit details</h6><p class="eavm-sec__hint">Name, colour and sleeping capacity.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="er_name">Room name</label><input id="er_name" name="room_name" class="form-control" required value="<?php echo esc($edit['room_name']); ?>"></div>
    <div class="eavm-field span-3"><label class="form-label" for="er_color">Colour</label><input id="er_color" name="color" class="form-control" value="<?php echo esc($edit['color']); ?>"></div>
    <div class="eavm-field span-3"><label class="form-label" for="er_cap">Capacity</label><input id="er_cap" type="number" name="capacity" class="form-control" min="1" max="20" value="<?php echo (int)$edit['capacity']; ?>"></div>
    <div class="eavm-field span-4"><label class="form-label" for="er_price">Price per night</label><input id="er_price" type="number" step="0.01" name="price" class="form-control" value="<?php echo esc($edit['price_per_night']); ?>"></div>
    <div class="eavm-field span-8"><label class="form-label" for="er_bed">Bed type</label><input id="er_bed" name="bed_type" class="form-control" value="<?php echo esc($edit['bed_type']??''); ?>" placeholder="Wooden bunk beds"><small class="eavm-hint">Shown on the guest room cards.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Photos</h6><p class="eavm-sec__hint">Leave a field empty to keep the current photo.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6 eavm-field--file"><label class="form-label" for="er_prof">Replace front photo <span class="eavm-opt">Optional</span></label><input id="er_prof" type="file" name="profile" accept="image/*" class="form-control"><small class="eavm-hint">Outside / front-door view — the thumbnail in Rooms and on guest cards.<?php if(!empty($edit['profile_image'])): ?> <a href="../<?php echo esc($edit['profile_image']); ?>" target="_blank" rel="noopener" data-img-pop data-img-caption="Current front photo">Current front photo</a><?php endif; ?></small></div>
    <div class="eavm-field span-6 eavm-field--file"><label class="form-label" for="er_cover">Replace cover <span class="eavm-opt">Optional</span></label><input id="er_cover" type="file" name="cover" accept="image/*" class="form-control"><small class="eavm-hint">jpg / png / webp, up to 50MB.</small></div>
    <div class="eavm-field span-12 eavm-field--file"><label class="form-label" for="er_gal">Add gallery photos</label><input id="er_gal" type="file" name="gallery[]" accept="image/*" class="form-control" multiple <?php echo count($editGallery)>=8?'disabled':''; ?>><small class="eavm-hint"><?php echo count($editGallery); ?> of 8 photos used<?php echo count($editGallery)>=8?' — remove one below to add more.':'.'; ?> Each up to 50MB.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="er_gal_area">Area for new gallery photos</label><select id="er_gal_area" name="gallery_area" class="form-select"><?php foreach(room_area_options() as $ak=>$av): ?><option value="<?php echo esc($ak); ?>"><?php echo esc($av); ?></option><?php endforeach; ?></select><small class="eavm-hint">Used by the Room tour section on the guest page.</small></div>
  </div>
  <?php if($editGallery): ?>
  <div class="eavm-field span-12 mt-3"><label class="form-label">Current gallery <span class="eavm-opt">Tick to remove</span></label>
    <div class="eavm-gallery">
      <?php foreach($editGallery as $gi): $ga=room_photo_area($gi); ?>
      <div class="eavm-thumb">
        <img src="../<?php echo esc($gi['path']); ?>" alt="" loading="lazy" decoding="async">
        <label class="eavm-thumb__check"><input class="form-check-input" type="checkbox" name="remove_images[]" value="<?php echo (int)$gi['id']; ?>"> Remove</label>
        <select class="form-select form-select-sm eavm-thumb__area" name="area[<?php echo (int)$gi['id']; ?>]" aria-label="Photo area">
          <?php foreach(room_area_options() as $ak=>$av): ?><option value="<?php echo esc($ak); ?>" <?php echo $ga===$ak?'selected':''; ?>><?php echo esc($av); ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Description &amp; amenities</h6><p class="eavm-sec__hint">Plain-language details guests will read on the site.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-12"><label class="form-label" for="er_desc">Description</label><textarea id="er_desc" name="description" class="form-control" rows="2"><?php echo esc($edit['description']); ?></textarea></div>
    <div class="eavm-field span-6"><label class="form-label" for="er_amen">Amenities</label><textarea id="er_amen" name="amenities" class="form-control" rows="5"><?php echo esc($edit['amenities']??''); ?></textarea><small class="eavm-hint">One per line. Guests see each as a bullet with a matching icon.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="er_perk">Package note <span class="eavm-opt">Optional</span></label><input id="er_perk" name="perk_note" class="form-control" value="<?php echo esc($edit['perk_note']??''); ?>" placeholder="e.g. Includes a FREE 1-day scooter rental"><small class="eavm-hint">Shown as a highlighted note on the guest room page. Leave blank for none.</small></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">Changes go live on the guest site immediately.</p>
  <div class="eavm-actions"><a href="rooms.php" class="btn btn-secondary">Cancel</a><button class="btn btn-ocean">Save changes</button></div>
</div></form>
</div></div></div>
<?php endif; ?>
<div class="ad-card glass book-table rooms-grid"><div class="table-responsive"><table class="table table-sm align-middle book-table">
<thead><tr><th class="c-no">Room Number</th><th class="c-cover">Cover</th><th class="c-name">Room Name</th><th>Details</th><th>Capacity</th><th>Price</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php if(!$rooms): ?><tr><td colspan="8" class="text-muted">No rooms match.</td></tr><?php endif; ?>
<?php foreach($rooms as $r): $isLive=($r['status']??'pending')==='active'; $thumb=trim((string)($r['profile_image']??''))?:$r['image_urls']; ?><tr>
<td class="c-no text-muted">#<?php echo $r['id']; ?></td>
<td class="c-cover"><a href="../<?php echo esc($thumb); ?>" target="_blank" rel="noopener" data-img-pop data-img-caption="<?php echo esc($r['room_name']); ?> · front photo" class="proof-thumb"><img src="../<?php echo esc($thumb); ?>" alt="room photo" loading="lazy" decoding="async"></a></td>
<td class="c-name"><b><?php echo esc($r['room_name']); ?></b> <span class="text-muted">(<?php echo esc($r['color']); ?>)</span></td>
<td class="room-desc"><?php echo $r['description']!==''?esc($r['description']):'<span class="text-muted">No description yet</span>'; ?></td>
<td><?php echo (int)$r['capacity']; ?> guests</td>
<td><b><?php echo peso($r['price_per_night']); ?></b><br><small class="text-muted">per night</small></td>
<td><span class="room-state <?php echo $isLive?'on':'off'; ?>"><?php echo $isLive?'This Room is Activated':'This Room is not activated'; ?></span></td>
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
<img src="../<?php echo esc(room_cover($r)); ?>" alt="cover" style="width:100%;max-height:260px;object-fit:cover;border-radius:12px" loading="lazy" decoding="async">
<div class="d-flex flex-wrap gap-2 my-3">
<span class="room-state <?php echo ($r['status']??'pending')==='active'?'on':'off'; ?>"><?php echo ($r['status']??'pending')==='active'?'This Room is Activated':'This Room is not activated'; ?></span>
<span class="nights-chip"><?php echo (int)$r['active_n']; ?> active booking<?php echo (int)$r['active_n']===1?'':'s'; ?></span>
<span class="nights-chip"><?php echo count($gals[$r['id']]??[]); ?> gallery photo<?php echo count($gals[$r['id']]??[])===1?'':'s'; ?></span>
</div>
<table class="spec-table mb-3"><tr><td><b>Price</b></td><td><?php echo peso($r['price_per_night']); ?> / night</td></tr>
<tr><td><b>Capacity</b></td><td>Up to <?php echo (int)$r['capacity']; ?> guests</td></tr>
<tr><td><b>Bed</b></td><td><?php echo esc(room_bed_label($r)); ?></td></tr>
<tr><td><b>Color</b></td><td><?php echo esc($r['color']); ?></td></tr>
<tr><td><b>Check-in / out</b></td><td>From <?php echo esc(policy_check_in()); ?> · by <?php echo esc(policy_check_out()); ?></td></tr>
<tr><td><b>Created</b></td><td><small class="text-muted"><?php echo esc(fmt_dt($r['created_at'])); ?></small></td></tr></table>
<p><?php echo esc($r['description']); ?></p>
<?php $ma=room_amenities($r); if($ma): ?><h6 class="serif">Amenities</h6><ul class="mb-3"><?php foreach($ma as $a): ?><li><?php echo room_amenity_icon($a); ?> <?php echo esc($a); ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if(trim($r['perk_note']??'')!==''): ?><div class="alert alert-warning py-2">🎁 <?php echo esc($r['perk_note']); ?></div><?php endif; ?>
<?php $rg=$gals[$r['id']]??[]; if($rg): ?><h6 class="serif">Gallery</h6><div class="row g-1 gallery mb-2"><?php foreach(array_slice($rg,0,8) as $p): ?><div class="col-4"><a href="../<?php echo esc($p); ?>" target="_blank" rel="noopener" data-img-pop data-img-caption="<?php echo esc($r['room_name']); ?> · gallery photo"><img src="../<?php echo esc($p); ?>" alt="room photo" loading="lazy" decoding="async"></a></div><?php endforeach; ?></div><?php endif; ?>
</div>
<div class="modal-footer"><a href="?edit=<?php echo $r['id']; ?>" class="btn btn-secondary">Edit</a><a href="../room-details.php?id=<?php echo $r['id']; ?>" target="_blank" class="btn btn-ocean">View guest page</a><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Close</button></div>
</div></div></div>
<?php endforeach; ?>
<!-- Free tonight: view-only timeline of tonight's availability -->
<div class="modal fade" id="freeTonightModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Rooms free tonight</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
<div class="modal-body">
<p class="text-muted small mb-3">Availability for <b><?php echo fmt_d(date('Y-m-d')); ?></b> — a unit is free when no confirmed or checked-in booking covers tonight.</p>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
<thead><tr><th>Room</th><th>Capacity</th><th>Rate</th><th>Tonight</th></tr></thead>
<tbody>
<?php foreach($kRoomsAll as $kr): $occ=$kTonightByRoom[(int)$kr['id']]??null; ?>
<tr>
<td><b><?php echo esc($kr['room_name']); ?></b><?php if(($kr['status']??'pending')!=='active'): ?><br><small class="text-muted">Hidden from the guest site</small><?php endif; ?></td>
<td><?php echo (int)$kr['capacity']; ?> guests</td>
<td><?php echo peso($kr['price_per_night']); ?></td>
<td><?php if($occ): ?><span class="room-state busy">Occupied</span><br><small class="text-muted"><?php echo esc($occ['guest_name']); ?> · until <?php echo esc(fmt_d($occ['check_out'])); ?></small><?php else: ?><span class="room-state on">Free tonight</span><?php endif; ?></td>
</tr>
<?php endforeach; ?>
<?php if(!$kRoomsAll): ?><tr><td colspan="4" class="text-muted">No rooms have been added yet.</td></tr><?php endif; ?>
</tbody></table></div>
</div>
<div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Close</button></div>
</div></div></div>
<!-- Active stays: view-only summary; changes happen in the Booking desk -->
<div class="modal fade" id="activeStaysModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Active stays</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
<div class="modal-body">
<p class="text-muted small mb-3">Confirmed and checked-in bookings that have not departed yet. This is a summary — open the Booking desk to check in, check out or edit.</p>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
<thead><tr><th>Guest</th><th>Room</th><th>Stay</th><th>Status</th><th class="text-end">Open</th></tr></thead>
<tbody>
<?php foreach($kActList as $b): ?>
<tr>
<td><b><?php echo esc($b['guest_name']); ?></b></td>
<td><?php echo esc($b['room_name']); ?></td>
<td><small><?php echo esc(fmt_d($b['check_in'])); ?> → <?php echo esc(fmt_d($b['check_out'])); ?></small></td>
<td><?php echo $b['booking_status']==='CheckedIn'?'<span class="nights-chip">Checked in</span>':'<span class="badge bg-primary">Confirmed</span>'; ?></td>
<td class="text-end"><a class="btn btn-sm btn-ocean" href="bookings.php?filter=<?php echo urlencode($b['booking_status']); ?>&q=<?php echo urlencode($b['guest_name']); ?>">Booking desk →</a></td>
</tr>
<?php endforeach; ?>
<?php if(!$kActList): ?><tr><td colspan="5" class="text-muted">No active stays right now.</td></tr><?php endif; ?>
</tbody></table></div>
</div>
<div class="modal-footer d-flex justify-content-between"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Close</button><a class="btn btn-ocean" href="bookings.php">Open booking dashboard</a></div>
</div></div></div>
<?php admin_shell_close(); ?>
