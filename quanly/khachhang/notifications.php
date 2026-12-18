<?php
require __DIR__ . '/inc.php';
require_tenant();

$tab = g('tab', 'general');
$where = 'tenant_id = ?'; $par = [tid()];
if ($tab === 'general') { $where .= " AND notif_type = 'GENERAL'"; }
$list = rows("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC LIMIT 100", $par);

c_header('Thông báo');
?>
<ul class="nav nav-pills mb-3 no-print">
  <li class="nav-item"><a class="nav-link <?= $tab === 'general' ? 'active bg-success' : '' ?>" href="?tab=general">Thông báo chung</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'all' ? 'active bg-success' : '' ?>" href="?tab=all">Tất cả thông báo của tôi</a></li>
</ul>
<?php foreach ($list as $n): ?>
  <div class="card mb-2"><div class="card-body py-3">
    <div class="d-flex justify-content-between"><div class="fw-semibold"><?= e($n['subject'] ?: 'Thông báo') ?> <?= badge('ntype', $n['notif_type']) ?></div><div class="small text-muted"><?= dt($n['created_at']) ?></div></div>
    <div class="mt-1"><?= nl2br(e($n['body'])) ?></div>
    <?php if ($n['invoice_id']): ?><a class="small" href="invoices.php?id=<?= (int)$n['invoice_id'] ?>">Xem hóa đơn</a><?php endif; ?>
    <?php if ($n['maintenance_request_id']): ?><a class="small" href="maintenance.php?id=<?= (int)$n['maintenance_request_id'] ?>">Xem yêu cầu sửa chữa</a><?php endif; ?>
  </div></div>
<?php endforeach; if (!$list) echo '<div class="alert alert-info">Chưa có thông báo nào.</div>'; ?>
<?php c_footer();
