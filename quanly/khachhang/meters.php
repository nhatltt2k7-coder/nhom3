<?php
// Chỉ số điện nước của phòng mình thuê (chỉ trong thời gian hiệu lực hợp đồng).
require __DIR__ . '/inc.php';
require_tenant();

$contracts = my_contracts();
$cid = (int)g('contract_id');
$ids = array_column($contracts, 'id');
if (!$cid || !in_array((string)$cid, array_map('strval', $ids), true)) {
    $act = my_contracts(true);
    $cid = (int)($act ? $act[0]['id'] : ($contracts ? $contracts[0]['id'] : 0));
}
$year = g('year');
$rowsM = [];
if ($cid) {
    $sql = "SELECT mr.*, s.name AS sname, s.unit_name, COALESCE(cs.custom_unit_price, s.unit_price) AS price
        FROM contracts c JOIN meter_readings mr ON mr.room_id = c.room_id
        JOIN services s ON s.id = mr.service_id
        LEFT JOIN contract_services cs ON cs.contract_id = c.id AND cs.service_id = mr.service_id
        WHERE c.id = ? AND mr.period >= DATE_FORMAT(c.start_date, '%Y-%m-01') AND mr.period <= COALESCE(c.terminated_at, c.end_date, '9999-12-31')";
    $par = [$cid];
    if (preg_match('/^\d{4}$/', $year)) { $sql .= ' AND YEAR(mr.period) = ?'; $par[] = (int)$year; }
    $rowsM = rows($sql . ' ORDER BY mr.period DESC, s.id LIMIT 240', $par);
}
$by = [];
foreach ($rowsM as $m) $by[$m['period']][] = $m;

c_header('Chỉ số điện nước');
?>
<form class="row g-2 mb-3 no-print" method="get">
  <div class="col-md-5"><select name="contract_id" class="form-select" onchange="this.form.submit()">
    <?php foreach ($contracts as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $cid ? 'selected' : '' ?>><?= e($c['contract_no'] . ' — phòng ' . $c['room_code'] . ' (' . label('contract', $c['status']) . ')') ?></option><?php endforeach; ?>
  </select></div>
  <div class="col-md-2"><input name="year" class="form-control" placeholder="Năm (vd 2026)" value="<?= e($year) ?>" maxlength="4"></div>
  <div class="col-auto"><button class="btn btn-outline-success">Xem</button></div>
</form>
<?php foreach ($by as $period => $list): $sum = 0; ?>
<div class="card mb-3"><div class="card-header">Kỳ <?= e(per($period)) ?></div>
  <div class="table-responsive"><table class="table table-sm mb-0">
  <thead class="table-light"><tr><th>Dịch vụ</th><th>Ngày ghi</th><th class="num">Chỉ số cũ</th><th class="num">Chỉ số mới</th><th class="num">Tiêu thụ</th><th class="num">Đơn giá</th><th class="num">Thành tiền (ước tính)</th></tr></thead><tbody>
  <?php foreach ($list as $m): $amt = round((float)$m['consumption'] * (float)$m['price']); $sum += $amt; ?><tr>
    <td><?= e($m['sname']) ?></td><td><?= d($m['reading_date']) ?></td><td class="num"><?= e(num($m['previous_reading'], 1)) ?></td><td class="num"><?= e(num($m['current_reading'], 1)) ?></td>
    <td class="num fw-semibold"><?= e(num($m['consumption'], 1)) ?> <?= e($m['unit_name']) ?></td><td class="num"><?= e(vnd($m['price'])) ?></td><td class="num"><?= e(vnd($amt)) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><td colspan="6" class="text-end">Cộng kỳ</td><td class="num fw-semibold"><?= e(vnd($sum)) ?></td></tr></tfoot></table></div></div>
<?php endforeach; if (!$by) echo '<div class="alert alert-info">Chưa có chỉ số điện nước nào được ghi cho hợp đồng này.</div>'; ?>
<div class="text-muted small">Số tiền hiển thị là ước tính theo chỉ số × đơn giá; số tiền chính thức nằm trong hóa đơn.</div>
<?php c_footer();
