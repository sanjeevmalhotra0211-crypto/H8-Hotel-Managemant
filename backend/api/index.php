<?php
declare(strict_types=1);
/**
 * H8 Hotel Management - JSON API used by the Android app.
 * Auth: POST ?r=login  ->  token.  Then send header  Authorization: Bearer <token>
 * Same database and same business rules as the website (checkout blocked while balance is pending, etc.).
 */
require __DIR__.'/../config/config.php';
require BASE_PATH.'/config/dashboard_helpers.php';
require __DIR__.'/xlsx.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, int $code = 200): never { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function fail(string $msg, int $code = 400): never { out(['ok' => false, 'error' => $msg], $code); }

$pdo->exec("CREATE TABLE IF NOT EXISTS api_tokens(token CHAR(64) PRIMARY KEY,user_id INT NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,last_used DATETIME NULL,INDEX(user_id)) ENGINE=InnoDB");

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$in = array_merge($_GET, $_POST, $in);
$r = (string)($in['r'] ?? '');
$GLOBALS['api_user'] = null;

/* Reuse the website helper log_action() by faking the session user for this request. */
function api_login_user(array $u): void { $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role'], 'username' => $u['username']]; $GLOBALS['api_user'] = $_SESSION['user']; }

if ($r === 'login') {
    $st = $pdo->prepare("SELECT * FROM users WHERE username=? AND status=1");
    $st->execute([trim((string)($in['username'] ?? ''))]);
    $u = $st->fetch();
    $want = (string)($in['role'] ?? '');
    if (!$u || !password_verify((string)($in['password'] ?? ''), $u['password'])) fail('Invalid username or password.', 401);
    if (in_array($want, ['admin', 'agent'], true) && $u['role'] !== $want) fail($want === 'admin' ? 'This account is not an Admin.' : 'This account is not an Agent.', 403);
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO api_tokens(token,user_id,last_used) VALUES(?,?,NOW())")->execute([$token, $u['id']]);
    $pdo->prepare("UPDATE users SET last_login=NOW() WHERE id=?")->execute([$u['id']]);
    api_login_user($u);
    log_action($pdo, 'App Login', 'user', (int)$u['id'], 'Android app login as ' . $u['role']);
    out(['ok' => true, 'token' => $token, 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'role' => $u['role']]]);
}
if ($r === 'ping') out(['ok' => true, 'app' => 'H8 Hotel Management API', 'time' => date('c')]);

/* ---- every other route needs a valid token ---- */
$hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($hdr === '' && function_exists('getallheaders')) { foreach (getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $hdr = $v; }
$token = preg_match('/Bearer\s+([a-f0-9]{64})/i', $hdr, $m) ? $m[1] : (string)($in['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) fail('Not logged in.', 401);
$st = $pdo->prepare("SELECT u.* FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token=? AND u.status=1");
$st->execute([$token]);
$me = $st->fetch();
if (!$me) fail('Session expired. Please login again.', 401);
$pdo->prepare("UPDATE api_tokens SET last_used=NOW() WHERE token=?")->execute([$token]);
api_login_user($me);
$isAdmin = $me['role'] === 'admin';
function need_admin(): void { global $isAdmin; if (!$isAdmin) fail('Admin access required.', 403); }
function f(array $in, string $k, string $d = ''): string { return trim((string)($in[$k] ?? $d)); }
function ymd(string $s, string $d): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : $d; }

$guestSql = "SELECT g.*,r.room_number,u.name agent FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id LEFT JOIN users u ON u.id=g.created_by";
function guest_row(PDO $pdo, array $g): array {
    $fin = guest_financial($pdo, $g);
    $g['rate'] = $fin['rate']; $g['total'] = $fin['total']; $g['paid'] = $fin['paid']; $g['pending'] = $fin['pending']; $g['extra_bills'] = $fin['extra_bills'];
    return $g;
}
function guests_by_view(PDO $pdo, string $view, string $guestSql): array {
    $y = date('Y-m-d', strtotime('-1 day')); $t = date('Y-m-d');
    switch ($view) {
        case 'current': $q = $guestSql . " WHERE g.status='checked_in' ORDER BY g.checkin_date,g.checkin_time"; break;
        case 'today_in': $q = $guestSql . " WHERE g.checkin_date='$t' ORDER BY g.checkin_time DESC"; break;
        case 'today_out': $q = $guestSql . " WHERE g.status='checked_out' AND g.actual_checkout='$t' ORDER BY g.id DESC"; break;
        case 'yesterday_in': $q = $guestSql . " WHERE g.checkin_date='$y' ORDER BY g.checkin_time DESC"; break;
        case 'yesterday_out': $q = $guestSql . " WHERE g.status='checked_out' AND g.actual_checkout='$y' ORDER BY g.id DESC"; break;
        case 'pending': $e = pending_sql_expr('g'); $q = "SELECT g.*,r.room_number,u.name agent FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id LEFT JOIN users u ON u.id=g.created_by WHERE g.status='checked_in' AND $e>0 ORDER BY $e DESC"; break;
        default: $q = $guestSql . " ORDER BY g.checkin_date DESC,g.id DESC";
    }
    return $pdo->query($q)->fetchAll();
}

switch ($r) {
case 'me': out(['ok' => true, 'user' => ['id' => (int)$me['id'], 'name' => $me['name'], 'username' => $me['username'], 'role' => $me['role'], 'email' => $me['email'], 'mobile' => $me['mobile']]]);
case 'logout': $pdo->prepare("DELETE FROM api_tokens WHERE token=?")->execute([$token]); out(['ok' => true]);

case 'change_password':
    $old = (string)($in['old_password'] ?? ''); $new = (string)($in['new_password'] ?? '');
    if (strlen($new) < 6) fail('New password must be at least 6 characters.');
    if (!password_verify($old, $me['password'])) fail('Current password is wrong.');
    $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
    log_action($pdo, 'Password Changed', 'user', (int)$me['id'], 'Via app'); out(['ok' => true]);

case 'dashboard':
    $c = [];
    $one = fn(string $q) => $pdo->query($q)->fetchColumn();
    $c['total'] = (int)$one("SELECT COUNT(*) FROM guests");
    $c['current'] = (int)$one("SELECT COUNT(*) FROM guests WHERE status='checked_in'");
    $c['today_in'] = (int)$one("SELECT COUNT(*) FROM guests WHERE checkin_date=CURDATE()");
    $c['today_out'] = (int)$one("SELECT COUNT(*) FROM guests WHERE status='checked_out' AND actual_checkout=CURDATE()");
    $c['yesterday_in'] = (int)$one("SELECT COUNT(*) FROM guests WHERE checkin_date=CURDATE()-INTERVAL 1 DAY");
    $c['yesterday_out'] = (int)$one("SELECT COUNT(*) FROM guests WHERE status='checked_out' AND actual_checkout=CURDATE()-INTERVAL 1 DAY");
    $c['available'] = (int)$one("SELECT COUNT(*) FROM rooms WHERE status='available'");
    $c['occupied'] = (int)$one("SELECT COUNT(*) FROM rooms WHERE status='occupied'");
    $c['rooms_total'] = (int)$one("SELECT COUNT(*) FROM rooms");
    $c['pending'] = (float)$one("SELECT COALESCE(SUM(" . pending_sql_expr('g') . "),0) FROM guests g WHERE g.status='checked_in'");
    $c['today_collection'] = (float)$one("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date=CURDATE()");
    $c['today_expense'] = today_expense_total($pdo);
    $c['month_expense'] = month_expense_total($pdo);
    $c['month_collection'] = (float)$one("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date>=DATE_FORMAT(CURDATE(),'%Y-%m-01')");
    $trend = $pdo->query("SELECT payment_date d,SUM(amount) s FROM payments WHERE payment_date>=CURDATE()-INTERVAL 6 DAY GROUP BY payment_date ORDER BY payment_date")->fetchAll();
    out(['ok' => true, 'counts' => $c, 'trend' => $trend, 'hotel' => setting_value('hotel_name', 'H8 Hotel')]);

case 'guests':
    $rows = guests_by_view($pdo, f($in, 'view', 'total'), $guestSql);
    $q = mb_strtolower(f($in, 'q'));
    $res = [];
    foreach ($rows as $g) {
        if ($q !== '' && !str_contains(mb_strtolower($g['full_name'] . ' ' . $g['mobile'] . ' ' . $g['serial_no'] . ' ' . ($g['room_number'] ?? '')), $q)) continue;
        $res[] = guest_row($pdo, $g);
        if (count($res) >= 300) break;
    }
    out(['ok' => true, 'guests' => $res]);

case 'guest':
    $id = (int)($in['id'] ?? 0);
    $st = $pdo->prepare($guestSql . " WHERE g.id=?"); $st->execute([$id]); $g = $st->fetch();
    if (!$g) fail('Guest not found.', 404);
    $g = guest_row($pdo, $g);
    $q = fn(string $sql) => (function () use ($pdo, $sql, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetchAll(); })();
    out(['ok' => true, 'guest' => $g,
        'payments' => $q("SELECT p.*,u.name who FROM payments p LEFT JOIN users u ON u.id=p.received_by WHERE p.guest_id=? ORDER BY p.id DESC"),
        'bills' => $q("SELECT b.*,u.name who,r.room_number FROM guest_bills b LEFT JOIN users u ON u.id=b.added_by LEFT JOIN rooms r ON r.id=b.room_id WHERE b.guest_id=? ORDER BY b.id DESC"),
        'transfers' => $q("SELECT t.*,ro.room_number old_room,rn.room_number new_room,u.name who FROM room_transfers t LEFT JOIN rooms ro ON ro.id=t.old_room_id LEFT JOIN rooms rn ON rn.id=t.new_room_id LEFT JOIN users u ON u.id=t.changed_by WHERE t.guest_id=? ORDER BY t.id DESC"),
        'extensions' => $q("SELECT s.*,u.name who FROM stay_extensions s LEFT JOIN users u ON u.id=s.extended_by WHERE s.guest_id=? ORDER BY s.id DESC"),
        'logs' => $q("SELECT l.*,u.name who FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE l.entity='guest' AND l.entity_id=? ORDER BY l.id DESC")]);

case 'guest_lookup':
    $digits = preg_replace('/\D+/', '', f($in, 'mobile'));
    if (strlen($digits) < 6) out(['ok' => true, 'found' => false]);
    $st = $pdo->prepare("SELECT * FROM guests WHERE REPLACE(REPLACE(REPLACE(REPLACE(mobile,' ',''),'-',''),'+',''),'(','') LIKE ? ORDER BY id DESC LIMIT 1");
    $st->execute(['%' . $digits . '%']); $g = $st->fetch();
    out(['ok' => true, 'found' => (bool)$g, 'guest' => $g ?: null]);

case 'guest_save': // create (no id) or edit (id)
    $id = (int)($in['id'] ?? 0);
    $name = f($in, 'full_name'); $mobile = f($in, 'mobile');
    if ($name === '' || $mobile === '') fail('Guest name and mobile are required.');
    $type = f($in, 'booking_source_type', 'direct') === 'online' ? 'online' : 'direct';
    $site = $type === 'online' ? f($in, 'booking_site') : null;
    $cols = ['full_name', 'mobile', 'alternate_mobile', 'email', 'gender', 'nationality', 'address', 'city', 'state', 'country', 'id_type', 'id_number', 'purpose', 'special_request', 'notes'];
    $d = []; foreach ($cols as $k) $d[$k] = f($in, $k);
    $adults = max(1, (int)($in['adults'] ?? 1)); $children = max(0, (int)($in['children'] ?? 0)); $nights = max(1, (int)($in['nights'] ?? 1));
    $exp = ymd(f($in, 'expected_checkout'), '') ?: null;
    if ($id) {
        $st = $pdo->prepare("SELECT * FROM guests WHERE id=?"); $st->execute([$id]); $old = $st->fetch(); if (!$old) fail('Guest not found.', 404);
        $rate = max(0, (float)($in['agreed_price_per_night'] ?? $old['agreed_price_per_night']));
        $pdo->prepare("UPDATE guests SET full_name=?,mobile=?,alternate_mobile=?,email=?,gender=?,nationality=?,address=?,city=?,state=?,country=?,id_type=?,id_number=?,purpose=?,special_request=?,notes=?,adults=?,children=?,agreed_price_per_night=?,booking_source=?,booking_source_type=?,booking_site=?,expected_checkout=? WHERE id=?")
            ->execute([...array_values($d), $adults, $children, $rate, $type, $type, $site, $exp, $id]);
        log_action($pdo, 'Guest Updated', 'guest', $id, 'Edited from app'); out(['ok' => true, 'id' => $id]);
    }
    $room = (int)($in['room_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM rooms WHERE id=?"); $st->execute([$room]); $rm = $st->fetch();
    if (!$rm) fail('Please select a room.');
    if ($rm['status'] !== 'available') fail('Room ' . $rm['room_number'] . ' is not available.');
    $rate = max(0, (float)($in['agreed_price_per_night'] ?? 0)); if ($rate <= 0) $rate = (float)$rm['price_per_night'];
    $serial = 'G' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $cin = ymd(f($in, 'checkin_date'), date('Y-m-d')); $ctime = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', f($in, 'checkin_time')) ? f($in, 'checkin_time') : date('H:i:s');
    if (!$exp) $exp = date('Y-m-d', strtotime($cin . " +$nights day"));
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO guests(serial_no,full_name,mobile,alternate_mobile,email,gender,nationality,address,city,state,country,id_type,id_number,checkin_date,checkin_time,expected_checkout,adults,children,current_room_id,agreed_price_per_night,room_type,nights,booking_source,booking_source_type,booking_site,purpose,special_request,notes,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$serial, $d['full_name'], $d['mobile'], $d['alternate_mobile'], $d['email'], $d['gender'], $d['nationality'], $d['address'], $d['city'], $d['state'], $d['country'], $d['id_type'], $d['id_number'], $cin, $ctime, $exp, $adults, $children, $room, $rate, $rm['room_type'], $nights, $type, $type, $site, $d['purpose'], $d['special_request'], $d['notes'], $me['id']]);
        $gid = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$room]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); fail('Could not save guest.', 500); }
    log_action($pdo, 'Guest Created', 'guest', $gid, 'Check-in ' . $serial . ' (app)');
    out(['ok' => true, 'id' => $gid, 'serial_no' => $serial]);

case 'payment_add':
    $gid = (int)($in['guest_id'] ?? 0); $amt = (float)($in['amount'] ?? 0);
    if ($amt <= 0) fail('Payment amount must be greater than zero.');
    $st = $pdo->prepare("SELECT id FROM guests WHERE id=?"); $st->execute([$gid]); if (!$st->fetch()) fail('Guest not found.', 404);
    $no = 'PAY' . date('YmdHis') . rand(10, 99);
    $pdo->prepare("INSERT INTO payments(payment_no,guest_id,amount,payment_date,payment_time,method,reference_no,note,received_by) VALUES(?,?,?,?,?,?,?,?,?)")
        ->execute([$no, $gid, $amt, ymd(f($in, 'payment_date'), date('Y-m-d')), date('H:i:s'), f($in, 'method', 'Cash'), f($in, 'reference_no'), f($in, 'note'), $me['id']]);
    log_action($pdo, 'Payment Added', 'guest', $gid, 'Payment ' . $no . ' ' . money($amt)); out(['ok' => true, 'payment_no' => $no]);

case 'payment_delete':
    need_admin(); $pid = (int)($in['payment_id'] ?? 0);
    $st = $pdo->prepare("SELECT guest_id,amount FROM payments WHERE id=?"); $st->execute([$pid]); $p = $st->fetch(); if (!$p) fail('Payment not found.', 404);
    $pdo->prepare("DELETE FROM payments WHERE id=?")->execute([$pid]);
    log_action($pdo, 'Payment Deleted', 'guest', (int)$p['guest_id'], 'Payment ID ' . $pid . ' deleted'); out(['ok' => true]);

case 'payments':
    $rows = $pdo->query("SELECT p.*,g.full_name,g.serial_no,u.name received_by_name FROM payments p JOIN guests g ON g.id=p.guest_id LEFT JOIN users u ON u.id=p.received_by ORDER BY p.id DESC LIMIT 500")->fetchAll();
    $tot = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments")->fetchColumn();
    out(['ok' => true, 'payments' => $rows, 'total' => $tot]);

case 'bill_add':
    $gid = (int)($in['guest_id'] ?? 0); $desc = f($in, 'description'); $amt = (float)($in['amount'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM guests WHERE id=?"); $st->execute([$gid]); $g = $st->fetch(); if (!$g) fail('Guest not found.', 404);
    if ($g['status'] !== 'checked_in' || $desc === '' || $amt <= 0) fail('Bill can only be added to an active guest with a valid amount.');
    $no = 'BILL' . date('YmdHis') . rand(10, 99);
    $pdo->prepare("INSERT INTO guest_bills(bill_no,guest_id,room_id,description,category,amount,bill_date,bill_time,added_by) VALUES(?,?,?,?,?,?,?,?,?)")
        ->execute([$no, $gid, (int)$g['current_room_id'], $desc, f($in, 'category'), $amt, ymd(f($in, 'bill_date'), date('Y-m-d')), date('H:i:s'), $me['id']]);
    log_action($pdo, 'Guest Bill Added', 'guest', $gid, $desc . ' ' . money($amt)); out(['ok' => true]);

case 'bill_delete':
    need_admin(); $bid = (int)($in['bill_id'] ?? 0);
    $st = $pdo->prepare("SELECT guest_id FROM guest_bills WHERE id=?"); $st->execute([$bid]); $b = $st->fetch(); if (!$b) fail('Bill not found.', 404);
    $pdo->prepare("DELETE FROM guest_bills WHERE id=?")->execute([$bid]);
    log_action($pdo, 'Guest Bill Deleted', 'guest', (int)$b['guest_id'], 'Bill ID ' . $bid . ' deleted'); out(['ok' => true]);

case 'bills':
    $rows = $pdo->query("SELECT b.*,g.full_name,g.serial_no,r.room_number,u.name who FROM guest_bills b JOIN guests g ON g.id=b.guest_id LEFT JOIN rooms r ON r.id=b.room_id LEFT JOIN users u ON u.id=b.added_by ORDER BY b.id DESC LIMIT 500")->fetchAll();
    out(['ok' => true, 'bills' => $rows]);

case 'transfer':
    $gid = (int)($in['guest_id'] ?? 0); $new = (int)($in['new_room'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM guests WHERE id=?"); $st->execute([$gid]); $g = $st->fetch(); if (!$g) fail('Guest not found.', 404);
    if ($g['status'] !== 'checked_in') fail('Room transfer is available only for current guests.');
    $old = (int)$g['current_room_id']; if ($new === $old) fail('Guest is already in this room.');
    $st = $pdo->prepare("SELECT status FROM rooms WHERE id=?"); $st->execute([$new]); if ($st->fetchColumn() !== 'available') fail('Selected room is not available.');
    $pdo->prepare("INSERT INTO room_transfers(guest_id,old_room_id,new_room_id,transfer_date,transfer_time,reason,changed_by) VALUES(?,?,?,?,?,?,?)")->execute([$gid, $old ?: null, $new, date('Y-m-d'), date('H:i:s'), f($in, 'reason'), $me['id']]);
    $pdo->prepare("UPDATE guests SET current_room_id=? WHERE id=?")->execute([$new, $gid]);
    if ($old) $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$old]);
    $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$new]);
    log_action($pdo, 'Room Transfer', 'guest', $gid, 'Room transfer completed'); out(['ok' => true]);

case 'extend':
    $gid = (int)($in['guest_id'] ?? 0); $add = max(1, (int)($in['additional_nights'] ?? 1));
    $st = $pdo->prepare("SELECT g.*,r.price_per_night FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id WHERE g.id=?"); $st->execute([$gid]); $g = $st->fetch(); if (!$g) fail('Guest not found.', 404);
    if ($g['status'] !== 'checked_in') fail('Checked-out guests cannot be continued. Create a new check-in instead.');
    $oldN = max(1, (int)$g['nights']); $newN = $oldN + $add; $rate = (float)($g['agreed_price_per_night'] ?: $g['price_per_night']);
    $oldC = $g['expected_checkout'] ?: null; $newC = date('Y-m-d', strtotime(($oldC ?: date('Y-m-d')) . " +$add day"));
    $pdo->prepare("INSERT INTO stay_extensions(guest_id,old_nights,new_nights,added_nights,rate_per_night,old_expected_checkout,new_expected_checkout,reason,extended_by) VALUES(?,?,?,?,?,?,?,?,?)")->execute([$gid, $oldN, $newN, $add, $rate, $oldC, $newC, f($in, 'reason', 'Continue stay'), $me['id']]);
    $pdo->prepare("UPDATE guests SET nights=?,expected_checkout=? WHERE id=?")->execute([$newN, $newC, $gid]);
    log_action($pdo, 'Stay Continued', 'guest', $gid, "Added $add night(s)"); out(['ok' => true]);

case 'checkout':
    $gid = (int)($in['guest_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM guests WHERE id=?"); $st->execute([$gid]); $g = $st->fetch(); if (!$g) fail('Guest not found.', 404);
    if ($g['status'] !== 'checked_in') fail('Guest is already checked out.');
    $fin = guest_financial($pdo, $g);
    if ($fin['pending'] > 0) { log_action($pdo, 'Checkout Blocked', 'guest', $gid, 'Pending ' . money($fin['pending'])); fail('Checkout blocked. Pending payment is ' . money($fin['pending']) . '. Collect the full amount first.'); }
    $pdo->prepare("UPDATE guests SET status='checked_out',actual_checkout=CURDATE() WHERE id=? AND status='checked_in'")->execute([$gid]);
    if ($g['current_room_id']) $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$g['current_room_id']]);
    log_action($pdo, 'Checkout', 'guest', $gid, 'Checked out with zero pending balance'); out(['ok' => true]);

case 'rooms':
    $rows = $pdo->query("SELECT r.*,g.id guest_id,g.full_name,g.mobile guest_mobile,g.expected_checkout FROM rooms r LEFT JOIN guests g ON g.current_room_id=r.id AND g.status='checked_in' ORDER BY r.room_number")->fetchAll();
    out(['ok' => true, 'rooms' => $rows]);

case 'room_save':
    need_admin(); $id = (int)($in['id'] ?? 0); $num = f($in, 'room_number'); if ($num === '') fail('Room number is required.');
    $status = in_array(f($in, 'status', 'available'), ['available', 'occupied', 'reserved', 'cleaning', 'maintenance', 'out_of_service'], true) ? f($in, 'status', 'available') : 'available';
    $dup = $pdo->prepare("SELECT id FROM rooms WHERE room_number=? AND id<>?"); $dup->execute([$num, $id]); if ($dup->fetch()) fail('Room number ' . $num . ' already exists.');
    $data = [$num, f($in, 'floor'), f($in, 'room_type', 'Standard'), max(0, (float)($in['price'] ?? 0)), $status, f($in, 'description')];
    if ($id) $pdo->prepare("UPDATE rooms SET room_number=?,floor=?,room_type=?,price_per_night=?,status=?,description=? WHERE id=?")->execute([...$data, $id]);
    else { $pdo->prepare("INSERT INTO rooms(room_number,floor,room_type,price_per_night,status,description) VALUES(?,?,?,?,?,?)")->execute($data); $id = (int)$pdo->lastInsertId(); }
    log_action($pdo, 'Room Saved', 'room', $id, 'Room ' . $num); out(['ok' => true, 'id' => $id]);

case 'room_delete':
    need_admin(); $id = (int)($in['id'] ?? 0);
    $st = $pdo->prepare("DELETE FROM rooms WHERE id=? AND status='available'"); $st->execute([$id]);
    if (!$st->rowCount()) fail('Only an available room can be deleted.');
    log_action($pdo, 'Room Deleted', 'room', $id, ''); out(['ok' => true]);

case 'agents':
    need_admin(); out(['ok' => true, 'agents' => $pdo->query("SELECT id,name,username,email,mobile,status,last_login FROM users WHERE role='agent' ORDER BY id DESC")->fetchAll()]);

case 'agent_save':
    need_admin(); $id = (int)($in['id'] ?? 0); $name = f($in, 'name'); $un = f($in, 'username'); $pw = (string)($in['password'] ?? '');
    if ($name === '' || $un === '') fail('Name and username are required.');
    if (!$id && strlen($pw) < 6) fail('Password must be at least 6 characters.');
    $dup = $pdo->prepare("SELECT id FROM users WHERE username=? AND id<>?"); $dup->execute([$un, $id]); if ($dup->fetch()) fail('Username already taken.');
    $status = (int)($in['status'] ?? 1) ? 1 : 0;
    if ($id) {
        $pdo->prepare("UPDATE users SET name=?,username=?,email=?,mobile=?,status=? WHERE id=? AND role='agent'")->execute([$name, $un, f($in, 'email'), f($in, 'mobile'), $status, $id]);
        if ($pw !== '') $pdo->prepare("UPDATE users SET password=? WHERE id=? AND role='agent'")->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
    } else {
        $pdo->prepare("INSERT INTO users(name,username,password,email,mobile,role,status) VALUES(?,?,?,?,?,'agent',?)")->execute([$name, $un, password_hash($pw, PASSWORD_DEFAULT), f($in, 'email'), f($in, 'mobile'), $status]);
        $id = (int)$pdo->lastInsertId();
    }
    log_action($pdo, 'Agent Saved', 'user', $id, $un); out(['ok' => true, 'id' => $id]);

case 'agent_delete':
    need_admin(); $id = (int)($in['id'] ?? 0);
    $pdo->prepare("DELETE FROM users WHERE id=? AND role='agent'")->execute([$id]); $pdo->prepare("DELETE FROM api_tokens WHERE user_id=?")->execute([$id]);
    log_action($pdo, 'Agent Deleted', 'user', $id, ''); out(['ok' => true]);

case 'expenses':
    $from = ymd(f($in, 'from'), date('Y-m-01')); $to = ymd(f($in, 'to'), date('Y-m-d'));
    $st = $pdo->prepare("SELECT e.*,u.name added_by_name FROM expenses e LEFT JOIN users u ON u.id=e.added_by WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC");
    $st->execute([$from, $to]); $rows = $st->fetchAll();
    out(['ok' => true, 'expenses' => $rows, 'total' => array_sum(array_map(fn($x) => (float)$x['amount'], $rows)), 'from' => $from, 'to' => $to]);

case 'expense_save':
    $id = (int)($in['id'] ?? 0); $title = f($in, 'title'); $amt = (float)($in['amount'] ?? 0);
    if ($title === '' || $amt <= 0) fail('Title and a valid amount are required.');
    $m = in_array(f($in, 'payment_method', 'Cash'), ['Cash', 'UPI', 'Card', 'Bank Transfer', 'Other'], true) ? f($in, 'payment_method', 'Cash') : 'Cash';
    if ($id) {
        $pdo->prepare("UPDATE expenses SET expense_date=?,title=?,category=?,amount=?,payment_method=?,reference_no=?,note=? WHERE id=?")->execute([ymd(f($in, 'expense_date'), date('Y-m-d')), $title, f($in, 'category'), $amt, $m, f($in, 'reference_no'), f($in, 'note'), $id]);
    } else {
        $no = 'EXP' . date('YmdHis') . rand(10, 99);
        $pdo->prepare("INSERT INTO expenses(expense_no,expense_date,expense_time,title,category,amount,payment_method,reference_no,note,added_by) VALUES(?,?,?,?,?,?,?,?,?,?)")->execute([$no, ymd(f($in, 'expense_date'), date('Y-m-d')), date('H:i:s'), $title, f($in, 'category'), $amt, $m, f($in, 'reference_no'), f($in, 'note'), $me['id']]);
        $id = (int)$pdo->lastInsertId();
    }
    log_action($pdo, 'Expense Saved', 'expense', $id, $title . ' ' . money($amt)); out(['ok' => true, 'id' => $id]);

case 'expense_delete':
    need_admin(); $id = (int)($in['id'] ?? 0);
    $pdo->prepare("DELETE FROM expenses WHERE id=?")->execute([$id]); log_action($pdo, 'Expense Deleted', 'expense', $id, ''); out(['ok' => true]);

case 'reports':
    need_admin(); $from = ymd(f($in, 'from'), date('Y-m-01')); $to = ymd(f($in, 'to'), date('Y-m-d'));
    $n = function (string $sql) use ($pdo, $from, $to) { $s = $pdo->prepare($sql); $s->execute([$from, $to]); return $s->fetchColumn(); };
    $sum = ['checkins' => (int)$n("SELECT COUNT(*) FROM guests WHERE checkin_date BETWEEN ? AND ?"),
        'checkouts' => (int)$n("SELECT COUNT(*) FROM guests WHERE status='checked_out' AND actual_checkout BETWEEN ? AND ?"),
        'collection' => (float)$n("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date BETWEEN ? AND ?"),
        'expenses' => (float)$n("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?")];
    $sum['net'] = $sum['collection'] - $sum['expenses'];
    $sum['pending_now'] = (float)$pdo->query("SELECT COALESCE(SUM(" . pending_sql_expr('g') . "),0) FROM guests g WHERE g.status='checked_in'")->fetchColumn();
    $st = $pdo->prepare($guestSql . " WHERE g.checkin_date BETWEEN ? AND ? ORDER BY g.checkin_date DESC,g.checkin_time DESC"); $st->execute([$from, $to]);
    out(['ok' => true, 'from' => $from, 'to' => $to, 'summary' => $sum, 'guests' => array_map(fn($g) => guest_row($pdo, $g), $st->fetchAll())]);

case 'activity':
    need_admin(); out(['ok' => true, 'logs' => $pdo->query("SELECT l.*,u.name who FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 300")->fetchAll()]);

case 'settings':
    $s = []; foreach ($pdo->query("SELECT * FROM settings") as $x) $s[$x['key']] = $x['value']; out(['ok' => true, 'settings' => $s]);

case 'settings_save':
    need_admin();
    foreach (['hotel_name', 'hotel_address', 'hotel_phone', 'hotel_email', 'currency', 'checkin_time', 'checkout_time', 'receipt_prefix'] as $k) {
        if (array_key_exists($k, $in)) $pdo->prepare("INSERT INTO settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)")->execute([$k, f($in, $k)]);
    }
    log_action($pdo, 'Settings Updated', 'settings', null, 'Via app'); out(['ok' => true]);

case 'export': // real .xlsx download: what = guests|payments|expenses|bills|report
    $what = f($in, 'what', 'guests'); $from = ymd(f($in, 'from'), '2000-01-01'); $to = ymd(f($in, 'to'), date('Y-m-d'));
    if ($what === 'guests' || $what === 'report') {
        $st = $pdo->prepare($guestSql . " WHERE g.checkin_date BETWEEN ? AND ? ORDER BY g.checkin_date DESC"); $st->execute([$from, $to]);
        $head = ['Serial', 'Guest', 'Mobile', 'Room', 'Check-in', 'Expected Out', 'Actual Out', 'Nights', 'Rate/Night', 'Extra Bills', 'Total', 'Paid', 'Pending', 'Status', 'Agent'];
        $data = []; foreach ($st->fetchAll() as $g) { $g = guest_row($pdo, $g); $data[] = [$g['serial_no'], $g['full_name'], $g['mobile'], $g['room_number'], $g['checkin_date'] . ' ' . $g['checkin_time'], $g['expected_checkout'], $g['actual_checkout'], (int)$g['nights'], $g['rate'], $g['extra_bills'], $g['total'], $g['paid'], $g['pending'], $g['status'], $g['agent']]; }
    } elseif ($what === 'payments') {
        $st = $pdo->prepare("SELECT p.*,g.full_name,g.serial_no,u.name rb FROM payments p JOIN guests g ON g.id=p.guest_id LEFT JOIN users u ON u.id=p.received_by WHERE p.payment_date BETWEEN ? AND ? ORDER BY p.id DESC"); $st->execute([$from, $to]);
        $head = ['Payment No', 'Guest', 'Serial', 'Date', 'Time', 'Amount', 'Method', 'Reference', 'Received By']; $data = [];
        foreach ($st->fetchAll() as $p) $data[] = [$p['payment_no'], $p['full_name'], $p['serial_no'], $p['payment_date'], $p['payment_time'], (float)$p['amount'], $p['method'], $p['reference_no'], $p['rb']];
    } elseif ($what === 'expenses') {
        $st = $pdo->prepare("SELECT e.*,u.name ab FROM expenses e LEFT JOIN users u ON u.id=e.added_by WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC"); $st->execute([$from, $to]);
        $head = ['Expense No', 'Date', 'Title', 'Category', 'Amount', 'Method', 'Reference', 'Note', 'Added By']; $data = [];
        foreach ($st->fetchAll() as $x) $data[] = [$x['expense_no'], $x['expense_date'], $x['title'], $x['category'], (float)$x['amount'], $x['payment_method'], $x['reference_no'], $x['note'], $x['ab']];
    } elseif ($what === 'bills') {
        $st = $pdo->prepare("SELECT b.*,g.full_name,r.room_number FROM guest_bills b JOIN guests g ON g.id=b.guest_id LEFT JOIN rooms r ON r.id=b.room_id WHERE b.bill_date BETWEEN ? AND ? ORDER BY b.id DESC"); $st->execute([$from, $to]);
        $head = ['Bill No', 'Guest', 'Room', 'Date', 'Description', 'Category', 'Amount']; $data = [];
        foreach ($st->fetchAll() as $b) $data[] = [$b['bill_no'], $b['full_name'], $b['room_number'], $b['bill_date'], $b['description'], $b['category'], (float)$b['amount']];
    } else fail('Unknown export.');
    $file = xlsx_build(setting_value('hotel_name', 'H8 Hotel') . ' - ' . ucfirst($what), $head, $data);
    log_action($pdo, 'Export', 'export', null, $what . ' ' . $from . ' to ' . $to);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="h8_' . $what . '_' . date('Ymd') . '.xlsx"');
    header('Content-Length: ' . strlen($file)); echo $file; exit;

default: fail('Unknown request.', 404);
}
