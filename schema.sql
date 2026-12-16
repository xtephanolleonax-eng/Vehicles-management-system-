CREATE DATABASE IF NOT EXISTS parking_db CHARACTER SET utf8mb4;
USE parking_db;

CREATE TABLE IF NOT EXISTS areas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    address     VARCHAR(200) NOT NULL,
    description VARCHAR(500) NULL,
    hours       VARCHAR(100) NULL,
    map_url     VARCHAR(500) NULL,
    active      TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS slots (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    area_id     INT NOT NULL,
    slot_number VARCHAR(10) NOT NULL,
    type        ENUM('car','bike','truck') NOT NULL,
    status      ENUM('free','occupied') NOT NULL DEFAULT 'free',
    UNIQUE KEY uq_area_slot (area_id, slot_number),
    FOREIGN KEY (area_id) REFERENCES areas(id)
);

CREATE TABLE IF NOT EXISTS vehicles (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    plate_no   VARCHAR(15) NOT NULL UNIQUE,
    type       ENUM('car','bike','truck') NOT NULL,
    owner_name VARCHAR(100) NULL
);

CREATE TABLE IF NOT EXISTS parking_records (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    slot_id    INT NOT NULL,
    time_in    DATETIME NOT NULL,
    time_out   DATETIME NULL,
    fee        DECIMAL(10,2) NULL,
    status     ENUM('parked','exited') NOT NULL DEFAULT 'parked',
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (slot_id)    REFERENCES slots(id)
);

CREATE TABLE IF NOT EXISTS rates (
    vehicle_type   ENUM('car','bike','truck') PRIMARY KEY,
    price_per_hour DECIMAL(10,2) NOT NULL
);

CREATE TABLE IF NOT EXISTS payments (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL UNIQUE,
    amount    DECIMAL(10,2) NOT NULL,
    method    ENUM('cash','mobile_money') NOT NULL,
    paid_at   DATETIME NOT NULL,
    FOREIGN KEY (record_id) REFERENCES parking_records(id)
);

CREATE TABLE IF NOT EXISTS users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin','attendant') NOT NULL DEFAULT 'attendant'
);

CREATE TABLE IF NOT EXISTS reservations (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    code          CHAR(6) NOT NULL UNIQUE,
    slot_id       INT NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    phone         VARCHAR(20) NOT NULL,
    plate_no      VARCHAR(15) NOT NULL,
    arrival_time  DATETIME NOT NULL,
    expires_at    DATETIME NOT NULL,
    status        ENUM('active','used','cancelled','expired') NOT NULL DEFAULT 'active',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (slot_id) REFERENCES slots(id),
    INDEX (plate_no), INDEX (phone), INDEX (status, expires_at)
);

CREATE TABLE IF NOT EXISTS settings (
    name  VARCHAR(50) PRIMARY KEY,
    value VARCHAR(500) NOT NULL
);

-- ===== Sample data (edit it later in the admin pages) =====
INSERT IGNORE INTO areas (name, address, description, hours, map_url) VALUES
 ('Main Market Parking', 'Next to the central market, Main Road', 'Covered and open bays right beside the market. Best for shopping trips.', 'Open daily, 06:00 to 22:00', NULL),
 ('Bus Stand Parking', 'Opposite the main bus stand', 'Large lot with space for cars, motorbikes and trucks. Good for long stays.', 'Open every day, 24 hours', NULL),
 ('Hospital Parking', 'Gate B, near the regional hospital', 'Short-stay bays close to the hospital entrance.', 'Open every day, 24 hours', NULL);

INSERT IGNORE INTO slots (area_id, slot_number, type)
SELECT a.id, v.slot_number, v.type FROM areas a JOIN (
SELECT 'Main Market Parking' AS area, 'C1' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'C2' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'C3' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'C4' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'C5' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'C6' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'B1' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'B2' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'B3' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Main Market Parking' AS area, 'B4' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C1' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C2' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C3' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C4' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C5' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'C6' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'T1' AS slot_number, 'truck' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'T2' AS slot_number, 'truck' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'T3' AS slot_number, 'truck' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'B1' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'B2' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Bus Stand Parking' AS area, 'B3' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'C1' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'C2' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'C3' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'C4' AS slot_number, 'car' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'B1' AS slot_number, 'bike' AS type
 UNION ALL SELECT 'Hospital Parking' AS area, 'B2' AS slot_number, 'bike' AS type
) v ON v.area = a.name;

INSERT IGNORE INTO rates (vehicle_type, price_per_hour) VALUES
 ('car', 1000), ('bike', 500), ('truck', 2000);

-- Create the first admin by opening auth/create_admin.php once, then delete that file.
