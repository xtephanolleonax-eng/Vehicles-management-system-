-- Run this ONCE in phpMyAdmin (SQL tab) if you already installed the earlier version.
-- It adds parking areas, online reservations and company settings. Your data is kept.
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

INSERT IGNORE INTO areas (name, address, description, hours, map_url) VALUES
 ('Main Market Parking', 'Next to the central market, Main Road', 'Covered and open bays right beside the market. Best for shopping trips.', 'Open daily, 06:00 to 22:00', NULL),
 ('Bus Stand Parking', 'Opposite the main bus stand', 'Large lot with space for cars, motorbikes and trucks. Good for long stays.', 'Open every day, 24 hours', NULL),
 ('Hospital Parking', 'Gate B, near the regional hospital', 'Short-stay bays close to the hospital entrance.', 'Open every day, 24 hours', NULL);

ALTER TABLE slots ADD COLUMN IF NOT EXISTS area_id INT NULL AFTER id;
UPDATE slots SET area_id = (SELECT MIN(id) FROM areas) WHERE area_id IS NULL;
ALTER TABLE slots MODIFY area_id INT NOT NULL;
ALTER TABLE slots DROP INDEX slot_number;
ALTER TABLE slots ADD UNIQUE KEY uq_area_slot (area_id, slot_number);
ALTER TABLE slots ADD FOREIGN KEY (area_id) REFERENCES areas(id);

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
