-- =====================================================================
-- File 4: PHÂN QUYỀN THEO CƠ SỞ (chạy SAU 01, 02 và 03_customer_portal.sql)
--  * Chủ trọ (OWNER): thấy tất cả cơ sở.
--  * Nhân viên (STAFF): chỉ thấy/xử lý dữ liệu của cơ sở được gán trong user_properties
--    (phòng, khách thuê, hợp đồng, điện nước, hóa đơn, thanh toán, sửa chữa, thông báo, báo cáo).
--  * Quản lý (MANAGER): chưa gán cơ sở nào = thấy tất cả; đã gán = chỉ thấy cơ sở được gán.
-- =====================================================================
USE boarding_house;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_properties (
    user_id     BIGINT   NOT NULL,
    property_id BIGINT   NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, property_id),
    KEY idx_up_property (property_id),
    CONSTRAINT fk_up_user     FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    CONSTRAINT fk_up_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Thêm cột property_id (ở cuối) vào 3 view để lọc theo cơ sở; các cột cũ giữ nguyên.
CREATE OR REPLACE VIEW v_overdue_debts AS
SELECT i.id AS invoice_id,
       i.invoice_no,
       p.name      AS property_name,
       r.room_code,
       t.full_name AS tenant_name,
       t.phone     AS tenant_phone,
       i.period,
       i.due_date,
       DATEDIFF(CURRENT_DATE, i.due_date) AS days_overdue,
       i.total_amount,
       i.paid_amount,
       i.balance,
       p.id        AS property_id
  FROM invoices i
  JOIN contracts c         ON c.id = i.contract_id
  JOIN rooms r             ON r.id = c.room_id
  JOIN properties p        ON p.id = r.property_id
  LEFT JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.is_primary = 1
  LEFT JOIN tenants t      ON t.id = ct.tenant_id
 WHERE i.status IN ('ISSUED','PARTIAL','OVERDUE')
   AND i.balance > 0
   AND i.due_date < CURRENT_DATE;

CREATE OR REPLACE VIEW v_contracts_expiring AS
SELECT c.id AS contract_id, c.contract_no, p.name AS property_name, r.room_code,
       t.full_name AS primary_tenant, t.phone AS tenant_phone,
       c.end_date, DATEDIFF(c.end_date, CURRENT_DATE) AS days_left,
       p.id AS property_id
  FROM contracts c
  JOIN rooms r      ON r.id = c.room_id
  JOIN properties p ON p.id = r.property_id
  LEFT JOIN contract_tenants ct ON ct.contract_id = c.id AND ct.is_primary = 1
  LEFT JOIN tenants t           ON t.id = ct.tenant_id
 WHERE c.status = 'ACTIVE'
   AND c.end_date IS NOT NULL
   AND c.end_date <= DATE_ADD(CURRENT_DATE, INTERVAL 60 DAY)
 ORDER BY c.end_date;

CREATE OR REPLACE VIEW v_open_maintenance AS
SELECT m.id AS request_id, p.name AS property_name, r.room_code, t.full_name AS reported_by,
       m.title, m.category, m.priority, m.status, m.reported_at,
       u.full_name AS assigned_to_name, m.vendor_name,
       p.id AS property_id
  FROM maintenance_requests m
  JOIN rooms r      ON r.id = m.room_id
  JOIN properties p ON p.id = r.property_id
  LEFT JOIN tenants t ON t.id = m.tenant_id
  LEFT JOIN users u   ON u.id = m.assigned_to
 WHERE m.status IN ('OPEN','ASSIGNED','IN_PROGRESS')
 ORDER BY m.priority DESC, m.reported_at;

-- Nhân viên mới: Phạm Minh Tuấn (staff2@example.com / 123456) phụ trách Chung cư mini Sunrise
INSERT INTO users (full_name, email, phone, password_hash, role)
SELECT 'Phạm Minh Tuấn', 'staff2@example.com', '0901000003', '$2b$12$MdioFd6re1n0kbVV5xhQ/u0vl3Y0yIU.5iV05ddUpo/X.VIROt.1K', 'STAFF'
 WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'staff2@example.com');

-- Gán cơ sở: Trần Văn Bảo (staff@example.com) -> Nhà trọ Hoa Mai ; Phạm Minh Tuấn -> Chung cư mini Sunrise
INSERT IGNORE INTO user_properties (user_id, property_id)
SELECT u.id, p.id FROM users u JOIN properties p ON p.name = 'Nhà trọ Hoa Mai'       WHERE u.email = 'staff@example.com';
INSERT IGNORE INTO user_properties (user_id, property_id)
SELECT u.id, p.id FROM users u JOIN properties p ON p.name = 'Chung cư mini Sunrise' WHERE u.email = 'staff2@example.com';
