<?php
function guest_financial(PDO $pdo, array $g): array {
    $rate=(float)($g['agreed_price_per_night'] ?? $g['price_per_night'] ?? 0);
    $nights=max(1,(int)($g['nights'] ?? 1));
    $roomTotal=$rate*$nights;
    $st=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM guest_bills WHERE guest_id=?');
    $st->execute([(int)$g['id']]);
    $extraBills=(float)$st->fetchColumn();
    $total=$roomTotal+$extraBills;
    $st=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE guest_id=?');
    $st->execute([(int)$g['id']]);
    $paid=(float)$st->fetchColumn();
    return ['rate'=>$rate,'nights'=>$nights,'room_total'=>$roomTotal,'extra_bills'=>$extraBills,'total'=>$total,'paid'=>$paid,'pending'=>max(0,$total-$paid),'balance'=>max(0,$total-$paid)];
}
function pending_sql_expr(string $guestAlias='g'): string {
    return "GREATEST(0,(COALESCE(NULLIF({$guestAlias}.agreed_price_per_night,0),0)*GREATEST({$guestAlias}.nights,1))+COALESCE((SELECT SUM(b.amount) FROM guest_bills b WHERE b.guest_id={$guestAlias}.id),0)-COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.guest_id={$guestAlias}.id),0))";
}
function guest_bill_total(PDO $pdo,int $guestId): float {
    $st=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM guest_bills WHERE guest_id=?');
    $st->execute([$guestId]);
    return (float)$st->fetchColumn();
}
function today_expense_total(PDO $pdo): float {
    return (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date=CURDATE()")->fetchColumn();
}
function month_expense_total(PDO $pdo): float {
    return (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date>=DATE_FORMAT(CURDATE(),'%Y-%m-01') AND expense_date<LAST_DAY(CURDATE())+INTERVAL 1 DAY")->fetchColumn();
}
