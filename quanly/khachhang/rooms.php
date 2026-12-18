<?php
// Tìm phòng còn trống (xem không cần đăng nhập) + gửi yêu cầu đăng ký thuê (cần đăng nhập).
require __DIR__ . '/inc.php';
ensure_rental_requests_schema();

if (is_post()) {
    require_tenant();
    $do = post('do');
    if ($do === 'request') {
        $rid = (int)post('room_id');
        run(function () use ($rid) {
            $room = row("SELECT r.*, p.name AS pname FROM rooms r JOIN properties p ON p.id = r.property_id WHERE r.id = ? AND p.is_active = 1", [$rid]);
            if (!$room) throw new Exception('Phòng không tồn tại.');
            if ($room['status'] === 'RESERVED') throw new Exception('Phòng ' . $room['room_code'] . ' đã có người đặt.');
            if ($room['status'] !== 'AVAILABLE') throw new Exception('Phòng này không còn trống.');
            $hold = tenant_room_hold(tid());
            if ($hold !== null) throw new Exception('Bạn đã có phòng ' . $hold . ' (đang thuê hoặc đã được duyệt). Mỗi khách chỉ được ở 1 phòng.');
            $start = post('desired_start_date');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || $start < date('Y-m-d')) throw new Exception('Ngày dự kiến vào ở không hợp lệ (phải từ hôm nay trở đi).');
            $occ = (int)post('occupants');
            if ($occ < 1 || $occ > (int)$room['max_occupants']) throw new Exception('Số người ở phải từ 1 đến ' . (int)$room['max_occupants'] . '.');
            if (val("SELECT COUNT(*) FROM rental_requests WHERE tenant_id = ? AND room_id = ? AND status = 'PENDING'", [tid(), $rid]))
                throw new Exception('Bạn đã gửi yêu cầu cho phòng này và đang chờ duyệt.');
            q('INSERT INTO rental_requests (tenant_id, room_id, desired_start_date, occupants, message) VALUES (?,?,?,?,?)',
              [tid(), $rid, $start, $occ, nul(mb_substr(post('message'), 0, 500))]);
        }, 'Đã gửi yêu cầu đăng ký thuê. Chủ trọ sẽ liên hệ với bạn.', 'rooms.php#mine');
    } elseif ($do === 'cancel') {
        run(function () {
            q("UPDATE rental_requests SET status = 'CANCELLED' WHERE id = ? AND tenant_id = ? AND status = 'PENDING'", [(int)post('id'), tid()]);
        }, 'Đã hủy yêu cầu.', 'rooms.php#mine');
    }
}

$props = [];
foreach (rows('SELECT id, name FROM properties WHERE is_active = 1 ORDER BY name') as $p) $props[$p['id']] = $p['name'];

$fp = g('property_id'); $fmin = g('min'); $fmax = g('max'); $fq = g('q'); $focc = g('occ'); $farea = g('area');
$where = ["r.status IN ('AVAILABLE','RESERVED')", 'p.is_active = 1']; $par = [];
if ($fp !== '')   { $where[] = 'r.property_id = ?'; $par[] = (int)$fp; }
if ($fmin !== '') { $where[] = 'r.base_rent >= ?';  $par[] = (float)$fmin; }
if ($fmax !== '') { $where[] = 'r.base_rent <= ?';  $par[] = (float)$fmax; }
if ($focc !== '') { $where[] = 'r.max_occupants >= ?'; $par[] = (int)$focc; }
if ($farea !== '') { $where[] = 'r.area_m2 >= ?'; $par[] = (float)$farea; }
if ($fq !== '')   { $where[] = '(r.room_code LIKE ? OR r.description LIKE ? OR p.address LIKE ? OR p.district LIKE ? OR CAST(r.amenities AS CHAR) LIKE ?)'; $l = '%' . $fq . '%'; array_push($par, $l, $l, $l, $l, $l); }
$list = rows('SELECT r.*, p.name AS pname, p.address, p.ward, p.district, p.city FROM rooms r JOIN properties p ON p.id = r.property_id WHERE '
    . implode(' AND ', $where) . ' ORDER BY r.base_rent, p.name, r.room_code LIMIT 200', $par);

$my = tenant() ? rows('SELECT rr.*, r.room_code, p.name AS pname FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id JOIN properties p ON p.id = r.property_id WHERE rr.tenant_id = ? ORDER BY rr.id DESC LIMIT 50', [tid()]) : [];
$reqRoom = (int)g('request');
$myHold = tenant() ? tenant_room_hold(tid()) : null;
$nFree = 0; foreach ($list as $x) if ($x['status'] === 'AVAILABLE') $nFree++;

c_header('Tìm phòng còn trống');
?>
<?php if (!tenant()): ?>
<div class="alert alert-info no-print">Bạn có thể xem phòng trống mà không cần tài khoản. Để gửi yêu cầu thuê, hãy <a href="login.php">đăng nhập</a> hoặc <a href="register.php">đăng ký</a>.</div>
<?php endif; ?>

<form class="row g-2 mb-3 no-print" method="get">
  <div class="col-md-3"><input name="q" class="form-control" placeholder="Từ khóa: mã phòng, quận, tiện nghi…" value="<?= e($fq) ?>"></div>
  <div class="col-md-3"><?= select('property_id', $props, $fp, '', 'Mọi cơ sở') ?></div>
  <div class="col-6 col-md-2"><input type="number" name="min" min="0" step="100000" class="form-control" placeholder="Giá từ (đ)" value="<?= e($fmin) ?>"></div>
  <div class="col-6 col-md-2"><input type="number" name="max" min="0" step="100000" class="form-control" placeholder="Giá đến (đ)" value="<?= e($fmax) ?>"></div>
  <div class="col-6 col-md-1"><input type="number" name="occ" min="1" class="form-control" placeholder="Số người" value="<?= e($focc) ?>"></div>
  <div class="col-6 col-md-1"><input type="number" name="area" min="0" class="form-control" placeholder="m² từ" value="<?= e($farea) ?>"></div>
  <div class="col-auto"><button class="btn btn-success"><i class="bi bi-search"></i> Tìm</button> <a class="btn btn-outline-secondary" href="rooms.php">Xóa lọc</a></div>
</form>

<?php if ($myHold !== null): ?>
<div class="alert alert-warning no-print">Bạn đang ở / được giữ phòng <strong><?= e($myHold) ?></strong>. Mỗi khách chỉ được ở 1 phòng nên không thể đăng ký thêm phòng khác.</div>
<?php endif; ?>
<div class="text-muted small mb-2">Có <?= $nFree ?> phòng trống phù hợp<?= count($list) > $nFree ? ' (và ' . (count($list) - $nFree) . ' phòng đã có người đặt)' : '' ?>.</div>
<div class="row g-3 mb-4">
<?php foreach ($list as $r): $am = $r['amenities'] ? (array)json_decode($r['amenities'], true) : []; ?>
  <div class="col-md-6 col-xl-4"><div class="card h-100 <?= $reqRoom === (int)$r['id'] ? 'border-success' : '' ?>"><div class="card-body">
    <div class="d-flex justify-content-between"><h2 class="h5 mb-1"><?= e($r['room_code']) ?></h2><span class="fw-semibold text-success"><?= e(vnd($r['base_rent'])) ?>/tháng</span></div>
    <?php if ($r['status'] === 'RESERVED'): ?><span class="badge text-bg-warning mb-1">Đã có người đặt</span><?php endif; ?>
    <div class="small text-muted mb-2"><?= e($r['pname']) ?> · <?= e(implode(', ', array_filter([$r['address'], $r['ward'], $r['district'], $r['city']]))) ?></div>
    <div class="small mb-2">Tầng <?= e($r['floor_no'] ?? '—') ?> · <?= e($r['area_m2'] !== null ? num($r['area_m2'], 0) . ' m²' : '—') ?> · tối đa <?= (int)$r['max_occupants'] ?> người</div>
    <div class="mb-2"><?php foreach ($am as $a): ?><span class="badge text-bg-light border me-1"><?= e($a) ?></span><?php endforeach; ?></div>
    <?php if ($r['description']): ?><p class="small mb-2"><?= e($r['description']) ?></p><?php endif; ?>
    <?php if ($r['status'] === 'RESERVED'): ?>
      <button class="btn btn-sm btn-secondary" disabled>Phòng đã có người đặt</button>
    <?php elseif ($myHold !== null): ?>
      <button class="btn btn-sm btn-secondary" disabled>Bạn đã có phòng</button>
    <?php elseif (tenant()): ?>
      <button class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#rq<?= (int)$r['id'] ?>">Đăng ký thuê</button>
      <div class="collapse <?= $reqRoom === (int)$r['id'] ? 'show' : '' ?> mt-2" id="rq<?= (int)$r['id'] ?>">
        <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="do" value="request"><input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
          <div class="col-7"><label class="form-label small mb-0">Ngày dự kiến vào ở</label><input type="date" name="desired_start_date" class="form-control form-control-sm" min="<?= date('Y-m-d') ?>" value="<?= e(date('Y-m-d', strtotime('+7 day'))) ?>" required></div>
          <div class="col-5"><label class="form-label small mb-0">Số người ở</label><input type="number" name="occupants" class="form-control form-control-sm" min="1" max="<?= (int)$r['max_occupants'] ?>" value="1" required></div>
          <div class="col-12"><textarea name="message" rows="2" maxlength="500" class="form-control form-control-sm" placeholder="Lời nhắn cho chủ trọ (không bắt buộc)"></textarea></div>
          <div class="col-12"><button class="btn btn-sm btn-success">Gửi yêu cầu</button></div>
        </form></div>
    <?php else: ?>
      <a class="btn btn-sm btn-outline-success" href="login.php">Đăng nhập để thuê</a>
    <?php endif; ?>
  </div></div></div>
<?php endforeach; if (!$list) echo '<div class="col-12"><div class="alert alert-warning">Không có phòng trống nào phù hợp với bộ lọc.</div></div>'; ?>
</div>

<?php if (tenant()): ?>
<h2 class="h5" id="mine">Yêu cầu thuê phòng của tôi</h2>
<div class="card"><div class="table-responsive"><table class="table mb-0">
<thead class="table-light"><tr><th>Gửi lúc</th><th>Phòng</th><th>Dự kiến vào ở</th><th>Số người</th><th>Trạng thái</th><th>Phản hồi</th><th></th></tr></thead><tbody>
<?php foreach ($my as $m): ?><tr>
  <td class="text-nowrap"><?= dt($m['created_at']) ?></td><td><strong><?= e($m['room_code']) ?></strong> <span class="small text-muted"><?= e($m['pname']) ?></span></td>
  <td><?= d($m['desired_start_date']) ?></td><td><?= (int)$m['occupants'] ?></td><td><?= rr_badge($m['status']) ?></td><td class="small"><?= e($m['response_note']) ?></td>
  <td class="text-end"><?php if ($m['status'] === 'PENDING'): ?><form method="post" <?= confirm_attr('Hủy yêu cầu này?') ?>><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline-danger">Hủy</button></form><?php endif; ?></td>
</tr><?php endforeach; if (!$my) echo '<tr><td colspan="7" class="text-center text-muted py-3">Bạn chưa gửi yêu cầu nào.</td></tr>'; ?>
</tbody></table></div></div>
<?php endif;
c_footer();
