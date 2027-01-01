-- Audit triggers and transactional stored procedures.
-- They run as cdms_definer, a locked account nobody can log in with.
USE car_dealership_db;
CREATE USER IF NOT EXISTS 'cdms_definer'@'localhost' IDENTIFIED BY RANDOM PASSWORD ACCOUNT LOCK;
GRANT SELECT, INSERT, UPDATE, TRIGGER, EXECUTE ON car_dealership_db.* TO 'cdms_definer'@'localhost';

DELIMITER $$

-- ---------- Audit log is append-only ----------
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER audit_no_update BEFORE UPDATE ON AuditLogs
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log is append-only: UPDATE blocked'$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER audit_no_delete BEFORE DELETE ON AuditLogs
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log is append-only: DELETE blocked'$$

-- ---------- Vehicles ----------
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER vehicles_ai AFTER INSERT ON Vehicles FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'INSERT','Vehicles',NEW.vehicle_id,
       CONCAT(NEW.registration_number,' ',NEW.brand,' ',NEW.model,', RM ',NEW.price))$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER vehicles_au AFTER UPDATE ON Vehicles FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'UPDATE','Vehicles',NEW.vehicle_id,
       CONCAT(NEW.registration_number,': price ',OLD.price,' -> ',NEW.price,', status ',OLD.status,' -> ',NEW.status))$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER vehicles_ad AFTER DELETE ON Vehicles FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'DELETE','Vehicles',OLD.vehicle_id,
       CONCAT(OLD.registration_number,' ',OLD.brand,' ',OLD.model,', RM ',OLD.price))$$

-- ---------- Customers (personal data is never copied into the log) ----------
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER customers_ai AFTER INSERT ON Customers FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'INSERT','Customers',NEW.customer_id,'Customer registered')$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER customers_au AFTER UPDATE ON Customers FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'UPDATE','Customers',NEW.customer_id,'Customer details changed')$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER customers_ad AFTER DELETE ON Customers FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'DELETE','Customers',OLD.customer_id,'Customer record deleted')$$

-- ---------- Sales ----------
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER sales_ai AFTER INSERT ON Sales FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'INSERT','Sales',NEW.sale_id,
       CONCAT('Vehicle ',NEW.vehicle_id,', customer ',NEW.customer_id,', RM ',NEW.selling_price,', ',NEW.payment_status))$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER sales_au AFTER UPDATE ON Sales FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'UPDATE','Sales',NEW.sale_id,
       CONCAT('Payment ',OLD.payment_status,' -> ',NEW.payment_status))$$

-- ---------- Accounts (logins are logged by the application, so only access changes here) ----------
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER users_ai AFTER INSERT ON Users FOR EACH ROW
INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
VALUES(@app_user,USER(),@app_ip,'INSERT','Users',NEW.user_id,CONCAT('Account ',NEW.username,' created, role ',NEW.role_id))$$
CREATE DEFINER='cdms_definer'@'localhost' TRIGGER users_au AFTER UPDATE ON Users FOR EACH ROW
BEGIN
  IF OLD.role_id <> NEW.role_id OR OLD.is_active <> NEW.is_active OR OLD.password_hash <> NEW.password_hash THEN
    INSERT INTO AuditLogs(app_user,db_user,ip_address,action,table_name,record_id,details)
    VALUES(@app_user,USER(),@app_ip,'UPDATE','Users',NEW.user_id,
      CONCAT('Account ',NEW.username,': role ',OLD.role_id,' -> ',NEW.role_id,', active ',OLD.is_active,' -> ',NEW.is_active,
             IF(OLD.password_hash <> NEW.password_hash,', password changed','')));
  END IF;
END$$

-- ---------- Record a sale: both changes succeed or neither does ----------
CREATE DEFINER='cdms_definer'@'localhost' PROCEDURE sp_record_sale(
  IN p_customer INT, IN p_vehicle INT, IN p_staff INT, IN p_price DECIMAL(12,2), IN p_payment VARCHAR(10))
SQL SECURITY DEFINER
BEGIN
  DECLARE v_status VARCHAR(10);
  DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
  IF p_payment NOT IN ('Pending','Paid') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid payment status';
  END IF;
  START TRANSACTION;
  SELECT status INTO v_status FROM Vehicles WHERE vehicle_id = p_vehicle FOR UPDATE;
  IF v_status IS NULL OR v_status <> 'Available' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Vehicle is not available for sale';
  END IF;
  INSERT INTO Sales(customer_id,vehicle_id,staff_id,sale_date,selling_price,payment_status)
  VALUES(p_customer,p_vehicle,p_staff,CURDATE(),p_price,p_payment);
  UPDATE Vehicles SET status = IF(p_payment='Paid','Sold','Reserved') WHERE vehicle_id = p_vehicle;
  COMMIT;
END$$

-- ---------- Change payment status and keep the vehicle status in step ----------
CREATE DEFINER='cdms_definer'@'localhost' PROCEDURE sp_update_payment(IN p_sale INT, IN p_payment VARCHAR(10))
SQL SECURITY DEFINER
BEGIN
  DECLARE v_vehicle INT; DECLARE v_old VARCHAR(10);
  DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
  START TRANSACTION;
  SELECT vehicle_id, payment_status INTO v_vehicle, v_old FROM Sales WHERE sale_id = p_sale FOR UPDATE;
  IF v_old IS NULL OR v_old <> 'Pending' OR p_payment NOT IN ('Paid','Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only a pending sale can be paid or cancelled';
  END IF;
  UPDATE Sales SET payment_status = p_payment WHERE sale_id = p_sale;
  UPDATE Vehicles SET status = IF(p_payment='Paid','Sold','Available') WHERE vehicle_id = v_vehicle;
  COMMIT;
END$$
DELIMITER ;
