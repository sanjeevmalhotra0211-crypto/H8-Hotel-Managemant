<?php
require '../config/config.php'; require_login(); $title='New Check-in';
if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();
$serial='G'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
$fields=['full_name','mobile','alternate_mobile','email','gender','nationality','address','city','state','country','id_type','id_number','checkin_date','checkin_time','expected_checkout','adults','children','nights','booking_source_type','booking_site','purpose','special_request','notes'];
$data=[];foreach($fields as $f)$data[$f]=trim($_POST[$f]??'');
$room=(int)$_POST['room_id'];
$rate=max(0,(float)($_POST['agreed_price_per_night']??0));
$sourceType=($_POST['booking_source_type']??'direct')==='online'?'online':'direct';
$site=$sourceType==='online'?trim($_POST['booking_site']??''):null;
if($rate<=0){$rs=$pdo->prepare("SELECT price_per_night FROM rooms WHERE id=?");$rs->execute([$room]);$rate=(float)$rs->fetchColumn();}
$st=$pdo->prepare("INSERT INTO guests(serial_no,full_name,mobile,alternate_mobile,email,gender,nationality,address,city,state,country,id_type,id_number,checkin_date,checkin_time,expected_checkout,adults,children,current_room_id,agreed_price_per_night,nights,booking_source,booking_source_type,booking_site,purpose,special_request,notes,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
$st->execute([$serial,$data['full_name'],$data['mobile'],$data['alternate_mobile'],$data['email'],$data['gender'],$data['nationality'],$data['address'],$data['city'],$data['state'],$data['country'],$data['id_type'],$data['id_number'],$data['checkin_date'],$data['checkin_time'],$data['expected_checkout']?:null,(int)$data['adults']?:1,(int)$data['children'], $room,$rate,(int)$data['nights']?:1,$sourceType,$sourceType,$sourceType==='online'?$site:null,$data['purpose'],$data['special_request'],$data['notes'],current_user_id()]);
$id=(int)$pdo->lastInsertId(); $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$room]); log_action($pdo,'Guest Created','guest',$id,'Check-in '.$serial); redirect('guest_view.php?id='.$id);}
$rooms=$pdo->query("SELECT * FROM rooms WHERE status='available' ORDER BY room_number")->fetchAll(); include BASE_PATH.'/includes/header.php'; ?>
<h3>New Guest Check-in</h3><p class="text-muted">Create a complete guest record. All changes are audited.</p>
<?php include BASE_PATH.'/includes/guest_form.php'; include BASE_PATH.'/includes/footer.php';