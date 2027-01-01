-- Database-level RBAC and least privilege.
-- setup.sh replaces the __PLACEHOLDERS__ with random passwords; none are stored in Git.
USE car_dealership_db;
CREATE ROLE IF NOT EXISTS 'role_auth', 'role_sales', 'role_admin';

-- Login page only: read credentials, update login counters, write to the audit log
GRANT SELECT ON Users TO 'role_auth';
GRANT SELECT ON Roles TO 'role_auth';
GRANT SELECT (staff_id, full_name) ON Staff TO 'role_auth';
GRANT UPDATE (password_hash, must_change_password, failed_attempts, locked_until, last_login) ON Users TO 'role_auth';
GRANT INSERT ON AuditLogs TO 'role_auth';

-- Sales Staff: no DELETE anywhere, no access to Users, vehicles are read-only
GRANT SELECT ON Vehicles TO 'role_sales';
GRANT SELECT, INSERT, UPDATE ON Customers TO 'role_sales';
GRANT SELECT ON Sales TO 'role_sales';
GRANT SELECT (staff_id, full_name) ON Staff TO 'role_sales';
GRANT EXECUTE ON PROCEDURE sp_record_sale TO 'role_sales';
GRANT EXECUTE ON PROCEDURE sp_update_payment TO 'role_sales';

-- Administrator: manages records, but cannot read password hashes or alter the audit log
GRANT SELECT, INSERT, UPDATE, DELETE ON Vehicles TO 'role_admin';
GRANT SELECT, INSERT, UPDATE, DELETE ON Customers TO 'role_admin';
GRANT SELECT ON Sales TO 'role_admin';
GRANT SELECT ON Roles TO 'role_admin';
GRANT SELECT, INSERT, UPDATE ON Staff TO 'role_admin';
GRANT SELECT (user_id, staff_id, role_id, username, is_active, must_change_password, failed_attempts, locked_until, last_login, created_at),
      INSERT, UPDATE ON Users TO 'role_admin';
GRANT SELECT ON AuditLogs TO 'role_admin';
GRANT EXECUTE ON PROCEDURE sp_record_sale TO 'role_admin';
GRANT EXECUTE ON PROCEDURE sp_update_payment TO 'role_admin';

-- Accounts used by the web server: this machine only, TLS only
CREATE USER 'cdms_auth'@'127.0.0.1'  IDENTIFIED BY '__AUTH_PW__'  REQUIRE SSL;
CREATE USER 'cdms_sales'@'127.0.0.1' IDENTIFIED BY '__SALES_PW__' REQUIRE SSL;
CREATE USER 'cdms_admin'@'127.0.0.1' IDENTIFIED BY '__ADMIN_PW__' REQUIRE SSL;
GRANT 'role_auth'  TO 'cdms_auth'@'127.0.0.1';
GRANT 'role_sales' TO 'cdms_sales'@'127.0.0.1';
GRANT 'role_admin' TO 'cdms_admin'@'127.0.0.1';
SET DEFAULT ROLE ALL TO 'cdms_auth'@'127.0.0.1', 'cdms_sales'@'127.0.0.1', 'cdms_admin'@'127.0.0.1';

-- Backup job: read-only, cannot change any row
CREATE USER 'cdms_backup'@'localhost' IDENTIFIED BY '__BACKUP_PW__';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON car_dealership_db.* TO 'cdms_backup'@'localhost';
GRANT SHOW_ROUTINE ON *.* TO 'cdms_backup'@'localhost';
FLUSH PRIVILEGES;
