-- Car Dealership Management System: schema (MySQL 8.0)
CREATE DATABASE IF NOT EXISTS car_dealership_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci
  ENCRYPTION = 'Y';
USE car_dealership_db;

CREATE TABLE Roles (
  role_id     INT AUTO_INCREMENT PRIMARY KEY,
  role_name   VARCHAR(50) NOT NULL UNIQUE,
  description VARCHAR(255)
) ENCRYPTION = 'Y';

CREATE TABLE Staff (
  staff_id  INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email     VARCHAR(100) UNIQUE,
  phone     VARCHAR(20),
  hire_date DATE
) ENCRYPTION = 'Y';

CREATE TABLE Users (
  user_id              INT AUTO_INCREMENT PRIMARY KEY,
  staff_id             INT NOT NULL UNIQUE,
  role_id              INT NOT NULL,
  username             VARCHAR(50) NOT NULL UNIQUE,
  password_hash        VARCHAR(255) NOT NULL,          -- Argon2id, never plain text
  is_active            BOOLEAN NOT NULL DEFAULT TRUE,
  must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
  failed_attempts      INT NOT NULL DEFAULT 0,         -- brute-force lockout
  locked_until         DATETIME NULL,
  last_login           DATETIME NULL,
  created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (staff_id) REFERENCES Staff(staff_id),
  FOREIGN KEY (role_id)  REFERENCES Roles(role_id)
) ENCRYPTION = 'Y';

-- email, phone and address hold AES-256-GCM ciphertext written by the application.
-- *_index columns hold a keyed hash (HMAC-SHA256) so staff can still search by exact value.
CREATE TABLE Customers (
  customer_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name   VARCHAR(100) NOT NULL,
  email       VARCHAR(512),
  phone       VARCHAR(512) NOT NULL,
  address     VARCHAR(1024),
  email_index CHAR(64),
  phone_index CHAR(64) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (full_name), INDEX (email_index), INDEX (phone_index)
) ENCRYPTION = 'Y';

CREATE TABLE Vehicles (
  vehicle_id          INT AUTO_INCREMENT PRIMARY KEY,
  registration_number VARCHAR(30) NOT NULL UNIQUE,
  brand               VARCHAR(50) NOT NULL,
  model               VARCHAR(100) NOT NULL,
  manufacture_year    YEAR NOT NULL,
  price               DECIMAL(12,2) NOT NULL,
  status              ENUM('Available','Reserved','Sold') NOT NULL DEFAULT 'Available',
  CHECK (price >= 0),
  INDEX (brand, model), INDEX (manufacture_year)
) ENCRYPTION = 'Y';

-- active_vehicle_id is NULL for cancelled sales. Its UNIQUE key therefore allows one
-- live sale per vehicle, while a vehicle whose sale was cancelled can be sold again.
CREATE TABLE Sales (
  sale_id           INT AUTO_INCREMENT PRIMARY KEY,
  customer_id       INT NOT NULL,
  vehicle_id        INT NOT NULL,
  staff_id          INT NOT NULL,
  sale_date         DATE NOT NULL,
  selling_price     DECIMAL(12,2) NOT NULL,
  payment_status    ENUM('Pending','Paid','Cancelled') NOT NULL DEFAULT 'Pending',
  active_vehicle_id INT GENERATED ALWAYS AS
                    (IF(payment_status = 'Cancelled', NULL, vehicle_id)) VIRTUAL,
  UNIQUE KEY one_live_sale_per_vehicle (active_vehicle_id),
  CHECK (selling_price >= 0),
  FOREIGN KEY (customer_id) REFERENCES Customers(customer_id),
  FOREIGN KEY (vehicle_id)  REFERENCES Vehicles(vehicle_id),
  FOREIGN KEY (staff_id)    REFERENCES Staff(staff_id)
) ENCRYPTION = 'Y';

CREATE TABLE AuditLogs (
  log_id     BIGINT AUTO_INCREMENT PRIMARY KEY,
  event_time DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  app_user   VARCHAR(50),      -- person logged in to the application
  db_user    VARCHAR(100),     -- MySQL account that ran the statement
  ip_address VARCHAR(45),
  action     VARCHAR(40) NOT NULL,
  table_name VARCHAR(40),
  record_id  INT,
  details    VARCHAR(500),
  INDEX (event_time), INDEX (action)
) ENCRYPTION = 'Y';

INSERT INTO Roles (role_name, description) VALUES
 ('Administrator', 'Manages inventory, customers, staff accounts, reports and audit logs'),
 ('Sales Staff',   'Searches vehicles, manages customers and records own sales');

INSERT INTO Vehicles (registration_number, brand, model, manufacture_year, price) VALUES
 ('VEH 2101','Perodua','Myvi 1.5 AV',2023, 59900.00),
 ('VEH 1874','Proton','X50 Flagship',2022, 98500.00),
 ('WXY 4412','Honda','City 1.5 RS',2021, 82800.00),
 ('BQK 9035','Toyota','Vios 1.5 G',2020, 71200.00),
 ('VGA 3306','Honda','Civic 1.5 TC',2019, 96500.00),
 ('WC 7718 K','Mazda','CX-5 2.0G',2018, 88000.00),
 ('BNC 5120','Perodua','Bezza 1.3 X',2021, 41500.00),
 ('VFD 6641','Toyota','Corolla Cross',2024,129800.00);
