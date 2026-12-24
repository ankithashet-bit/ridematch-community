-- =====================================================================
-- RideMatch - Phase 5 Database Migration
-- SOS Emergency, Women-Only Rides & Safety, Voice & Text Chatbot
-- Safe to re-run multiple times (Idempotent)
-- =====================================================================

USE `ridematch`;

-- 1. Add gender to users table
SET @dbname = DATABASE();
SET @tablename = 'users';
SET @columnname = 'gender';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `users` ADD COLUMN `gender` ENUM(\'female\',\'male\',\'other\',\'undisclosed\') NOT NULL DEFAULT \'undisclosed\' AFTER `phone`;'
));
PREPARE alterUsersGender FROM @preparedStatement;
EXECUTE alterUsersGender;
DEALLOCATE PREPARE alterUsersGender;

-- 2. Add gender, women_verified, and women_only_mode to drivers table
SET @tablename = 'drivers';
-- gender
SET @columnname = 'gender';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `drivers` ADD COLUMN `gender` ENUM(\'female\',\'male\',\'other\',\'undisclosed\') NOT NULL DEFAULT \'undisclosed\' AFTER `vehicle_type`;'
));
PREPARE alterDriversGender FROM @preparedStatement;
EXECUTE alterDriversGender;
DEALLOCATE PREPARE alterDriversGender;

-- women_verified
SET @columnname = 'women_verified';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `drivers` ADD COLUMN `women_verified` TINYINT NOT NULL DEFAULT 0 AFTER `gender`;'
));
PREPARE alterDriversWomenVerified FROM @preparedStatement;
EXECUTE alterDriversWomenVerified;
DEALLOCATE PREPARE alterDriversWomenVerified;

-- women_only_mode
SET @columnname = 'women_only_mode';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `drivers` ADD COLUMN `women_only_mode` TINYINT NOT NULL DEFAULT 0 AFTER `women_verified`;'
));
PREPARE alterDriversWomenOnlyMode FROM @preparedStatement;
EXECUTE alterDriversWomenOnlyMode;
DEALLOCATE PREPARE alterDriversWomenOnlyMode;

-- 3. Update vehicle_type in drivers and rides to include 'ambulance' (safe if not exists)
SET @tablename = 'drivers';
SET @columnname = 'vehicle_type';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'ALTER TABLE `drivers` MODIFY COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\',\'ambulance\') NOT NULL DEFAULT \'cab\';',
  'ALTER TABLE `drivers` ADD COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\',\'ambulance\') NOT NULL DEFAULT \'cab\' AFTER `user_id`;'
));
PREPARE alterDriversVType FROM @preparedStatement;
EXECUTE alterDriversVType;
DEALLOCATE PREPARE alterDriversVType;

SET @tablename = 'rides';
SET @columnname = 'vehicle_type';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'ALTER TABLE `rides` MODIFY COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\',\'ambulance\') NOT NULL DEFAULT \'cab\';',
  'ALTER TABLE `rides` ADD COLUMN `vehicle_type` ENUM(\'bike\',\'auto\',\'cab\',\'suv\',\'ambulance\') NOT NULL DEFAULT \'cab\' AFTER `pickup_zone_id`;'
));
PREPARE alterRidesVType FROM @preparedStatement;
EXECUTE alterRidesVType;
DEALLOCATE PREPARE alterRidesVType;

-- Ensure fare_rates table exists
CREATE TABLE IF NOT EXISTS `fare_rates` (
    `vehicle_type` VARCHAR(20) PRIMARY KEY,
    `base_fare` DECIMAL(8, 2) NOT NULL,
    `per_km` DECIMAL(8, 2) NOT NULL,
    `per_min` DECIMAL(8, 2) NOT NULL,
    `capacity` INT NOT NULL,
    `icon` VARCHAR(50) NOT NULL,
    `label` VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `fare_rates` (`vehicle_type`, `base_fare`, `per_km`, `per_min`, `capacity`, `icon`, `label`) VALUES
('bike', 20.00, 6.00, 0.80, 1, 'fa-motorcycle', 'Bike'),
('auto', 30.00, 9.00, 1.00, 3, 'fa-taxi', 'Auto'),
('cab', 40.00, 12.00, 1.50, 4, 'fa-car', 'RideMatch Cab'),
('suv', 60.00, 16.00, 2.00, 6, 'fa-van-shuttle', 'Prime SUV')
ON DUPLICATE KEY UPDATE `base_fare`=VALUES(`base_fare`), `per_km`=VALUES(`per_km`), `per_min`=VALUES(`per_min`), `capacity`=VALUES(`capacity`), `icon`=VALUES(`icon`), `label`=VALUES(`label`);

-- 4. Add emergency, women-only, start_pin, share_token & safety columns to rides
SET @tablename = 'rides';

-- priority
SET @columnname = 'priority';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `priority` ENUM(\'normal\',\'emergency\') NOT NULL DEFAULT \'normal\' AFTER `vehicle_type`;'
));
PREPARE alterRidesPriority FROM @preparedStatement;
EXECUTE alterRidesPriority;
DEALLOCATE PREPARE alterRidesPriority;

-- sos_type
SET @columnname = 'sos_type';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `sos_type` ENUM(\'medical\',\'unsafe\',\'accident\') NULL AFTER `priority`;'
));
PREPARE alterRidesSosType FROM @preparedStatement;
EXECUTE alterRidesSosType;
DEALLOCATE PREPARE alterRidesSosType;

-- hospital_id (or safe_place_id)
SET @columnname = 'hospital_id';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `hospital_id` INT NULL AFTER `sos_type`;'
));
PREPARE alterRidesHospitalId FROM @preparedStatement;
EXECUTE alterRidesHospitalId;
DEALLOCATE PREPARE alterRidesHospitalId;

-- women_only
SET @columnname = 'women_only';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `women_only` TINYINT NOT NULL DEFAULT 0 AFTER `hospital_id`;'
));
PREPARE alterRidesWomenOnly FROM @preparedStatement;
EXECUTE alterRidesWomenOnly;
DEALLOCATE PREPARE alterRidesWomenOnly;

-- start_pin
SET @columnname = 'start_pin';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `start_pin` CHAR(4) NULL AFTER `women_only`;'
));
PREPARE alterRidesStartPin FROM @preparedStatement;
EXECUTE alterRidesStartPin;
DEALLOCATE PREPARE alterRidesStartPin;

-- share_token
SET @columnname = 'share_token';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `share_token` CHAR(32) NULL AFTER `start_pin`;'
));
PREPARE alterRidesShareToken FROM @preparedStatement;
EXECUTE alterRidesShareToken;
DEALLOCATE PREPARE alterRidesShareToken;

-- safety_checkins
SET @columnname = 'safety_checkins';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `safety_checkins` INT NOT NULL DEFAULT 0 AFTER `share_token`;'
));
PREPARE alterRidesSafetyCheckins FROM @preparedStatement;
EXECUTE alterRidesSafetyCheckins;
DEALLOCATE PREPARE alterRidesSafetyCheckins;

-- Add index on share_token if not exists
SET @indexname = 'idx_rides_share_token';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (index_name = @indexname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD INDEX `idx_rides_share_token` (`share_token`);'
));
PREPARE alterRidesIndexShareToken FROM @preparedStatement;
EXECUTE alterRidesIndexShareToken;
DEALLOCATE PREPARE alterRidesIndexShareToken;

-- 5. Create emergency_contacts table (max 3 per user)
CREATE TABLE IF NOT EXISTS `emergency_contacts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `relation` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ec_user` (`user_id`),
    CONSTRAINT `fk_ec_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Create safe_places table (Hospitals & Police Stations)
CREATE TABLE IF NOT EXISTS `safe_places` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `type` ENUM('hospital','police') NOT NULL,
    `lat` DECIMAL(10, 7) NOT NULL,
    `lng` DECIMAL(10, 7) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_safe_places_type` (`type`),
    INDEX `idx_safe_places_coords` (`lat`, `lng`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Create chat_messages table (Keep last 50 per user)
CREATE TABLE IF NOT EXISTS `chat_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `role` ENUM('user','assistant','system') NOT NULL,
    `message` TEXT NOT NULL,
    `lang` VARCHAR(10) NOT NULL DEFAULT 'en',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_chat_user` (`user_id`, `created_at`),
    CONSTRAINT `fk_chat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Seed safe_places (6 Mysuru hospitals + 3 police stations)
INSERT INTO `safe_places` (`id`, `name`, `type`, `lat`, `lng`, `phone`, `address`) VALUES
-- 6 Hospitals
(1, 'Apollo BGS Hospital', 'hospital', 12.2858000, 76.6278000, '+91 821 2568888', 'Adhichunchanagiri Road, Kuvempunagar, Mysuru'),
(2, 'Columbia Asia (Manipal) Hospital', 'hospital', 12.3385000, 76.6534000, '+91 821 3989896', 'Bangalore-Mysore Ring Road Junction, Bannimantap, Mysuru'),
(3, 'K.R. Hospital (Govt Medical College)', 'hospital', 12.3138000, 76.6499000, '+91 821 2520102', 'Sayyaji Rao Road, Medar Block, Yadavagiri, Mysuru'),
(4, 'JSS Hospital', 'hospital', 12.2982000, 76.6575000, '+91 821 2335555', 'Mahatma Gandhi Road, Agrahara, Mysuru'),
(5, 'Narayana Multispeciality Hospital', 'hospital', 12.3312000, 76.6853000, '+91 821 7122222', 'CA-2, RS Naidu Nagar, Devanur 2nd Stage, Mysuru'),
(6, 'Cauvery Heart & Multi-Speciality Hospital', 'hospital', 12.3021000, 76.6811000, '+91 821 2477777', 'Siddartha Layout, Alanahalli Ring Road, Mysuru'),
-- 3 Police Stations
(7, 'Devaraja Police Station', 'police', 12.3105000, 76.6515000, '+91 821 2418306', 'Sayyaji Rao Rd, Devaraja Mohalla, Shivarampet, Mysuru'),
(8, 'Lakshmipuram Police Station', 'police', 12.2960000, 76.6450000, '+91 821 2418310', 'JLB Road, Chamundipuram, Lakshmipuram, Mysuru'),
(9, 'Kuvempunagar Police Station', 'police', 12.2880000, 76.6310000, '+91 821 2418324', 'Double Road, Kuvempu Nagara, Mysuru')
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `type` = VALUES(`type`),
    `lat` = VALUES(`lat`),
    `lng` = VALUES(`lng`),
    `phone` = VALUES(`phone`),
    `address` = VALUES(`address`);

-- 9. Add fare_rate for ambulance (emergency = 0 fare)
INSERT INTO `fare_rates` (`vehicle_type`, `base_fare`, `per_km`, `per_min`, `capacity`, `icon`, `label`)
VALUES ('ambulance', 0.00, 0.00, 0.00, 2, 'fa-truck-medical', 'Emergency Ambulance')
ON DUPLICATE KEY UPDATE `base_fare`=0, `per_km`=0, `per_min`=0, `icon`='fa-truck-medical', `label`='Emergency Ambulance';

-- 10. Update existing users with declared genders
UPDATE `users` SET `gender` = 'female' WHERE `id` = 1; -- Ananya Sharma
UPDATE `users` SET `gender` = 'male' WHERE `id` = 2;   -- Rahul Verma
UPDATE `users` SET `gender` = 'female' WHERE `id` = 9; -- Deepa Hegde (driver)
UPDATE `drivers` SET `gender` = 'female', `women_verified` = 1 WHERE `user_id` = 9;

-- 11. Seed Users for 2 Ambulances and 6 Verified Women Drivers
INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `phone`, `role`, `gender`, `created_at`) VALUES
-- 2 Ambulances
(18, 'Dr. Ramesh Prasad (Ambulance Unit 1)', 'ambulance1@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448110108', 'driver', 'male', NOW() - INTERVAL 40 DAY),
(19, 'Sister Mary Joseph (Ambulance Unit 2)', 'ambulance2@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448220108', 'driver', 'female', NOW() - INTERVAL 35 DAY),
-- 6 Verified Women Drivers (bike 2, auto 1, cab 2, suv 1)
(20, 'Kavitha Manjunath', 'kavitha@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448332021', 'driver', 'female', NOW() - INTERVAL 30 DAY),
(21, 'Pooja Hegde', 'pooja@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448442022', 'driver', 'female', NOW() - INTERVAL 28 DAY),
(22, 'Lakshmi Devi', 'lakshmi@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448553031', 'driver', 'female', NOW() - INTERVAL 25 DAY),
(23, 'Sunitha Rao', 'sunitha@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448664041', 'driver', 'female', NOW() - INTERVAL 22 DAY),
(24, 'Asha Kumari', 'asha@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448774042', 'driver', 'female', NOW() - INTERVAL 20 DAY),
(25, 'Meenakshi Sundaram', 'meenakshi@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448885051', 'driver', 'female', NOW() - INTERVAL 18 DAY)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `email` = VALUES(`email`),
    `gender` = VALUES(`gender`);

-- 12. Seed Drivers for 2 Ambulances and 6 Verified Women Drivers
INSERT INTO `drivers` (`user_id`, `vehicle_model`, `plate`, `vehicle_type`, `gender`, `women_verified`, `women_only_mode`, `status`, `lat`, `lng`, `rating`, `acceptance_rate`, `rides_today`, `last_ride_end`, `updated_at`) VALUES
-- 2 Ambulances
(18, 'Force Motors Traveller Ambulance', 'KA-09-AM-1081', 'ambulance', 'male', 0, 0, 'available', 12.3130000, 76.6490000, 4.95, 99.00, 2, NOW() - INTERVAL 45 MINUTE, NOW()),
(19, 'Tata Winger Critical Care', 'KA-09-AM-1082', 'ambulance', 'female', 1, 0, 'available', 12.2870000, 76.6290000, 4.98, 99.50, 1, NOW() - INTERVAL 60 MINUTE, NOW()),
-- 6 Verified Women Drivers
-- Bike 1 & 2
(20, 'TVS Jupiter Pink Edition', 'KA-09-WB-2021', 'bike', 'female', 1, 1, 'available', 12.3040000, 76.6520000, 4.90, 97.00, 3, NOW() - INTERVAL 15 MINUTE, NOW()),
(21, 'Honda Dio Sports', 'KA-09-WB-2022', 'bike', 'female', 1, 0, 'available', 12.3110000, 76.6440000, 4.85, 95.00, 4, NOW() - INTERVAL 20 MINUTE, NOW()),
-- Auto
(22, 'Bajaj Compact LPG Auto', 'KA-09-WA-3031', 'auto', 'female', 1, 1, 'available', 12.3010000, 76.6570000, 4.88, 96.00, 2, NOW() - INTERVAL 35 MINUTE, NOW()),
-- Cab 1 & 2
(23, 'Tata Tiago EV', 'KA-09-WC-4041', 'cab', 'female', 1, 1, 'available', 12.3070000, 76.6490000, 4.94, 98.00, 3, NOW() - INTERVAL 25 MINUTE, NOW()),
(24, 'Maruti Swift Dzire Prime', 'KA-09-WC-4042', 'cab', 'female', 1, 0, 'available', 12.2960000, 76.6420000, 4.89, 94.00, 5, NOW() - INTERVAL 10 MINUTE, NOW()),
-- SUV
(25, 'Mahindra Scorpio Classic', 'KA-09-WS-5051', 'suv', 'female', 1, 1, 'available', 12.3180000, 76.6530000, 4.92, 97.50, 1, NOW() - INTERVAL 75 MINUTE, NOW())
ON DUPLICATE KEY UPDATE
    `vehicle_model` = VALUES(`vehicle_model`),
    `plate` = VALUES(`plate`),
    `vehicle_type` = VALUES(`vehicle_type`),
    `gender` = VALUES(`gender`),
    `women_verified` = VALUES(`women_verified`),
    `women_only_mode` = VALUES(`women_only_mode`),
    `status` = 'available';

-- 13. Seed sample emergency contacts for Demo Passenger (user_id 1)
INSERT INTO `emergency_contacts` (`id`, `user_id`, `name`, `phone`, `relation`, `created_at`) VALUES
(1, 1, 'Ramesh Sharma (Father)', '+91 9845011223', 'Father', NOW()),
(2, 1, 'Priya Sharma (Sister)', '+91 9845099887', 'Sister', NOW())
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `phone`=VALUES(`phone`), `relation`=VALUES(`relation`);
