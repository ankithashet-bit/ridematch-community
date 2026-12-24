   SET FOREIGN_KEY_CHECKS = 0;
-- =====================================================================
-- RideMatch - Seed Data
-- Mysuru (Karnataka) Prototype Environment
-- =====================================================================

USE `ridematch`;

-- Disable foreign key checks during seed insertion
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE `allocation_log`;
TRUNCATE TABLE `ride_events`;
TRUNCATE TABLE `notifications`;
TRUNCATE TABLE `rides`;
TRUNCATE TABLE `zones`;
TRUNCATE TABLE `drivers`;
TRUNCATE TABLE `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. USERS: Demo Passengers (IDs 1-2) and Drivers (IDs 3-17)
-- Password for all demo accounts is: password123
-- Hash: $2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru
-- ---------------------------------------------------------------------
INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `phone`, `role`, `created_at`) VALUES
-- Passengers
(1, 'Ananya Sharma', 'passenger@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9876543210', 'passenger', NOW() - INTERVAL 45 DAY),
(2, 'Rahul Verma', 'rahul@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9845012345', 'passenger', NOW() - INTERVAL 30 DAY),
-- 15 Drivers in Mysuru
(3, 'Ramesh Kumar', 'ramesh@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448110022', 'driver', NOW() - INTERVAL 60 DAY),
(4, 'Suresh Gowda', 'suresh@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448220033', 'driver', NOW() - INTERVAL 55 DAY),
(5, 'Vijay Prasad', 'vijay@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448330044', 'driver', NOW() - INTERVAL 50 DAY),
(6, 'Chetan Rao', 'chetan@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448440055', 'driver', NOW() - INTERVAL 48 DAY),
(7, 'Mohammed Arif', 'arif@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448550066', 'driver', NOW() - INTERVAL 42 DAY),
(8, 'Praveen Nayak', 'praveen@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448660077', 'driver', NOW() - INTERVAL 40 DAY),
(9, 'Deepa Hegde', 'deepa@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448770088', 'driver', NOW() - INTERVAL 38 DAY),
(10, 'Manjunath K', 'manjunath@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448880099', 'driver', NOW() - INTERVAL 35 DAY),
(11, 'Rajesh Shastry', 'rajesh@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9448990011', 'driver', NOW() - INTERVAL 32 DAY),
(12, 'Harish Gowda', 'harish@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886110022', 'driver', NOW() - INTERVAL 30 DAY),
(13, 'Naveen Joshi', 'naveen@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886220033', 'driver', NOW() - INTERVAL 28 DAY),
(14, 'Girish Patil', 'girish@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886330044', 'driver', NOW() - INTERVAL 25 DAY),
(15, 'Anand Shetty', 'anand@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886440055', 'driver', NOW() - INTERVAL 22 DAY),
(16, 'Raghavendra Bhat', 'raghav@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886550066', 'driver', NOW() - INTERVAL 20 DAY),
(17, 'Sunil Poojary', 'sunil@ridematch.com', '$2y$10$hcqjDTPW6g1CAPZTf2iAZuysESAezaH2/MD67nelzLzhxe0P.L6Ru', '+91 9886660077', 'driver', NOW() - INTERVAL 18 DAY);

-- ---------------------------------------------------------------------
-- 2. DRIVERS: Vehicles, Live Locations (Mysuru), Telemetry & Status
-- 4 Bikes, 3 Autos, 6 Cabs, 2 SUVs
-- 11 Available, 2 Busy, 2 Offline
-- ---------------------------------------------------------------------
INSERT INTO `drivers` (`user_id`, `vehicle_model`, `plate`, `vehicle_type`, `status`, `lat`, `lng`, `rating`, `acceptance_rate`, `rides_today`, `last_ride_end`, `updated_at`) VALUES
-- 4 Bikes
(3, 'Bajaj Pulsar 150', 'KA-09-BK-1024', 'bike', 'available', 12.3080000, 76.6530000, 4.85, 96.00, 4, NOW() - INTERVAL 25 MINUTE, NOW()),
(7, 'Hero Splendor Plus', 'KA-09-BK-9034', 'bike', 'available', 12.2980000, 76.6410000, 4.65, 88.00, 6, NOW() - INTERVAL 10 MINUTE, NOW()),
(10, 'TVS Apache RTR', 'KA-09-BK-8899', 'bike', 'available', 12.2860000, 76.6260000, 4.70, 90.00, 5, NOW() - INTERVAL 20 MINUTE, NOW()),
(17, 'Honda Activa 6G', 'KA-09-BK-3345', 'bike', 'offline', 12.2680000, 76.6350000, 4.72, 89.00, 0, NULL, NOW()),

-- 3 Autos
(5, 'Bajaj RE Auto', 'KA-09-AU-7821', 'auto', 'available', 12.3120000, 76.6490000, 4.75, 92.00, 5, NOW() - INTERVAL 15 MINUTE, NOW()),
(8, 'Piaggio Ape City', 'KA-09-AU-5567', 'auto', 'available', 12.3150000, 76.6300000, 4.80, 94.00, 1, NOW() - INTERVAL 80 MINUTE, NOW()),
(12, 'Mahindra Treo Electric', 'KA-09-AU-7744', 'auto', 'available', 12.3360000, 76.6530000, 4.78, 91.00, 4, NOW() - INTERVAL 18 MINUTE, NOW()),

-- 6 Cabs
(4, 'Toyota Etios', 'KA-09-MA-4512', 'cab', 'available', 12.3015000, 76.6570000, 4.90, 98.50, 2, NOW() - INTERVAL 40 MINUTE, NOW()),
(6, 'Tata Tigor EV', 'KA-09-EV-3011', 'cab', 'available', 12.3160000, 76.6450000, 4.95, 99.00, 3, NOW() - INTERVAL 60 MINUTE, NOW()),
(9, 'Maruti Swift Dzire', 'KA-09-MA-2231', 'cab', 'available', 12.3280000, 76.6250000, 4.92, 97.00, 3, NOW() - INTERVAL 35 MINUTE, NOW()),
(11, 'Tata Nexon EV', 'KA-09-EV-6712', 'cab', 'available', 12.3025000, 76.6660000, 4.88, 95.50, 2, NOW() - INTERVAL 50 MINUTE, NOW()),
(13, 'Maruti Swift', 'KA-09-EA-4120', 'cab', 'busy', 12.3050000, 76.6320000, 4.82, 93.00, 5, NOW() - INTERVAL 5 MINUTE, NOW()),
(16, 'Maruti Ciaz', 'KA-09-MA-8812', 'cab', 'offline', 12.3480000, 76.6190000, 4.91, 96.50, 0, NULL, NOW()),

-- 2 SUVs
(14, 'Toyota Innova Crysta', 'KA-09-SU-6391', 'suv', 'busy', 12.3550000, 76.5940000, 4.86, 95.00, 7, NOW() - INTERVAL 2 MINUTE, NOW()),
(15, 'Mahindra XUV700', 'KA-09-SU-1982', 'suv', 'available', 12.2780000, 76.6690000, 4.60, 86.00, 4, NOW() - INTERVAL 8 MINUTE, NOW());

-- ---------------------------------------------------------------------
-- 2b. FARE RATES: Base Pricing per Vehicle Type
-- ---------------------------------------------------------------------
INSERT INTO `fare_rates` (`vehicle_type`, `base_fare`, `per_km`, `per_min`, `capacity`, `icon`, `label`) VALUES
('bike', 20.00, 6.00, 0.80, 1, 'fa-motorcycle', 'RideMatch Bike'),
('auto', 30.00, 9.00, 1.00, 3, 'fa-taxi', 'RideMatch Auto'),
('cab', 40.00, 12.00, 1.50, 4, 'fa-car', 'RideMatch Cab'),
('suv', 60.00, 16.00, 2.00, 6, 'fa-van-shuttle', 'Prime SUV')
ON DUPLICATE KEY UPDATE `base_fare`=VALUES(`base_fare`);

-- ---------------------------------------------------------------------
-- 3. ZONES: 12 Grid Cells Covering Mysuru Metropolitan Area
-- Bounding boxes: Lat [12.2600, 12.3800], Lng [76.5800, 76.7000]
-- ---------------------------------------------------------------------
INSERT INTO `zones` (`id`, `name`, `min_lat`, `max_lat`, `min_lng`, `max_lng`) VALUES
(1, 'Hebbal Industrial & Infosys', 12.3500000, 12.3800000, 76.5800000, 76.6200000),
(2, 'Bannimantap & Metagalli', 12.3500000, 12.3800000, 76.6200000, 76.6600000),
(3, 'Belagola & Outer Ring North', 12.3500000, 12.3800000, 76.6600000, 76.7000000),
(4, 'Vijayanagar & Hootagalli', 12.3200000, 12.3500000, 76.5800000, 76.6200000),
(5, 'Gokulam & Vani Vilas', 12.3200000, 12.3500000, 76.6200000, 76.6600000),
(6, 'Mandi Mohalla & Railway Station', 12.3200000, 12.3500000, 76.6600000, 76.7000000),
(7, 'Jayalakshmipuram & Bogadi', 12.2900000, 12.3200000, 76.5800000, 76.6200000),
(8, 'Saraswathipuram & City Centre', 12.2900000, 12.3200000, 76.6200000, 76.6600000),
(9, 'Mysore Palace & Nazarbad', 12.2900000, 12.3200000, 76.6600000, 76.7000000),
(10, 'Kuvempunagar & Dattagalli', 12.2600000, 12.2900000, 76.5800000, 76.6200000),
(11, 'Ramakrishnanagar & Ashokapuram', 12.2600000, 12.2900000, 76.6200000, 76.6600000),
(12, 'Chamundi Hill & JP Nagar', 12.2600000, 12.2900000, 76.6600000, 76.7000000);

-- ---------------------------------------------------------------------
-- 4. RIDES: ~40 Completed Rides for History & Metrics
-- Passenger 1 (Demo) has 24 rides, Passenger 2 has 16 rides.
-- Fares calculated: base(40) + 12*dist + 1.5*eta, multiplied by surge, less 25% if pooled.
-- ---------------------------------------------------------------------
INSERT INTO `rides` (`id`, `passenger_id`, `driver_id`, `pickup_lat`, `pickup_lng`, `pickup_text`, `drop_lat`, `drop_lng`, `drop_text`, `distance_km`, `fare`, `surge_multiplier`, `pickup_eta_min`, `trip_eta_min`, `status`, `is_pooled`, `pool_id`, `pickup_zone_id`, `created_at`, `updated_at`) VALUES
-- 1
(1, 1, 3, 12.3051000, 76.6551000, 'Mysore Palace, Sayyaji Rao Rd', 12.3160000, 76.6450000, 'Mysuru Junction Railway Station', 2.40, 83.00, 1.00, 4, 9, 'completed', 0, NULL, 9, NOW() - INTERVAL 28 DAY, NOW() - INTERVAL 28 DAY + INTERVAL 25 MINUTE),
-- 2
(2, 1, 4, 12.3025000, 76.6660000, 'Mall of Mysore, MG Road', 12.3280000, 76.6250000, 'Gokulam 3rd Stage, 5th Main', 6.20, 142.50, 1.00, 5, 19, 'completed', 0, NULL, 9, NOW() - INTERVAL 26 DAY, NOW() - INTERVAL 26 DAY + INTERVAL 30 MINUTE),
-- 3
(3, 1, 5, 12.3150000, 76.6300000, 'Jayalakshmipuram, Kalidasa Rd', 12.3550000, 76.5940000, 'Infosys Campus, Hebbal Industrial Area', 8.50, 185.00, 1.00, 6, 28, 'completed', 0, NULL, 7, NOW() - INTERVAL 25 DAY, NOW() - INTERVAL 25 DAY + INTERVAL 40 MINUTE),
-- 4
(4, 2, 6, 12.3080000, 76.6530000, 'City Bus Stand, K.R. Circle', 12.2860000, 76.6260000, 'Kuvempunagar Complex', 4.80, 120.00, 1.00, 4, 15, 'completed', 0, NULL, 8, NOW() - INTERVAL 24 DAY, NOW() - INTERVAL 24 DAY + INTERVAL 25 MINUTE),
-- 5
(5, 1, 7, 12.2860000, 76.6260000, 'Kuvempunagar Complex', 12.3051000, 76.6551000, 'Mysore Palace, Sayyaji Rao Rd', 5.10, 131.00, 1.00, 5, 18, 'completed', 0, NULL, 10, NOW() - INTERVAL 23 DAY, NOW() - INTERVAL 23 DAY + INTERVAL 30 MINUTE),
-- 6
(6, 1, 8, 12.3160000, 76.6450000, 'Mysuru Junction Railway Station', 12.3025000, 76.6660000, 'Mall of Mysore, MG Road', 3.90, 106.00, 1.00, 3, 13, 'completed', 0, NULL, 6, NOW() - INTERVAL 22 DAY, NOW() - INTERVAL 22 DAY + INTERVAL 20 MINUTE),
-- 7 (Pooled)
(7, 2, 9, 12.3280000, 76.6250000, 'Gokulam 3rd Stage', 12.3080000, 76.6530000, 'City Bus Stand, K.R. Circle', 4.50, 89.00, 1.00, 5, 16, 'completed', 1, 101, 5, NOW() - INTERVAL 21 DAY, NOW() - INTERVAL 21 DAY + INTERVAL 28 MINUTE),
-- 8 (Surge)
(8, 1, 10, 12.3051000, 76.6551000, 'Mysore Palace North Gate', 12.2780000, 76.6690000, 'Chamundi Hill Foot Arch', 5.80, 172.00, 1.25, 4, 18, 'completed', 0, NULL, 9, NOW() - INTERVAL 20 DAY, NOW() - INTERVAL 20 DAY + INTERVAL 30 MINUTE),
-- 9
(9, 1, 11, 12.2780000, 76.6690000, 'Chamundi Hill Foot Arch', 12.3025000, 76.6660000, 'Sri Chamarajendra Zoological Gardens', 4.20, 112.50, 1.00, 5, 15, 'completed', 0, NULL, 12, NOW() - INTERVAL 19 DAY, NOW() - INTERVAL 19 DAY + INTERVAL 25 MINUTE),
-- 10
(10, 2, 12, 12.3360000, 76.6530000, 'Torch Light Ground, Bannimantap', 12.3160000, 76.6450000, 'Mysuru Junction Railway Station', 3.20, 94.00, 1.00, 4, 11, 'completed', 0, NULL, 2, NOW() - INTERVAL 18 DAY, NOW() - INTERVAL 18 DAY + INTERVAL 20 MINUTE),
-- 11
(11, 1, 3, 12.3020000, 76.6320000, 'Saraswathipuram Swimming Pool', 12.3550000, 76.5940000, 'Infosys Mysore Campus', 9.40, 201.00, 1.00, 7, 32, 'completed', 0, NULL, 8, NOW() - INTERVAL 18 DAY, NOW() - INTERVAL 18 DAY + INTERVAL 45 MINUTE),
-- 12 (Pooled)
(12, 1, 4, 12.3550000, 76.5940000, 'Infosys Mysore Campus', 12.3150000, 76.6300000, 'Jayalakshmipuram 1st Cross', 8.20, 143.00, 1.00, 6, 27, 'completed', 1, 102, 1, NOW() - INTERVAL 17 DAY, NOW() - INTERVAL 17 DAY + INTERVAL 38 MINUTE),
-- 13
(13, 2, 5, 12.3120000, 76.6490000, 'Devaraja Market, Shivarampet', 12.3360000, 76.6530000, 'Bannimantap Dental College', 3.60, 100.50, 1.00, 3, 12, 'completed', 0, NULL, 6, NOW() - INTERVAL 16 DAY, NOW() - INTERVAL 16 DAY + INTERVAL 20 MINUTE),
-- 14
(14, 1, 6, 12.3080000, 76.6530000, 'City Bus Stand', 12.3250000, 76.6310000, 'CFTRI Main Campus, Cheluvamba Park', 3.50, 98.00, 1.00, 4, 11, 'completed', 0, NULL, 8, NOW() - INTERVAL 15 DAY, NOW() - INTERVAL 15 DAY + INTERVAL 20 MINUTE),
-- 15
(15, 2, 7, 12.2980000, 76.6410000, 'JSS Hospital, Ramanuja Road', 12.2860000, 76.6260000, 'Kuvempunagar Bus Stand', 3.00, 91.00, 1.00, 4, 10, 'completed', 0, NULL, 8, NOW() - INTERVAL 14 DAY, NOW() - INTERVAL 14 DAY + INTERVAL 18 MINUTE),
-- 16 (Surge)
(16, 1, 8, 12.3051000, 76.6551000, 'Mysore Palace, Varaha Gate', 12.3150000, 76.6300000, 'Jayalakshmipuram 3rd Main', 4.30, 137.50, 1.20, 4, 14, 'completed', 0, NULL, 9, NOW() - INTERVAL 13 DAY, NOW() - INTERVAL 13 DAY + INTERVAL 24 MINUTE),
-- 17
(17, 1, 9, 12.3280000, 76.6250000, 'Gokulam 2nd Stage, Mathrumandali', 12.3160000, 76.6450000, 'Mysuru Junction Station Platform 1', 3.80, 103.50, 1.00, 5, 12, 'completed', 0, NULL, 5, NOW() - INTERVAL 12 DAY, NOW() - INTERVAL 12 DAY + INTERVAL 22 MINUTE),
-- 18
(18, 2, 10, 12.2680000, 76.6350000, 'Vidyaranyapuram 1st Cross', 12.3080000, 76.6530000, 'Suburban Bus Stand, Nilgiri Rd', 5.40, 127.00, 1.00, 6, 17, 'completed', 0, NULL, 11, NOW() - INTERVAL 11 DAY, NOW() - INTERVAL 11 DAY + INTERVAL 28 MINUTE),
-- 19
(19, 1, 11, 12.3025000, 76.6660000, 'Karanji Lake Nature Park', 12.3051000, 76.6551000, 'Devaraja Market Clock Tower', 2.10, 77.00, 1.00, 3, 8, 'completed', 0, NULL, 9, NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 10 DAY + INTERVAL 15 MINUTE),
-- 20 (Pooled)
(20, 2, 12, 12.3160000, 76.6450000, 'Mysuru Railway Station', 12.3550000, 76.5940000, 'Hebbal L&T Campus', 8.90, 148.00, 1.00, 5, 29, 'completed', 1, 103, 6, NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 9 DAY + INTERVAL 40 MINUTE),
-- 21
(21, 1, 3, 12.3150000, 76.6300000, 'Kalidasa Road, Vani Vilas', 12.3080000, 76.6530000, 'D. Devaraj Urs Road, Shivarampet', 3.10, 92.50, 1.00, 4, 10, 'completed', 0, NULL, 7, NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 9 DAY + INTERVAL 18 MINUTE),
-- 22
(22, 1, 4, 12.3050000, 76.6320000, 'Kukkarahalli Lake Gate', 12.3280000, 76.6250000, 'Gokulam Yoga Shala', 3.90, 104.50, 1.00, 4, 12, 'completed', 0, NULL, 8, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 8 DAY + INTERVAL 20 MINUTE),
-- 23
(23, 2, 5, 12.3080000, 76.6530000, 'Gandhi Square, Town Hall', 12.3360000, 76.6530000, 'St. Philomena Cathedral', 1.80, 72.00, 1.00, 3, 7, 'completed', 0, NULL, 8, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 8 DAY + INTERVAL 15 MINUTE),
-- 24
(24, 1, 6, 12.3360000, 76.6530000, 'St. Philomena Cathedral', 12.3051000, 76.6551000, 'Mysore Palace South Gate', 3.40, 96.50, 1.00, 4, 11, 'completed', 0, NULL, 2, NOW() - INTERVAL 7 DAY, NOW() - INTERVAL 7 DAY + INTERVAL 20 MINUTE),
-- 25 (Surge)
(25, 2, 7, 12.3025000, 76.6660000, 'Mall of Mysore Cinema', 12.3160000, 76.6450000, 'Mysuru Junction Station', 4.10, 134.00, 1.25, 5, 13, 'completed', 0, NULL, 9, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 6 DAY + INTERVAL 24 MINUTE),
-- 26
(26, 1, 8, 12.2860000, 76.6260000, 'Kuvempunagar M-Block', 12.3150000, 76.6300000, 'BM Hospital, Jayalakshmipuram', 4.70, 118.00, 1.00, 4, 15, 'completed', 0, NULL, 10, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 6 DAY + INTERVAL 23 MINUTE),
-- 27 (Pooled)
(27, 1, 9, 12.3150000, 76.6300000, 'Jayalakshmipuram 5th Cross', 12.3080000, 76.6530000, 'Mysore City Bus Stand', 3.30, 79.00, 1.00, 4, 11, 'completed', 1, 104, 7, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 5 DAY + INTERVAL 20 MINUTE),
-- 28
(28, 2, 10, 12.3550000, 76.5940000, 'Hebbal Ring Road Junction', 12.3280000, 76.6250000, 'Gokulam Doctors Corner', 5.60, 133.50, 1.00, 6, 17, 'completed', 0, NULL, 1, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 5 DAY + INTERVAL 27 MINUTE),
-- 29
(29, 1, 11, 12.3051000, 76.6551000, 'Mysore Palace Balarama Gate', 12.2980000, 76.6410000, 'Agrahara Circle, Vanivilas Road', 2.30, 81.00, 1.00, 3, 9, 'completed', 0, NULL, 9, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY + INTERVAL 16 MINUTE),
-- 30
(30, 2, 12, 12.2980000, 76.6410000, 'Agrahara Circle', 12.2780000, 76.6690000, 'Uttanahalli Ring Road', 5.10, 127.50, 1.00, 5, 17, 'completed', 0, NULL, 8, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY + INTERVAL 26 MINUTE),
-- 31
(31, 1, 3, 12.3160000, 76.6450000, 'Mysuru Junction Station Gate 2', 12.2860000, 76.6260000, 'Kuvempunagar Anikethana Rd', 5.20, 128.00, 1.00, 4, 17, 'completed', 0, NULL, 6, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY + INTERVAL 26 MINUTE),
-- 32 (Surge)
(32, 1, 4, 12.3025000, 76.6660000, 'Mall of Mysore PVR', 12.3550000, 76.5940000, 'Infosys Guest House, Hebbal', 11.20, 290.00, 1.35, 6, 34, 'completed', 0, NULL, 9, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY + INTERVAL 45 MINUTE),
-- 33
(33, 2, 5, 12.3250000, 76.6310000, 'Yadavagiri Railway Officers Colony', 12.3051000, 76.6551000, 'Mysore Palace East Gate', 3.60, 99.50, 1.00, 3, 11, 'completed', 0, NULL, 5, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY + INTERVAL 18 MINUTE),
-- 34
(34, 1, 6, 12.3080000, 76.6530000, 'Lashkar Mohalla, Old Post Office', 12.3025000, 76.6660000, 'Race Course Ground, Lalitha Mahal Rd', 2.80, 89.00, 1.00, 4, 10, 'completed', 0, NULL, 8, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY + INTERVAL 17 MINUTE),
-- 35 (Pooled)
(35, 2, 7, 12.3280000, 76.6250000, 'Gokulam 3rd Stage Main Road', 12.3550000, 76.5940000, 'BEML Layout, Belagola', 6.00, 105.00, 1.00, 5, 19, 'completed', 1, 105, 5, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY + INTERVAL 30 MINUTE),
-- 36
(36, 1, 8, 12.3020000, 76.6320000, 'K.G. Koppal, Saraswathipuram', 12.3160000, 76.6450000, 'Mysuru Junction Platform 6', 3.70, 101.00, 1.00, 4, 12, 'completed', 0, NULL, 8, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY + INTERVAL 20 MINUTE),
-- 37
(37, 1, 9, 12.3051000, 76.6551000, 'Mysore Palace Main Entrance', 12.3360000, 76.6530000, 'Bannimantap LIC Circle', 4.00, 107.00, 1.00, 4, 13, 'completed', 0, NULL, 9, NOW() - INTERVAL 18 HOUR, NOW() - INTERVAL 18 HOUR + INTERVAL 22 MINUTE),
-- 38
(38, 2, 10, 12.2860000, 76.6260000, 'Kuvempunagar Vivekananda Circle', 12.3051000, 76.6551000, 'Lansdowne Building, Sayyaji Rao Rd', 4.90, 122.50, 1.00, 4, 16, 'completed', 0, NULL, 10, NOW() - INTERVAL 12 HOUR, NOW() - INTERVAL 12 HOUR + INTERVAL 24 MINUTE),
-- 39
(39, 1, 11, 12.3150000, 76.6300000, 'Panchamukhi Ganesha Temple', 12.3025000, 76.6660000, 'Mall of Mysore Food Court', 5.50, 132.00, 1.00, 5, 17, 'completed', 0, NULL, 7, NOW() - INTERVAL 6 HOUR, NOW() - INTERVAL 6 HOUR + INTERVAL 26 MINUTE),
-- 40
(40, 1, 3, 12.3160000, 76.6450000, 'Mysuru Railway Station Gate 1', 12.3150000, 76.6300000, 'Jayalakshmipuram 4th Main', 2.90, 91.50, 1.00, 3, 10, 'completed', 0, NULL, 6, NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 2 HOUR + INTERVAL 18 MINUTE);

-- ---------------------------------------------------------------------
-- 5. RIDE EVENTS: Timeline Entries for Completed Sample Rides
-- ---------------------------------------------------------------------
INSERT INTO `ride_events` (`ride_id`, `event_type`, `message`, `created_at`) VALUES
-- Ride 40 Timeline
(40, 'requested', 'Ride requested by passenger Ananya Sharma', NOW() - INTERVAL 2 HOUR),
(40, 'driver_assigned', 'Driver Ramesh Kumar (Maruti Swift Dzire, KA-09-EA-1024) matched with high composite score', NOW() - INTERVAL 2 HOUR + INTERVAL 5 SECOND),
(40, 'accepted', 'Driver Ramesh Kumar accepted the ride', NOW() - INTERVAL 2 HOUR + INTERVAL 25 SECOND),
(40, 'arriving', 'Driver Ramesh Kumar is approaching pickup location', NOW() - INTERVAL 2 HOUR + INTERVAL 2 MINUTE),
(40, 'ongoing', 'Trip started. Heading towards Jayalakshmipuram 4th Main', NOW() - INTERVAL 2 HOUR + INTERVAL 5 MINUTE),
(40, 'completed', 'Trip completed successfully. Total fare: ₹91.50', NOW() - INTERVAL 2 HOUR + INTERVAL 18 MINUTE),

-- Ride 39 Timeline
(39, 'requested', 'Ride requested by passenger Ananya Sharma', NOW() - INTERVAL 6 HOUR),
(39, 'driver_assigned', 'Driver Rajesh Shastry (Tata Nexon EV, KA-09-EV-6712) matched', NOW() - INTERVAL 6 HOUR + INTERVAL 6 SECOND),
(39, 'accepted', 'Driver accepted the ride', NOW() - INTERVAL 6 HOUR + INTERVAL 30 SECOND),
(39, 'arriving', 'Driver has reached the pickup point', NOW() - INTERVAL 6 HOUR + INTERVAL 4 MINUTE),
(39, 'ongoing', 'Trip in progress to Mall of Mysore', NOW() - INTERVAL 6 HOUR + INTERVAL 7 MINUTE),
(39, 'completed', 'Trip completed. Total fare: ₹132.00', NOW() - INTERVAL 6 HOUR + INTERVAL 26 MINUTE),

-- Ride 38 Timeline
(38, 'requested', 'Ride requested by passenger Rahul Verma', NOW() - INTERVAL 12 HOUR),
(38, 'driver_assigned', 'Driver Manjunath K (Hyundai Grand i10, KA-09-EA-8899) matched', NOW() - INTERVAL 12 HOUR + INTERVAL 5 SECOND),
(38, 'accepted', 'Driver accepted the booking', NOW() - INTERVAL 12 HOUR + INTERVAL 20 SECOND),
(38, 'arriving', 'Driver arriving at Vivekananda Circle', NOW() - INTERVAL 12 HOUR + INTERVAL 3 MINUTE),
(38, 'ongoing', 'Trip started', NOW() - INTERVAL 12 HOUR + INTERVAL 6 MINUTE),
(38, 'completed', 'Trip completed. Total fare: ₹122.50', NOW() - INTERVAL 12 HOUR + INTERVAL 24 MINUTE);

-- ---------------------------------------------------------------------
-- 6. SAMPLE ALLOCATION LOG ENTRIES (Auditing Ride 40)
-- ---------------------------------------------------------------------
INSERT INTO `allocation_log` (`ride_id`, `driver_id`, `distance_km`, `eta_min`, `workload_score`, `acceptance_score`, `idle_score`, `total_score`, `selected`) VALUES
(40, 3, 1.20, 3.50, 0.7000, 0.9600, 0.8500, 0.8845, 1),
(40, 5, 1.85, 5.00, 0.5000, 0.9200, 0.7500, 0.7915, 0),
(40, 6, 2.10, 5.50, 0.8000, 0.9900, 0.9000, 0.8120, 0);

-- ---------------------------------------------------------------------
-- 7. SAMPLE NOTIFICATIONS
-- ---------------------------------------------------------------------
INSERT INTO `notifications` (`user_id`, `ride_id`, `message`, `is_read`, `created_at`) VALUES
(1, 40, 'Your ride with Ramesh Kumar (Maruti Swift Dzire) was completed. Thank you for riding with RideMatch!', 1, NOW() - INTERVAL 2 HOUR + INTERVAL 18 MINUTE),
(1, 39, 'Your ride to Mall of Mysore was completed. Receipt: ₹132.00', 1, NOW() - INTERVAL 6 HOUR + INTERVAL 26 MINUTE),
(1, NULL, 'Welcome to RideMatch Mysuru! Book rides with live driver matching and fair pricing.', 0, NOW() - INTERVAL 30 DAY);
   SET FOREIGN_KEY_CHECKS = 1;