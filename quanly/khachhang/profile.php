<?php
require __DIR__ . '/inc.php';
require_tenant();

if (is_post()) {
    $do = post('do');
    if ($do === 'info') {
        run(function () {
            if (post('full_name') === '' || post('phone') === '') throw new Exception('Vui lòng nhập họ tên và số điện thoại.');
            q('UPDATE tenants SET full_name=?, phone=?, zalo_id=?, preferred_channel=? WHERE id=?',
              [post('full_name'), post('phone'), nul(post('zalo_id')), post('preferred_channel'), tid()]);
            $_SESSION['tenant']['name'] = post('full_name');
        }, 'Đã cập nhật thông tin.', 'profile.php');
    } elseif ($do === 'password') {
        run(function () {
            $a = row('SELECT password_hash FROM tenant_accounts WHERE id = ?', [(int)tenant()['account_id']]);
            if (!$a || !password_verify((string)($_POST['old'] ?? ''), $a['password_hash'])) throw new Exception('Mật khẩu hiện tại không đúng.');
            $n = (string)($_POST['new'] ?? '');
            if (mb_strlen($n) < 6) throw new Exception('Mật khẩu mới cần tối thiểu 6 ký tự.');
            if ($n !== (string)($_POST['new2'] ?? '')) throw new Exception('Mật khẩu nhập lại không khớp.');
            q('UPDATE tenant_accounts SET password_hash = ? WHERE id = ?', [password_hash($n, PASSWORD_DEFAULT), (int)tenant()['account_id']]);
        }, 'Đã đổi mật khẩu.', 'profile.php');
    }
}
$t = row('SELECT * FROM tenants WHERE id = ?', [tid()]);
c_header('Tài khoản của tôi');
?>
<div class="row g-3">
  <div class="col-lg-6"><div class="card"><div class="card-header">Thông tin cá nhân</div><div class="card-body">
    <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="do" value="info">
      <div class="col-12"><label class="form-label">Họ và tên</label><input name="full_name" class="form-control" value="<?= e(old('full_name', $t['full_name'])) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Số điện thoại</label><input name="phone" class="form-control" value="<?= e(old('phone', $t['phone'])) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Zalo</label><input name="zalo_id" class="form-control" value="<?= e(old('zalo_id', $t['zalo_id'])) ?>"></div>
      <div class="col-12"><label class="form-label">Kênh nhận thông báo</label><?= select('preferred_channel', options('channel'), old('preferred_channel', $t['preferred_channel'])) ?></div>
      <div class="col-12 text-muted small">Email đăng nhập: <?= e(tenant()['email']) ?></div>
      <div class="col-12"><button class="btn btn-success">Lưu</button></div>
    </form></div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-header">Đổi mật khẩu</div><div class="card-body">
    <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="do" value="password">
      <div class="col-12"><label class="form-label">Mật khẩu hiện tại</label><input type="password" name="old" class="form-control" required></div>
      <div class="col-12"><label class="form-label">Mật khẩu mới</label><input type="password" name="new" class="form-control" minlength="6" required></div>
      <div class="col-12"><label class="form-label">Nhập lại mật khẩu mới</label><input type="password" name="new2" class="form-control" minlength="6" required></div>
      <div class="col-12"><button class="btn btn-outline-success">Đổi mật khẩu</button></div>
    </form></div></div></div>
</div>
<?php c_footer();
