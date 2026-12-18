<?php
// Nhân viên duyệt yêu cầu đăng ký thuê phòng do khách gửi từ cổng khách hàng (khachhang/).
require __DIR__ . '/inc/bootstrap.php';
require_login();
ensure_rental_requests_schema();

if (is_post() && in_array(post('do'), ['approve', 'reject', 'release'], true)) {
    $id = (int)post('id'); $do = post('do'); $approve = $do === 'approve';
    run(function () use ($id, $do, $approve) {
        tx(function () use ($id, $do, $approve) {
            // ---- Hủy giữ phòng (yêu cầu đã duyệt nhưng khách không ký hợp đồng) ----
            if ($do === 'release') {
                $r = row("SELECT rr.*, r.room_code, r.property_id FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id WHERE rr.id = ? AND rr.status = 'APPROVED'", [$id]);
                if (!$r) throw new Exception('Yêu cầu không ở trạng thái đã duyệt.');
                if (!can_property($r['property_id'])) throw new Exception('Bạn không có quyền với cơ sở này.');
                val('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$r['room_id']]);
                q("UPDATE rental_requests SET status = 'CANCELLED', response_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?", [nul(post('response_note')) ?: 'Chủ trọ hủy giữ phòng', user()['id'], $id]);
                // Chỉ trả phòng về trống khi không còn hợp đồng nháp/hiệu lực nào trên phòng
                q("UPDATE rooms SET status = 'AVAILABLE' WHERE id = ? AND status = 'RESERVED'
                   AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.room_id = rooms.id AND c.status IN ('ACTIVE','DRAFT'))", [$r['room_id']]);
                queue_notification((int)$r['tenant_id'], 'GENERAL', 'Đã hủy giữ phòng', 'Chủ trọ đã hủy giữ phòng ' . $r['room_code'] . ' cho yêu cầu của bạn.');
                return;
            }

            // ---- Duyệt / từ chối ----
            $r = row("SELECT rr.*, r.room_code, r.property_id FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id WHERE rr.id = ? AND rr.status = 'PENDING'", [$id]);
            if (!$r) throw new Exception('Yêu cầu không còn ở trạng thái chờ duyệt.');
            if (!can_property($r['property_id'])) throw new Exception('Bạn không có quyền với cơ sở này.');
            $note = nul(post('response_note'));

            if ($approve) {
                // Khóa dòng phòng: 2 nhân viên bấm "Duyệt" cùng lúc cho 2 khách khác nhau thì chỉ 1 người lọt qua.
                $room = row('SELECT status FROM rooms WHERE id = ? FOR UPDATE', [$r['room_id']]);
                if ($room['status'] === 'RESERVED') throw new Exception('Phòng ' . $r['room_code'] . ' đã có người đặt, không thể duyệt thêm yêu cầu khác.');
                if ($room['status'] === 'OCCUPIED') throw new Exception('Phòng ' . $r['room_code'] . ' đang có người thuê.');
                if ($room['status'] !== 'AVAILABLE') throw new Exception('Phòng ' . $r['room_code'] . ' hiện không thể cho thuê.');
                // 1 khách chỉ được ở 1 phòng
                $hold = tenant_room_hold((int)$r['tenant_id']);
                if ($hold !== null) throw new Exception('Khách này đã có phòng ' . $hold . ' (đang thuê hoặc đã được duyệt). Mỗi khách chỉ được ở 1 phòng.');

                q("UPDATE rental_requests SET status = 'APPROVED', response_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?", [$note, user()['id'], $id]);
                q("UPDATE rooms SET status = 'RESERVED' WHERE id = ?", [$r['room_id']]);   // báo "đã có người đặt" ngay lập tức

                // Các yêu cầu chờ khác cho CÙNG phòng -> tự từ chối + báo khách
                foreach (rows("SELECT id, tenant_id FROM rental_requests WHERE room_id = ? AND status = 'PENDING' AND id <> ?", [$r['room_id'], $id]) as $o) {
                    q("UPDATE rental_requests SET status = 'REJECTED', response_note = 'Phòng đã có người đặt', handled_by = ?, handled_at = NOW() WHERE id = ?", [user()['id'], $o['id']]);
                    queue_notification((int)$o['tenant_id'], 'GENERAL', 'Yêu cầu thuê phòng bị từ chối', 'Phòng ' . $r['room_code'] . ' đã có người đặt nên yêu cầu của bạn không được chấp nhận.');
                }
                // Các yêu cầu chờ khác của CÙNG khách (phòng khác) -> tự hủy, vì mỗi khách chỉ ở 1 phòng
                q("UPDATE rental_requests SET status = 'CANCELLED', response_note = 'Khách đã được duyệt phòng khác', handled_by = ?, handled_at = NOW() WHERE tenant_id = ? AND status = 'PENDING' AND id <> ?",
                  [user()['id'], $r['tenant_id'], $id]);
                queue_notification((int)$r['tenant_id'], 'GENERAL', 'Yêu cầu thuê phòng được duyệt',
                    'Yêu cầu thuê phòng ' . $r['room_code'] . ' của bạn đã được duyệt, phòng đã được giữ cho bạn. Chủ trọ sẽ liên hệ để ký hợp đồng.' . ($note ? ' Ghi chú: ' . $note : ''));
            } else {
                q("UPDATE rental_requests SET status = 'REJECTED', response_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?", [$note, user()['id'], $id]);
                queue_notification((int)$r['tenant_id'], 'GENERAL', 'Yêu cầu thuê phòng bị từ chối',
                    'Rất tiếc, yêu cầu thuê phòng ' . $r['room_code'] . ' của bạn chưa được chấp nhận.' . ($note ? ' Lý do: ' . $note : ''));
            }
        });
    }, $do === 'approve' ? 'Đã duyệt yêu cầu, phòng được giữ chỗ (Đã đặt). Hãy tạo hợp đồng ở mục Hợp đồng.' : ($do === 'release' ? 'Đã hủy giữ phòng.' : 'Đã từ chối yêu cầu.'), 'rental_requests.php');
}

$fs = g('status', 'PENDING');
$cond = [scope_in('r.property_id')]; $par = [];
if ($fs !== 'all' && $fs !== '') { $cond[] = 'rr.status = ?'; $par[] = $fs; }
$where = 'WHERE ' . implode(' AND ', $cond);
$list = rows("SELECT rr.*, r.room_code, r.status AS room_status, r.base_rent, p.name AS pname, t.full_name, t.phone, t.email
    FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id JOIN properties p ON p.id = r.property_id JOIN tenants t ON t.id = rr.tenant_id $where ORDER BY rr.id DESC LIMIT 300", $par);
$st = ['PENDING' => 'Chờ duyệt', 'APPROVED' => 'Đã duyệt', 'REJECTED' => 'Từ chối', 'CANCELLED' => 'Đã hủy'];

render_header('Yêu cầu thuê phòng');
?>
<form class="row g-2 mb-3 no-print" method="get"><div class="col-md-3"><?= select('status', ['all' => 'Mọi trạng thái'] + $st, $fs) ?></div><div class="col-auto"><button class="btn btn-outline-primary">Lọc</button></div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0 align-middle">
<thead class="table-light"><tr><th>Gửi lúc</th><th>Khách</th><th>Phòng</th><th>Vào ở</th><th>Số người</th><th>Lời nhắn</th><th>Trạng thái</th><th style="min-width:260px"></th></tr></thead><tbody>
<?php foreach ($list as $r): $cl = ['PENDING' => 'warning', 'APPROVED' => 'success', 'REJECTED' => 'danger', 'CANCELLED' => 'secondary'][$r['status']]; ?><tr>
  <td class="text-nowrap"><?= dt($r['created_at']) ?></td>
  <td><?= e($r['full_name']) ?><div class="small text-muted"><?= e($r['phone']) ?> <?= e($r['email']) ?></div></td>
  <td><strong><?= e($r['room_code']) ?></strong> <?= badge('room', $r['room_status']) ?><div class="small text-muted"><?= e($r['pname']) ?> · <?= vnd($r['base_rent']) ?></div></td>
  <td><?= d($r['desired_start_date']) ?></td><td><?= (int)$r['occupants'] ?></td><td class="small" style="max-width:220px"><?= e($r['message']) ?></td>
  <td><span class="badge text-bg-<?= $cl ?>"><?= e($st[$r['status']]) ?></span><?php if ($r['response_note']): ?><div class="small text-muted"><?= e($r['response_note']) ?></div><?php endif; ?></td>
  <td><?php if ($r['status'] === 'PENDING'): ?>
    <form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <input name="response_note" class="form-control form-control-sm" placeholder="Ghi chú gửi khách">
      <?php if ($r['room_status'] === 'AVAILABLE'): ?><button name="do" value="approve" class="btn btn-sm btn-success">Duyệt</button>
      <?php else: ?><button type="button" class="btn btn-sm btn-secondary" disabled title="Phòng không còn trống"><?= $r['room_status'] === 'RESERVED' ? 'Đã có người đặt' : 'Không thể duyệt' ?></button><?php endif; ?>
      <button name="do" value="reject" class="btn btn-sm btn-outline-danger">Từ chối</button></form>
  <?php elseif ($r['status'] === 'APPROVED' && $r['room_status'] === 'RESERVED'): ?>
    <form method="post" <?= confirm_attr('Hủy giữ phòng này cho khách?') ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="do" value="release">
      <button class="btn btn-sm btn-outline-secondary">Hủy giữ phòng</button></form><?php endif; ?></td>
</tr><?php endforeach; if (!$list) echo '<tr><td colspan="8" class="text-center text-muted py-4">Không có yêu cầu nào.</td></tr>'; ?>
</tbody></table></div></div>
<?php render_footer();
