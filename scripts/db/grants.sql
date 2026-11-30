-- StockForest PostgreSQL 16 Least-Privilege Grants (CONTRACT mục 8.1 & ADR-0004)
-- Chạy sau `php artisan migrate --force` trong môi trường production.

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'sf_app') THEN
        CREATE ROLE sf_app LOGIN PASSWORD 'change_me_sf_app';
    END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'sf_readonly') THEN
        CREATE ROLE sf_readonly LOGIN PASSWORD 'change_me_sf_readonly';
    END IF;
END
$$;

GRANT USAGE ON SCHEMA public TO sf_app, sf_readonly;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO sf_readonly;

-- Quyền đọc/ghi mặc định cho ứng dụng
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO sf_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO sf_app;

-- Cưỡng chế bảng chỉ-thêm ở tầng GRANT PostgreSQL (phòng thủ chiều sâu cùng trigger + Eloquent guard)
REVOKE UPDATE, DELETE, TRUNCATE ON TABLE ledger_entries FROM sf_app;
REVOKE UPDATE, DELETE, TRUNCATE ON TABLE audit_entries FROM sf_app;
