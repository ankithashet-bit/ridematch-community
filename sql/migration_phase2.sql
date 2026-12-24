-- =====================================================================
-- RideMatch - Phase 2 Database Migration
-- Vehicle Types: Bike, Auto, Cab, SUV & Fare Rates
-- Safe to re-run multiple times (Idempotent)
-- =====================================================================

USE `ridematch`;

-- 1. Add vehicle_type to drivers table if not already present
SET @dbname = DATABASE();
SET @tablename = 'drivers';
SET @columnname = 'vehicle_type';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `drivers` ADD COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\') NOT NULL DEFAULT \'cab\' AFTER `plate`;'
));
PREPARE alterDrivers FROM @preparedStatement;
EXECUTE alterDrivers;
DEALLOCATE PREPARE alterDrivers;

-- 2. Add vehicle_type to rides table if not already present
SET @tablename = 'rides';
SET @columnname = 'vehicle_type';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\') NOT NULL DEFAULT \'cab\' AFTER `is_pooled`;'
));
PREPARE alterRides FROM @preparedStatement;
EXECUTE alterRides;
DEALLOCATE PREPARE alterRides;

-- 3. Create fare_rates table
CREATE TABLE IF NOT EXISTS `fare_rates` (
    `vehicle_type` ENUM('bike', 'auto', 'cab', 'suv') PRIMARY KEY,
    `base_fare` DECIMAL(8, 2) NOT NULL,
    `per_km` DECIMAL(8, 2) NOT NULL,
    `per_min` DECIMAL(8, 2) NOT NULL,
    `capacity` INT NOT NULL,
    `icon` VARCHAR(50) NOT NULL,
    `label` VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Seed / Update fare_rates:
-- Bike: base 20 / per_km 6 / per_min 0.8 / cap 1
-- Auto: base 30 / per_km 9 / per_min 1.0 / cap 3
-- Cab: base 40 / per_km 12 / per_min 1.5 / cap 4
-- SUV: base 60 / per_km 16 / per_min 2.0 / cap 6
INSERT INTO `fare_rates` (`vehicle_type`, `base_fare`, `per_km`, `per_min`, `capacity`, `icon`, `label`) VALUES
('bike', 20.00, 6.00, 0.80, 1, 'fa-motorcycle', 'RideMatch Bike'),
('auto', 30.00, 9.00, 1.00, 3, 'fa-taxi', 'RideMatch Auto'),
('cab', 40.00, 12.00, 1.50, 4, 'fa-car', 'RideMatch Cab'),
('suv', 60.00, 16.00, 2.00, 6, 'fa-van-shuttle', 'Prime SUV')
ON DUPLICATE KEY UPDATE
    `base_fare` = VALUES(`base_fare`),
    `per_km` = VALUES(`per_km`),
    `per_min` = VALUES(`per_min`),
    `capacity` = VALUES(`capacity`),
    `icon` = VALUES(`icon`),
    `label` = VALUES(`label`);

-- 5. Update existing demo drivers: spread 15 drivers across the 4 types
-- 4 Bikes (IDs 3, 7, 10 available; 17 offline)
UPDATE `drivers` SET `vehicle_type` = 'bike', `vehicle_model` = 'Bajaj Pulsar 150', `plate` = 'KA-09-BK-1024' WHERE `user_id` = 3;
UPDATE `drivers` SET `vehicle_type` = 'bike', `vehicle_model` = 'Hero Splendor Plus', `plate` = 'KA-09-BK-9034' WHERE `user_id` = 7;
UPDATE `drivers` SET `vehicle_type` = 'bike', `vehicle_model` = 'TVS Apache RTR', `plate` = 'KA-09-BK-8899' WHERE `user_id` = 10;
UPDATE `drivers` SET `vehicle_type` = 'bike', `vehicle_model` = 'Honda Activa 6G', `plate` = 'KA-09-BK-3345' WHERE `user_id` = 17;

-- 3 Autos (IDs 5, 8, 12 available)
UPDATE `drivers` SET `vehicle_type` = 'auto', `vehicle_model` = 'Bajaj RE Auto', `plate` = 'KA-09-AU-7821' WHERE `user_id` = 5;
UPDATE `drivers` SET `vehicle_type` = 'auto', `vehicle_model` = 'Piaggio Ape City', `plate` = 'KA-09-AU-5567' WHERE `user_id` = 8;
UPDATE `drivers` SET `vehicle_type` = 'auto', `vehicle_model` = 'Mahindra Treo Electric', `plate` = 'KA-09-AU-7744' WHERE `user_id` = 12;

-- 6 Cabs (IDs 4, 6, 9, 11 available; 13 busy; 16 offline)
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Toyota Etios', `plate` = 'KA-09-MA-4512' WHERE `user_id` = 4;
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Tata Tigor EV', `plate` = 'KA-09-EV-3011' WHERE `user_id` = 6;
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Maruti Swift Dzire', `plate` = 'KA-09-MA-2231' WHERE `user_id` = 9;
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Tata Nexon EV', `plate` = 'KA-09-EV-6712' WHERE `user_id` = 11;
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Maruti Swift', `plate` = 'KA-09-EA-4120' WHERE `user_id` = 13;
UPDATE `drivers` SET `vehicle_type` = 'cab', `vehicle_model` = 'Maruti Ciaz', `plate` = 'KA-09-MA-8812' WHERE `user_id` = 16;

-- 2 SUVs (ID 15 available; 14 busy)
UPDATE `drivers` SET `vehicle_type` = 'suv', `vehicle_model` = 'Toyota Innova Crysta', `plate` = 'KA-09-SU-6391', `status` = 'busy' WHERE `user_id` = 14;
UPDATE `drivers` SET `vehicle_type` = 'suv', `vehicle_model` = 'Mahindra XUV700', `plate` = 'KA-09-SU-1982', `status` = 'available' WHERE `user_id` = 15;

-- 6. Update past completed rides to reflect matching vehicle types
UPDATE `rides` SET `vehicle_type` = 'bike' WHERE `driver_id` IN (3, 7, 10, 17);
UPDATE `rides` SET `vehicle_type` = 'auto' WHERE `driver_id` IN (5, 8, 12);
UPDATE `rides` SET `vehicle_type` = 'cab'  WHERE `driver_id` IN (4, 6, 9, 11, 13, 16);
UPDATE `rides` SET `vehicle_type` = 'suv'  WHERE `driver_id` IN (14, 15);
