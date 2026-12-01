<?php
declare(strict_types=1);
require '../config/config.php';
require_login();
header('Content-Type: application/json; charset=utf-8');

$mobile=trim((string)($_GET['mobile']??''));
if($mobile===''){echo json_encode(['found'=>false]);exit;}

$st=$pdo->prepare("SELECT g.*, r.room_number FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id WHERE g.mobile=? ORDER BY g.id DESC LIMIT 1");
$st->execute([$mobile]);
$g=$st->fetch();
if(!$g){
    // Also support numbers entered with spaces, dashes or a leading +91 by comparing digits.
    $digits=preg_replace('/\\D+/','',$mobile);
    if($digits!==''){
        $st=$pdo->prepare("SELECT g.*, r.room_number FROM guests g LEFT JOIN rooms r ON r.id=g.current_room_id WHERE REPLACE(REPLACE(REPLACE(REPLACE(g.mobile,' ',''),'-',''),'+',''),'(', '') LIKE ? ORDER BY g.id DESC LIMIT 1");
        $st->execute(['%'.$digits.'%']);
        $g=$st->fetch();
    }
}
if(!$g){echo json_encode(['found'=>false]);exit;}

$ps=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE guest_id=?");
$ps->execute([(int)$g['id']]);
$paid=(float)$ps->fetchColumn();
$due=max(0,(float)$g['agreed_price_per_night']*max(1,(int)$g['nights']));
$pending=max(0,$due-$paid);

$guest=[];
foreach(['id','serial_no','full_name','mobile','alternate_mobile','email','gender','nationality','id_type','id_number','address','city','state','country','purpose','special_request','notes','checkin_date','checkin_time','expected_checkout','status','nights','agreed_price_per_night','booking_source_type','booking_site'] as $k){$guest[$k]=$g[$k]??null;}
$guest['room_number']=$g['room_number']??null;

echo json_encode(['found'=>true,'guest'=>$guest,'pending'=>$pending,'pending_formatted'=>'₹'.number_format($pending,2)],JSON_UNESCAPED_UNICODE);
