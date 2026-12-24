-- =====================================================================
-- RideMatch - Phase 3 Database Migration
-- SOS Emergency Dispatch, Hospitals, and Analytics Support
-- Safe to re-run multiple times (Idempotent)
-- =====================================================================

USE `ridematch`;

-- 1. Add priority column to rides table if not already present
SET @dbname = DATABASE();
SET @tablename = 'rides';
SET @columnname = 'priority';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `rides` ADD COLUMN `priority` ENUM(\'normal\',\'emergency\') NOT NULL DEFAULT \'normal\' AFTER `vehicle_type`;'
));
PREPARE alterRidesPriority FROM @preparedStatement;
EXECUTE alterRidesPriority;
DEALLOCATE PREPARE alterRidesPriority;

-- 2. Create hospitals table
CREATE TABLE IF NOT EXISTS `hospitals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `lat` DECIMAL(10, 7) NOT NULL,
    `lng` DECIMAL(10, 7) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_hospitals_coords` (`lat`, `lng`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Seed 6 real Mysuru hospitals
INSERT INTO `hospitals` (`id`, `name`, `lat`, `lng`, `phone`, `address`) VALUES
(1, 'Apollo BGS Hospital', 12.2858000, 76.6278000, '+91 821 2568888', 'Adhichunchanagiri Road, Kuvempunagar, Mysuru'),
(2, 'Columbia Asia (Manipal) Hospital', 12.3385000, 76.6534000, '+91 821 3989896', 'Bangalore-Mysore Ring Road Junction, Bannimantap, Mysuru'),
(3, 'K.R. Hospital (Govt Medical College)', 12.3138000, 76.6499000, '+91 821 2520102', 'Sayyaji Rao Road, Medar Block, Yadavagiri, Mysuru'),
(4, 'JSS Hospital', 12.2982000, 76.6575000, '+91 821 2335555', 'Mahatma Gandhi Road, Agrahara, Mysuru'),
(5, 'Narayana Multispeciality Hospital', 12.3312000, 76.6853000, '+91 821 7122222', 'CA-2, RS Naidu Nagar, Devanur 2nd Stage, Mysuru'),
(6, 'Cauvery Heart & Multi-Speciality Hospital', 12.3021000, 76.6811000, '+91 821 2477777', 'Siddartha Layout, Alanahalli Ring Road, Mysuru')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `phone`=VALUES(`phone`), `address`=VALUES(`address`);

-- 4. Seed historical allocation_log data for Impact analysis if only few exist
INSERT IGNORE INTO `allocation_log` (`ride_id`, `driver_id`, `distance_km`, `eta_min`, `workload_score`, `acceptance_score`, `idle_score`, `total_score`, `selected`) VALUES
-- Ride 1
(1, 3, 1.40, 4.00, 0.7500, 0.9500, 0.8000, 0.8650, 1),
(1, 4, 1.10, 3.20, 0.4000, 0.8500, 0.4500, 0.7420, 0),
(1, 5, 2.20, 5.80, 0.8000, 0.9200, 0.7000, 0.7710, 0),
-- Ride 2
(2, 4, 1.90, 5.00, 0.8000, 0.9800, 0.8500, 0.8750, 1),
(2, 6, 1.50, 3.80, 0.4500, 0.8800, 0.5000, 0.7630, 0),
(2, 7, 2.40, 6.20, 0.7000, 0.9000, 0.6500, 0.7480, 0),
-- Ride 3
(3, 5, 2.10, 6.00, 0.8500, 0.9400, 0.9000, 0.8920, 1),
(3, 8, 1.60, 4.20, 0.5000, 0.8600, 0.5500, 0.7810, 0),
(3, 9, 2.80, 7.50, 0.6000, 0.9100, 0.6000, 0.7250, 0),
-- Ride 4
(4, 6, 1.30, 4.00, 0.8200, 0.9900, 0.8800, 0.9010, 1),
(4, 3, 1.05, 3.00, 0.4500, 0.8900, 0.4000, 0.7620, 0),
(4, 11, 2.00, 5.50, 0.7500, 0.9300, 0.7000, 0.7950, 0),
-- Ride 5
(5, 7, 1.80, 5.00, 0.7800, 0.9200, 0.8200, 0.8510, 1),
(5, 10, 1.35, 3.60, 0.4200, 0.8500, 0.4500, 0.7490, 0),
(5, 12, 2.60, 7.00, 0.8000, 0.9500, 0.7500, 0.7820, 0),
-- Ride 6
(6, 8, 1.20, 3.00, 0.9000, 0.9600, 0.9200, 0.9240, 1),
(6, 4, 1.70, 4.80, 0.6000, 0.9100, 0.6500, 0.7850, 0),
-- Ride 7
(7, 9, 1.60, 5.00, 0.8000, 0.9700, 0.8500, 0.8710, 1),
(7, 6, 1.25, 3.50, 0.4000, 0.8800, 0.5000, 0.7520, 0),
-- Ride 8
(8, 10, 1.50, 4.00, 0.8500, 0.9300, 0.8000, 0.8670, 1),
(8, 11, 1.20, 3.20, 0.5000, 0.8700, 0.4500, 0.7650, 0),
-- Ride 9
(9, 11, 1.70, 5.00, 0.8200, 0.9500, 0.8500, 0.8760, 1),
(9, 7, 1.30, 3.60, 0.4500, 0.8600, 0.5000, 0.7580, 0);

-- 5. Seed sample reassignment audit events for Impact metrics
INSERT IGNORE INTO `ride_events` (`id`, `ride_id`, `event_type`, `message`, `created_at`) VALUES
(901, 8, 'driver_assigned', 'Driver Suresh Gowda assigned by allocator', NOW() - INTERVAL 20 DAY),
(902, 8, 'driver_timeout', 'Driver Suresh Gowda timed out after 30 seconds', NOW() - INTERVAL 20 DAY + INTERVAL 30 SECOND),
(903, 8, 'driver_reassigned', 'Allocator reassigned ride to Driver Manjunath K', NOW() - INTERVAL 20 DAY + INTERVAL 35 SECOND),
(904, 16, 'driver_assigned', 'Driver Chetan Rao assigned by allocator', NOW() - INTERVAL 13 DAY),
(905, 16, 'driver_rejected', 'Driver Chetan Rao rejected booking (vehicle issue)', NOW() - INTERVAL 13 DAY + INTERVAL 15 SECOND),
(906, 16, 'driver_reassigned', 'Allocator reassigned ride to Driver Praveen Nayak', NOW() - INTERVAL 13 DAY + INTERVAL 20 SECOND);
