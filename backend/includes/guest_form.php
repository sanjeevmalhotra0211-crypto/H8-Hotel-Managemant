<?php
$guest=$guest??[]; $rooms=$rooms??$pdo->query("SELECT * FROM rooms WHERE status IN ('available','occupied') ORDER BY room_number")->fetchAll();
$selectedRoom=(int)($guest['current_room_id']??0);
$agreed=(float)($guest['agreed_price_per_night']??0);
$sourceType=$guest['booking_source_type']??((strtolower((string)($guest['booking_source']??''))==='online')?'online':'direct');
?>
<form method="post" enctype="multipart/form-data" id="guestForm">
<?php if(isset($guest['id'])): ?><input type="hidden" name="editing_guest_id" value="<?= (int)$guest['id'] ?>"><?php endif; ?>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<div class="card p-4 mb-3"><h5>Guest Information</h5><div class="row g-3">
<div class="col-md-6"><label>Full Name *</label><input name="full_name" class="form-control" required value="<?=e($guest['full_name']??'')?>"></div>
<div class="col-md-3"><label>Mobile * <span class="text-muted small">(previous guest lookup)</span></label><input name="mobile" id="guest_mobile" class="form-control" required value="<?=e($guest['mobile']??'')?>" autocomplete="off"><div id="mobile_lookup_status" class="form-text"></div><div id="previous_guest_box" class="mt-2"></div></div>
<div class="col-md-3"><label>Alternate Mobile</label><input name="alternate_mobile" class="form-control" value="<?=e($guest['alternate_mobile']??'')?>"></div>
<div class="col-md-4"><label>Email</label><input type="email" name="email" class="form-control" value="<?=e($guest['email']??'')?>"></div>
<div class="col-md-4"><label>Gender</label><select name="gender" class="form-select"><option value="Male" <?=($guest['gender']??'')==='Male'?'selected':''?>>Male</option><option value="Female" <?=($guest['gender']??'')==='Female'?'selected':''?>>Female</option><option value="Other" <?=($guest['gender']??'')==='Other'?'selected':''?>>Other</option></select></div>
<div class="col-md-4"><label>Nationality</label><input name="nationality" class="form-control" value="<?=e($guest['nationality']??'Indian')?>"></div>
<div class="col-md-4"><label>ID Type</label><select name="id_type" class="form-select"><option>Aadhaar</option><option>Passport</option><option>Driving Licence</option><option>Voter ID</option><option>Other</option></select></div>
<div class="col-md-4"><label>ID Number</label><input name="id_number" class="form-control" value="<?=e($guest['id_number']??'')?>"></div>
<div class="col-md-4"><label>ID Proof File</label><input type="file" name="id_file" class="form-control"></div>
<div class="col-12"><label>Address</label><textarea name="address" class="form-control"><?=e($guest['address']??'')?></textarea></div>
<div class="col-md-4"><label>City</label><input name="city" class="form-control" value="<?=e($guest['city']??'')?>"></div>
<div class="col-md-4"><label>State</label><input name="state" class="form-control" value="<?=e($guest['state']??'')?>"></div>
<div class="col-md-4"><label>Country</label><input name="country" class="form-control" value="<?=e($guest['country']??'India')?>"></div>
</div></div>
<div class="card p-4 mb-3"><h5>Stay, Room & Booking</h5><div class="row g-3">
<div class="col-md-3"><label>Check-in Date *</label><input type="date" name="checkin_date" class="form-control" required value="<?=e($guest['checkin_date']??date('Y-m-d'))?>"></div>
<div class="col-md-3"><label>Check-in Time *</label><input type="time" name="checkin_time" class="form-control" required value="<?=e($guest['checkin_time']??date('H:i'))?>"></div>
<div class="col-md-3"><label>Expected Checkout</label><input type="date" name="expected_checkout" class="form-control" value="<?=e($guest['expected_checkout']??'')?>"></div>
<div class="col-md-3"><label>Room *</label><select name="room_id" id="room_id" class="form-select" required><option value="">Select Room</option><?php foreach($rooms as $r):?><option value="<?=$r['id']?>" data-price="<?=e($r['price_per_night'])?>" data-type="<?=e($r['room_type'])?>" <?=($selectedRoom===$r['id']?'selected':'')?>><?=e($r['room_number'])?> · <?=e($r['room_type'])?> · <?=money($r['price_per_night'])?></option><?php endforeach;?></select></div>
<div class="col-md-4"><label>Room Rent / Night <span class="text-muted">(Editable at Check-in)</span></label><input name="agreed_price_per_night" id="agreed_price_per_night" type="number" min="0" step="0.01" class="form-control" value="<?=e($agreed)?>"><div class="form-text">Admin room price is the default. Agent/Admin can set the actual guest rate here.</div></div>
<div class="col-md-2"><label>Adults</label><input type="number" name="adults" min="1" class="form-control" value="<?=e($guest['adults']??1)?>"></div>
<div class="col-md-2"><label>Children</label><input type="number" name="children" min="0" class="form-control" value="<?=e($guest['children']??0)?>"></div>
<div class="col-md-2"><label>Nights</label><input type="number" name="nights" min="1" class="form-control" value="<?=e($guest['nights']??1)?>"></div>
<div class="col-md-2"><label>Booking Type</label><select name="booking_source_type" id="booking_source_type" class="form-select"><option value="direct" <?=($sourceType==='direct'?'selected':'')?>>Direct</option><option value="online" <?=($sourceType==='online'?'selected':'')?>>Online</option></select></div>
<div class="col-md-4" id="online_site_wrap"><label>Online Booking Site</label><input name="booking_site" id="booking_site" class="form-control" placeholder="e.g. Booking.com, MakeMyTrip" value="<?=e($guest['booking_site']??'')?>"><div class="form-text">Only required when Booking Type is Online.</div></div>
<div class="col-md-4"><label>Purpose</label><input name="purpose" class="form-control" value="<?=e($guest['purpose']??'')?>"></div>
<div class="col-md-4"><label>Special Request</label><input name="special_request" class="form-control" value="<?=e($guest['special_request']??'')?>"></div>
<div class="col-12"><label>Internal Notes</label><textarea name="notes" class="form-control"><?=e($guest['notes']??'')?></textarea></div>
</div></div>
<button class="btn btn-primary btn-lg"><?=isset($guest['id'])?'Update Guest':'Create Check-in'?></button>
</form>
<script>
(function(){
 const room=document.getElementById('room_id'), price=document.getElementById('agreed_price_per_night');
 const source=document.getElementById('booking_source_type'), wrap=document.getElementById('online_site_wrap'), site=document.getElementById('booking_site');
 const mobile=document.getElementById('guest_mobile'), lookupStatus=document.getElementById('mobile_lookup_status'), previousBox=document.getElementById('previous_guest_box');
 const editingId=<?=json_encode((int)($guest['id']??0))?>;
 let initialRate=<?=json_encode($agreed)?>;
 function syncRoom(){ const o=room.options[room.selectedIndex]; if(!o||!o.value)return; const master=parseFloat(o.dataset.price||0); if(!initialRate || parseFloat(price.value)===0 || price.dataset.autofill==='1'){price.value=master.toFixed(2); price.dataset.autofill='1';} }
 function syncSource(){ const online=source.value==='online'; wrap.style.display=online?'block':'none'; site.required=online; }
 room.addEventListener('change',function(){ initialRate=0; price.dataset.autofill='1'; syncRoom(); });
 price.addEventListener('input',function(){price.dataset.autofill='0';});
 source.addEventListener('change',syncSource);
 syncRoom(); syncSource();

 function esc(v){return String(v??'').replace(/[&<>'"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c];});}
 function setVal(name,value){const el=document.querySelector('[name="'+name+'"]'); if(el && !el.value) el.value=value??'';}
 function setSelect(name,value){const el=document.querySelector('[name="'+name+'"]'); if(el && value){for(const o of el.options){if(o.value===String(value)||o.text===String(value)){o.selected=true;break;}}}}
 async function lookupMobile(){
   if(editingId || !mobile) return;
   const m=mobile.value.trim();
   if(m.length<5){previousBox.innerHTML=''; lookupStatus.textContent=''; return;}
   lookupStatus.textContent='Checking previous guest records…';
   try{
     const res=await fetch(<?=json_encode(url('ajax/guest_lookup.php'))?>+'?mobile='+encodeURIComponent(m),{credentials:'same-origin',headers:{'Accept':'application/json'}});
     const data=await res.json();
     if(!data.found){lookupStatus.textContent='No previous guest found.'; previousBox.innerHTML=''; return;}
     const g=data.guest||{};
     lookupStatus.textContent='Previous guest found — details loaded.';
     previousBox.innerHTML='<div class="alert '+(data.pending>0?'alert-warning':'alert-success')+' py-2 px-3 small mb-0">'
       +'<strong>'+esc(g.full_name)+'</strong> · '+esc(g.mobile)+'<br>'
       +'Last stay: '+esc(g.checkin_date||'—')+' · Room: '+esc(g.room_number||'—')+'<br>'
       +(data.pending>0?'<strong>Previous pending: '+esc(data.pending_formatted)+'</strong>':'No pending payment from previous stay.')
       +'</div>';
     // Restore guest identity/contact details, but never overwrite current stay/room/payment fields.
     ['full_name','alternate_mobile','email','gender','nationality','id_number','address','city','state','country','purpose','special_request'].forEach(k=>setVal(k,g[k]));
     setSelect('id_type',g.id_type);
   }catch(e){ lookupStatus.textContent='Unable to check previous guest. You can continue manually.'; }
 }
 let timer;
 mobile.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(lookupMobile,350);});
 mobile.addEventListener('blur',lookupMobile);
 if(!editingId && mobile.value.trim().length>=5) lookupMobile();
})();
</script>
