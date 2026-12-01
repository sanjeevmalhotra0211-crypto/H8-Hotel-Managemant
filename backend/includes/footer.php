</div>
</main>
</div>
<nav class="mobile-nav">
  <a href="<?=e(url($rolePrefix.'/index.php'))?>"><i class="bi bi-grid-1x2-fill"></i><span>Home</span></a>
  <a href="<?=e(url($rolePrefix.'/guests.php'))?>"><i class="bi bi-people-fill"></i><span>Guests</span></a>
  <a class="mobile-add" href="<?=e(url($rolePrefix.'/guest_add.php'))?>"><span><i class="bi bi-plus-lg"></i></span><small>Check-in</small></a>
  <a href="<?=e(url($rolePrefix.'/bills.php'))?>"><i class="bi bi-receipt-cutoff"></i><span>Bills</span></a>
  <a href="<?=e(url($rolePrefix.'/expenses.php'))?>"><i class="bi bi-cash-stack"></i><span>Expense</span></a>
</nav>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
if('serviceWorker' in navigator){window.addEventListener('load',()=>navigator.serviceWorker.register('<?=e(url('sw.js'))?>').catch(()=>{}));}
</script>
</body></html>
