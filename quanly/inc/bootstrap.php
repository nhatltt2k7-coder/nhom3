<?php
// Hàm dùng chung: kết nối DB, định dạng, xác thực, nhãn trạng thái.
require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('qlnt');
    session_start();
}
date_default_timezone_set(APP_TZ);
mb_internal_encoding('UTF-8');

/* ===================== DATABASE ===================== */
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}
function q($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function rows($sql, $params = []) { return q($sql, $params)->fetchAll(); }
function row($sql, $params = []) { $r = q($sql, $params)->fetch(); return $r ?: null; }
function val($sql, $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
function insert_id() { return (int)db()->lastInsertId(); }

// Gọi stored procedure, đọc hết mọi result set, trả về result set đầu tiên có cột.
function call_proc($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    $first = null;
    do {
        if ($st->columnCount() > 0) {
            $r = $st->fetchAll();
            if ($first === null) $first = $r;
        }
    } while ($st->nextRowset());
    $st->closeCursor();
    return $first ?: [];
}
function tx(callable $fn) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// Lấy thông báo lỗi dễ đọc từ exception (kể cả SIGNAL từ trigger/procedure).
function err_text($e) {
    if ($e instanceof PDOException && isset($e->errorInfo[1])) {
        $code = (int)$e->errorInfo[1];
        $msg  = (string)($e->errorInfo[2] ?? '');
        if ($code === 1644) return $msg;                                  // SIGNAL của trigger/procedure
        if ($code === 1062) return 'Dữ liệu bị trùng (mã/số đã tồn tại).';
        if ($code === 1451) return 'Không thể xóa/sửa vì còn dữ liệu liên quan.';
        if ($code === 1452) return 'Dữ liệu tham chiếu không tồn tại.';
        if ($code === 3819 || $code === 4025) return 'Dữ liệu không hợp lệ (vi phạm ràng buộc kiểm tra). ' . $msg;
        return $msg ?: $e->getMessage();
    }
    return $e->getMessage();
}

/* ===================== REQUEST / FLASH ===================== */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function g($k, $def = '') { return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $def; }
function post($k, $def = '') {
    if (!isset($_POST[$k])) return $def;
    return is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k];
}
// Giá trị form: ưu tiên dữ liệu vừa gửi (khi lưu lỗi), nếu không dùng giá trị hiện có.
function old($k, $def = '') {
    return (is_post() && isset($_POST[$k]) && is_string($_POST[$k])) ? $_POST[$k] : $def;
}
function nul($v) { $v = trim((string)$v); return $v === '' ? null : $v; }
function redirect($url) { header('Location: ' . $url); exit; }
function flash($type, $msg) { $_SESSION['flash'][] = [$type, $msg]; }

// Chạy một thao tác ghi. Thành công -> báo + chuyển trang; lỗi -> báo lỗi, trả false để trang vẽ lại form.
// Closure có thể trả về chuỗi URL để ghi đè nơi chuyển đến.
function run(callable $fn, $okMsg, $to) {
    try {
        $r = $fn();
        flash('success', $okMsg);
        redirect(is_string($r) && $r !== '' ? $r : $to);
    } catch (Throwable $e) {
        flash('danger', err_text($e));
        return false;
    }
}

function csrf_field() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}
function csrf_check() {
    if (is_post()) {
        $t = isset($_POST['_csrf']) ? (string)$_POST['_csrf'] : '';
        if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
            http_response_code(419);
            exit('Phiên làm việc đã hết hạn. Hãy quay lại và tải lại trang.');
        }
    }
}
function confirm_attr($msg) {
    return 'onsubmit="return confirm(' . e(json_encode($msg, JSON_UNESCAPED_UNICODE)) . ')"';
}

/* ===================== XÁC THỰC ===================== */
function user() { return isset($_SESSION['user']) ? $_SESSION['user'] : null; }
function is_manager() { $u = user(); return $u && in_array($u['role'], ['OWNER', 'MANAGER'], true); }
function is_owner() { $u = user(); return $u && $u['role'] === 'OWNER'; }
function require_login() {
    if (!user()) redirect('login.php');
    csrf_check();
}
function deny() {
    http_response_code(403);
    render_header('Không có quyền');
    echo '<div class="alert alert-danger">Bạn không có quyền thực hiện chức năng này.</div>';
    render_footer();
    exit;
}
// Lập/phát hành/chỉnh hóa đơn: mọi tài khoản nội bộ (kể cả nhân viên), nhưng dữ liệu luôn bị giới hạn theo cơ sở được gán (scope_*).
function can_make_invoice() { return (bool)user(); }
function require_manager() { require_login(); if (!is_manager()) deny(); }
function require_owner()   { require_login(); if (!is_owner())   deny(); }

/* ===================== ĐỊNH DẠNG ===================== */
function vnd($n) { return number_format((float)$n, 0, ',', '.') . ' đ'; }
function num($n, $dec = 0) { return number_format((float)$n, $dec, ',', '.'); }
function d($v)   { return $v ? date('d/m/Y', strtotime($v)) : '—'; }
function dt($v)  { return $v ? date('d/m/Y H:i', strtotime($v)) : '—'; }
function per($v) { return $v ? date('m/Y', strtotime($v)) : '—'; }
function ym_to_period($ym) {
    if (!preg_match('/^\d{4}-\d{2}$/', (string)$ym)) $ym = date('Y-m');
    return $ym . '-01';
}
function dtl_to_sql($v) { // datetime-local -> 'Y-m-d H:i:s'
    $v = trim((string)$v);
    return $v === '' ? null : str_replace('T', ' ', $v) . (strlen($v) === 16 ? ':00' : '');
}

/* ===================== NHÃN TRẠNG THÁI ===================== */
const LABELS = [
    'room'     => ['AVAILABLE' => ['Trống', 'success'], 'OCCUPIED' => ['Đang thuê', 'primary'], 'RESERVED' => ['Đã đặt cọc', 'warning'], 'MAINTENANCE' => ['Bảo trì', 'secondary']],
    'contract' => ['DRAFT' => ['Nháp', 'secondary'], 'ACTIVE' => ['Đang hiệu lực', 'success'], 'EXPIRED' => ['Hết hạn', 'warning'], 'TERMINATED' => ['Đã chấm dứt', 'dark']],
    'deposit'  => ['PENDING' => ['Chưa nhận', 'warning'], 'HELD' => ['Đang giữ', 'info'], 'REFUNDED' => ['Đã hoàn', 'success'], 'FORFEITED' => ['Bị tịch thu', 'danger']],
    'invoice'  => ['DRAFT' => ['Nháp', 'secondary'], 'ISSUED' => ['Đã phát hành', 'info'], 'PARTIAL' => ['Trả một phần', 'warning'], 'PAID' => ['Đã thanh toán', 'success'], 'OVERDUE' => ['Quá hạn', 'danger'], 'CANCELLED' => ['Đã hủy', 'dark']],
    'method'   => ['CASH' => ['Tiền mặt', 'secondary'], 'BANK_TRANSFER' => ['Chuyển khoản', 'primary'], 'MOMO' => ['MoMo', 'danger'], 'ZALOPAY' => ['ZaloPay', 'info'], 'VNPAY' => ['VNPay', 'info'], 'OTHER' => ['Khác', 'secondary']],
    'priority' => ['LOW' => ['Thấp', 'secondary'], 'MEDIUM' => ['Trung bình', 'info'], 'HIGH' => ['Cao', 'warning'], 'URGENT' => ['Khẩn cấp', 'danger']],
    'mstatus'  => ['OPEN' => ['Mới', 'danger'], 'ASSIGNED' => ['Đã giao', 'info'], 'IN_PROGRESS' => ['Đang xử lý', 'warning'], 'COMPLETED' => ['Hoàn tất', 'success'], 'REJECTED' => ['Từ chối', 'dark'], 'CANCELLED' => ['Đã hủy', 'secondary']],
    'category' => ['ELECTRICAL' => ['Điện', 'warning'], 'PLUMBING' => ['Nước', 'info'], 'AIR_CONDITIONER' => ['Máy lạnh', 'primary'], 'FURNITURE' => ['Nội thất', 'secondary'], 'INTERNET' => ['Internet', 'info'], 'STRUCTURE' => ['Kết cấu', 'dark'], 'OTHER' => ['Khác', 'secondary']],
    'notif'    => ['PENDING' => ['Chờ gửi', 'warning'], 'SENT' => ['Đã gửi', 'success'], 'FAILED' => ['Lỗi', 'danger']],
    'ntype'    => ['INVOICE' => ['Hóa đơn', 'primary'], 'PAYMENT_REMINDER' => ['Nhắc nợ', 'danger'], 'CONTRACT_EXPIRY' => ['Hết hạn HĐ', 'warning'], 'MAINTENANCE_UPDATE' => ['Sửa chữa', 'info'], 'GENERAL' => ['Chung', 'secondary']],
    'channel'  => ['ZALO' => ['Zalo', 'primary'], 'EMAIL' => ['Email', 'secondary'], 'SMS' => ['SMS', 'info']],
    'role'     => ['OWNER' => ['Chủ trọ', 'danger'], 'MANAGER' => ['Quản lý', 'primary'], 'STAFF' => ['Nhân viên', 'secondary']],
    'billing'  => ['METERED' => ['Theo công tơ', 'info'], 'FIXED_PER_ROOM' => ['Cố định/phòng', 'secondary'], 'PER_PERSON' => ['Theo đầu người', 'primary']],
    'ptype'    => ['BOARDING_HOUSE' => ['Dãy nhà trọ', 'secondary'], 'APARTMENT_BUILDING' => ['Chung cư mini', 'secondary']],
    'gender'   => ['MALE' => ['Nam', 'secondary'], 'FEMALE' => ['Nữ', 'secondary'], 'OTHER' => ['Khác', 'secondary']],
    'bearer'   => ['OWNER' => ['Chủ trọ', 'secondary'], 'TENANT' => ['Khách thuê', 'secondary']],
];
function label($group, $key) { return isset(LABELS[$group][$key]) ? LABELS[$group][$key][0] : (string)$key; }
function badge($group, $key) {
    if ($key === null || $key === '') return '';
    $x = isset(LABELS[$group][$key]) ? LABELS[$group][$key] : [(string)$key, 'secondary'];
    return '<span class="badge text-bg-' . $x[1] . '">' . e($x[0]) . '</span>';
}
function options($group) {
    $o = [];
    foreach (LABELS[$group] as $k => $v) $o[$k] = $v[0];
    return $o;
}
function select($name, $opts, $sel = null, $attr = '', $blank = null) {
    $cls = 'form-select';
    if (preg_match('/class="([^"]*)"/', $attr, $m)) { $cls .= ' ' . $m[1]; $attr = str_replace($m[0], '', $attr); }
    $h = '<select name="' . e($name) . '" class="' . $cls . '" ' . $attr . '>';
    if ($blank !== null) $h .= '<option value="">' . e($blank) . '</option>';
    foreach ($opts as $k => $v) {
        $h .= '<option value="' . e((string)$k) . '"' . ((string)$k === (string)$sel ? ' selected' : '') . '>' . e((string)$v) . '</option>';
    }
    return $h . '</select>';
}

/* ===================== TỰ BỔ SUNG CỘT THIẾU CỦA rental_requests ===================== */
// Nếu database được tạo từ bản 03_customer_portal.sql cũ (thiếu cột), tự thêm cột còn thiếu, mỗi phiên chỉ kiểm tra 1 lần.
function ensure_rental_requests_schema() {
    if (!empty($_SESSION['rr_schema_ok2'])) return;
    $want = [
        'status'             => "ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING'",
        'response_note'      => 'VARCHAR(500) NULL',
        'handled_by'         => 'BIGINT NULL',
        'handled_at'         => 'DATETIME NULL',
        'message'            => 'VARCHAR(500) NULL',
        'occupants'          => 'SMALLINT NOT NULL DEFAULT 1',
        'desired_start_date' => 'DATE NULL',
        'created_at'         => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
    ];
    try {
        $have = array_column(rows('SHOW COLUMNS FROM rental_requests'), 'Field');
        $byLower = [];
        foreach ($have as $h) $byLower[strtolower($h)] = $h;
        foreach ($want as $col => $def) {
            if (!isset($byLower[$col])) q("ALTER TABLE rental_requests ADD COLUMN `$col` $def");
            elseif ($byLower[$col] !== $col) q("ALTER TABLE rental_requests CHANGE COLUMN `" . $byLower[$col] . "` `$col` $def");  // sửa tên cột sai hoa/thường (vd. Status -> status)
        }
        $_SESSION['rr_schema_ok2'] = true;
    } catch (Throwable $e) {
        flash('danger', 'Không tự sửa được bảng rental_requests: ' . $e->getMessage());
    }
}

/* ===================== 1 KHÁCH = 1 PHÒNG ===================== */
// Trả về mã phòng mà khách đang ở / đang được giữ chỗ (null = khách chưa gắn với phòng nào).
// Tính: (a) đang là người ở trong hợp đồng ACTIVE/DRAFT; (b) yêu cầu thuê đã duyệt mà phòng còn đang giữ chỗ (RESERVED).
// $exceptContract / $exceptRoom: bỏ qua hợp đồng / phòng hiện đang thao tác (để khách được duyệt vẫn lập được hợp đồng cho đúng phòng đó).
function tenant_room_hold($tenantId, $exceptContract = 0, $exceptRoom = 0) {
    $c = val("SELECT r.room_code FROM contract_tenants ct JOIN contracts c ON c.id = ct.contract_id JOIN rooms r ON r.id = c.room_id
              WHERE ct.tenant_id = ? AND ct.move_out_date IS NULL AND c.status IN ('ACTIVE','DRAFT') AND c.id <> ? LIMIT 1", [$tenantId, $exceptContract]);
    if ($c !== null) return $c;
    return val("SELECT r.room_code FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id
                WHERE rr.tenant_id = ? AND rr.status = 'APPROVED' AND r.status = 'RESERVED' AND r.id <> ? LIMIT 1", [$tenantId, $exceptRoom]);
}

/* ===================== THÔNG BÁO (hàng đợi) ===================== */
// Xếp hàng 1 thông báo cho khách theo kênh ưa thích. Trả về id, hoặc null nếu khách chưa có thông tin liên lạc.
function queue_notification($tenantId, $type, $subject, $body, $invoiceId = null, $maintId = null) {
    $t = row('SELECT preferred_channel AS ch, notification_recipient(preferred_channel, zalo_id, phone, email) AS rcpt FROM tenants WHERE id = ?', [$tenantId]);
    if (!$t || !$t['rcpt']) return null;
    q('INSERT INTO notifications (tenant_id, invoice_id, maintenance_request_id, channel, notif_type, recipient, subject, body) VALUES (?,?,?,?,?,?,?,?)',
      [$tenantId, $invoiceId, $maintId, $t['ch'], $type, $t['rcpt'], $subject, $body]);
    return insert_id();
}

/* ===================== PHÂN QUYỀN THEO CƠ SỞ ===================== */
// Trả về null = thấy tất cả cơ sở; mảng id = chỉ các cơ sở được gán (mảng rỗng = không thấy gì).
//  OWNER: tất cả. MANAGER chưa gán cơ sở: tất cả. STAFF: chỉ cơ sở được gán trong user_properties.
function scope_ids() {
    static $c = false;
    if ($c !== false) return $c;
    $u = user();
    if (!$u || $u['role'] === 'OWNER') return $c = null;
    $ids = [];
    try {
        foreach (rows('SELECT property_id FROM user_properties WHERE user_id = ?', [(int)$u['id']]) as $r) $ids[] = (int)$r['property_id'];
    } catch (Throwable $e) { /* chưa chạy 04_phan_quyen_co_so.sql: STAFF không thấy gì */ }
    if (!$ids && $u['role'] === 'MANAGER') return $c = null;
    return $c = $ids;
}
function scope_list() { $s = scope_ids(); return $s ? implode(',', $s) : '0'; }
function scope_label() {
    $s = scope_ids();
    if ($s === null) return 'Tất cả cơ sở';
    if (!$s) return 'Chưa được gán cơ sở';
    return implode(', ', array_column(rows('SELECT name FROM properties WHERE id IN (' . scope_list() . ') ORDER BY id'), 'name'));
}
// Các hàm scope_* trả về mảnh SQL (điều kiện) để nối vào WHERE; cột truyền vào là cột của câu truy vấn.
function scope_in($col)       { return scope_ids() === null ? '1=1' : "$col IN (" . scope_list() . ")"; }
function scope_room($col)     { return scope_ids() === null ? '1=1' : "$col IN (SELECT id FROM rooms WHERE property_id IN (" . scope_list() . "))"; }
function scope_contract($col) { return scope_ids() === null ? '1=1' : "$col IN (SELECT c.id FROM contracts c JOIN rooms r ON r.id = c.room_id WHERE r.property_id IN (" . scope_list() . "))"; }
// Khách thuê thuộc phạm vi: có hợp đồng / yêu cầu thuê ở cơ sở của mình, hoặc chưa gắn với cơ sở nào (khách mới tạo, chưa có hợp đồng).
function scope_tenant($col) {
    if (scope_ids() === null) return '1=1';
    $l = scope_list();
    return "($col IN (SELECT ct.tenant_id FROM contract_tenants ct JOIN contracts c ON c.id = ct.contract_id JOIN rooms r ON r.id = c.room_id WHERE r.property_id IN ($l))
          OR $col IN (SELECT rr.tenant_id FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id WHERE r.property_id IN ($l))
          OR ($col NOT IN (SELECT tenant_id FROM contract_tenants) AND $col NOT IN (SELECT tenant_id FROM rental_requests)))";
}
function can_property($pid) { $s = scope_ids(); return $s === null || in_array((int)$pid, $s, true); }
function _can($table, $id, $cond) { return scope_ids() === null || (int)val("SELECT COUNT(*) FROM $table WHERE id = ? AND $cond", [(int)$id]) > 0; }
function can_room($id)     { return _can('rooms', $id, scope_in('property_id')); }
function can_service($id)  { return _can('services', $id, scope_in('property_id')); }
function can_contract($id) { return _can('contracts', $id, scope_room('room_id')); }
function can_invoice($id)  { return _can('invoices', $id, scope_contract('contract_id')); }
function can_maint($id)    { return _can('maintenance_requests', $id, scope_room('room_id')); }
function can_tenant($id)   { return _can('tenants', $id, scope_tenant('id')); }

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/qr.php';
