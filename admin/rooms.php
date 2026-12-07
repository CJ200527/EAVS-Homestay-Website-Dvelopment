<?php require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/image.php'; require_once 'layout.php';
require_admin(); // Rooms inventory is Admin/Owner territory; staff run bookings.
require_once '../config/room-save.php';
$msg=''; $edit=null; $editGallery=[]; $failedAction=''; $failedPost=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=is_string($_POST['action']??null)?$_POST['action']:'';
  if(!$_POST){
    $msg='The request was empty or exceeded the server upload limit. Nothing was saved. Reselect fewer or smaller files.';
    $failedAction=isset($_GET['edit'])?'update':'create';
  } elseif($action==='create'||$action==='update'){
    try {
      $savedId=room_save($conn,$_POST,$_FILES,(int)($_SERVER['CONTENT_LENGTH']??0));
      flash($action==='create'?'Room added as Pending. It is not visible on the site until you approve it.':'Room updated.');
      header('Location: rooms.php'.($action==='create'?'?added='.$savedId:'')); exit;
    } catch (Throwable $e) {
      if($e instanceof InvalidArgumentException) $msg=$e->getMessage();
      else { error_log('Room save failed: '.$e->getMessage()); $msg='The room could not be saved. Please try again.'; }
      $msg.=' Nothing was changed. Saved photos are preserved; reselect any unsaved files.';
      $failedAction=$action; $failedPost=$_POST;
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
    room_save_cleanup_old($conn,$paths);
    flash('Room deleted.'); header('Location: rooms.php'); exit;
  } elseif($action==='deactivate'){
    $id=(int)($_POST['id']??0);
    $st=$conn->prepare("UPDATE rooms SET status='pending' WHERE id=?"); $st->bind_param('i',$id); $st->execute(); $st->close();
    flash('Room hidden from the site. Guests can no longer see it.'); header('Location: rooms.php'); exit;
  }
}
$editId=$failedAction==='update'?(int)(is_scalar($failedPost['id']??null)?$failedPost['id']:($_GET['edit']??0)):(int)($_GET['edit']??0);
if($editId && $failedAction!=='create'){ $id=$editId;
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
<link rel="stylesheet" href="../assets/css/room-editor.css?v=20261207j">
<noscript><style>body.theme-paper .room-editor-modal{display:block;position:static;opacity:1;overflow:visible}body.theme-paper .room-editor-modal .modal-dialog{transform:none;max-height:none}body.theme-paper .room-editor-modal .modal-content,body.theme-paper .room-editor-modal .modal-body{max-height:none;overflow:visible}body.theme-paper .room-editor-modal [data-bs-dismiss]{display:none}</style></noscript>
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
<?php
$roomLimits=room_save_limits(); $amenityCatalog=room_amenity_catalog();
$editors=['create'=>null]; if($edit) $editors['update']=$edit;
foreach($editors as $mode=>$record):
  $isEdit=$mode==='update'; $prefix=$isEdit?'er':'nr'; $modalId=$isEdit?'editRoom':'newRoom';
  $retry=$failedAction===$mode; $posted=$retry?$failedPost:[];
  $val=function($key,$fallback='') use($posted,$record) { return is_string($posted[$key]??null)?$posted[$key]:(string)($record[$key]??$fallback); };
  $savedGallery=$isEdit?$editGallery:[]; $removed=is_array($posted['remove_images']??null)?$posted['remove_images']:[]; $moves=is_array($posted['area']??null)?$posted['area']:[];
  $entries=room_amenity_entries($record??['amenities'=>"Air conditioning\nFlat-screen TV\nHot/cold water dispenser\nFree Wi-Fi"]);
  if($retry && $posted) {
    $entries=[]; foreach((is_array($posted['amenity_label']??null)?$posted['amenity_label']:[]) as $i=>$label) if(is_string($label)) {
      $icon=is_array($posted['amenity_icon']??null)?($posted['amenity_icon'][$i]??'check'):'check';
      $entries[]=['label'=>$label,'icon'=>is_string($icon)&&isset($amenityCatalog[$icon])?$icon:'check'];
    }
  }
  $entries=array_merge($entries,array_fill(0,3,['label'=>'','icon'=>'check','blank'=>true]));
  $areaCounts=array_fill_keys(room_save_areas(),0);
  foreach($savedGallery as $gi) if(!in_array((string)$gi['id'],$removed,true)) {
    $to=$moves[$gi['id']]??room_photo_area($gi); if(!is_string($to)||!isset($areaCounts[$to])) $to=room_photo_area($gi); $areaCounts[$to]++;
  }
?>
<div class="modal fade room-editor-modal" id="<?php echo $modalId; ?>" tabindex="-1" aria-labelledby="<?php echo $prefix; ?>_title" <?php echo ($isEdit||$retry)?'data-auto-open="1"':''; ?>>
<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#<?php echo $isEdit?'a-edit':'i-plus'; ?>"/></svg></span>
  <div class="eavm-head__text"><span class="eavm-eyebrow">Rooms<?php echo $isEdit?' · #'.(int)$record['id']:''; ?></span>
    <h5 id="<?php echo $prefix; ?>_title" class="modal-title serif"><?php echo $isEdit?'Edit room':'Add a room'; ?></h5>
    <p class="eavm-sub"><?php echo $isEdit?'Update the details and photos together when you save.':'Create a unit. It stays hidden until you approve it.'; ?></p>
  </div><button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" action="rooms.php<?php echo $isEdit?'?edit='.(int)$record['id']:''; ?>" enctype="multipart/form-data" class="eavm-form room-editor" data-max-files="<?php echo $roomLimits['files']; ?>" data-max-post="<?php echo $roomLimits['post']; ?>" data-max-file="<?php echo $roomLimits['file']; ?>">
<div class="modal-body eavm-body">
<input type="hidden" name="action" value="<?php echo $mode; ?>"><?php if($isEdit): ?><input type="hidden" name="id" value="<?php echo (int)$record['id']; ?>"><?php endif; ?>
<input type="hidden" name="upload_enhanced" value="">
<?php foreach(room_save_file_fields() as $field): ?><input type="hidden" name="upload_expected[<?php echo $field; ?>]" value="0"><?php endforeach; ?>
<?php if($retry): ?><p class="re-error" role="alert"><?php echo esc($msg); ?></p><?php endif; ?>
<p class="re-error" data-editor-error role="alert" hidden></p>
<section class="eavm-sec"><div class="eavm-sec__head"><h6 class="eavm-sec__title">Unit details</h6></div><div class="eavm-grid">
  <div class="eavm-field span-12"><label class="form-label" for="<?php echo $prefix; ?>_name">Room name</label><input id="<?php echo $prefix; ?>_name" name="room_name" class="form-control" required minlength="2" maxlength="100" value="<?php echo esc($val('room_name')); ?>"></div>
  <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix; ?>_color">Colour</label><input id="<?php echo $prefix; ?>_color" name="color" class="form-control" maxlength="50" value="<?php echo esc($val('color')); ?>"></div>
  <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix; ?>_cap">Capacity</label><input id="<?php echo $prefix; ?>_cap" type="number" name="capacity" class="form-control" required min="1" max="20" value="<?php echo esc($val('capacity','10')); ?>"></div>
  <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix; ?>_price">Price per night</label><input id="<?php echo $prefix; ?>_price" type="number" name="price" class="form-control" required min="0" max="99999999.99" step="0.01" value="<?php echo esc($val('price',$record['price_per_night']??'3000')); ?>"></div>
  <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix; ?>_bed">Bed type</label><input id="<?php echo $prefix; ?>_bed" name="bed_type" class="form-control" maxlength="120" value="<?php echo esc($val('bed_type')); ?>"></div>
  <div class="eavm-field span-12"><label class="form-label" for="<?php echo $prefix; ?>_desc">Description</label><textarea id="<?php echo $prefix; ?>_desc" name="description" class="form-control" rows="3"><?php echo esc($val('description')); ?></textarea></div>
  <div class="eavm-field span-12"><h6 class="form-label">Amenities</h6><p class="eavm-hint">Write each bullet and choose its icon. Editing the wording never changes the icon.</p>
    <div data-amenity-rows>
    <?php foreach($entries as $i=>$entry): ?><div class="re-amenity" data-amenity-row <?php echo !empty($entry['blank'])?'data-amenity-placeholder':''; ?>>
      <span data-amenity-preview><?php echo $amenityCatalog[$entry['icon']]['svg']; ?></span>
      <label>Amenity text<input name="amenity_label[]" class="form-control" value="<?php echo esc($entry['label']); ?>"></label>
      <label>Bullet icon<select name="amenity_icon[]" class="form-select"><?php foreach($amenityCatalog as $key=>$item): ?><option value="<?php echo esc($key); ?>" <?php echo $entry['icon']===$key?'selected':''; ?>><?php echo esc($item['label']); ?></option><?php endforeach; ?></select></label>
      <button type="button" class="btn btn-sm btn-outline-secondary re-js" data-amenity-remove>Remove</button>
    </div><?php endforeach; ?>
    </div>
    <div class="re-amenity-tools re-js"><label for="<?php echo $prefix; ?>_preset">Amenity preset</label><select id="<?php echo $prefix; ?>_preset" class="form-select" data-amenity-preset><option value="">Custom amenity</option><?php foreach($amenityCatalog as $key=>$item): ?><option value="<?php echo esc($key); ?>"><?php echo esc($item['label']); ?></option><?php endforeach; ?></select><button type="button" class="btn btn-outline-secondary" data-amenity-add>Add amenity</button></div>
    <noscript><p class="eavm-hint">Use the three blank rows to add amenities. Clear a label to remove its bullet.</p></noscript>
  </div>
  <div class="eavm-field span-12"><label class="form-label" for="<?php echo $prefix; ?>_perk">Package note <span class="eavm-opt">Optional</span></label><textarea id="<?php echo $prefix; ?>_perk" name="perk_note" class="form-control" rows="2" maxlength="160"><?php echo esc($val('perk_note')); ?></textarea></div>
</div></section>
<section class="eavm-sec"><div class="eavm-sec__head"><h6 class="eavm-sec__title">Main photos</h6><p class="eavm-sec__hint">Front photo is shown first; the required cover is its fallback. Neither counts toward the gallery limit.</p></div>
<div class="eavm-grid">
<?php foreach(['profile'=>'Front photo','cover'=>'Fallback cover photo'] as $field=>$label): $current=$record[$field==='profile'?'profile_image':'image_urls']??''; ?>
  <div class="eavm-field span-6 eavm-field--file re-main-photo" data-main-photo="<?php echo $field; ?>">
    <label class="form-label" for="<?php echo $prefix.'_'.$field; ?>"><?php echo $label; ?></label>
    <input id="<?php echo $prefix.'_'.$field; ?>" type="file" name="<?php echo $field; ?>" accept=".jpg,.jpeg,.png,.webp" class="form-control" data-current-image="<?php echo $current?'../'.esc($current):''; ?>" data-current-label="<?php echo esc($label); ?>" <?php echo $field==='cover'&&!$current?'required':''; ?>>
    <?php if($current): ?><noscript><a class="re-photo-view" href="../<?php echo esc($current); ?>"><img src="../<?php echo esc($current); ?>" alt="Current saved <?php echo esc(strtolower($label)); ?>" loading="lazy"></a></noscript><?php endif; ?>
    <small class="eavm-hint"><?php echo $field==='profile'?'Optional front / outside view. Leave empty to keep the saved photo.':'Required fallback. Leave empty to keep the saved cover; it cannot be removed.'; ?></small>
    <?php if($field==='profile'&&$current): ?><label class="re-remove"><input type="checkbox" name="remove_profile" value="1" <?php echo ($posted['remove_profile']??'')==='1'?'checked':''; ?>> <span data-remove-text>Remove saved front on Save (uncheck to undo)</span></label><p class="eavm-hint" data-front-pending hidden>Saved front will be removed on Save. A newly selected front replaces it; otherwise the cover is used.</p><?php endif; ?>
  </div>
<?php endforeach; ?>
</div></section>
<section class="eavm-sec"><div class="eavm-sec__head"><h6 class="eavm-sec__title">Room gallery <span class="re-total" data-gallery-total aria-live="polite"><?php echo array_sum($areaCounts); ?> of 20</span></h6><p class="eavm-sec__hint">Four photos per area. Removals and moves only take effect when you save.</p></div>
<p class="re-limits">A room stores 20 gallery photos. New files per save: maximum <?php echo $roomLimits['files']; ?> including front and cover; save main photos, then gallery if adding 22. JPG / PNG / WebP, up to <?php echo round($roomLimits['file']/1048576,1); ?> MB each; total request limit <?php echo $roomLimits['post']?round($roomLimits['post']/1048576,1).' MB':'unlimited'; ?> (including form data).</p>
<div class="re-tabs re-js" data-gallery-tabs aria-label="Gallery areas">
<?php foreach(room_save_areas() as $area): ?><button type="button" id="<?php echo $prefix.'_tab_'.$area; ?>" data-gallery-tab="<?php echo $area; ?>" aria-controls="<?php echo $prefix.'_panel_'.$area; ?>"><?php echo esc(room_area_label($area)); ?> <span data-area-count="<?php echo $area; ?>"><?php echo $areaCounts[$area]; ?> of 4</span></button><?php endforeach; ?>
</div>
<?php foreach(room_save_areas() as $area): ?>
<section class="re-area" id="<?php echo $prefix.'_panel_'.$area; ?>" data-gallery-panel="<?php echo $area; ?>" aria-labelledby="<?php echo $prefix.'_heading_'.$area; ?>">
<h6 class="serif" id="<?php echo $prefix.'_heading_'.$area; ?>"><?php echo esc(room_area_label($area)); ?></h6>
<div class="re-saved-grid" data-saved-area="<?php echo $area; ?>">
<?php foreach($savedGallery as $gi): if(room_photo_area($gi)!==$area) continue; $photoId=(int)$gi['id']; $move=$moves[$photoId]??$area; if(!is_string($move)||!in_array($move,room_save_areas(),true)) $move=$area; ?>
<article class="re-saved-photo" data-saved-photo data-original-area="<?php echo $area; ?>">
  <button type="button" class="re-photo-view" data-upload-view="../<?php echo esc($gi['path']); ?>" data-upload-caption="<?php echo esc(room_area_label($area).' · photo #'.$photoId); ?>" aria-label="Enlarge saved photo <?php echo $photoId; ?>"><img src="../<?php echo esc($gi['path']); ?>" alt="<?php echo esc(room_area_label($area)); ?> photo <?php echo $photoId; ?>" loading="lazy"></button>
  <label class="re-remove"><input type="checkbox" name="remove_images[]" value="<?php echo $photoId; ?>" <?php echo in_array((string)$photoId,$removed,true)?'checked':''; ?>> <span data-remove-text>Remove on Save (uncheck to undo)</span></label>
  <label>Photo area<select class="form-select form-select-sm" name="area[<?php echo $photoId; ?>]" data-photo-area><?php foreach(room_save_areas() as $key): ?><option value="<?php echo $key; ?>" <?php echo $move===$key?'selected':''; ?>><?php echo esc(room_area_label($key)); ?></option><?php endforeach; ?></select></label>
</article>
<?php endforeach; ?>
</div>
<label class="form-label" for="<?php echo $prefix.'_gallery_'.$area; ?>">Add <?php echo esc(strtolower(room_area_label($area))); ?> photos</label>
<input id="<?php echo $prefix.'_gallery_'.$area; ?>" type="file" name="gallery_<?php echo $area; ?>[]" data-upload-area="<?php echo $area; ?>" class="form-control" accept=".jpg,.jpeg,.png,.webp" multiple>
</section>
<?php endforeach; ?>
<noscript><p class="eavm-hint">All five areas are shown. Select fewer than <?php echo $roomLimits['files']; ?> new files per save without JavaScript so the server can rule out truncated uploads.</p></noscript>
</section>
</div><div class="modal-footer eavm-foot"><p class="eavm-foot__note"><?php echo $isEdit?'All changes are saved together.':'New rooms start as Pending until approved.'; ?></p><div class="eavm-actions"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-ocean"><?php echo $isEdit?'Save changes':'Submit for approval'; ?></button></div></div>
<input type="hidden" name="room_form_end" value="1">
</form></div></div></div>
<?php endforeach; ?>
<script type="application/json" id="roomAmenityCatalog"><?php echo json_encode($amenityCatalog,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE); ?></script>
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
<button type="button" class="re-photo-view re-detail-cover" data-upload-view="../<?php echo esc(room_cover($r)); ?>" data-upload-caption="<?php echo esc($r['room_name'].' · main photo'); ?>" aria-label="Enlarge main room photo"><img src="../<?php echo esc(room_cover($r)); ?>" alt="<?php echo esc($r['room_name']); ?> main photo" loading="lazy" decoding="async"></button>
<h6 class="serif mt-3">Important info</h6>
<table class="spec-table mb-3"><tr><td><b>Price</b></td><td><?php echo peso($r['price_per_night']); ?> / night</td></tr>
<tr><td><b>Capacity</b></td><td>Up to <?php echo (int)$r['capacity']; ?> guests</td></tr>
<tr><td><b>Bed</b></td><td><?php echo esc(room_bed_label($r)); ?></td></tr>
<tr><td><b>Check-in / out</b></td><td>From <?php echo esc(policy_check_in()); ?> · by <?php echo esc(policy_check_out()); ?></td></tr>
<tr><td><b>Status</b></td><td><span class="room-state <?php echo ($r['status']??'pending')==='active'?'on':'off'; ?>"><?php echo ($r['status']??'pending')==='active'?'This Room is Activated':'This Room is not activated'; ?></span></td></tr>
<tr><td><b>Colour</b></td><td><?php echo esc($r['color']); ?></td></tr>
<tr><td><b>Created</b></td><td><?php echo esc(fmt_dt($r['created_at'])); ?></td></tr></table>
<h6 class="serif">Description</h6><p class="re-description"><?php echo esc($r['description']?:'No description yet.'); ?></p>
<h6 class="serif">Amenities</h6>
<?php $ma=room_amenity_entries($r); if($ma): ?><ul class="re-detail-amenities"><?php foreach($ma as $a): ?><li><?php echo room_amenity_icon($a['label'],$a['icon']); ?> <span><?php echo esc($a['label']); ?></span></li><?php endforeach; ?></ul><?php else: ?><p class="text-muted">No amenities listed yet.</p><?php endif; ?>
<?php if(trim($r['perk_note']??'')!==''): ?><div class="alert alert-warning py-2"><?php echo room_amenity_icon($r['perk_note']); ?> <?php echo esc($r['perk_note']); ?></div><?php endif; ?>
<h6 class="serif">Room tour</h6><p class="eavm-hint"><?php echo count($gals[$r['id']]??[]); ?> saved gallery photos, excluding main photos.</p>
<?php foreach(room_media_groups($conn,$r) as $area=>$photos): ?>
<section class="re-detail-area"><h6 class="serif"><?php echo esc(room_area_label($area)); ?></h6><div class="re-detail-gallery">
<?php foreach($photos as $photo): ?><button type="button" class="re-photo-view" data-upload-view="../<?php echo esc($photo['path']); ?>" data-upload-caption="<?php echo esc($r['room_name'].' · '.room_area_label($area)); ?>" aria-label="Enlarge <?php echo esc(room_area_label($area)); ?> photo"><img src="../<?php echo esc($photo['path']); ?>" alt="<?php echo esc(room_area_label($area)); ?>" loading="lazy" decoding="async"></button><?php endforeach; ?>
<?php if(!$photos): ?><p class="re-empty">Photos are coming soon.</p><?php endif; ?>
</div></section>
<?php endforeach; ?>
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
<script src="../assets/js/room-editor.js?v=20261207j"></script>
<?php admin_shell_close(); ?>
