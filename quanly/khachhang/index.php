<?php
require __DIR__ . '/inc.php';
require_tenant();

$act  = my_contracts(true);
$due  = row("SELECT COALESCE(SUM(i.balance),0) AS s, COUNT(*) AS c FROM invoices i JOIN contract_tenants ct ON ct.contract_id = i.contract_id AND ct.tenant_id = ? WHERE i.status IN ('ISSUED','PARTIAL','OVERDUE')", [tid()]);
$over = (int)val("SELECT COUNT(*) FROM invoices i JOIN contract_tenants ct ON ct.contract_id = i.contract_id AND ct.tenant_id = ? WHERE i.status = 'OVERDUE'", [tid()]);
$openM = (int)val("SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = ? AND status IN ('OPEN','ASSIGNED','IN_PROGRESS')", [tid()]);
$pendReq = (int)val("SELECT COUNT(*) FROM rental_requests WHERE tenant_id = ? AND status = 'PENDING'", [tid()]);
$news = rows("SELECT * FROM notifications WHERE tenant_id = ? AND notif_type = 'GENERAL' ORDER BY created_at DESC, id DESC LIMIT 4", [tid()]);
$invs = rows("SELECT i.*, r.room_code FROM invoices i JOIN contracts c ON c.id = i.contract_id JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.tenant_id = ? JOIN rooms r ON r.id = c.room_id
              WHERE i.status NOT IN ('DRAFT','CANCELLED') ORDER BY i.period DESC, i.id DESC LIMIT 4", [tid()]);

function card_stat($label, $value, $link, $cls = '') {
    return '<div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="text-muted small">' . e($label) . '</div><div class="h4 mb-0 ' . $cls . '">' . $value . '</div><a class="stretched-link" href="' . e($link) . '"></a></div></div></div>';
}
c_header('Xin chào, ' . tenant()['name']);
?>
<div class="row g-3 mb-4">
  <?= card_stat('Hợp đồng đang hiệu lực', count($act), 'contracts.php') ?>
  <?= card_stat('Cần thanh toán', e(vnd($due['s'])), 'payments.php', $due['s'] > 0 ? 'text-danger' : 'text-success') ?>
  <?= card_stat('Sửa chữa đang xử lý', $openM, 'maintenance.php') ?>
  <?= card_stat('Yêu cầu thuê chờ duyệt', $pendReq, 'rooms.php#mine') ?>
</div>
<?php if ($over): ?><div class="alert alert-danger">Bạn có <?= $over ?> hóa đơn quá hạn. <a href="payments.php">Thanh toán ngay</a>.</div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Phòng đang thuê</div><ul class="list-group list-group-flush">
    <?php foreach ($act as $c): ?><li class="list-group-item"><a href="contracts.php?id=<?= (int)$c['id'] ?>"><strong><?= e($c['room_code']) ?></strong> — <?= e($c['property_name']) ?></a>
      <div class="small text-muted"><?= e(vnd($c['monthly_rent'])) ?>/tháng · HĐ <?= e($c['contract_no']) ?> · đến <?= $c['end_date'] ? d($c['end_date']) : 'không thời hạn' ?></div></li>
    <?php endforeach; if (!$act) echo '<li class="list-group-item text-muted">Bạn chưa thuê phòng nào. <a href="rooms.php">Tìm phòng trống</a>.</li>'; ?></ul></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">Hóa đơn gần đây <a class="small" href="invoices.php">Xem</a></div><ul class="list-group list-group-flush">
    <?php foreach ($invs as $i): ?><li class="list-group-item d-flex justify-content-between"><span><a href="invoices.php?id=<?= (int)$i['id'] ?>"><?= e(per($i['period'])) ?> · <?= e($i['room_code']) ?></a> <?= badge('invoice', $i['status']) ?></span><span><?= e(vnd($i['total_amount'])) ?></span></li>
    <?php endforeach; if (!$invs) echo '<li class="list-group-item text-muted">Chưa có hóa đơn.</li>'; ?></ul></div></div>
  <div class="col-12"><div class="card"><div class="card-header d-flex justify-content-between">Thông báo chung <a class="small" href="notifications.php">Xem tất cả</a></div><ul class="list-group list-group-flush">
    <?php foreach ($news as $n): ?><li class="list-group-item"><div class="fw-semibold"><?= e($n['subject']) ?> <span class="small text-muted fw-normal">· <?= dt($n['created_at']) ?></span></div><div class="small"><?= e(mb_strimwidth($n['body'], 0, 200, '…')) ?></div></li>
    <?php endforeach; if (!$news) echo '<li class="list-group-item text-muted">Chưa có thông báo chung.</li>'; ?></ul></div></div>
</div>
<?php c_footer();
