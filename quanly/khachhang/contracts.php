<?php
require __DIR__ . '/inc.php';
require_tenant();

$id = (int)g('id');
if ($id) {
    $c = row('SELECT c.*, r.room_code, r.floor_no, r.area_m2, p.name AS property_name, p.address, p.ward, p.district, p.city, p.payment_due_days, ct.is_primary
        FROM contracts c JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.tenant_id = ?
        JOIN rooms r ON r.id = c.room_id JOIN properties p ON p.id = r.property_id WHERE c.id = ? AND c.status <> \'DRAFT\'', [tid(), $id]);
    if (!$c) { flash('danger', 'Không tìm thấy hợp đồng.'); redirect('contracts.php'); }
    $people = rows('SELECT t.full_name, t.phone, ct.is_primary, ct.move_in_date, ct.move_out_date FROM contract_tenants ct JOIN tenants t ON t.id = ct.tenant_id WHERE ct.contract_id = ? ORDER BY ct.is_primary DESC, t.full_name', [$id]);
    $svc = rows('SELECT s.name, s.billing_type, s.unit_name, COALESCE(cs.custom_unit_price, s.unit_price) AS price, cs.custom_unit_price
        FROM contract_services cs JOIN services s ON s.id = cs.service_id WHERE cs.contract_id = ? ORDER BY s.id', [$id]);
    c_header('Hợp đồng ' . $c['contract_no']);
    ?>
<div class="mb-3 no-print"><a href="contracts.php" class="btn btn-sm btn-outline-secondary">← Danh sách</a> <button class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> In</button></div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-header">Thông tin hợp đồng <?= badge('contract', $c['status']) ?></div>
    <table class="table mb-0"><tbody>
      <tr><th style="width:38%">Số hợp đồng</th><td><?= e($c['contract_no']) ?></td></tr>
      <tr><th>Cơ sở</th><td><?= e($c['property_name']) ?><div class="small text-muted"><?= e(implode(', ', array_filter([$c['address'], $c['ward'], $c['district'], $c['city']]))) ?></div></td></tr>
      <tr><th>Phòng</th><td><?= e($c['room_code']) ?> · tầng <?= e($c['floor_no'] ?? '—') ?> · <?= e($c['area_m2'] !== null ? num($c['area_m2'], 0) . ' m²' : '—') ?></td></tr>
      <tr><th>Ngày ký</th><td><?= d($c['signed_at']) ?></td></tr>
      <tr><th>Thời hạn</th><td><?= d($c['start_date']) ?> → <?= $c['end_date'] ? d($c['end_date']) : 'Không xác định thời hạn' ?></td></tr>
      <tr><th>Tiền thuê</th><td><?= e(vnd($c['monthly_rent'])) ?>/tháng · hạn thanh toán sau <?= (int)$c['payment_due_days'] ?> ngày kể từ ngày phát hành hóa đơn</td></tr>
      <tr><th>Tiền cọc</th><td><?= e(vnd($c['deposit_amount'])) ?> <?= badge('deposit', $c['deposit_status']) ?><?php if ($c['deposit_paid_date']): ?> <span class="small text-muted">(nhận ngày <?= d($c['deposit_paid_date']) ?>)</span><?php endif; ?></td></tr>
      <?php if ($c['status'] === 'TERMINATED'): ?><tr><th>Chấm dứt</th><td><?= d($c['terminated_at']) ?> — <?= e($c['termination_reason']) ?></td></tr><?php endif; ?>
      <?php if ($c['notes']): ?><tr><th>Ghi chú</th><td><?= nl2br(e($c['notes'])) ?></td></tr><?php endif; ?>
    </tbody></table></div></div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header">Người ở trong hợp đồng</div><ul class="list-group list-group-flush">
      <?php foreach ($people as $p): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($p['full_name']) ?> <?= $p['is_primary'] ? '<span class="badge text-bg-primary">Đứng tên</span>' : '' ?><div class="small text-muted"><?= e($p['phone']) ?></div></span>
        <span class="small text-muted text-end">Vào: <?= d($p['move_in_date']) ?><?= $p['move_out_date'] ? '<br>Rời: ' . d($p['move_out_date']) : '' ?></span></li><?php endforeach; ?></ul></div>
    <div class="card"><div class="card-header">Dịch vụ áp dụng</div><table class="table table-sm mb-0"><tbody>
      <?php foreach ($svc as $s): ?><tr><td><?= e($s['name']) ?> <span class="small text-muted"><?= e(label('billing', $s['billing_type'])) ?></span><?= $s['custom_unit_price'] !== null ? ' <span class="badge text-bg-success">Giá riêng</span>' : '' ?></td>
        <td class="num"><?= e(vnd($s['price'])) ?>/<?= e($s['unit_name']) ?></td></tr><?php endforeach; if (!$svc) echo '<tr><td class="text-muted">Chưa có dịch vụ.</td></tr>'; ?></tbody></table></div>
  </div>
</div>
    <?php
    c_footer(); exit;
}

$list = my_contracts();
c_header('Hợp đồng ký kết');
?>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
<thead class="table-light"><tr><th>Số HĐ</th><th>Phòng</th><th>Thời hạn</th><th class="num">Tiền thuê</th><th class="num">Tiền cọc</th><th>Vai trò</th><th>Trạng thái</th><th></th></tr></thead><tbody>
<?php foreach ($list as $c): ?><tr>
  <td><a href="contracts.php?id=<?= (int)$c['id'] ?>"><?= e($c['contract_no']) ?></a></td>
  <td><strong><?= e($c['room_code']) ?></strong> <span class="small text-muted"><?= e($c['property_name']) ?></span></td>
  <td class="small"><?= d($c['start_date']) ?> → <?= $c['end_date'] ? d($c['end_date']) : '∞' ?></td>
  <td class="num"><?= e(vnd($c['monthly_rent'])) ?></td><td class="num"><?= e(vnd($c['deposit_amount'])) ?></td>
  <td><?= $c['is_primary'] ? 'Đứng tên' : 'Ở cùng' ?></td><td><?= badge('contract', $c['status']) ?></td>
  <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="contracts.php?id=<?= (int)$c['id'] ?>">Chi tiết</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="8" class="text-center text-muted py-4">Bạn chưa có hợp đồng nào. Hãy <a href="rooms.php">tìm phòng trống</a> và gửi yêu cầu thuê.</td></tr>'; ?>
</tbody></table></div></div>
<?php c_footer();
