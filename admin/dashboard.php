<?php require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php';
money_expire_stale_holds($conn);
alert_checkin_reminders($conn);
// KPIs
$pending=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed'")->fetch_assoc()['c'];
$checkedIn=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='CheckedIn'")->fetch_assoc()['c'];
$verifyN=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed' AND payment_verified_at IS NULL")->fetch_assoc()['c'];
// Revenue = money actually collected (ledger payments minus refunds), by payment date.
$rev=(float)$conn->query("SELECT COALESCE(SUM(amount),0) s FROM booking_events WHERE kind IN ('payment','refund')")->fetch_assoc()['s'];
// Absolute MoM change (honest at small n: verifiable counts, never percentages)
$thisM=date('Y-m'); $lastM=date('Y-m',strtotime('first day of last month'));
$revT=(float)$conn->query("SELECT COALESCE(SUM(amount),0) s FROM booking_events WHERE kind IN ('payment','refund') AND DATE_FORMAT(created_at,'%Y-%m')='$thisM'")->fetch_assoc()['s'];
$revL=(float)$conn->query("SELECT COALESCE(SUM(amount),0) s FROM booking_events WHERE kind IN ('payment','refund') AND DATE_FORMAT(created_at,'%Y-%m')='$lastM'")->fetch_assoc()['s'];
$revAbs=$revT-$revL;
$bkT=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE DATE_FORMAT(created_at,'%Y-%m')='$thisM'")->fetch_assoc()['c'];
$bkL=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE DATE_FORMAT(created_at,'%Y-%m')='$lastM'")->fetch_assoc()['c'];
$bkAbs=$bkT-$bkL;
$lastLbl=date('M',strtotime('first day of last month'));
function abs_chip($abs,$fmt){ if($abs==0)return '±0'; $s=$abs>0?'+':'−'; return $s.$fmt(abs($abs)); }
// Analytics date ranges (independent of ?start= so nothing collides)
function dash_date($v,$fb){ return is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)?$v:$fb; }
$revTo=dash_date($_GET['rev_to']??'',date('Y-m-d'));
$revFrom=dash_date($_GET['rev_from']??'',date('Y-m-01',strtotime('-5 months')));
if($revFrom>$revTo){ $t=$revFrom; $revFrom=$revTo; $revTo=$t; }
$revFloor=date('Y-m-01',strtotime($revTo.' -23 months'));
if($revFrom<$revFloor)$revFrom=$revFloor;
$occTo=dash_date($_GET['occ_to']??'',date('Y-m-d'));
$occFrom=dash_date($_GET['occ_from']??'',date('Y-m-d',strtotime('-29 days')));
if($occFrom>$occTo){ $t=$occFrom; $occFrom=$occTo; $occTo=$t; }
$occFloor=date('Y-m-d',strtotime($occTo.' -365 days'));
if($occFrom<$occFloor)$occFrom=$occFloor;
$occWin=(int)round((strtotime($occTo)-strtotime($occFrom))/86400)+1; if($occWin<1)$occWin=1;
$revLbl=date('M j',strtotime($revFrom)).' – '.date('M j, Y',strtotime($revTo));
$occLbl=date('M j',strtotime($occFrom)).' – '.date('M j, Y',strtotime($occTo));
// Occupancy over the chosen range (booked nights / available nights, non-declined stays)
$rooms=$conn->query("SELECT id,room_name FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$w0=$occFrom; $w1=date('Y-m-d',strtotime($occTo.' +1 day'));
$stays=$conn->query("SELECT room_id,check_in,check_out FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn','CheckedOut','Completed') AND check_in<'$w1' AND check_out>'$w0'")->fetch_all(MYSQLI_ASSOC);
$occ=[]; $totBooked=0;
foreach($rooms as $r){
  $bn=0;
  foreach($stays as $s){ if((int)$s['room_id']!==(int)$r['id'])continue;
    $a=max(strtotime($s['check_in']),strtotime($w0)); $b=min(strtotime($s['check_out']),strtotime($w1));
    if($b>$a)$bn+=(int)(($b-$a)/86400);
  }
  $occ[$r['id']]=$bn; $totBooked+=$bn;
}
$avail=count($rooms)*$occWin; $occPct=$avail>0?round(100*$totBooked/$avail):0;
// Available tonight (ops line for demo)
$today=date('Y-m-d'); $tomorrow=date('Y-m-d',strtotime('+1 day'));
$busy=$conn->query("SELECT DISTINCT room_id FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in<'$tomorrow' AND check_out>'$today'")->fetch_all(MYSQLI_ASSOC);
$busyIds=array_map(fn($x)=>(int)$x['room_id'],$busy);
$freeNames=[]; foreach($rooms as $r){ if(!in_array((int)$r['id'],$busyIds))$freeNames[]=$r['room_name']; }
// Front-desk brief: today's movement + payments still waiting for verification
$attnInN=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in='$today'")->fetch_assoc()['c'];
$attnOutN=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out='$today'")->fetch_assoc()['c'];
$attnIn=$conn->query("SELECT guest_name FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in='$today' ORDER BY guest_name LIMIT 3")->fetch_all(MYSQLI_ASSOC);
$attnOut=$conn->query("SELECT guest_name FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out='$today' ORDER BY guest_name LIMIT 3")->fetch_all(MYSQLI_ASSOC);
$attnVerify=$conn->query("SELECT guest_name FROM bookings WHERE booking_status='Confirmed' AND payment_verified_at IS NULL ORDER BY check_in LIMIT 3")->fetch_all(MYSQLI_ASSOC);
$nextIn=$attnInN?null:$conn->query("SELECT MIN(check_in) d FROM bookings WHERE booking_status='Confirmed' AND check_in>'$today'")->fetch_assoc()['d'];
$nextOut=$attnOutN?null:$conn->query("SELECT MIN(check_out) d FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out>'$today'")->fetch_assoc()['d'];
function attn_names($rows){
  if(!$rows) return 'Nothing due';
  return implode(' · ', array_column($rows,'guest_name'));
}
function attn_next($next,$label){
  return $next ? 'Next '.$label.' · '.date('M j',strtotime($next)) : 'Nothing scheduled';
}
// Revenue per month within the chosen range (payment date)
$months=[]; $mc=strtotime(date('Y-m-01',strtotime($revFrom))); $endKey=date('Y-m',strtotime($revTo));
while(date('Y-m',$mc)<=$endKey){ $months[]=date('Y-m',$mc); $mc=strtotime('+1 month',$mc); }
$revByM=[]; foreach($months as $m)$revByM[$m]=0;
$rbmSt=$conn->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') m,SUM(amount) s FROM booking_events WHERE kind IN ('payment','refund') AND DATE(created_at) BETWEEN ? AND ? GROUP BY m");
$rbmSt->bind_param('ss',$revFrom,$revTo); $rbmSt->execute();
foreach($rbmSt->get_result()->fetch_all(MYSQLI_ASSOC) as $r)$revByM[$r['m']]=(float)$r['s'];
$revRange=array_sum($revByM);
admin_shell_open('Dashboard','dash',false,false,'paper');
$who=ucfirst($_SESSION['admin'] ?? 'admin');
$hour=(int)date('G');
$greet=$hour<12?'Good morning':($hour<18?'Good afternoon':'Good evening');
?>
<?php if (isset($_GET['welcome'])): ?>
<div id="skeleton-overlay" class="show">
  <aside class="skeleton-sidebar">
    <div class="skeleton-block sk-brand"></div>
    <div class="skeleton-block sk-sec"></div>
    <div class="skeleton-block sk-nav"></div>
    <div class="skeleton-block sk-nav"></div>
    <div class="skeleton-block sk-sec"></div>
    <div class="skeleton-block sk-nav"></div>
    <div class="skeleton-block sk-nav"></div>
    <div class="skeleton-block sk-nav short"></div>
    <div class="sk-bottom">
      <div class="skeleton-block sk-nav"></div>
      <div class="skeleton-block sk-nav short"></div>
    </div>
  </aside>
  <div class="skeleton-main">
    <div class="skeleton-strip">
      <div><div class="skeleton-block sk-title"></div><div class="skeleton-block sk-sub"></div></div>
      <div class="sk-tools"><div class="skeleton-block sk-bell"></div><div class="skeleton-block sk-user"></div></div>
    </div>
    <div class="skeleton-kpis">
      <?php for($sk=0;$sk<4;$sk++): ?>
      <div class="skeleton-card">
        <div style="display:flex;align-items:center;gap:.85rem">
          <div class="skeleton-block sk-badge"></div>
          <div style="display:flex;flex-direction:column;gap:.35rem">
            <div class="skeleton-block sk-line"></div><div class="skeleton-block sk-line short"></div>
          </div>
        </div>
        <div class="skeleton-block" style="height:10px;width:68%"></div>
      </div>
      <?php endfor; ?>
    </div>
    <div class="sk-timeline"><div class="skeleton-block" style="height:100%"></div></div>
    <div class="skeleton-split">
      <div class="sk-chart"><div class="skeleton-block" style="height:100%"></div></div>
      <div class="sk-donut"><div class="skeleton-block" style="height:100%"></div></div>
    </div>
    <div class="sk-activity"><div class="skeleton-block" style="height:100%"></div></div>
  </div>
</div>
<?php endif; ?>
<?php
admin_strip($greet.', '.$who, date('l, F j, Y').' • '.count($rooms).' rooms • ocean-view ops', '');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#i-book"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Confirmed Bookings</div><div class="kpi-value" data-count="<?php echo $pending; ?>"><?php echo $pending; ?></div></div></div>
    <div class="kpi-foot"><?php echo $bkT; ?> created in <?php echo date('M'); ?><?php echo $verifyN?' · '.$verifyN.' to verify':''; ?>
      <?php if($bkT+$bkL>0): ?><span class="kpi-delta <?php echo $bkAbs>0?'up':($bkAbs<0?'down':''); ?>"><?php echo abs_chip($bkAbs,fn($v)=>$v.' vs '.$lastLbl); ?></span><?php endif; ?>
      <span class="kpi-go">Review →</span></div>
    <a class="stretched-link" href="bookings.php?filter=Confirmed" aria-label="View confirmed bookings"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#k-key"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Checked-In Now</div><div class="kpi-value" data-count="<?php echo $checkedIn; ?>"><?php echo $checkedIn; ?></div></div></div>
    <div class="kpi-foot">guests on site tonight<span class="kpi-go">View →</span></div>
    <a class="stretched-link" href="bookings.php?filter=CheckedIn" aria-label="View checked-in bookings"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#k-peso"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Revenue Collected</div><div class="kpi-value kpi-value-money"><?php echo peso($rev); ?></div></div></div>
    <div class="kpi-foot"><?php echo peso($revT); ?> collected in <?php echo date('M'); ?>
      <?php if($revT+$revL>0): ?><span class="kpi-delta <?php echo $revAbs>0?'up':($revAbs<0?'down':''); ?>"><?php echo abs_chip($revAbs,fn($v)=>'₱'.number_format($v).' vs '.$lastLbl); ?></span><?php endif; ?></div>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#k-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Occupancy · <?php echo $occWin; ?> <?php echo $occWin===1?'day':'days'; ?></div><div class="kpi-value"><?php echo $occPct; ?>%</div></div></div>
    <div class="kpi-foot"><?php echo $totBooked; ?>/<?php echo $avail; ?> nights booked</div>
  </div></div>
</div>
<div class="row g-3 mb-3"><div class="col-12"><div class="ad-card glass today-card">
  <div class="today-head">
    <div><span class="eyebrow">Front desk</span><h5 class="serif mb-0">Today at a glance</h5></div>
    <span class="today-date"><?php echo fmt_d(date('Y-m-d')); ?></span>
  </div>
  <div class="today-grid">
    <a class="today-item" href="bookings.php?filter=Confirmed">
      <span class="today-ic"><svg><use href="#a-in"/></svg></span>
      <span class="t-main"><span class="t-count"><?php echo $attnInN; ?> arriving</span><span class="t-names"><?php echo esc($attnInN?attn_names($attnIn):attn_next($nextIn,'arrival')); ?></span></span>
      <span class="t-arrow">→</span>
    </a>
    <a class="today-item" href="bookings.php?filter=CheckedIn">
      <span class="today-ic"><svg><use href="#a-out2"/></svg></span>
      <span class="t-main"><span class="t-count"><?php echo $attnOutN; ?> checking out</span><span class="t-names"><?php echo esc($attnOutN?attn_names($attnOut):attn_next($nextOut,'departure')); ?></span></span>
      <span class="t-arrow">→</span>
    </a>
    <a class="today-item" href="bookings.php?filter=verify">
      <span class="today-ic"><svg><use href="#a-check"/></svg></span>
      <span class="t-main"><span class="t-count"><?php echo $verifyN; ?> to verify</span><span class="t-names"><?php echo esc(attn_names($attnVerify)); ?></span></span>
      <span class="t-arrow">→</span>
    </a>
  </div>
</div></div></div>
<div class="row g-3 mb-3">
<?php
// Timeline: 14-day window
$nDays=14;
$start = $_GET['start'] ?? date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start))$start=date('Y-m-d');
$days=[]; for($i=0;$i<$nDays;$i++)$days[]=date('Y-m-d',strtotime($start." +$i days"));
$end=end($days); $dayIdx=[]; foreach($days as $i=>$d)$dayIdx[$d]=$i; $dayW=100/$nDays;
$tl=$conn->query("SELECT b.id,b.guest_name,b.room_id,b.check_in,b.check_out,b.booking_status FROM bookings b WHERE b.booking_status IN ('Confirmed','CheckedIn') AND b.check_in<='$end' AND b.check_out>='$days[0]' ORDER BY b.check_in")->fetch_all(MYSQLI_ASSOC);
$tlColors=['Confirmed'=>'#0A4A7A','CheckedIn'=>'#2F7D5A'];
$prev=date('Y-m-d',strtotime($start.' -7 days')); $next=date('Y-m-d',strtotime($start.' +7 days'));
$keep='&rev_from='.$revFrom.'&rev_to='.$revTo.'&occ_from='.$occFrom.'&occ_to='.$occTo;
?>
<div class="col-12"><div class="ad-card glass"><div class="ana-head mb-2">
  <div class="ana-title"><span class="eyebrow">Operations</span><h5 class="serif mb-0">Room Timeline</h5><span class="ana-sub">14-day window · <?php echo date('M j',strtotime($days[0])).' – '.date('M j, Y',strtotime($end)); ?></span></div>
  <div class="ana-filter"><span class="ana-flabel">Window</span>
    <span class="seg">
      <a href="?start=<?php echo $prev.$keep; ?>">← Prev</a>
      <a class="<?php echo $start===date('Y-m-d')?'on':''; ?>" href="dashboard.php?rev_from=<?php echo $revFrom; ?>&rev_to=<?php echo $revTo; ?>&occ_from=<?php echo $occFrom; ?>&occ_to=<?php echo $occTo; ?>">Today</a>
      <a href="?start=<?php echo $next.$keep; ?>">Next →</a>
    </span>
  </div>
</div>
<div class="legend mb-2"><span><i style="background:#0A4A7A"></i>Confirmed</span><span><i style="background:#2F7D5A"></i>Checked-In</span></div>
<div class="tl-scroll"><div class="tl-grid">
  <div class="tl-row head"><div class="tl-room">Room</div><div class="tl-track" style="height:22px"><?php foreach($days as $d): ?><div class="tl-day" style="left:<?php echo $dayIdx[$d]*$dayW; ?>%;width:<?php echo $dayW; ?>%"><span><?php echo date('j',strtotime($d)); ?></span></div><?php endforeach; ?></div></div>
  <?php foreach($rooms as $r): ?>
  <div class="tl-row"><div class="tl-room"><?php echo esc($r['room_name']); ?></div>
  <div class="tl-track"><?php foreach($days as $d): $isToday=$d===date('Y-m-d'); ?><div class="tl-day<?php echo $isToday?' today':''; ?>" style="left:<?php echo $dayIdx[$d]*$dayW; ?>%;width:<?php echo $dayW; ?>%"><?php if($isToday): ?><span>●</span><?php endif; ?></div><?php endforeach; ?>
  <?php foreach($tl as $b): if((int)$b['room_id']!==(int)$r['id'])continue;
    $s=max(strtotime($b['check_in']),strtotime($days[0])); $e=min(strtotime($b['check_out']),strtotime($end.' +1 day'));
    if($e<=$s)continue;
    $left=100*($s-strtotime($days[0]))/($nDays*86400); $wd=100*($e-$s)/($nDays*86400); ?>
    <a class="tl-bar" title="<?php echo esc($b['guest_name'].' · '.$b['check_in'].' → '.$b['check_out']); ?>" href="bookings.php?q=<?php echo urlencode($b['guest_name']); ?>" style="left:<?php echo max($left,0); ?>%;width:<?php echo max($wd,3); ?>%;background:<?php echo $tlColors[$b['booking_status']]??'#0E6BA8'; ?>"><?php echo esc($b['guest_name']); ?></a>
  <?php endforeach; ?></div></div>
  <?php endforeach; ?>
</div></div>
</div></div>
  <div class="col-md-7 d-flex"><div class="ad-card glass h-100 w-100"><div class="ana-head">
    <div class="ana-title"><span class="eyebrow">Money</span><h5 class="serif mb-0">Revenue</h5><span class="ana-sub">Net payments per month · <?php echo esc($revLbl); ?></span></div>
    <div class="ana-filter"><form method="get" class="range-form">
      <input type="hidden" name="start" value="<?php echo esc($start); ?>">
      <input type="hidden" name="occ_from" value="<?php echo $occFrom; ?>">
      <input type="hidden" name="occ_to" value="<?php echo $occTo; ?>">
      <label class="ana-flabel" for="revFrom">From</label>
      <input id="revFrom" type="date" name="rev_from" value="<?php echo $revFrom; ?>" aria-label="Revenue start date">
      <label class="ana-flabel" for="revTo">To</label>
      <input id="revTo" type="date" name="rev_to" value="<?php echo $revTo; ?>" aria-label="Revenue end date">
      <button class="btn btn-ocean btn-sm" type="submit">Apply</button>
    </form>
      <span class="rev-total"><?php echo peso($revRange); ?> net</span></div></div>
    <?php
    $W=640;$H=250;$Pl=56;$Pr=16;$Pt=26;$Pb=32;
    $revMax=max(array_values($revByM)); if($revMax<=0)$revMax=1;
    function fmtk($v){ if($v>=1000)return '₱'.rtrim(rtrim(number_format($v/1000,1), '0'),'.').'k'; return '₱'.number_format($v); }
    $mnames=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    $n=count($months); $step=($W-$Pl-$Pr)/max($n-1,1); $midX=$Pl+($W-$Pl-$Pr)/2;
    $lblEvery=max(1,(int)ceil($n/12));
    // Pointy vertices: straight-line segments only (no C curves, no smoothing) = crypto style
    $pts=[]; foreach($months as $i=>$m){ $px=$n===1?$midX:$Pl+$i*$step; $pts[]=[$px, $H-$Pb-(max(0,(float)$revByM[$m])/$revMax)*($H-$Pt-$Pb)]; }
    $line=''; foreach($pts as $i=>$p){ $line.=($i?'L':'M').round($p[0],1).','.round($p[1],1); }
    $area=$line.'L'.round($pts[$n-1][0],1).','.($H-$Pb).'L'.round($pts[0][0],1).','.($H-$Pb).'Z';
    ?>
    <svg class="rev-svg" viewBox="0 0 <?php echo $W; ?> <?php echo $H; ?>" style="width:100%;height:auto" role="img" aria-label="Monthly revenue area chart">
      <defs><linearGradient id="revAreaPaper" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#0A4A7A" stop-opacity=".16"/><stop offset="1" stop-color="#0A4A7A" stop-opacity="0"/>
      </linearGradient></defs>
      <?php for($g=0;$g<=4;$g++): $gy=$Pt+$g*(($H-$Pt-$Pb)/4); $pv=$revMax*(1-$g/4); ?>
      <line class="rev-grid" x1="<?php echo $Pl; ?>" y1="<?php echo $gy; ?>" x2="<?php echo $W-$Pr; ?>" y2="<?php echo $gy; ?>" stroke="rgba(26,42,58,.08)" stroke-width="1"/>
      <text x="<?php echo $Pl-8; ?>" y="<?php echo $gy+4; ?>" text-anchor="end" font-size="12" fill="#6E7A85"><?php echo fmtk($pv); ?></text>
      <?php endfor; ?>
      <path class="rev-area" d="<?php echo $area; ?>" fill="url(#revAreaPaper)" stroke="none"/>
      <path class="rev-line" pathLength="1" d="<?php echo $line; ?>" fill="none" stroke="#0A4A7A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
      <?php foreach($months as $i=>$m):
        $v=$revByM[$m]; $cv=max(0,$v); $x=$pts[$i][0]; $y=$pts[$i][1];
        $isCur=($m===date('Y-m'));
        $tip=$mnames[(int)substr($m,5)-1].' '.substr($m,0,4).': '.peso($v).' net';
      ?>
      <circle class="rev-dot" cx="<?php echo round($x,1); ?>" cy="<?php echo round($y,1); ?>" r="4" fill="<?php echo $isCur?'#fff':'#0A4A7A'; ?>" stroke="#0A4A7A" stroke-width="2"><title><?php echo esc($tip); ?></title></circle>
      <?php if($cv>0&&$n<=12): ?><text x="<?php echo round($x,1); ?>" y="<?php echo max(12, round($y-11,1)); ?>" text-anchor="middle" font-size="11" fill="#1a2a3a"><?php echo fmtk($cv); ?></text><?php endif; ?>
      <?php if($i%$lblEvery===0||$i===$n-1): ?><text x="<?php echo round($x,1); ?>" y="<?php echo $H-10; ?>" text-anchor="middle" font-size="12" fill="#6E7A85"><?php echo $mnames[(int)substr($m,5)-1]; ?></text><?php endif; ?>
      <?php endforeach; ?>
    </svg>
    <small class="text-muted">Payment date basis · refunds subtracted · hover a point for the exact figure.</small>
  </div></div>
  <div class="col-md-5 d-flex"><div class="ad-card glass h-100 w-100"><div class="ana-head">
    <div class="ana-title"><span class="eyebrow">Capacity</span><h5 class="serif mb-0">Occupancy</h5><span class="ana-sub">Booked room-nights · <?php echo esc($occLbl); ?></span></div>
    <div class="ana-filter"><form method="get" class="range-form">
      <input type="hidden" name="start" value="<?php echo esc($start); ?>">
      <input type="hidden" name="rev_from" value="<?php echo $revFrom; ?>">
      <input type="hidden" name="rev_to" value="<?php echo $revTo; ?>">
      <label class="ana-flabel" for="occFrom">From</label>
      <input id="occFrom" type="date" name="occ_from" value="<?php echo $occFrom; ?>" aria-label="Occupancy start date">
      <label class="ana-flabel" for="occTo">To</label>
      <input id="occTo" type="date" name="occ_to" value="<?php echo $occTo; ?>" aria-label="Occupancy end date">
      <button class="btn btn-ocean btn-sm" type="submit">Apply</button>
    </form></div></div>
    <div class="donut-wrap">
      <?php $C=2*M_PI*56; ?>
      <div class="donut-hole"><svg class="donut" viewBox="0 0 140 140"><circle class="bgc" cx="70" cy="70" r="56"/><circle class="fgc" cx="70" cy="70" r="56" style="--dash:<?php echo round($C*$occPct/100); ?> <?php echo $C; ?>" stroke-dasharray="<?php echo round($C*$occPct/100); ?> <?php echo $C; ?>"/></svg><span class="donut-c"><?php echo $occPct; ?>%</span></div>
      <div><?php foreach($rooms as $r): $rn=$occ[$r['id']]??0; $rp=round(100*$rn/$occWin); ?>
        <div class="bar-row"><span class="lbl"><?php echo esc($r['room_name']); ?></span><span class="bar"><i style="width:<?php echo $rp; ?>%"></i></span><span class="v"><?php echo $rn; ?>/<?php echo $occWin; ?></span></div>
      <?php endforeach; ?></div>
    </div>
    <div class="avail-line"><?php echo $freeNames ? 'Available tonight: <b>'.esc(implode(' · ',$freeNames)).'</b>' : 'Fully booked tonight.'; ?></div>
  </div></div>
</div>
<div class="row g-3 mb-3">
<div class="col-12"><div class="ad-card glass h-100 w-100"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><div><span class="eyebrow">Latest</span><h5 class="serif mb-0">Recent Activity</h5></div><a class="kpi-more" href="bookings.php">Open bookings →</a></div>
<?php
$recent=$conn->query("SELECT id,guest_name,room_id,check_in,check_out,booking_status,created_at FROM bookings ORDER BY created_at DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);
if(!$recent): ?><p class="text-muted mb-0">No activity yet.</p><?php endif; ?>
<div class="feed-list">
<?php foreach($recent as $rc): ?>
<div class="feed-row">
  <span class="feed-av"><?php echo esc(strtoupper(substr($rc['guest_name'],0,1))); ?></span>
  <div class="feed-main"><b>#<?php echo $rc['id']; ?> <?php echo esc($rc['guest_name']); ?></b><small><?php echo fmt_d($rc['check_in']); ?> → <?php echo fmt_d($rc['check_out']); ?> · created <?php echo fmt_dt($rc['created_at']); ?></small></div>
  <div class="d-flex gap-2 align-items-center"><?php echo status_badge($rc['booking_status']); ?><a class="btn-act a-view" title="Open in bookings" href="bookings.php?q=<?php echo urlencode($rc['guest_name']); ?>"><svg class="act-icon"><use href="#a-view"/></svg></a></div>
</div>
<?php endforeach; ?>
</div>
</div>
</div>
<?php admin_shell_close(); ?>
