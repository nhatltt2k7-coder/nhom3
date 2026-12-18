<?php
// Khung giao diện: thanh bên + nội dung. Dùng Bootstrap 5 qua CDN.
function add_js($code) { $GLOBALS['__js'][] = $code; }

function nav_items() {
    $n = [
        ['index.php',         'Tổng quan',        'bi-speedometer2'],
        ['rooms.php',         'Phòng',            'bi-door-open'],
        ['tenants.php',       'Khách thuê',       'bi-people'],
        ['rental_requests.php','Yêu cầu thuê phòng','bi-inbox'],
        ['contracts.php',     'Hợp đồng',         'bi-file-earmark-text'],
        ['meters.php',        'Chỉ số điện nước', 'bi-lightning-charge'],
        ['invoices.php',      'Hóa đơn',          'bi-receipt'],
        ['payments.php',      'Thanh toán',       'bi-cash-coin'],
        ['maintenance.php',   'Sửa chữa',         'bi-tools'],
        ['notifications.php', 'Thông báo',        'bi-bell'],
        ['reports.php',       'Báo cáo',          'bi-graph-up'],
    ];
    if (is_manager()) {
        $n[] = ['properties.php', 'Cơ sở',   'bi-building'];
        $n[] = ['services.php',   'Dịch vụ', 'bi-plug'];
    }
    if (is_owner()) $n[] = ['users.php', 'Người dùng', 'bi-person-gear'];
    return $n;
}

function render_header($title, $active = null) {
    $active = $active ?: basename($_SERVER['SCRIPT_NAME']);
    $u = user();
    ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  body{background:#f4f6f9}
  .sidebar{width:230px;min-height:100vh;flex-shrink:0}
  .sidebar .nav-link{color:rgba(255,255,255,.7);border-radius:.4rem;padding:.5rem .75rem}
  .sidebar .nav-link:hover{color:#fff;background:rgba(255,255,255,.08)}
  .sidebar .nav-link.active{color:#fff;background:#0d6efd}
  .sidebar .nav-link i{width:1.4rem;display:inline-block}
  .table td,.table th{vertical-align:middle}
  .stat{border-left:4px solid var(--bs-primary)}
  .num{text-align:right;white-space:nowrap}
  @media print{.no-print,.sidebar,.navbar{display:none!important}main{padding:0!important}body{background:#fff}.card{border:0!important}}
</style>
</head>
<body>
<nav class="navbar bg-dark d-lg-none no-print" data-bs-theme="dark">
  <div class="container-fluid">
    <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#side"><span class="navbar-toggler-icon"></span></button>
    <span class="navbar-brand mb-0"><?= e(APP_NAME) ?></span>
  </div>
</nav>
<div class="d-flex">
  <div class="offcanvas-lg offcanvas-start sidebar text-bg-dark p-3 d-flex flex-column" id="side">
    <a href="index.php" class="fs-5 fw-semibold text-white text-decoration-none mb-3"><i class="bi bi-houses me-2"></i><?= e(APP_NAME) ?></a>
    <ul class="nav nav-pills flex-column gap-1 mb-auto">
      <?php foreach (nav_items() as $it): ?>
        <li><a class="nav-link <?= $active === $it[0] ? 'active' : '' ?>" href="<?= e($it[0]) ?>"><i class="bi <?= e($it[2]) ?>"></i><?= e($it[1]) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($u): ?>
    <div class="border-top border-secondary pt-3 mt-3 small">
      <div class="text-white"><?= e($u['name']) ?></div>
      <div class="mb-1"><?= badge('role', $u['role']) ?></div>
      <div class="text-white-50 mb-2"><i class="bi bi-building"></i> <?= e(scope_label()) ?></div>
      <a class="text-white-50 me-3" href="profile.php">Đổi mật khẩu</a>
      <a class="text-white-50" href="logout.php">Đăng xuất</a>
    </div>
    <?php endif; ?>
  </div>
  <main class="flex-grow-1 p-3 p-lg-4" style="min-width:0">
    <h1 class="h4 mb-3"><?= e($title) ?></h1>
    <?php
    if (!empty($_SESSION['flash'])) {
        foreach ($_SESSION['flash'] as $f) {
            echo '<div class="alert alert-' . e($f[0]) . ' alert-dismissible fade show no-print">' . nl2br(e($f[1])) .
                 '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
        unset($_SESSION['flash']);
    }
}

function render_footer() {
    ?>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($GLOBALS['__js'])) { echo "<script>\n" . implode("\n", $GLOBALS['__js']) . "\n</script>\n"; } ?>
</body>
</html>
<?php
}
