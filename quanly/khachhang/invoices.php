<?php
// Hóa đơn trong tháng của khách (chỉ hóa đơn đã phát hành thuộc hợp đồng của mình).
require __DIR__ . '/inc.php';
require_tenant();

const INV_BASE = "FROM invoices i JOIN contracts c ON c.id = i.contract_id JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.tenant_id = ?
                  JOIN rooms r ON r.id = c.room_id JOIN properties p ON p.id = r.property_id
                  WHERE i.status NOT IN ('DRAFT','CANCELLED')";

$id = (int)g('id');
if ($id) {
    $inv = row('SELECT i.*, c.contract_no, r.room_code, p.name AS pname, ct.is_primary ' . INV_BASE . ' AND i.id = ?', [tid(), $id]);
    if (!$inv) { flash('danger', 'Không tìm thấy hóa đơn.'); redirect('invoices.php'); }
    $items = rows('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$id]);
    $pays  = rows('SELECT * FROM payments WHERE invoice_id = ? ORDER BY paid_at', [$id]);
    c_header('Hóa đơn ' . ($inv['invoice_no'] ?: '#' . $id));
    ?>
<div class="mb-3 no-print"><a href="invoices.php?month=<?= e(date('Y-m', strtotime($inv['period']))) ?>" class="btn btn-sm btn-outline-secondary">← Hóa đơn tháng <?= e(per($inv['period'])) ?></a>
  <button class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> In</button>
  <?php if ($inv['is_primary'] && in_array($inv['status'], ['ISSUED', 'PARTIAL', 'OVERDUE'], true)): ?><a class="btn btn-sm btn-success" href="payments.php?invoice=<?= $id ?>">Thanh toán</a><?php endif; ?></div>
<div class="card mb-3"><div class="card-body">
  <div class="row">
    <div class="col-md-6"><div><strong><?= e($inv['pname']) ?></strong> · Phòng <?= e($inv['room_code']) ?></div><div class="small text-muted">Hợp đồng <?= e($inv['contract_no']) ?></div></div>
    <div class="col-md-6 text-md-end"><div>Kỳ: <strong><?= e(per($inv['period'])) ?></strong> <?= badge('invoice', $inv['status']) ?></div>
      <div class="small text-muted">Phát hành <?= d($inv['issue_date']) ?> · Hạn thanh toán <strong class="<?= $inv['status'] === 'OVERDUE' ? 'text-danger' : '' ?>"><?= d($inv['due_date']) ?></strong></div></div>
  </div></div>
  <div class="table-responsive"><table class="table mb-0">
    <thead class="table-light"><tr><th>Khoản</th><th class="num">Chỉ số cũ → mới</th><th class="num">Số lượng</th><th class="num">Đơn giá</th><th class="num">Thành tiền</th></tr></thead><tbody>
    <?php foreach ($items as $it): ?><tr><td><?= e($it['description']) ?></td>
      <td class="num small"><?= $it['current_reading'] !== null ? e(num($it['previous_reading'], 0) . ' → ' . num($it['current_reading'], 0)) : '' ?></td>
      <td class="num"><?= e(num($it['quantity'], 2)) ?> <?= e($it['unit_name']) ?></td><td class="num"><?= e(vnd($it['unit_price'])) ?></td><td class="num"><?= e(vnd($it['amount'])) ?></td></tr><?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><td colspan="4" class="text-end">Tạm tính</td><td class="num"><?= e(vnd($inv['subtotal'])) ?></td></tr>
      <?php if ((float)$inv['discount_amount'] > 0): ?><tr><td colspan="4" class="text-end">Giảm trừ</td><td class="num">− <?= e(vnd($inv['discount_amount'])) ?></td></tr><?php endif; ?>
      <tr class="fw-semibold"><td colspan="4" class="text-end">Tổng cộng</td><td class="num"><?= e(vnd($inv['total_amount'])) ?></td></tr>
      <tr><td colspan="4" class="text-end">Đã thanh toán</td><td class="num"><?= e(vnd($inv['paid_amount'])) ?></td></tr>
      <tr class="fw-semibold"><td colspan="4" class="text-end">Còn phải trả</td><td class="num <?= (float)$inv['balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(vnd($inv['balance'])) ?></td></tr>
    </tfoot></table></div>
</div>
<?php if ($inv['note']): ?><div class="alert alert-light border"><?= e($inv['note']) ?></div><?php endif; ?>
<?php if ($pays): ?><div class="card"><div class="card-header">Lịch sử thanh toán</div><table class="table table-sm mb-0"><tbody>
  <?php foreach ($pays as $p): ?><tr><td><?= dt($p['paid_at']) ?></td><td><?= badge('method', $p['method']) ?></td><td class="small text-muted"><?= e($p['reference_code']) ?></td><td class="num"><?= e(vnd($p['amount'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif;
    c_footer(); exit;
}

// ---- Danh sách theo tháng ----
$month = g('month');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $latest = val('SELECT MAX(i.period) ' . INV_BASE, [tid()]);
    $month = $latest ? date('Y-m', strtotime($latest)) : date('Y-m');
}
$period = $month . '-01';
$list = rows('SELECT i.*, c.contract_no, r.room_code, p.name AS pname ' . INV_BASE . ' AND i.period = ? ORDER BY r.room_code, i.id', [tid(), $period]);
$months = array_column(rows('SELECT DISTINCT DATE_FORMAT(i.period, \'%Y-%m\') AS m ' . INV_BASE . ' ORDER BY m DESC LIMIT 12', [tid()]), 'm');
$sum = ['total' => 0, 'paid' => 0, 'bal' => 0];
foreach ($list as $i) { $sum['total'] += $i['total_amount']; $sum['paid'] += $i['paid_amount']; $sum['bal'] += $i['balance']; }
$prev = date('Y-m', strtotime($period . ' -1 month')); $next = date('Y-m', strtotime($period . ' +1 month'));

c_header('Hóa đơn tháng ' . per($period));
?>
<form class="row g-2 mb-3 no-print" method="get">
  <div class="col-auto"><a class="btn btn-outline-secondary" href="?month=<?= e($prev) ?>">‹</a></div>
  <div class="col-auto"><input type="month" name="month" value="<?= e($month) ?>" class="form-control"></div>
  <div class="col-auto"><a class="btn btn-outline-secondary" href="?month=<?= e($next) ?>">›</a></div>
  <div class="col-auto"><button class="btn btn-outline-success">Xem</button></div>
  <?php if ($months): ?><div class="col-auto small text-muted align-self-center">Tháng có hóa đơn: <?php foreach ($months as $m): ?><a class="me-2" href="?month=<?= e($m) ?>"><?= e(date('m/Y', strtotime($m . '-01'))) ?></a><?php endforeach; ?></div><?php endif; ?>
</form>
<?php if ($list): ?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="small text-muted">Tổng hóa đơn tháng</div><div class="h5 mb-0"><?= e(vnd($sum['total'])) ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="small text-muted">Đã thanh toán</div><div class="h5 mb-0 text-success"><?= e(vnd($sum['paid'])) ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="small text-muted">Còn phải trả</div><div class="h5 mb-0 <?= $sum['bal'] > 0 ? 'text-danger' : '' ?>"><?= e(vnd($sum['bal'])) ?></div></div></div></div>
</div>
<?php endif; ?>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
<thead class="table-light"><tr><th>Số HĐ</th><th>Phòng</th><th>Hạn thanh toán</th><th class="num">Tổng tiền</th><th class="num">Đã trả</th><th class="num">Còn nợ</th><th>Trạng thái</th><th></th></tr></thead><tbody>
<?php foreach ($list as $i): ?><tr>
  <td><a href="invoices.php?id=<?= (int)$i['id'] ?>"><?= e($i['invoice_no'] ?: '#' . $i['id']) ?></a></td><td><strong><?= e($i['room_code']) ?></strong> <span class="small text-muted"><?= e($i['pname']) ?></span></td>
  <td><?= d($i['due_date']) ?></td><td class="num"><?= e(vnd($i['total_amount'])) ?></td><td class="num"><?= e(vnd($i['paid_amount'])) ?></td>
  <td class="num <?= (float)$i['balance'] > 0 ? 'text-danger' : '' ?>"><?= e(vnd($i['balance'])) ?></td><td><?= badge('invoice', $i['status']) ?></td>
  <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="invoices.php?id=<?= (int)$i['id'] ?>">Chi tiết</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="8" class="text-center text-muted py-4">Không có hóa đơn nào trong tháng này.</td></tr>'; ?>
</tbody></table></div></div>
<?php c_footer();
