-- =====================================================================
-- File 3: CỔNG KHÁCH HÀNG (chạy SAU 01_schema_wamp.sql và 02_seed_data_wamp.sql)
-- Thêm: tài khoản khách thuê (tenant_accounts) + yêu cầu đăng ký thuê phòng (rental_requests)
-- Không sửa bảng nào có sẵn.
-- =====================================================================
USE boarding_house;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Tài khoản đăng nhập của khách thuê (1 khách = tối đa 1 tài khoản)
CREATE TABLE IF NOT EXISTS tenant_accounts (
    id            BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id     BIGINT       NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at DATETIME,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tenant_accounts_tenant (tenant_id),
    UNIQUE KEY uq_tenant_accounts_email (email),
    CONSTRAINT fk_tacc_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Yêu cầu đăng ký thuê phòng do khách gửi; nhân viên duyệt ở trang "Yêu cầu thuê phòng"
CREATE TABLE IF NOT EXISTS rental_requests (
    id                 BIGINT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id          BIGINT      NOT NULL,
    room_id            BIGINT      NOT NULL,
    desired_start_date DATE        NOT NULL,
    occupants          SMALLINT    NOT NULL DEFAULT 1,
    message            VARCHAR(500),
    status             ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    response_note      VARCHAR(500),
    handled_by         BIGINT,
    handled_at         DATETIME,
    created_at         DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rr_status (status, created_at),
    KEY idx_rr_tenant (tenant_id),
    KEY idx_rr_room (room_id),
    CONSTRAINT fk_rr_tenant FOREIGN KEY (tenant_id)  REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_rr_room   FOREIGN KEY (room_id)    REFERENCES rooms(id),
    CONSTRAINT fk_rr_user   FOREIGN KEY (handled_by) REFERENCES users(id),
    CONSTRAINT ck_rr_occ    CHECK (occupants > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tài khoản mẫu: khách Nguyễn Văn An (đang thuê P101)  ->  an.nguyen@example.com / mật khẩu 123456
INSERT INTO tenant_accounts (tenant_id, email, password_hash)
SELECT 1, 'an.nguyen@example.com', '$2b$12$yjWzlzwFTfvBVUHOn7x6w.3318GrB35OSdFUp9yUIKtwFTjCdFDwG'
 WHERE NOT EXISTS (SELECT 1 FROM tenant_accounts WHERE tenant_id = 1);
