-- =====================================================================
-- RideMatch - Chatbot, Payment (UPI/Cash), Rating & Tips Migration
-- Safe to re-run multiple times
-- =====================================================================

USE `ridematch`;

-- 1. Add payment_status to rides table if not present
SET @col_payment_status = (
    SELECT COUNT(*) FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rides' AND COLUMN_NAME = 'payment_status'
);
SET @sql_payment_status = IF(
    @col_payment_status = 0,
    "ALTER TABLE `rides` ADD COLUMN `payment_status` ENUM('pending', 'paid') NOT NULL DEFAULT 'pending' AFTER `payment_method`",
    "SELECT 1"
);
PREPARE stmt1 FROM @sql_payment_status; EXECUTE stmt1; DEALLOCATE PREPARE stmt1;

-- 2. Add payment_ref to rides table if not present
SET @col_payment_ref = (
    SELECT COUNT(*) FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rides' AND COLUMN_NAME = 'payment_ref'
);
SET @sql_payment_ref = IF(
    @col_payment_ref = 0,
    "ALTER TABLE `rides` ADD COLUMN `payment_ref` VARCHAR(100) NULL AFTER `payment_status`",
    "SELECT 1"
);
PREPARE stmt2 FROM @sql_payment_ref; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

-- 3. Add rating to rides table if not present
SET @col_rating = (
    SELECT COUNT(*) FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rides' AND COLUMN_NAME = 'rating'
);
SET @sql_rating = IF(
    @col_rating = 0,
    "ALTER TABLE `rides` ADD COLUMN `rating` TINYINT NULL AFTER `cancellation_fee`",
    "SELECT 1"
);
PREPARE stmt3 FROM @sql_rating; EXECUTE stmt3; DEALLOCATE PREPARE stmt3;

-- 4. Add tip_amount to rides table if not present
SET @col_tip = (
    SELECT COUNT(*) FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rides' AND COLUMN_NAME = 'tip_amount'
);
SET @sql_tip = IF(
    @col_tip = 0,
    "ALTER TABLE `rides` ADD COLUMN `tip_amount` DECIMAL(8, 2) NOT NULL DEFAULT 0.00 AFTER `rating`",
    "SELECT 1"
);
PREPARE stmt4 FROM @sql_tip; EXECUTE stmt4; DEALLOCATE PREPARE stmt4;

-- 5. Ensure chat_messages table exists
CREATE TABLE IF NOT EXISTS `chat_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `role` ENUM('user', 'assistant', 'system') NOT NULL,
    `message` TEXT NOT NULL,
    `lang` VARCHAR(10) NOT NULL DEFAULT 'en',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_chat_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
