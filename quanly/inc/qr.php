<?php
// Tạo mã QR chuyển khoản theo số tiền (chuẩn VietQR, ảnh dựng bởi img.vietqr.io).
// Dùng chung cho admin/staff (payments.php, invoice.php) và khách hàng (khachhang/payments.php).
//
// Cách dùng trong trang:
//   1) Gọi qr_modal() một lần trước render_footer()/c_footer().
//   2) Đặt nút:  <button type="button" data-qr data-qr-no="HD-2026-001" data-qr-balance="1500000"
//                        data-qr-amount-input="amt" data-qr-form="payForm">Tạo mã QR</button>
//      - data-qr-no              : số hóa đơn (làm nội dung chuyển khoản)
//      - data-qr-balance         : số còn nợ (tối đa được tạo QR)
//      - data-qr-amount-input    : id ô nhập số tiền; để trống ô = dùng số còn nợ
//      - data-qr-invoice-select  : id <select> chọn hóa đơn (mỗi option có data-no, data-bal)
//      - data-qr-form            : id form ghi nhận thanh toán, để nút "Đã nhận tiền" gửi form

function qr_configured() {
    return QR_ACCOUNT_NO !== '' && QR_ACCOUNT_NO !== '0123456789';
}

function qr_modal() {
    static $done = false;
    if ($done) return;
    $done = true;
    $cfg = json_encode(['bank' => QR_BANK, 'acc' => QR_ACCOUNT_NO, 'name' => QR_ACCOUNT_NAME], JSON_UNESCAPED_UNICODE);
    $isStaff = (bool)user();
    $confirmText = $isStaff ? 'Đã nhận tiền – ghi nhận thanh toán' : 'Tôi đã chuyển khoản';
    ?>
<div class="modal fade no-print" id="qrModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header py-2"><h2 class="modal-title h6 mb-0"><i class="bi bi-qr-code"></i> Quét mã để thanh toán</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body text-center">
        <div id="qrLoading" class="text-muted small py-4">Đang tạo mã QR…</div>
        <img id="qrImg" alt="Mã QR thanh toán" class="img-fluid d-none" style="max-width:260px">
        <div id="qrErr" class="alert alert-warning small d-none mt-2 mb-0">Không tải được mã QR (cần Internet). Hãy chuyển khoản theo thông tin bên dưới.</div>
        <div class="h4 text-success my-2" id="qrAmount"></div>
        <table class="table table-sm small text-start mb-0">
          <tr><th class="text-muted fw-normal">Ngân hàng</th><td id="qrBank"></td></tr>
          <tr><th class="text-muted fw-normal">Số tài khoản</th><td id="qrAcc"></td></tr>
          <tr><th class="text-muted fw-normal">Chủ tài khoản</th><td id="qrName"></td></tr>
          <tr><th class="text-muted fw-normal">Nội dung</th><td id="qrInfo" class="fw-semibold"></td></tr>
        </table>
        <?php if (!qr_configured()): ?><div class="alert alert-danger small mt-2 mb-0">Chưa cấu hình tài khoản nhận tiền thật. Sửa <code>QR_BANK</code>, <code>QR_ACCOUNT_NO</code>, <code>QR_ACCOUNT_NAME</code> trong <code>config.php</code>.</div><?php endif; ?>
      </div>
      <div class="modal-footer py-2 justify-content-between">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button type="button" class="btn btn-sm btn-success d-none" id="qrConfirm"><?= e($confirmText) ?></button>
      </div>
    </div>
  </div>
</div>
<?php
    add_js(<<<JS
(function(){
  var CFG = $cfg;
  var el = document.getElementById('qrModal');
  if (!el || typeof bootstrap === 'undefined') return;
  var modal = new bootstrap.Modal(el), form = null, amount = 0;
  function \$(id){ return document.getElementById(id); }
  function vnd(n){ return n.toString().replace(/\\B(?=(\\d{3})+(?!\\d))/g, '.') + ' đ'; }

  document.addEventListener('click', function(ev){
    var b = ev.target.closest('[data-qr]'); if (!b) return;
    var no = b.dataset.qrNo || '', bal = parseInt(b.dataset.qrBalance, 10) || 0;
    if (b.dataset.qrInvoiceSelect) {
      var s = \$(b.dataset.qrInvoiceSelect);
      if (!s || !s.value) { alert('Hãy chọn hóa đơn trước.'); return; }
      var o = s.options[s.selectedIndex]; no = o.dataset.no || ''; bal = parseInt(o.dataset.bal, 10) || 0;
    }
    var amt = bal;
    if (b.dataset.qrAmountInput) {
      var inp = \$(b.dataset.qrAmountInput);
      if (inp && inp.value.trim() !== '') amt = parseInt(inp.value.replace(/[.,\\s]/g, ''), 10) || 0;
    }
    if (amt <= 0) { alert('Hãy nhập số tiền lớn hơn 0.'); return; }
    if (bal > 0 && amt > bal) { alert('Số tiền vượt quá số còn nợ (' + vnd(bal) + ').'); return; }

    var info = (no || 'THANH TOAN').replace(/[^A-Za-z0-9 ]/g, '').trim().substring(0, 25);
    var url = 'https://img.vietqr.io/image/' + encodeURIComponent(CFG.bank) + '-' + encodeURIComponent(CFG.acc) +
              '-compact2.png?amount=' + amt + '&addInfo=' + encodeURIComponent(info) + '&accountName=' + encodeURIComponent(CFG.name);
    amount = amt; form = b.dataset.qrForm ? \$(b.dataset.qrForm) : null;
    \$('qrAmount').textContent = vnd(amt);
    \$('qrBank').textContent = CFG.bank; \$('qrAcc').textContent = CFG.acc; \$('qrName').textContent = CFG.name; \$('qrInfo').textContent = info;
    \$('qrConfirm').classList.toggle('d-none', !form);
    var img = \$('qrImg'); img.classList.add('d-none'); \$('qrErr').classList.add('d-none'); \$('qrLoading').classList.remove('d-none');
    img.onload  = function(){ \$('qrLoading').classList.add('d-none'); img.classList.remove('d-none'); };
    img.onerror = function(){ \$('qrLoading').classList.add('d-none'); \$('qrErr').classList.remove('d-none'); };
    img.src = url;
    modal.show();
  });

  \$('qrConfirm').addEventListener('click', function(){
    if (!form) return;
    if (form.elements['method']) form.elements['method'].value = 'BANK_TRANSFER';
    if (form.elements['amount'])  form.elements['amount'].value = amount;
    form.submit();
  });
})();
JS
    );
}
