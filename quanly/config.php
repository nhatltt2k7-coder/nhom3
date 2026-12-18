<?php
// Cấu hình kết nối cho WampServer (root mặc định KHÔNG có mật khẩu).
// Dùng 127.0.0.1 thay vì localhost để tránh lỗi kết nối qua named pipe/IPv6 trên Windows.
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'boarding_house';
const DB_USER = 'root';
const DB_PASS = '';

const APP_NAME = 'Quản lý nhà trọ';
const APP_TZ   = 'Asia/Ho_Chi_Minh';

// ---- Thông tin nhận tiền để tạo mã QR (VietQR) ----
// QR_BANK: mã ngân hàng (MB, VCB, TCB, ACB, BIDV, VPB, TPB, CTG, ICB...) hoặc số BIN.
// Tra danh sách tại https://api.vietqr.io/v2/banks  (cột "code" hoặc "bin")
const QR_BANK         = 'MB';
const QR_ACCOUNT_NO   = '0123456789';          // TODO: đổi thành số tài khoản thật của chủ trọ
const QR_ACCOUNT_NAME = 'NGUYEN VAN A';        // TODO: tên chủ tài khoản (không dấu, in hoa)
