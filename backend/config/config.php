<?php
declare(strict_types=1);

session_start();

define('BASE_PATH', dirname(__DIR__));
define('APP_NAME', 'H8 Hotel Management');

// Public URL prefix, works whether CRM is installed at domain root or in a subfolder.
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$appRoot = realpath(BASE_PATH);
$baseUrl = '/';
if ($docRoot && $appRoot && str_starts_with(str_replace('\\','/',$appRoot), str_replace('\\','/',$docRoot))) {
    $relative = str_replace('\\','/', substr(str_replace('\\','/',$appRoot), strlen(str_replace('\\','/',$docRoot))));
    $relative = trim($relative, '/');
    $baseUrl = $relative === '' ? '/' : '/'.$relative.'/';
}
define('BASE_URL', $baseUrl);

function url(string $path = ''): string {
    return BASE_URL . ltrim($path, '/');
}

/*
 * Database credentials are written by install.php to config/database.php.
 * Environment variables are supported as a fallback for advanced hosting.
 */
$dbConfigFile = __DIR__ . '/database.php';
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbName = getenv('DB_NAME') ?: '';
$dbUser = getenv('DB_USER') ?: '';
$dbPass = getenv('DB_PASS') ?: '';

if (is_file($dbConfigFile)) {
    $saved = require $dbConfigFile;
    if (is_array($saved)) {
        $dbHost = (string)($saved['host'] ?? $dbHost);
        $dbName = (string)($saved['name'] ?? $dbName);
        $dbUser = (string)($saved['user'] ?? $dbUser);
        $dbPass = (string)($saved['pass'] ?? $dbPass);
    }
}

$pdo = null;
$dbError = null;

if ($dbName !== '' && $dbUser !== '') {
    try {
        $pdo = new PDO(
            "mysql:host=" . $dbHost . ";dbname=" . $dbName . ";charset=utf8mb4",
            $dbUser,
            $dbPass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

/* Never expose database credentials. Give a useful setup message instead. */
/* Lightweight schema migration for existing installations. New CRM fields are added automatically. */
if ($pdo) {
    try {
        $cols = [];
        $rs = $pdo->query("SHOW COLUMNS FROM guests");
        foreach ($rs as $row) { $cols[$row['Field']] = true; }
        $migrations = [
            'stay_extensions' => "CREATE TABLE IF NOT EXISTS stay_extensions(id INT AUTO_INCREMENT PRIMARY KEY,guest_id INT NOT NULL,old_nights INT NOT NULL,new_nights INT NOT NULL,added_nights INT NOT NULL,rate_per_night DECIMAL(12,2) NOT NULL DEFAULT 0,old_expected_checkout DATE NULL,new_expected_checkout DATE NULL,reason VARCHAR(255),extended_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX(guest_id),INDEX(created_at)) ENGINE=InnoDB",
            'guest_bills' => "CREATE TABLE IF NOT EXISTS guest_bills(id INT AUTO_INCREMENT PRIMARY KEY,bill_no VARCHAR(50) UNIQUE NOT NULL,guest_id INT NOT NULL,room_id INT NULL,description VARCHAR(255) NOT NULL,category VARCHAR(80) NULL,amount DECIMAL(12,2) NOT NULL DEFAULT 0,bill_date DATE NOT NULL,bill_time TIME NOT NULL,added_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(guest_id),INDEX(room_id),INDEX(bill_date)) ENGINE=InnoDB",
            'expenses' => "CREATE TABLE IF NOT EXISTS expenses(id INT AUTO_INCREMENT PRIMARY KEY,expense_no VARCHAR(50) UNIQUE NOT NULL,expense_date DATE NOT NULL,expense_time TIME NOT NULL,title VARCHAR(180) NOT NULL,category VARCHAR(80) NULL,amount DECIMAL(12,2) NOT NULL DEFAULT 0,payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash',reference_no VARCHAR(120) NULL,note TEXT NULL,added_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(expense_date),INDEX(category),INDEX(payment_method)) ENGINE=InnoDB",
            'agreed_price_per_night' => "ALTER TABLE guests ADD COLUMN agreed_price_per_night DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER current_room_id",
            'booking_source_type' => "ALTER TABLE guests ADD COLUMN booking_source_type ENUM('direct','online') NOT NULL DEFAULT 'direct' AFTER booking_source",
            'booking_site' => "ALTER TABLE guests ADD COLUMN booking_site VARCHAR(160) NULL AFTER booking_source_type",
        ];
        foreach ($migrations as $col => $sql) {
            if ($col === 'stay_extensions') { $pdo->exec($sql); continue; }
            if (!isset($cols[$col])) { $pdo->exec($sql); }
        }
        /* Existing guests retain their room's master price as their initial agreed rate. */
        if (!isset($cols['agreed_price_per_night'])) {
            $pdo->exec("UPDATE guests g LEFT JOIN rooms r ON r.id=g.current_room_id SET g.agreed_price_per_night=COALESCE(r.price_per_night,0) WHERE g.agreed_price_per_night=0");
        }
    } catch (Throwable $migrationError) {
        /* Do not expose migration details; installer can be used to repair schema if DB permissions are restricted. */
    }
}

if (!$pdo && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
    $configured = is_file($dbConfigFile);
    $message = $configured
        ? 'Database connection failed. Please check config/database.php or run install.php again.'
        : 'Database is not configured. Please run install.php.';
    http_response_code(503);
    die($message);
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header("Location: $url"); exit; }
function is_logged_in(): bool { return isset($_SESSION['user']); }
function is_admin(): bool { return isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'; }
function require_login(): void { if (!is_logged_in()) redirect(url('login.php')); }
function require_admin(): void { if (!is_admin()) redirect(url('login.php')); }
function current_user_id(): int { return (int)($_SESSION['user']['id'] ?? 0); }
function current_user_name(): string { return (string)($_SESSION['user']['name'] ?? ''); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(24)); return $_SESSION['csrf']; }
function check_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) die('Invalid CSRF token.'); }
function log_action(PDO $pdo, string $action, string $entity, ?int $entityId=null, string $details=''): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $st=$pdo->prepare("INSERT INTO activity_logs(user_id,action,entity,entity_id,details,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())");
    $st->execute([current_user_id(),$action,$entity,$entityId,$details,$ip]);
}
function setting_value(string $key, string $default=''): string {
    global $pdo;
    static $cache = [];
    if (array_key_exists($key, $cache)) return (string)$cache[$key];
    if (!$pdo) return $default;
    try {
        $st=$pdo->prepare("SELECT `value` FROM settings WHERE `key`=? LIMIT 1");
        $st->execute([$key]);
        $v=$st->fetchColumn();
        $cache[$key]=($v===false || $v===null) ? $default : (string)$v;
    } catch(Throwable $e) { $cache[$key]=$default; }
    return (string)$cache[$key];
}
function current_theme(): string {
    $allowed=['executive','midnight','ocean','emerald','royal'];
    $theme=setting_value('theme','executive');
    return in_array($theme,$allowed,true) ? $theme : 'executive';
}
function money($n): string { return '₹'.number_format((float)$n,2); }
