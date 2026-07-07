<?php
/*
 * PATCH dashboard.php — tambahkan flash message
 *
 * Taruh kode PHP ini SEBELUM tag <!DOCTYPE html> di dashboard.php
 * (setelah baris $total_selesai = ...):
 *
 *   $flash_success = $_SESSION['flash_success'] ?? '';
 *   $flash_error   = $_SESSION['flash_error']   ?? '';
 *   unset($_SESSION['flash_success'], $_SESSION['flash_error']);
 *
 * Lalu di HTML, tepat sebelum <div class="tabs"> tambahkan:
 */
?>

<?php if (!empty($flash_success)): ?>
<div style="
  background:#dcfce7;border:1px solid #86efac;border-radius:10px;
  padding:12px 16px;margin-bottom:16px;
  display:flex;align-items:center;gap:10px;
  font-size:13px;font-weight:600;color:#15803d;
">
  ✅ <?php echo htmlspecialchars($flash_success); ?>
</div>
<?php endif; ?>

<?php if (!empty($flash_error)): ?>
<div style="
  background:#fee2e2;border:1px solid #fca5a5;border-radius:10px;
  padding:12px 16px;margin-bottom:16px;
  display:flex;align-items:center;gap:10px;
  font-size:13px;font-weight:600;color:#b91c1c;
">
  ❌ <?php echo htmlspecialchars($flash_error); ?>
</div>
<?php endif; ?>