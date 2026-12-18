# Quản lý nhà trọ & căn hộ (PHP + MySQL/MariaDB)

Giao diện web cho database `boarding_house` (WampServer, PHP 7.4+/8.x, kết nối bằng PDO).

## Cài đặt
1. Chạy hai file SQL: `01_schema_wamp.sql` rồi `02_seed_data_wamp.sql` (phpMyAdmin → Import).
2. Chép cả thư mục `quanly` vào `C:\wamp64\www\quanly`.
3. Nếu cần, sửa thông tin kết nối trong `config.php` (mặc định: `127.0.0.1`, user `root`, không mật khẩu).
4. Đăng nhập tại `http://localhost/quanly/` – mật khẩu mặc định của mọi tài khoản mẫu là `123456`:
   - `owner@example.com` (Chủ trọ), `staff@example.com` (Nhân viên).
   - Trang đăng nhập có khung "Tài khoản mẫu": bấm nút **Dùng** để tự điền email + mật khẩu.

Giao diện dùng Bootstrap/Chart.js qua CDN nên máy cần có Internet khi mở trang.

## Chức năng (bám theo database)
| Trang | Chức năng |
|---|---|
| Tổng quan | Tỷ lệ lấp đầy, công nợ, hợp đồng sắp hết hạn, sửa chữa, biểu đồ doanh thu |
| Cơ sở / Phòng | CRUD cơ sở (hạn thanh toán), phòng, tiện nghi, lọc theo trạng thái |
| Khách thuê | CRUD, tìm kiếm, kênh nhận thông báo (Zalo/Email/SMS), lịch sử thuê |
| Hợp đồng | Tạo (trigger tự đồng bộ trạng thái phòng + gắn dịch vụ), gia hạn, người ở cùng, đơn giá riêng, chấm dứt/hoàn cọc |
| Dịch vụ | Điện/nước/internet/vệ sinh…, theo công tơ / cố định / đầu người |
| Chỉ số điện nước | Nhập theo cơ sở + kỳ, tự lấy chỉ số cũ, tính mức dùng |
| Hóa đơn | Lập hàng loạt (`generate_monthly_invoices`), phát hành (`issue_invoices_for_period`), khoản thu thêm, giảm trừ, hủy, in |
| Thanh toán | Ghi nhận nhiều hình thức, trạng thái hóa đơn tự cập nhật bằng trigger |
| Sửa chữa | Yêu cầu, phân công, chi phí, nhật ký; đổi trạng thái tự nhắn khách |
| Thông báo | Hàng đợi Zalo/Email/SMS, nhắc nợ, nhắc hết hạn, thông báo chung |
| Báo cáo | 5 báo cáo từ các view, xuất CSV, in |
| Người dùng | Quản lý tài khoản và phân quyền (Chủ trọ / Quản lý / Nhân viên) |

## Quy trình cuối tháng
1. **Chỉ số điện nước** → nhập chỉ số kỳ.
2. **Hóa đơn → Công cụ** → “Lập hóa đơn hàng loạt”, kiểm tra, rồi “Phát hành”.
3. **Thanh toán** → ghi nhận khi khách trả; hóa đơn tự chuyển Đã trả / Trả một phần.
4. Hằng ngày: “Cập nhật quá hạn + tạo nhắc nợ” (hoặc đặt lịch `cron_daily.php`).

## Lưu ý
- Việc gửi tin thật qua Zalo OA/Email/SMS cần một tiến trình gửi riêng đọc bảng `notifications` (trạng thái PENDING). Trang Thông báo cho đánh dấu thủ công.
- Phân quyền: Nhân viên không sửa được cơ sở, dịch vụ, hợp đồng. Nhân viên (staff, staff2) được lập hóa đơn (hàng loạt / cho 1 hợp đồng), phát hành, điều chỉnh, thêm/xóa khoản thu và ghi nhận thanh toán — chỉ trong cơ sở được gán. Hủy hóa đơn, xóa thanh toán, gửi lại thông báo và các việc toàn hệ thống (cập nhật quá hạn, chuyển HĐ hết hạn) chỉ dành cho Chủ trọ/Quản lý.

## Cổng khách hàng (thư mục `khachhang/`)
1. Chạy thêm `03_customer_portal.sql` (sau 01 và 02) – tạo bảng `tenant_accounts`, `rental_requests` và tài khoản mẫu.
2. Mở `http://localhost/quanly/khachhang/` – tài khoản mẫu: `an.nguyen@example.com` / `123456` (khách đang thuê P101).

| Trang | Chức năng |
|---|---|
| Đăng ký / Đăng nhập | Tạo tài khoản mới; khách đã có hồ sơ nhập đúng CCCD + SĐT để nối vào hồ sơ cũ |
| Tìm phòng trống | Lọc theo từ khóa, cơ sở, giá, số người, diện tích; gửi yêu cầu đăng ký thuê (xem được khi chưa đăng nhập) |
| Hợp đồng | Danh sách + chi tiết hợp đồng đã ký (người ở cùng, dịch vụ, tiền cọc), in |
| Hóa đơn trong tháng | Chọn tháng, tổng/đã trả/còn nợ, chi tiết từng khoản |
| Thanh toán | Trả hóa đơn (người đứng tên), lịch sử thanh toán – **mô phỏng**, xem ghi chú đầu `payments.php` |
| Chỉ số điện nước | Chỉ số cũ/mới, tiêu thụ, đơn giá theo hợp đồng |
| Sửa chữa | Gửi yêu cầu, theo dõi diễn tiến, bổ sung thông tin, hủy khi chưa tiếp nhận |
| Thông báo chung | Thông báo chủ trọ gửi (mục “Thông báo” bên quản lý) |

Phía quản lý có thêm trang **Yêu cầu thuê phòng** (`rental_requests.php`) để duyệt/từ chối; khách nhận thông báo kết quả.

## Phân quyền theo cơ sở (nhà trọ)
1. Chạy `04_phan_quyen_co_so.sql` (sau 01, 02, 03). File này tạo bảng `user_properties`, thêm cột `property_id` vào 3 view, thêm nhân viên mới và gán cơ sở.
2. Tài khoản:

| Tài khoản | Vai trò | Cơ sở thấy được |
|---|---|---|
| owner@example.com | Chủ trọ | Tất cả |
| staff@example.com (Trần Văn Bảo) | Nhân viên | Nhà trọ Hoa Mai |
| staff2@example.com (Phạm Minh Tuấn, mật khẩu `123456`) | Nhân viên | Chung cư mini Sunrise |

3. Chủ trọ đổi/gán cơ sở ở **Người dùng → Sửa → Cơ sở phụ trách**. Nhân viên chưa gán cơ sở thì không thấy dữ liệu nào; Quản lý chưa gán cơ sở thì thấy tất cả.
4. Phạm vi áp dụng: tổng quan, phòng, khách thuê, yêu cầu thuê, hợp đồng, điện nước, hóa đơn, thanh toán, sửa chữa, thông báo, báo cáo, cơ sở, dịch vụ. Khách chưa có hợp đồng/yêu cầu thuê nào (mới tạo) hiển thị chung cho nhân viên cho đến khi gắn vào một cơ sở.

## Ràng buộc đặt phòng (1 khách = 1 phòng)
1. Chạy `05_rang_buoc_dat_phong.sql` (sau 01–04) để thêm trigger chặn ở tầng database.
2. Quy tắc:
   - Một khách chỉ ở / được giữ **1 phòng**: không gửi được yêu cầu thuê mới, không được duyệt, không được đưa vào hợp đồng khác khi đang ở (hợp đồng ACTIVE/DRAFT) hoặc đã được duyệt giữ phòng.
   - **Duyệt yêu cầu** → phòng chuyển ngay sang `RESERVED` ("Đã có người đặt"); các yêu cầu chờ khác cho phòng đó tự bị từ chối và khách được báo; các yêu cầu chờ khác của chính khách đó tự hủy.
   - Phòng `RESERVED`: khách thấy nhãn "Đã có người đặt" và không đăng ký được; nút Duyệt bị khóa; chỉ lập được hợp đồng cho đúng khách đã được duyệt.
   - Nút **Hủy giữ phòng** (trang Yêu cầu thuê phòng) trả phòng về trống nếu khách không ký hợp đồng.
