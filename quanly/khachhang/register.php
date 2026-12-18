<?php
require __DIR__ . '/inc.php';
if (tenant()) redirect('index.php');

$err = '';
if (is_post()) {
    csrf_check();
    try {
        $name  = post('full_name'); $phone = post('phone'); $email = post('email');
        $nid   = nul(post('national_id')); $pw = (string)($_POST['password'] ?? ''); $pw2 = (string)($_POST['password2'] ?? '');
        if ($name === '' || $phone === '' || $email === '') throw new Exception('Vui lòng nhập họ tên, số điện thoại và email.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Email không hợp lệ.');
        if (!preg_match('/^[0-9+ ]{9,15}$/', $phone)) throw new Exception('Số điện thoại không hợp lệ.');
        if (mb_strlen($pw) < 6) throw new Exception('Mật khẩu cần tối thiểu 6 ký tự.');
        if ($pw !== $pw2) throw new Exception('Mật khẩu nhập lại không khớp.');
        if (val('SELECT COUNT(*) FROM tenant_accounts WHERE email = ?', [$email])) throw new Exception('Email này đã có tài khoản.');

        tx(function () use ($name, $phone, $email, $nid, $pw) {
            $existing = $nid ? row('SELECT id, phone FROM tenants WHERE national_id = ? FOR UPDATE', [$nid]) : null;
            if ($existing) {
                // Khách đã có hồ sơ (do chủ trọ nhập): chỉ nối tài khoản khi CCCD và số điện thoại cùng khớp.
                $same = preg_replace('/\D/', '', (string)$existing['phone']) === preg_replace('/\D/', '', $phone);
                if (!$same) throw new Exception('CCCD này đã có hồ sơ nhưng số điện thoại không khớp. Hãy liên hệ chủ trọ để được cấp tài khoản.');
                if (val('SELECT COUNT(*) FROM tenant_accounts WHERE tenant_id = ?', [$existing['id']])) throw new Exception('Hồ sơ khách thuê này đã có tài khoản.');
                $tenantId = (int)$existing['id'];
            } else {
                q('INSERT INTO tenants (full_name, gender, date_of_birth, phone, email, zalo_id, national_id, preferred_channel) VALUES (?,?,?,?,?,?,?,?)',
                  [$name, nul(post('gender')), nul(post('date_of_birth')), $phone, $email, $phone, $nid, 'ZALO']);
                $tenantId = insert_id();
            }
            q('INSERT INTO tenant_accounts (tenant_id, email, password_hash) VALUES (?,?,?)', [$tenantId, $email, password_hash($pw, PASSWORD_DEFAULT)]);
        });
        flash('success', 'Đăng ký thành công. Hãy đăng nhập.');
        redirect('login.php');
    } catch (Throwable $e) {
        $err = err_text($e);
    }
}
auth_header('Đăng ký tài khoản');
?>
<div class="container py-4" style="max-width:560px">
  <div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 text-center mb-1"><?= e(APP_NAME) ?></h1>
    <p class="text-center text-muted mb-4">Đăng ký tài khoản khách hàng</p>
    <?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
    <form method="post" class="row g-3"><?= csrf_field() ?>
      <div class="col-12"><label class="form-label">Họ và tên *</label><input name="full_name" class="form-control" value="<?= e(old('full_name')) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Số điện thoại *</label><input name="phone" class="form-control" value="<?= e(old('phone')) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Email (dùng để đăng nhập) *</label><input type="email" name="email" class="form-control" value="<?= e(old('email')) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Giới tính</label><?= select('gender', options('gender'), old('gender'), '', '— chọn —') ?></div>
      <div class="col-md-6"><label class="form-label">Ngày sinh</label><input type="date" name="date_of_birth" class="form-control" value="<?= e(old('date_of_birth')) ?>"></div>
      <div class="col-12"><label class="form-label">CCCD/CMND</label><input name="national_id" class="form-control" value="<?= e(old('national_id')) ?>">
        <div class="form-text">Nếu bạn đang thuê và chủ trọ đã nhập hồ sơ, nhập đúng CCCD + số điện thoại đã đăng ký để nối vào hồ sơ cũ.</div></div>
      <div class="col-md-6"><label class="form-label">Mật khẩu *</label><input type="password" name="password" class="form-control" minlength="6" required></div>
      <div class="col-md-6"><label class="form-label">Nhập lại mật khẩu *</label><input type="password" name="password2" class="form-control" minlength="6" required></div>
      <div class="col-12"><button class="btn btn-success w-100">Đăng ký</button></div>
    </form>
    <div class="text-center mt-3 small">Đã có tài khoản? <a href="login.php">Đăng nhập</a></div>
  </div></div>
</div>
</body></html>
