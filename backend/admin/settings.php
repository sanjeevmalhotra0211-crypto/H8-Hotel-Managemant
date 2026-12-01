<?php
require '../config/config.php';
require_admin();
$title='Hotel Settings';
$themes=[
 'executive'=>['Executive Blue','Clean corporate CRM','theme-executive'],
 'midnight'=>['Midnight Violet','Modern dark-brand look','theme-midnight'],
 'ocean'=>['Ocean Pro','Fresh hospitality style','theme-ocean'],
 'emerald'=>['Emerald Suite','Calm premium operations','theme-emerald'],
 'royal'=>['Royal Amber','Luxury hotel software','theme-royal'],
];
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_csrf();
 $allowed=['hotel_name','hotel_address','hotel_phone','hotel_email','currency','checkin_time','checkout_time','receipt_prefix','theme'];
 foreach($allowed as $k){$v=trim($_POST[$k]??''); if($k==='theme' && !isset($themes[$v])) $v='executive'; $pdo->prepare("INSERT INTO settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)")->execute([$k,$v]);}
 log_action($pdo,'Settings Updated','settings',null,'Hotel settings and visual theme modified');
 $saved=true;
}
$settings=[];foreach($pdo->query("SELECT * FROM settings") as $r)$settings[$r['key']]=$r['value'];
$activeTheme=$settings['theme']??'executive';
include BASE_PATH.'/includes/header.php';
?>
<div class="settings-hero"><div class="eyebrow">SYSTEM CONFIGURATION</div><h2 class="mb-1 fw-bold">Hotel Settings & Appearance</h2><p class="mb-0 text-muted small">Manage hotel information and choose the CRM interface used by every admin and agent.</p></div>
<?php if(!empty($saved)):?><div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i>Settings saved successfully. The selected theme is now active.</div><?php endif;?>
<form method="post">
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<section class="settings-section">
 <h4>CRM Theme</h4><p>Choose one of five professional interface styles. This setting applies across desktop and mobile.</p>
 <div class="theme-picker">
 <?php foreach($themes as $key=>$t):?><label class="theme-option <?= $activeTheme===$key?'selected':'' ?>" data-theme-option="<?=e($key)?>">
  <input type="radio" name="theme" value="<?=e($key)?>" <?= $activeTheme===$key?'checked':'' ?> class="d-none">
  <div class="theme-preview <?=$t[2]?>"><div class="tp-side"></div><div class="tp-main"><span></span><span></span><span></span><span></span><span></span><span></span></div></div>
  <div class="theme-name"><?=e($t[0])?></div><div class="theme-desc"><?=e($t[1])?></div><div class="theme-check"><i class="bi bi-check2"></i></div>
 </label><?php endforeach;?>
 </div>
</section>
<section class="settings-section">
 <h4>Hotel Information</h4><p>These details can be used throughout the CRM, receipts and reports.</p>
 <div class="row g-3">
 <?php foreach(['hotel_name'=>'Hotel Name','hotel_address'=>'Address','hotel_phone'=>'Phone','hotel_email'=>'Email','currency'=>'Currency','checkin_time'=>'Check-in Time','checkout_time'=>'Check-out Time','receipt_prefix'=>'Receipt Prefix'] as $k=>$l):?>
 <div class="col-md-6"><label class="form-label small fw-semibold"><?=e($l)?></label><input name="<?=e($k)?>" class="form-control" value="<?=e($settings[$k]??'')?>"></div>
 <?php endforeach;?>
 </div>
</section>
<div class="d-flex justify-content-end gap-2"><a href="<?=e(url('admin/index.php'))?>" class="btn btn-light border">Cancel</a><button class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i> Save Changes</button></div>
</form>
<script>
document.querySelectorAll('[data-theme-option]').forEach(el=>el.addEventListener('click',()=>{document.querySelectorAll('[data-theme-option]').forEach(x=>x.classList.remove('selected'));el.classList.add('selected');}));
</script>
<?php include BASE_PATH.'/includes/footer.php';
