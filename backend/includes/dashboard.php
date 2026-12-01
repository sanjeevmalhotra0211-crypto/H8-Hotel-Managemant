<?php
require_once BASE_PATH.'/config/dashboard_helpers.php';
$pendingExpr = pending_sql_expr('g');
$counts = [];
$counts['total'] = (int)$pdo->query("SELECT COUNT(*) FROM guests")->fetchColumn();
$counts['current'] = (int)$pdo->query("SELECT COUNT(*) FROM guests WHERE status='checked_in'")->fetchColumn();
$counts['today_in'] = (int)$pdo->query("SELECT COUNT(*) FROM guests WHERE checkin_date=CURDATE()")->fetchColumn();
$counts['today_out'] = (int)$pdo->query("SELECT COUNT(*) FROM guests WHERE status='checked_out' AND actual_checkout=CURDATE()")->fetchColumn();
$counts['yesterday_in'] = (int)$pdo->query("SELECT COUNT(*) FROM guests WHERE checkin_date=CURDATE()-INTERVAL 1 DAY")->fetchColumn();
$counts['yesterday_out'] = (int)$pdo->query("SELECT COUNT(*) FROM guests WHERE status='checked_out' AND actual_checkout=CURDATE()-INTERVAL 1 DAY")->fetchColumn();
$counts['available'] = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status='available'")->fetchColumn();
$counts['occupied'] = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status='occupied'")->fetchColumn();
$counts['pending'] = (float)$pdo->query("SELECT COALESCE(SUM($pendingExpr),0) FROM guests g WHERE g.status='checked_in'")->fetchColumn();
$st=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date=CURDATE()"); $st->execute(); $counts['today_collection']=(float)$st->fetchColumn();
$counts['today_expense'] = today_expense_total($pdo);
$counts['month_expense'] = month_expense_total($pdo);

$active = $pdo->query("SELECT g.*,r.room_number,u.name agent FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id LEFT JOIN users u ON u.id=g.created_by WHERE g.status='checked_in' ORDER BY g.checkin_date ASC,g.checkin_time ASC,g.id ASC")->fetchAll();
$todayActive = $pdo->query("SELECT g.*,r.room_number,u.name agent FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id LEFT JOIN users u ON u.id=g.created_by WHERE g.status='checked_in' AND g.checkin_date=CURDATE() ORDER BY g.checkin_time DESC,g.id DESC")->fetchAll();
$yesterday = $pdo->query("SELECT g.*,r.room_number,u.name agent FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id LEFT JOIN users u ON u.id=g.created_by WHERE g.checkin_date=CURDATE()-INTERVAL 1 DAY ORDER BY g.checkin_time DESC,g.id DESC")->fetchAll();
$rooms = $pdo->query("SELECT r.*,g.id guest_id,g.full_name,g.mobile,g.checkin_date FROM rooms r LEFT JOIN guests g ON g.current_room_id=r.id AND g.status='checked_in' ORDER BY r.room_number")->fetchAll();
$rolePrefix = is_admin() ? 'admin' : 'agent';
$detail = static function(string $type) use ($rolePrefix): string { return url($rolePrefix.'/dashboard_details.php?type='.rawurlencode($type)); };
$cards = [
 ['Total Bookings',$counts['total'],'bi-journal-check','total','indigo','All bookings'],
 ['Current Guests',$counts['current'],'bi-person-check','current','green','Not checked out'],
 ["Today's Check-ins",$counts['today_in'],'bi-box-arrow-in-right','today_in','blue','Arrivals today'],
 ["Today's Check-outs",$counts['today_out'],'bi-box-arrow-right','today_out','amber','Checked out today'],
 ['Yesterday Check-ins',$counts['yesterday_in'],'bi-calendar-plus','yesterday_in','violet','Arrivals yesterday'],
 ['Yesterday Check-outs',$counts['yesterday_out'],'bi-calendar-check','yesterday_out','slate','Checked out yesterday'],
 ['Available Rooms',$counts['available'],'bi-door-open','available','green','Ready to sell'],
 ['Occupied Rooms',$counts['occupied'],'bi-door-closed','occupied','red','Currently occupied'],
 ['Pending Balance',money($counts['pending']),'bi-wallet2','pending','rose','Active guest balance'],
 ["Today's Collection",money($counts['today_collection']),'bi-cash-stack','today_collection','teal','Payments received today'],
];
?>
<div class="dash-hero">
  <div class="hero-copy"><div class="eyebrow">HOTEL OPERATIONS • LIVE OVERVIEW</div><h1>Good evening, <?=e(current_user_name())?></h1><p>Manage guests, rooms, check-ins and payments from one place.</p><div class="hero-meta"><span><i class="bi bi-calendar3"></i> <?=date('l, d M Y')?></span><span><i class="bi bi-shield-check"></i> <?=is_admin()?'Administrator':'Agent'?> access</span></div></div>
  <div class="hero-actions"><a href="<?=e(url($rolePrefix.'/guest_add.php'))?>" class="btn btn-primary btn-lg"><i class="bi bi-plus-lg"></i> New Check-in</a><a href="<?=e(url($rolePrefix.'/guests.php'))?>" class="btn btn-light btn-lg"><i class="bi bi-people"></i> Guests</a></div>
</div>

<div class="section-title"><div><h2>Today at a glance</h2><p>Every card is clickable and opens its full details.</p></div></div>
<div class="metric-grid">
<?php foreach($cards as $c): ?>
<a class="metric-card-v7 <?=e($c[4])?>" href="<?=e($detail($c[3]))?>">
  <div class="metric-top"><span class="metric-label"><?=e($c[0])?></span><span class="metric-icon"><i class="bi <?=e($c[2])?>"></i></span></div>
  <div class="metric-value"><?=e($c[1])?></div>
  <div class="metric-bottom"><span><?=e($c[5])?></span><span class="metric-arrow"><i class="bi bi-arrow-up-right"></i></span></div>
</a>
<?php endforeach; ?>
</div>

<div class="dashboard-grid">
  <section class="panel-card active-panel">
    <div class="panel-head"><div><div class="panel-kicker">LIVE OCCUPANCY</div><h3>Current Guests</h3><p><?=count($active)?> guest<?=count($active)==1?'':'s'?> currently checked in. They stay here until actual checkout.</p></div><a href="<?=e($detail('current'))?>" class="btn btn-sm btn-outline-primary">View all <i class="bi bi-arrow-right"></i></a></div>
    <div class="guest-list">
      <?php foreach($active as $g): $f=guest_financial($pdo,$g); ?>
      <a class="guest-row" href="<?=e(url($rolePrefix.'/guest_view.php?id='.(int)$g['id']))?>">
        <div class="avatar"><?=e(strtoupper(substr($g['full_name'],0,1)))?></div>
        <div class="guest-main"><strong><?=e($g['full_name'])?></strong><span><?=e($g['serial_no'])?> • <?=e($g['mobile'])?></span></div>
        <div class="guest-room"><small>ROOM</small><strong><?=e($g['room_number']??'—')?></strong></div>
        <div class="guest-fin"><small>PAID / PENDING</small><strong><?=money($f['paid'])?> <em class="<?= $f['pending']>0?'pending':'clear' ?>"><?=money($f['pending'])?></em></strong></div>
        <i class="bi bi-chevron-right row-arrow"></i>
      </a>
      <?php endforeach; if(!$active): ?><div class="empty-state"><i class="bi bi-person-check"></i><strong>No active guests</strong><span>New check-ins will appear here until checkout.</span></div><?php endif; ?>
    </div>
  </section>

  <section class="panel-card room-panel">
    <div class="panel-head"><div><div class="panel-kicker">ROOM CONTROL</div><h3>Room Status</h3><p>Quick view of every room.</p></div><a href="<?=e(url($rolePrefix.'/rooms.php'))?>" class="btn btn-sm btn-outline-primary">Manage</a></div>
    <div class="room-grid-v7">
      <?php foreach($rooms as $r): $status=$r['status']; $statusClass=$status==='available'?'available':($status==='occupied'?'occupied':'other'); ?>
      <a class="room-tile <?=e($statusClass)?>" href="<?=e($r['guest_id'] ? url($rolePrefix.'/guest_view.php?id='.(int)$r['guest_id']) : $detail($status))?>">
        <div class="room-tile-top"><strong><?=e($r['room_number'])?></strong><span><?=e(ucfirst(str_replace('_',' ',$status)))?></span></div>
        <div class="room-type"><?=e($r['room_type'])?></div>
        <?php if($r['full_name']): ?><div class="room-guest"><i class="bi bi-person"></i> <?=e($r['full_name'])?></div><?php else: ?><div class="room-guest muted">Available for check-in</div><?php endif; ?>
      </a>
      <?php endforeach; ?>
      <?php if(!$rooms): ?><div class="empty-state compact"><i class="bi bi-door-open"></i><span>No rooms configured.</span></div><?php endif; ?>
    </div>
  </section>
</div>

<div class="dashboard-grid bottom-grid">
  <section class="panel-card">
    <div class="panel-head"><div><div class="panel-kicker">ARRIVALS</div><h3>Today's Check-ins</h3><p>Guests whose check-in date is today.</p></div><a href="<?=e($detail('today_in'))?>" class="btn btn-sm btn-outline-primary">View all</a></div>
    <div class="mini-list">
      <?php foreach($todayActive as $g): ?><a href="<?=e(url($rolePrefix.'/guest_view.php?id='.(int)$g['id']))?>"><span class="mini-avatar"><?=e(strtoupper(substr($g['full_name'],0,1)))?></span><span><strong><?=e($g['full_name'])?></strong><small>Room <?=e($g['room_number']??'—')?> • <?=e($g['checkin_time'])?></small></span><i class="bi bi-chevron-right"></i></a><?php endforeach; if(!$todayActive): ?><div class="empty-inline">No check-ins today.</div><?php endif; ?>
    </div>
  </section>
  <section class="panel-card">
    <div class="panel-head"><div><div class="panel-kicker">HISTORY</div><h3>Yesterday's Check-ins</h3><p><?=count($yesterday)?> guest<?=count($yesterday)==1?'':'s'?> checked in yesterday.</p></div><a href="<?=e($detail('yesterday_in'))?>" class="btn btn-sm btn-outline-primary">View all</a></div>
    <div class="mini-list">
      <?php foreach(array_slice($yesterday,0,6) as $g): ?><a href="<?=e(url($rolePrefix.'/guest_view.php?id='.(int)$g['id']))?>"><span class="mini-avatar"><?=e(strtoupper(substr($g['full_name'],0,1)))?></span><span><strong><?=e($g['full_name'])?></strong><small>Room <?=e($g['room_number']??'—')?> • <?=e($g['status']==='checked_out'?'Checked out':'Still staying')?></small></span><i class="bi bi-chevron-right"></i></a><?php endforeach; if(!$yesterday): ?><div class="empty-inline">No check-ins yesterday.</div><?php endif; ?>
    </div>
  </section>
</div>
