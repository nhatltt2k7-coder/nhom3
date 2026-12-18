<?php
// Thanh toán hóa đơn + lịch sử thanh toán.
// LƯU Ý: nút "Thanh toán" ghi thẳng một dòng vào bảng payments (mô phỏng). Khi triển khai thật,
// việc ghi này phải do callback/IPN của cổng thanh toán (MoMo/ZaloPay/VNPay) hoặc nhân viên xác nhận chuyển khoản thực hiện.
require __DIR__ . '/inc.php';
require_tenant();

const PAY_METHODS = ['BANK_TRANSFER' => 'Chuyển khoản ngân hàng', 'MOMO' => 'MoMo', 'ZALOPAY' => 'ZaloPay', 'VNPAY' => 'VNPay'];

if (is_post() && post('do') === 'pay') {
    $iid = (int)post('invoice_id');
    run(function () use ($iid) {
        // Chỉ người đứng tên hợp đồng mới được thanh toán.
        $inv = row("SELECT i.id, i.status, i.balance, i.invoice_no FROM invoices i JOIN contract_tenants ct ON ct.contract_id = i.contract_id AND ct.tenant_id = ? AND ct.is_primary = 1 WHERE i.id = ?", [tid(), $iid]);
        if (!$inv) throw new Exception('Bạn không có quyền thanh toán hóa đơn này.');
        if (!in_array($inv['status'], ['ISSUED', 'PARTIAL', 'OVERDUE'], true)) throw new Exception('Hóa đơn này không cần thanh toán.');
        $method = post('method');
        if (!isset(PAY_METHODS[$method])) throw new Exception('Vui lòng chọn hình thức thanh toán.');
        $amount = post('amount') === '' ? (float)$inv['balance'] : (float)str_replace([',', '.'], '', post('amount'));
        if ($amount <= 0) throw new Exception('Số tiền phải lớn hơn 0.');
        if ($amount > (float)$inv['balance']) throw new Exception('Số tiền vượt quá số còn nợ (' . vnd($inv['balance']) . ').');
        q('INSERT INTO payments (invoice_id, amount, method, reference_code, note) VALUES (?,?,?,?,?)',
          [$iid, $amount, $method, nul(mb_substr(post('reference_code'), 0, 100)), 'Khách thanh toán qua cổng khách hàng']);
    }, 'Đã ghi nhận thanh toán. Cảm ơn bạn!', 'payments.php');
}

$focus = (int)g('invoice');
$due = rows("SELECT i.*, c.contract_no, r.room_code, p.name AS pname, ct.is_primary
    FROM invoices i JOIN contracts c ON c.id = i.contract_id JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.tenant_id = ?
    JOIN rooms r ON r.id = c.room_id JOIN properties p ON p.id = r.property_id
    WHERE i.status IN ('ISSUED','PARTIAL','OVERDUE') ORDER BY i.due_date, i.id", [tid()]);
$hist = rows("SELECT pm.*, i.invoice_no, i.period, r.room_code
    FROM payments pm JOIN invoices i ON i.id = pm.invoice_id JOIN contracts c ON c.id = i.contract_id JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.tenant_id = ?
    JOIN rooms r ON r.id = c.room_id ORDER BY pm.paid_at DESC LIMIT 100", [tid()]);
$totalDue = 0; foreach ($due as $i) $totalDue += $i['balance'];

c_header('Thanh toán');
?>
<div class="row g-3 mb-3"><div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="small text-muted">Tổng cần thanh toán</div><div class="h4 mb-0 <?= $totalDue > 0 ? 'text-danger' : 'text-success' ?>"><?= e(vnd($totalDue)) ?></div></div></div></div></div>

<h2 class="h5">Hóa đơn cần thanh toán</h2>
<div class="card mb-4"><div class="table-responsive"><table class="table mb-0">
<thead class="table-light"><tr><th>Hóa đơn</th><th>Kỳ</th><th>Hạn</th><th class="num">Còn nợ</th><th>Trạng thái</th><th style="min-width:320px">Thanh toán</th></tr></thead><tbody>
<?php foreach ($due as $i): ?><tr class="<?= $focus === (int)$i['id'] ? 'table-success' : '' ?>">
  <td><a href="invoices.php?id=<?= (int)$i['id'] ?>"><?= e($i['invoice_no'] ?: '#' . $i['id']) ?></a><div class="small text-muted">Phòng <?= e($i['room_code']) ?></div></td>
  <td><?= e(per($i['period'])) ?></td><td class="<?= $i['status'] === 'OVERDUE' ? 'text-danger' : '' ?>"><?= d($i['due_date']) ?></td>
  <td class="num fw-semibold"><?= e(vnd($i['balance'])) ?></td><td><?= badge('invoice', $i['status']) ?></td>
  <td><?php if ($i['is_primary']): ?>
    <form method="post" id="payForm<?= (int)$i['id'] ?>" class="row g-1" <?= confirm_attr('Xác nhận thanh toán hóa đơn này?') ?>><?= csrf_field() ?><input type="hidden" name="do" value="pay"><input type="hidden" name="invoice_id" value="<?= (int)$i['id'] ?>">
      <div class="col-5"><?= select('method', PAY_METHODS, 'BANK_TRANSFER', 'class="form-select-sm"') ?></div>
      <div class="col-4"><input name="amount" id="amt<?= (int)$i['id'] ?>" class="form-control form-control-sm" inputmode="numeric" placeholder="<?= e(num($i['balance'])) ?>" title="Để trống = trả hết"></div>
      <div class="col-3"><button class="btn btn-sm btn-success w-100">Trả</button></div>
      <div class="col-12"><button type="button" class="btn btn-sm btn-primary w-100" data-qr data-qr-no="<?= e($i['invoice_no'] ?: 'HD' . $i['id']) ?>" data-qr-balance="<?= (int)$i['balance'] ?>" data-qr-amount-input="amt<?= (int)$i['id'] ?>" data-qr-form="payForm<?= (int)$i['id'] ?>"><i class="bi bi-qr-code"></i> Thanh toán bằng mã QR</button></div>
      <div class="col-12"><input name="reference_code" class="form-control form-control-sm" placeholder="Mã giao dịch (nếu có)" maxlength="100"></div>
    </form>
    <?php else: ?><span class="small text-muted">Chỉ người đứng tên hợp đồng được thanh toán.</span><?php endif; ?></td>
</tr><?php endforeach; if (!$due) echo '<tr><td colspan="6" class="text-center text-muted py-4">Bạn không có hóa đơn nào cần thanh toán 🎉</td></tr>'; ?>
</tbody></table></div></div>

<?php qr_modal(); ?>
<h2 class="h5">Lịch sử thanh toán</h2>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0">
<thead class="table-light"><tr><th>Thời gian</th><th>Hóa đơn</th><th>Phòng</th><th>Hình thức</th><th>Mã giao dịch</th><th class="num">Số tiền</th></tr></thead><tbody>
<?php foreach ($hist as $h): ?><tr><td><?= dt($h['paid_at']) ?></td><td><?= e($h['invoice_no']) ?> <span class="small text-muted">(<?= e(per($h['period'])) ?>)</span></td><td><?= e($h['room_code']) ?></td>
  <td><?= badge('method', $h['method']) ?></td><td class="small"><?= e($h['reference_code']) ?></td><td class="num"><?= e(vnd($h['amount'])) ?></td></tr>
<?php endforeach; if (!$hist) echo '<tr><td colspan="6" class="text-center text-muted py-3">Chưa có giao dịch nào.</td></tr>'; ?>
</tbody></table></div></div>
<?php c_footer();
