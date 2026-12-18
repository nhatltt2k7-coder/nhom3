<?php
require __DIR__ . '/inc.php';
if (tenant()) redirect('index.php');

$err = '';
$demo = [];
try {
    $demo = rows('SELECT a.email, t.full_name FROM tenant_accounts a JOIN tenants t ON t.id = a.tenant_id WHERE a.is_active = 1 ORDER BY a.id');
} catch (Throwable $e) { $demo = []; }
if (is_post()) {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    try {
        $a = row('SELECT a.*, t.full_name FROM tenant_accounts a JOIN tenants t ON t.id = a.tenant_id WHERE a.email = ?', [$email]);
        if (!$a || !$a['is_active'] || !password_verify($pass, $a['password_hash'])) {
            $err = 'Sai email hoặc mật khẩu.';
        } else {
            session_regenerate_id(true);
            $_SESSION['tenant'] = ['id' => (int)$a['tenant_id'], 'account_id' => (int)$a['id'], 'name' => $a['full_name'], 'email' => $a['email']];
            q('UPDATE tenant_accounts SET last_login_at = NOW() WHERE id = ?', [$a['id']]);
            redirect('index.php');
        }
    } catch (Throwable $e) {
        $err = 'Không kết nối được cơ sở dữ liệu (đã chạy 03_customer_portal.sql chưa?): ' . $e->getMessage();
    }
}
auth_header('Đăng nhập khách hàng');
?>
<div class="container d-flex align-items-center" style="max-width:420px;min-height:100vh">
  <div class="card shadow-sm w-100"><div class="card-body p-4">
    <h1 class="h4 text-center mb-1"><?= e(APP_NAME) ?></h1>
    <p class="text-center text-muted mb-4">Đăng nhập khách hàng</p>
    <?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Email</label>
        <input type="email" name="email" id="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" required autofocus></div>
      <div class="mb-3"><label class="form-label">Mật khẩu</label>
        <input type="password" name="password" id="password" class="form-control" required></div>
      <button class="btn btn-success w-100">Đăng nhập</button>
    </form>
      <?php if ($demo): ?>
      <hr class="my-4">
      <div class="small fw-semibold mb-2">Tài khoản mẫu <span class="text-muted fw-normal">(bấm để điền vào ô đăng nhập)</span></div>
      <div class="list-group list-group-flush border rounded">
        <?php foreach ($demo as $d): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center gap-2 small">
          <div class="text-break">
            <div><?= e($d['email']) ?> <span class="text-muted">· <?= e($d['full_name']) ?></span></div>
            <div class="text-muted">Mật khẩu: 123456</div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-success flex-shrink-0 fill-login" data-email="<?= e($d['email']) ?>" data-pass="123456">Dùng</button>
        </div>
        <?php endforeach; ?>
      </div>
      <script>
      document.querySelectorAll('.fill-login').forEach(function (b) {
        b.addEventListener('click', function () {
          document.getElementById('email').value = b.dataset.email;
          document.getElementById('password').value = b.dataset.pass;
          document.getElementById('password').focus();
        });
      });
      </script>
      <?php endif; ?>
    <div class="text-center mt-3 small">Chưa có tài khoản? <a href="register.php">Đăng ký</a><br>
      <a href="rooms.php">Xem phòng còn trống</a> · <a href="../login.php" class="text-muted">Dành cho chủ trọ/nhân viên</a></div>
  </div></div>
</div>
</body></html>
