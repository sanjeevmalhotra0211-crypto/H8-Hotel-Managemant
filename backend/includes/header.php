<?php
require_once BASE_PATH.'/config/config.php';
$title=$title??APP_NAME;
$hotelName=setting_value('hotel_name','H8 Hotel');
$theme=current_theme();
$rolePrefix=is_admin()?'admin':'agent';
?>
<!doctype html>
<html lang="en" data-theme="<?=e($theme)?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#111827">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?=e($hotelName)?>">
<link rel="icon" href="<?=e(url('assets/h8-logo-192.png'))?>">
<link rel="manifest" href="<?=e(url('manifest.json'))?>">
<title><?=e($title)?> - <?=e($hotelName)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?=e(url('assets/style.css?v=8'))?>" rel="stylesheet">
</head>
<body class="theme-<?=e($theme)?>">
<div class="app-shell">
<aside class="sidebar">
  <div class="brand"><span class="brand-mark" style="background:none;padding:0"><img src="<?=e(url('assets/h8-logo-192.png'))?>" alt="H8" width="40" height="40" style="border-radius:11px"></span><span><b><?=e($hotelName)?></b><small>Hotel Management</small></span></div>
  <div class="sidebar-caption">WORKSPACE</div>
  <nav>
    <a href="<?=e(url($rolePrefix.'/index.php'))?>"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="<?=e(url($rolePrefix.'/guests.php'))?>"><i class="bi bi-people-fill"></i><span>Guests</span></a>
    <a href="<?=e(url($rolePrefix.'/rooms.php'))?>"><i class="bi bi-door-open-fill"></i><span>Rooms</span></a>
    <a href="<?=e(url($rolePrefix.'/payments.php'))?>"><i class="bi bi-wallet2"></i><span>Payments</span></a>
    <a href="<?=e(url($rolePrefix.'/bills.php'))?>"><i class="bi bi-receipt-cutoff"></i><span>Bills</span></a>
    <a href="<?=e(url($rolePrefix.'/expenses.php'))?>"><i class="bi bi-cash-stack"></i><span>Expenses</span></a>
    <?php if(is_admin()): ?>
      <div class="sidebar-caption mt-3">ADMINISTRATION</div>
      <a href="<?=e(url('admin/agents.php'))?>"><i class="bi bi-person-badge-fill"></i><span>Agents</span></a>
      <a href="<?=e(url('admin/activity.php'))?>"><i class="bi bi-clock-history"></i><span>Activity Logs</span></a>
      <a href="<?=e(url('admin/reports.php'))?>"><i class="bi bi-bar-chart-fill"></i><span>Reports</span></a>
      <a href="<?=e(url('admin/settings.php'))?>"><i class="bi bi-sliders2"></i><span>Settings</span></a>
    <?php endif; ?>
  </nav>
  <div class="side-account"><div class="account-avatar"><?=e(strtoupper(substr(current_user_name(),0,1)))?></div><div class="account-copy"><strong><?=e(current_user_name())?></strong><small><?=e(ucfirst($_SESSION['user']['role']??'User'))?></small></div><a href="<?=e(url('logout.php'))?>" title="Logout"><i class="bi bi-box-arrow-right"></i></a></div>
</aside>
<main class="main">
<header class="topbar">
  <div class="topbar-left"><button class="mobile-menu btn" onclick="document.querySelector('.sidebar').classList.toggle('show')" aria-label="Menu"><i class="bi bi-list"></i></button><div><div class="topbar-kicker"><?=e($hotelName)?></div><strong><?=e($title)?></strong></div></div>
  <div class="topbar-right">
    <span class="live-dot"></span>
    <span class="desktop-only">System Online</span>
    <span class="date-pill"><i class="bi bi-calendar3"></i><?=date('d M Y')?></span>
    <div class="dropdown profile-menu">
      <button class="top-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
        <span class="top-avatar"><?=e(strtoupper(substr(current_user_name(),0,1)))?></span>
        <span class="profile-name desktop-only"><?=e(current_user_name())?></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end profile-dropdown">
        <li><div class="profile-dropdown-head"><strong><?=e(current_user_name())?></strong><small><?=e(ucfirst($_SESSION['user']['role']??'User'))?></small></div></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item logout-item" href="<?=e(url('logout.php'))?>"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
      </ul>
    </div>
  </div>
</header>
<div class="content">
