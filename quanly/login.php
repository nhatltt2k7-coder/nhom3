<?php
require __DIR__ . '/inc/bootstrap.php';
if (user()) redirect('index.php');

$err = '';
$demo = [];
try {
    $demo = rows('SELECT email, full_name, role FROM users WHERE is_active = 1 ORDER BY FIELD(role, \'OWNER\', \'MANAGER\', \'STAFF\'), id');
} catch (Throwable $e) { $demo = []; }
if (is_post()) {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    try {
        $u = row('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$u || !$u['is_active']) {
            $err = 'Sai email hoặc mật khẩu.';
        } elseif (!password_verify($pass, $u['password_hash'])) {
            $err = 'Sai email hoặc mật khẩu.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['full_name'], 'role' => $u['role']];
            redirect('index.php');
        }
    } catch (Throwable $e) {
        $err = 'Không kết nối được cơ sở dữ liệu: ' . $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập · <?= e(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center" style="min-height:100vh">
<div class="container" style="max-width:420px">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <h1 class="h4 text-center mb-4"><?= e(APP_NAME) ?></h1>
      <?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Email</label>
          <input type="email" name="email" id="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" required autofocus></div>
        <div class="mb-3"><label class="form-label">Mật khẩu</label>
          <input type="password" name="password" id="password" class="form-control" required></div>
        <button class="btn btn-primary w-100">Đăng nhập</button>
      </form>
      <?php if ($demo): ?>
      <hr class="my-4">
      <div class="small fw-semibold mb-2">Tài khoản mẫu <span class="text-muted fw-normal">(bấm để điền vào ô đăng nhập)</span></div>
      <div class="list-group list-group-flush border rounded">
        <?php foreach ($demo as $d): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center gap-2 small">
          <div class="text-break">
            <div><?= e($d['email']) ?> <span class="badge text-bg-<?= e(LABELS['role'][$d['role']][1] ?? 'secondary') ?>"><?= e(label('role', $d['role'])) ?></span></div>
            <div class="text-muted">Mật khẩu: 123456</div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0 fill-login" data-email="<?= e($d['email']) ?>" data-pass="123456">Dùng</button>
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
      <div class="text-center mt-3 small"><a href="khachhang/login.php">Cổng dành cho khách hàng</a></div>
    </div>
  </div>
</div>
</body>
</html>
