<?php
declare(strict_types=1);

/* Installer intentionally does not depend on the application's DB connection. */
require __DIR__.'/config/config.php';

$message='';
$messageType='info';
$success=false;

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $host=trim($_POST['db_host']??'localhost');
    $name=trim($_POST['db_name']??'hotel_crm');
    $user=trim($_POST['db_user']??'');
    $pass=(string)($_POST['db_pass']??'');
    $an=trim($_POST['admin_name']??'Administrator');
    $au=trim($_POST['admin_user']??'admin');
    $ap=(string)($_POST['admin_pass']??'');
    $ae=trim($_POST['admin_email']??'');

    if ($name==='' || $user==='' || $an==='' || $au==='' || $ap==='') {
        $message='Please fill all required fields.';
        $messageType='danger';
    } else {
        try {
            /* First try the database directly. This works on most shared hosting accounts. */
            try {
                $pdo2=new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4",$user,$pass,[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                ]);
            } catch (Throwable $firstError) {
                /* If the database does not exist and the MySQL user is allowed to create it, create it. */
                $serverPdo=new PDO("mysql:host={$host};charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
                $safeName=str_replace('`','',$name);
                $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo2=new PDO("mysql:host={$host};dbname={$safeName};charset=utf8mb4",$user,$pass,[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                ]);
            }

            $sql=[
            "CREATE TABLE IF NOT EXISTS users(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,username VARCHAR(80) UNIQUE NOT NULL,password VARCHAR(255) NOT NULL,email VARCHAR(160),mobile VARCHAR(40),role ENUM('admin','agent') NOT NULL DEFAULT 'agent',status TINYINT(1) DEFAULT 1,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,last_login DATETIME NULL) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS rooms(id INT AUTO_INCREMENT PRIMARY KEY,room_number VARCHAR(30) UNIQUE NOT NULL,floor VARCHAR(30),room_type VARCHAR(80),price_per_night DECIMAL(12,2) DEFAULT 0,status ENUM('available','occupied','reserved','cleaning','maintenance','out_of_service') DEFAULT 'available',description TEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS guests(id INT AUTO_INCREMENT PRIMARY KEY,serial_no VARCHAR(40) UNIQUE NOT NULL,full_name VARCHAR(160) NOT NULL,mobile VARCHAR(40) NOT NULL,alternate_mobile VARCHAR(40),email VARCHAR(160),gender VARCHAR(30),dob DATE NULL,nationality VARCHAR(80),address TEXT,city VARCHAR(80),state VARCHAR(80),country VARCHAR(80),id_type VARCHAR(60),id_number VARCHAR(100),id_file VARCHAR(255),checkin_date DATE NOT NULL,checkin_time TIME NOT NULL,expected_checkout DATE NULL,actual_checkout DATE NULL,adults INT DEFAULT 1,children INT DEFAULT 0,current_room_id INT NULL,agreed_price_per_night DECIMAL(12,2) NOT NULL DEFAULT 0,room_type VARCHAR(80),nights INT DEFAULT 1,booking_source VARCHAR(80),booking_source_type ENUM('direct','online') NOT NULL DEFAULT 'direct',booking_site VARCHAR(160) NULL,purpose VARCHAR(160),special_request TEXT,notes TEXT,status ENUM('checked_in','checked_out') DEFAULT 'checked_in',created_by INT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(mobile),INDEX(checkin_date),INDEX(status)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS room_transfers(id INT AUTO_INCREMENT PRIMARY KEY,guest_id INT NOT NULL,old_room_id INT NULL,new_room_id INT NOT NULL,transfer_date DATE NOT NULL,transfer_time TIME NOT NULL,reason VARCHAR(255),changed_by INT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX(guest_id)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS payments(id INT AUTO_INCREMENT PRIMARY KEY,payment_no VARCHAR(40) UNIQUE NOT NULL,guest_id INT NOT NULL,amount DECIMAL(12,2) NOT NULL,payment_date DATE NOT NULL,payment_time TIME NOT NULL,method VARCHAR(40),reference_no VARCHAR(120),note TEXT,received_by INT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX(guest_id),INDEX(payment_date)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS stay_extensions(id INT AUTO_INCREMENT PRIMARY KEY,guest_id INT NOT NULL,old_nights INT NOT NULL,new_nights INT NOT NULL,added_nights INT NOT NULL,rate_per_night DECIMAL(12,2) NOT NULL DEFAULT 0,old_expected_checkout DATE NULL,new_expected_checkout DATE NULL,reason VARCHAR(255),extended_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX(guest_id),INDEX(created_at)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS guest_bills(id INT AUTO_INCREMENT PRIMARY KEY,bill_no VARCHAR(50) UNIQUE NOT NULL,guest_id INT NOT NULL,room_id INT NULL,description VARCHAR(255) NOT NULL,category VARCHAR(80) NULL,amount DECIMAL(12,2) NOT NULL DEFAULT 0,bill_date DATE NOT NULL,bill_time TIME NOT NULL,added_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(guest_id),INDEX(room_id),INDEX(bill_date)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS expenses(id INT AUTO_INCREMENT PRIMARY KEY,expense_no VARCHAR(50) UNIQUE NOT NULL,expense_date DATE NOT NULL,expense_time TIME NOT NULL,title VARCHAR(180) NOT NULL,category VARCHAR(80) NULL,amount DECIMAL(12,2) NOT NULL DEFAULT 0,payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash',reference_no VARCHAR(120) NULL,note TEXT NULL,added_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(expense_date),INDEX(category),INDEX(payment_method)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS activity_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,action VARCHAR(80),entity VARCHAR(80),entity_id INT NULL,details TEXT,ip_address VARCHAR(60),created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX(user_id),INDEX(created_at)) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS settings(`key` VARCHAR(80) PRIMARY KEY,`value` TEXT) ENGINE=InnoDB"
            ];
            foreach($sql as $q){$pdo2->exec($q);}
            /* Upgrade databases created by an older CRM version without deleting existing data. */
            $guestCols=[]; foreach($pdo2->query("SHOW COLUMNS FROM guests") as $row){$guestCols[$row['Field']]=true;}
            if(!isset($guestCols['agreed_price_per_night'])){
                $pdo2->exec("ALTER TABLE guests ADD COLUMN agreed_price_per_night DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER current_room_id");
                $pdo2->exec("UPDATE guests g LEFT JOIN rooms r ON r.id=g.current_room_id SET g.agreed_price_per_night=COALESCE(r.price_per_night,0) WHERE g.agreed_price_per_night=0");
            }
            if(!isset($guestCols['booking_source_type'])){ $pdo2->exec("ALTER TABLE guests ADD COLUMN booking_source_type ENUM('direct','online') NOT NULL DEFAULT 'direct' AFTER booking_source"); }
            if(!isset($guestCols['booking_site'])){ $pdo2->exec("ALTER TABLE guests ADD COLUMN booking_site VARCHAR(160) NULL AFTER booking_source_type"); }

            $st=$pdo2->prepare("SELECT id FROM users WHERE username=?");
            $st->execute([$au]);
            if(!$st->fetch()){
                $st=$pdo2->prepare("INSERT INTO users(name,username,password,email,role,status) VALUES(?,?,?,?, 'admin',1)");
                $st->execute([$an,$au,password_hash($ap,PASSWORD_DEFAULT),$ae]);
            } else {
                /* If the admin username already exists, update its password/details so reinstall can recover access. */
                $st=$pdo2->prepare("UPDATE users SET name=?,password=?,email=?,role='admin',status=1 WHERE username=?");
                $st->execute([$an,password_hash($ap,PASSWORD_DEFAULT),$ae,$au]);
            }

            $defaults=['hotel_name'=>'H8 Hotel','hotel_address'=>'','hotel_phone'=>'','hotel_email'=>'','currency'=>'INR','checkin_time'=>'14:00','checkout_time'=>'11:00','receipt_prefix'=>'REC','theme'=>'executive'];
            foreach($defaults as $k=>$v){$st=$pdo2->prepare("INSERT IGNORE INTO settings(`key`,`value`) VALUES(?,?)");$st->execute([$k,$v]);}

            /* Persist the credentials used by this installation. */
            $configFile=__DIR__.'/config/database.php';
            $configCode="<?php\nreturn ".var_export(['host'=>$host,'name'=>$name,'user'=>$user,'pass'=>$pass],true).";\n";
            if (@file_put_contents($configFile,$configCode,LOCK_EX)===false){
                throw new RuntimeException('Could not write config/database.php. Please make the config folder writable (755) and run install.php again.');
            }
            @chmod($configFile,0600);
            @file_put_contents(__DIR__.'/installed.lock',date('c'),LOCK_EX);

            $success=true;
            $message='Installation completed successfully. Database credentials have been saved. You can now open the CRM login.';
            $messageType='success';
        } catch(Throwable $e){
            $message='Installation failed: '.$e->getMessage();
            $messageType='danger';
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install H8 Hotel</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f4f6fb}.card{max-width:760px;margin:40px auto;border:0;box-shadow:0 10px 35px #0001}
</style>
</head>
<body>
<div class="card p-4">
<h2>H8 Hotel Management Installer</h2>
<p class="text-muted">Configure MySQL and create the first administrator.</p>
<?php if($message): ?>
<div class="alert alert-<?=e($messageType)?>"><?=e($message)?></div>
<?php endif; ?>
<?php if($success): ?>
<div class="d-grid gap-2 mb-4"><a class="btn btn-success btn-lg" href="<?=e(url('login.php'))?>">Open CRM Login</a></div>
<?php endif; ?>
<form method="post">
<h5>Database</h5>
<div class="row g-3">
<div class="col-md-6"><label>DB Host</label><input class="form-control" name="db_host" value="<?=e($_POST['db_host'] ?? 'localhost')?>"></div>
<div class="col-md-6"><label>DB Name</label><input class="form-control" name="db_name" value="<?=e($_POST['db_name'] ?? 'hotel_crm')?>"></div>
<div class="col-md-6"><label>DB Username</label><input class="form-control" name="db_user" value="<?=e($_POST['db_user'] ?? '')?>" required></div>
<div class="col-md-6"><label>DB Password</label><input class="form-control" type="password" name="db_pass"></div>
</div>
<hr>
<h5>Admin</h5>
<div class="row g-3">
<div class="col-md-6"><label>Name</label><input class="form-control" name="admin_name" value="<?=e($_POST['admin_name'] ?? 'Administrator')?>" required></div>
<div class="col-md-6"><label>Email</label><input class="form-control" name="admin_email" type="email" value="<?=e($_POST['admin_email'] ?? '')?>"></div>
<div class="col-md-6"><label>Username</label><input class="form-control" name="admin_user" value="<?=e($_POST['admin_user'] ?? 'admin')?>" required></div>
<div class="col-md-6"><label>Password</label><input class="form-control" type="password" name="admin_pass" required></div>
</div>
<button class="btn btn-primary mt-4 w-100">Install / Repair CRM</button>
</form>
</div>
</body>
</html>
