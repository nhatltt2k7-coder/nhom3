<?php
require __DIR__ . '/inc.php';
require_tenant();

$id = (int)g('id');
$activeRooms = [];
foreach (my_contracts(true) as $c) $activeRooms[$c['room_id']] = $c['room_code'] . ' — ' . $c['property_name'];

if (is_post()) {
    $do = post('do');
    if ($do === 'create') {
        run(function () use ($activeRooms) {
            $room = (int)post('room_id');
            if (!isset($activeRooms[$room])) throw new Exception('Bạn chỉ có thể báo sửa chữa cho phòng đang thuê.');
            if (post('title') === '') throw new Exception('Vui lòng nhập tiêu đề.');
            if (!isset(LABELS['category'][post('category')]) || !isset(LABELS['priority'][post('priority')])) throw new Exception('Phân loại hoặc mức ưu tiên không hợp lệ.');
            q('INSERT INTO maintenance_requests (room_id, tenant_id, title, description, category, priority) VALUES (?,?,?,?,?,?)',
              [$room, tid(), mb_substr(post('title'), 0, 200), nul(post('description')), post('category'), post('priority')]);
            return 'maintenance.php?id=' . insert_id();
        }, 'Đã gửi yêu cầu sửa chữa.', 'maintenance.php');
    } elseif ($do === 'comment' || $do === 'cancel') {
        $rid = (int)post('id');
        run(function () use ($rid, $do) {
            $m = row('SELECT id, status FROM maintenance_requests WHERE id = ? AND tenant_id = ?', [$rid, tid()]);
            if (!$m) throw new Exception('Không tìm thấy yêu cầu.');
            if ($do === 'cancel') {
                if ($m['status'] !== 'OPEN') throw new Exception('Chỉ hủy được yêu cầu chưa được tiếp nhận.');
                q("UPDATE maintenance_requests SET status = 'CANCELLED' WHERE id = ?", [$rid]);
            } else {
                if (post('message') === '') throw new Exception('Vui lòng nhập nội dung.');
                q('INSERT INTO maintenance_logs (request_id, author_tenant_id, message) VALUES (?,?,?)', [$rid, tid(), mb_substr(post('message'), 0, 1000)]);
            }
        }, $do === 'cancel' ? 'Đã hủy yêu cầu.' : 'Đã gửi bổ sung.', 'maintenance.php?id=' . $rid);
    }
}

if ($id) {
    $m = row('SELECT m.*, r.room_code, p.name AS pname, u.full_name AS assignee FROM maintenance_requests m JOIN rooms r ON r.id = m.room_id JOIN properties p ON p.id = r.property_id
              LEFT JOIN users u ON u.id = m.assigned_to WHERE m.id = ? AND m.tenant_id = ?', [$id, tid()]);
    if (!$m) { flash('danger', 'Không tìm thấy yêu cầu.'); redirect('maintenance.php'); }
    $logs = rows('SELECT l.*, u.full_name AS uname, t.full_name AS tname FROM maintenance_logs l LEFT JOIN users u ON u.id = l.author_user_id LEFT JOIN tenants t ON t.id = l.author_tenant_id WHERE l.request_id = ? ORDER BY l.id DESC', [$id]);
    c_header('Yêu cầu: ' . $m['title']);
    ?>
<div class="mb-3 no-print"><a href="maintenance.php" class="btn btn-sm btn-outline-secondary">← Danh sách</a></div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card"><div class="card-header"><?= badge('mstatus', $m['status']) ?> <?= badge('priority', $m['priority']) ?> <?= badge('category', $m['category']) ?></div>
    <table class="table mb-0"><tbody>
      <tr><th style="width:35%">Phòng</th><td><?= e($m['room_code']) ?> — <?= e($m['pname']) ?></td></tr>
      <tr><th>Gửi lúc</th><td><?= dt($m['reported_at']) ?></td></tr>
      <tr><th>Mô tả</th><td><?= nl2br(e($m['description'])) ?: '—' ?></td></tr>
      <tr><th>Người phụ trách</th><td><?= e($m['assignee'] ?: ($m['vendor_name'] ?: 'Chưa phân công')) ?></td></tr>
      <tr><th>Lịch xử lý</th><td><?= dt($m['scheduled_at']) ?></td></tr>
      <tr><th>Hoàn tất</th><td><?= dt($m['completed_at']) ?></td></tr>
      <?php if ($m['cost_bearer'] === 'TENANT' && $m['actual_cost'] !== null): ?><tr><th>Chi phí khách chịu</th><td><?= e(vnd($m['actual_cost'])) ?></td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($m['status'] === 'OPEN'): ?><div class="card-body"><form method="post" <?= confirm_attr('Hủy yêu cầu này?') ?>><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-sm btn-outline-danger">Hủy yêu cầu</button></form></div><?php endif; ?>
  </div></div>
  <div class="col-lg-6"><div class="card"><div class="card-header">Diễn tiến xử lý</div>
    <?php if (!in_array($m['status'], ['COMPLETED', 'REJECTED', 'CANCELLED'], true)): ?>
    <div class="card-body border-bottom"><form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="do" value="comment"><input type="hidden" name="id" value="<?= $id ?>">
      <input name="message" class="form-control form-control-sm" placeholder="Bổ sung thông tin cho chủ trọ…" maxlength="1000" required><button class="btn btn-sm btn-success text-nowrap">Gửi</button></form></div><?php endif; ?>
    <ul class="list-group list-group-flush">
    <?php foreach ($logs as $l): ?><li class="list-group-item"><div class="small text-muted"><?= dt($l['created_at']) ?> · <?= e($l['tname'] ? 'Bạn' : ($l['uname'] ?: 'Hệ thống')) ?>
      <?php if ($l['new_status']): ?>· <?= badge('mstatus', $l['old_status']) ?> → <?= badge('mstatus', $l['new_status']) ?><?php endif; ?></div><?php if ($l['message']): ?><div><?= e($l['message']) ?></div><?php endif; ?></li>
    <?php endforeach; if (!$logs) echo '<li class="list-group-item text-muted">Chưa có diễn tiến.</li>'; ?></ul></div></div>
</div>
    <?php
    c_footer(); exit;
}

$list = rows('SELECT m.*, r.room_code FROM maintenance_requests m JOIN rooms r ON r.id = m.room_id WHERE m.tenant_id = ? ORDER BY m.id DESC LIMIT 100', [tid()]);
c_header('Yêu cầu sửa chữa');
?>
<div class="card mb-4"><div class="card-header">Gửi yêu cầu mới</div><div class="card-body">
<?php if (!$activeRooms): ?><div class="text-muted">Bạn cần có hợp đồng đang hiệu lực mới gửi được yêu cầu sửa chữa.</div>
<?php else: ?>
  <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <div class="col-md-4"><?= select('room_id', $activeRooms, old('room_id')) ?></div>
    <div class="col-md-4"><?= select('category', options('category'), old('category', 'OTHER')) ?></div>
    <div class="col-md-4"><?= select('priority', options('priority'), old('priority', 'MEDIUM')) ?></div>
    <div class="col-12"><input name="title" class="form-control" placeholder="Tiêu đề (vd: Máy lạnh không mát)" maxlength="200" value="<?= e(old('title')) ?>" required></div>
    <div class="col-12"><textarea name="description" rows="3" class="form-control" placeholder="Mô tả chi tiết sự cố"><?= e(old('description')) ?></textarea></div>
    <div class="col-12"><button class="btn btn-success">Gửi yêu cầu</button></div>
  </form>
<?php endif; ?></div></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
<thead class="table-light"><tr><th>Gửi lúc</th><th>Phòng</th><th>Tiêu đề</th><th>Loại</th><th>Ưu tiên</th><th>Trạng thái</th></tr></thead><tbody>
<?php foreach ($list as $m): ?><tr><td class="text-nowrap"><?= dt($m['reported_at']) ?></td><td><?= e($m['room_code']) ?></td>
  <td><a href="maintenance.php?id=<?= (int)$m['id'] ?>"><?= e($m['title']) ?></a></td><td><?= badge('category', $m['category']) ?></td><td><?= badge('priority', $m['priority']) ?></td><td><?= badge('mstatus', $m['status']) ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="text-center text-muted py-4">Bạn chưa gửi yêu cầu nào.</td></tr>'; ?>
</tbody></table></div></div>
<?php c_footer();
