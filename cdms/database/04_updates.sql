-- Changes made after the first release. Safe to run more than once:
-- setup.sh runs it on a new server and update.sh runs it on an installed one. No data is changed.
USE car_dealership_db;

-- Only the login account and the triggers write to the audit log. With INSERT, a stolen
-- cdms_sales or cdms_admin account could add false entries.
REVOKE IF EXISTS INSERT ON AuditLogs FROM 'role_sales', 'role_admin';

-- Changes to staff details are logged too. Personal data is not copied into the log.
DROP TRIGGER IF EXISTS staff_ai;
DROP TRIGGER IF EXISTS staff_au;
DROP TRIGGER IF EXISTS staff_ad;
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER staff_ai AFTER INSERT ON Staff FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'INSERT','Staff',NEW.staff_id,'Staff member added');
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER staff_au AFTER UPDATE ON Staff FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'UPDATE','Staff',NEW.staff_id,'Staff details changed');
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER staff_ad AFTER DELETE ON Staff FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'DELETE','Staff',OLD.staff_id,'Staff record deleted');
