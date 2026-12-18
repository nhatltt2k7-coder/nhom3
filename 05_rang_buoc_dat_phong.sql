-- =====================================================================
-- File 5: RÀNG BUỘC ĐẶT PHÒNG (chạy SAU 01, 02, 03, 04)
-- 1 khách chỉ ở 1 phòng: chặn ở tầng database, phòng khi có chỗ nào đó bỏ sót kiểm tra trong PHP.
-- Duyệt yêu cầu thuê -> phòng chuyển RESERVED ngay (xử lý trong rental_requests.php, có khóa dòng phòng).
-- =====================================================================
USE boarding_house;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

DELIMITER $$

DROP TRIGGER IF EXISTS trg_contract_tenants_bi$$
CREATE TRIGGER trg_contract_tenants_bi BEFORE INSERT ON contract_tenants FOR EACH ROW
BEGIN
    -- Khách chưa chuyển đi mà đã nằm trong hợp đồng DRAFT/ACTIVE khác -> không cho thêm vào hợp đồng này
    IF NEW.move_out_date IS NULL AND EXISTS (
        SELECT 1 FROM contract_tenants ct
          JOIN contracts c ON c.id = ct.contract_id
         WHERE ct.tenant_id = NEW.tenant_id
           AND ct.contract_id <> NEW.contract_id
           AND ct.move_out_date IS NULL
           AND c.status IN ('ACTIVE','DRAFT')
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Khách này đã ở một phòng khác. Mỗi khách chỉ được ở 1 phòng.';
    END IF;
END$$

DELIMITER ;
