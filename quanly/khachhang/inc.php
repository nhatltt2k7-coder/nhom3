<?php
// Dùng chung cho cổng khách hàng: phiên đăng nhập của khách + khung giao diện.
require_once __DIR__ . '/../inc/bootstrap.php';

const RR_LABELS = ['PENDING' => ['Chờ duyệt', 'warning'], 'APPROVED' => ['Đã duyệt', 'success'], 'REJECTED' => ['Từ chối', 'danger'], 'CANCELLED' => ['Đã hủy', 'secondary']];
function rr_badge($s) { $x = RR_LABELS[$s ?? ''] ?? [(string)$s, 'secondary']; return '<span class="badge text-bg-' . $x[1] . '">' . e($x[0]) . '</span>'; }

function tenant() { return isset($_SESSION['tenant']) ? $_SESSION['tenant'] : null; }
function tid() { return (int)tenant()['id']; }
function require_tenant() {
    if (!tenant()) redirect('login.php');
    csrf_check();
}

// Hợp đồng mà khách là người đứng tên hoặc người ở cùng.
function my_contracts($onlyActive = false) {
    return rows('SELECT c.*, r.room_code, r.floor_no, r.area_m2, r.property_id, p.name AS property_name, p.address, ct.is_primary, ct.move_in_date, ct.move_out_date
        FROM contract_tenants ct JOIN contracts c ON c.id = ct.contract_id JOIN rooms r ON r.id = c.room_id JOIN properties p ON p.id = r.property_id
        WHERE ct.tenant_id = ?' . ($onlyActive ? " AND c.status = 'ACTIVE'" : " AND c.status <> 'DRAFT'") . ' ORDER BY c.start_date DESC', [tid()]);
}

function nav_customer() {
    return [
        ['index.php',         'Tổng quan',          'bi-speedometer2'],
        ['rooms.php',         'Tìm phòng trống',    'bi-search'],
        ['contracts.php',     'Hợp đồng của tôi',   'bi-file-earmark-text'],
        ['invoices.php',      'Hóa đơn trong tháng', 'bi-receipt'],
        ['payments.php',      'Thanh toán',         'bi-cash-coin'],
        ['meters.php',        'Chỉ số điện nước',   'bi-lightning-charge'],
        ['maintenance.php',   'Yêu cầu sửa chữa',   'bi-tools'],
        ['notifications.php', 'Thông báo chung',    'bi-bell'],
    ];
}

function c_header($title, $active = null) {
    $active = $active ?: basename($_SERVER['SCRIPT_NAME']);
    $t = tenant();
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
  .sidebar .nav-link.active{color:#fff;background:#198754}
  .sidebar .nav-link i{width:1.4rem;display:inline-block}
  .table td,.table th{vertical-align:middle}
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
    <a href="index.php" class="fs-5 fw-semibold text-white text-decoration-none mb-1"><i class="bi bi-houses me-2"></i><?= e(APP_NAME) ?></a>
    <div class="small text-success mb-3">Cổng khách hàng</div>
    <ul class="nav nav-pills flex-column gap-1 mb-auto">
      <?php foreach (nav_customer() as $it): ?>
        <li><a class="nav-link <?= $active === $it[0] ? 'active' : '' ?>" href="<?= e($it[0]) ?>"><i class="bi <?= e($it[2]) ?>"></i><?= e($it[1]) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($t): ?>
    <div class="border-top border-secondary pt-3 mt-3 small">
      <div class="text-white"><?= e($t['name']) ?></div>
      <div class="text-white-50 mb-2"><?= e($t['email']) ?></div>
      <a class="text-white-50 me-3" href="profile.php">Tài khoản</a>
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

function c_footer() {
    ?>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($GLOBALS['__js'])) { echo "<script>\n" . implode("\n", $GLOBALS['__js']) . "\n</script>\n"; } ?>
</body>
</html>
<?php
}

// Trang đăng nhập / đăng ký (không có thanh bên).
function auth_header($title) {
    ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php
}
