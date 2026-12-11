CREATE DATABASE IF NOT EXISTS `mati_pickleball` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `mati_pickleball`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `favorite_courts`;
DROP TABLE IF EXISTS `court_reviews`;
DROP TABLE IF EXISTS `open_play_participants`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `open_plays`;
DROP TABLE IF EXISTS `court_photos`;
DROP TABLE IF EXISTS `courts`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `user_id` INT NOT NULL AUTO_INCREMENT,
  `owner_code` VARCHAR(30) DEFAULT NULL UNIQUE,
  `owner_name` VARCHAR(150) DEFAULT NULL UNIQUE,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'owner', 'player') NOT NULL DEFAULT 'player',
  `account_status` ENUM('active', 'pending', 'suspended', 'declined') NOT NULL DEFAULT 'active',
  `phone` VARCHAR(11) DEFAULT NULL,
  `skill_level` ENUM('Beginner', 'Intermediate', 'Advanced', 'All Levels') NOT NULL DEFAULT 'Intermediate',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  INDEX `idx_users_role_status` (`role`, `account_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `courts` (
  `court_id` INT NOT NULL AUTO_INCREMENT,
  `owner_id` INT NOT NULL,
  `owner_name` VARCHAR(150) NOT NULL,
  `court_code` VARCHAR(30) NOT NULL UNIQUE,
  `court_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Pickleball Court',
  `barangay` VARCHAR(80) NOT NULL DEFAULT 'Central',
  `barangay_address` VARCHAR(255) NOT NULL,
  `contact_phone` VARCHAR(11) DEFAULT NULL,
  `latitude` DECIMAL(10,7) NOT NULL,
  `longitude` DECIMAL(10,7) NOT NULL,
  `surface_type` VARCHAR(80) NOT NULL DEFAULT 'Indoor Acrylic Cushion',
  `amenities` VARCHAR(255) NOT NULL DEFAULT 'LED Lights,Parking,Drinking Water',
  `total_courts` INT NOT NULL DEFAULT 3,
  `available_courts` INT NOT NULL DEFAULT 3,
  `hourly_rate` DECIMAL(10,2) NOT NULL DEFAULT 180.00,
  `open_play_fee` DECIMAL(10,2) NOT NULL DEFAULT 100.00,
  `open_time` TIME NOT NULL DEFAULT '08:00:00',
  `close_time` TIME NOT NULL DEFAULT '22:00:00',
  `closed_days` VARCHAR(80) NOT NULL DEFAULT 'None',
  `rating` DECIMAL(2,1) NOT NULL DEFAULT 5.0,
  `reviews_count` INT NOT NULL DEFAULT 1,
  `approval_status` ENUM('approved', 'pending', 'declined') NOT NULL DEFAULT 'pending',
  `status` ENUM('Open', 'Busy', 'Full', 'Closed', 'Maintenance') NOT NULL DEFAULT 'Open',
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`court_id`),
  INDEX `idx_courts_barangay` (`barangay`),
  INDEX `idx_courts_owner_name` (`owner_name`),
  INDEX `idx_courts_approval` (`approval_status`, `status`),
  CONSTRAINT `fk_courts_owner` FOREIGN KEY (`owner_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_courts_updater` FOREIGN KEY (`updated_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `court_photos` (
  `photo_id` INT NOT NULL AUTO_INCREMENT,
  `court_id` INT NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `caption` VARCHAR(150) DEFAULT NULL,
  `is_cover` TINYINT(1) NOT NULL DEFAULT 0,
  `uploaded_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`photo_id`),
  CONSTRAINT `fk_photos_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_photos_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `open_plays` (
  `session_id` INT NOT NULL AUTO_INCREMENT,
  `court_id` INT NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `skill_level` ENUM('All Levels', 'Beginner', 'Intermediate', 'Advanced') NOT NULL DEFAULT 'All Levels',
  `session_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `entrance_fee` DECIMAL(10,2) NOT NULL DEFAULT 100.00,
  `max_players` INT NOT NULL DEFAULT 24,
  `walkin_players` INT NOT NULL DEFAULT 0,
  `joined_players` INT NOT NULL DEFAULT 0,
  `status` ENUM('Open', 'Full', 'Cancelled') NOT NULL DEFAULT 'Open',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`session_id`),
  CONSTRAINT `fk_openplays_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `open_play_participants` (
  `participant_id` INT NOT NULL AUTO_INCREMENT,
  `session_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `payment_method` ENUM('Pay at Venue', 'GCash', 'Maya', 'Bank Transfer') NOT NULL DEFAULT 'Pay at Venue',
  `payment_status` ENUM('Unpaid', 'Paid') NOT NULL DEFAULT 'Unpaid',
  `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`participant_id`),
  UNIQUE KEY `uq_open_play_user` (`session_id`, `user_id`),
  CONSTRAINT `fk_opp_session` FOREIGN KEY (`session_id`) REFERENCES `open_plays`(`session_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_opp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `bookings` (
  `booking_id` INT NOT NULL AUTO_INCREMENT,
  `booking_ref` VARCHAR(25) NOT NULL UNIQUE,
  `receipt_no` VARCHAR(30) DEFAULT NULL UNIQUE,
  `court_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `court_number` INT NOT NULL DEFAULT 1,
  `booking_type` ENUM('Court Rental', 'Open Play Entrance', 'Walk-In Rental') NOT NULL DEFAULT 'Court Rental',
  `pricing_mode` VARCHAR(50) NOT NULL DEFAULT 'standard_hourly',
  `booking_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `players_count` INT NOT NULL DEFAULT 4,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 180.00,
  `payment_method` ENUM('Pay at Venue', 'GCash', 'Maya', 'Bank Transfer') NOT NULL DEFAULT 'Pay at Venue',
  `payment_reference` VARCHAR(80) DEFAULT NULL,
  `payment_status` ENUM('Unpaid', 'Paid', 'Refunded') NOT NULL DEFAULT 'Unpaid',
  `paid_at` DATETIME DEFAULT NULL,
  `status` ENUM('Pending', 'Approved', 'Rejected', 'Cancelled', 'Completed') NOT NULL DEFAULT 'Pending',
  `walkin_customer_name` VARCHAR(150) DEFAULT NULL,
  `walkin_customer_phone` VARCHAR(11) DEFAULT NULL,
  `owner_remarks` VARCHAR(255) DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  INDEX `idx_bookings_court_date` (`court_id`, `booking_date`, `status`),
  INDEX `idx_bookings_user` (`user_id`, `status`),
  CONSTRAINT `fk_bookings_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `notifications` (
  `notification_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `type` VARCHAR(50) NOT NULL DEFAULT 'system',
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `reference_code` VARCHAR(40) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  INDEX `idx_notif_user_read` (`user_id`, `is_read`, `notification_id`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `court_reviews` (
  `review_id` INT NOT NULL AUTO_INCREMENT,
  `court_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `booking_id` INT DEFAULT NULL,
  `rating` TINYINT NOT NULL,
  `comment` VARCHAR(500) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uq_court_user_review` (`court_id`, `user_id`),
  CONSTRAINT `fk_rev_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `favorite_courts` (
  `fav_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `court_id` INT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`fav_id`),
  UNIQUE KEY `uq_fav_user_court` (`user_id`, `court_id`),
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `audit_logs` (
  `log_id` INT NOT NULL AUTO_INCREMENT,
  `court_id` INT DEFAULT NULL,
  `event_type` VARCHAR(80) NOT NULL,
  `reference_code` VARCHAR(40) DEFAULT NULL,
  `details` TEXT NOT NULL,
  `actor_name` VARCHAR(150) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  CONSTRAINT `fk_logs_court` FOREIGN KEY (`court_id`) REFERENCES `courts`(`court_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pre-seeded Users (Password for ALL accounts: password)
INSERT INTO `users` (`user_id`, `owner_code`, `owner_name`, `full_name`, `email`, `password_hash`, `role`, `account_status`, `phone`, `skill_level`) VALUES
(1, NULL, NULL, 'MatiPickle System Admin', 'admin@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', '09170001111', 'All Levels'),
(2, 'OWN-01', 'Horizon Pickleball Management', 'Horizon Pickleball Management', 'owner_horizon@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09173070670', 'All Levels'),
(3, 'OWN-02', 'The Picklebase Management', 'The Picklebase Management', 'owner_picklebase@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09182223344', 'All Levels'),
(4, 'OWN-03', 'The Family Court Management', 'The Family Court Management', 'owner_family@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09204445566', 'All Levels'),
(5, 'OWN-04', 'The Compound Management', 'The Compound Management', 'owner_compound@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09468012136', 'All Levels'),
(6, 'OWN-05', 'OB''S Pickle Court Management', 'OB''S Pickle Court Management', 'owner_obs@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09184445566', 'All Levels'),
(7, 'OWN-06', 'Court A Mati Management', 'Court A Mati Management', 'owner_courta@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09452682588', 'All Levels'),
(8, 'OWN-07', 'Courtside Pickleball Management', 'Courtside Pickleball Management', 'owner_courtside@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09104109711', 'All Levels'),
(9, 'OWN-08', 'Pikubo Pickleball Management', 'Pikubo Pickleball Management', 'owner_pikubo@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09215556677', 'All Levels'),
(10, 'OWN-09', 'Pickle Frolic Management', 'Pickle Frolic Management', 'owner_frolic@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09481668185', 'All Levels'),
(11, 'OWN-10', 'The Picklebeats Management', 'The Picklebeats Management', 'owner_picklebeats@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09278504746', 'All Levels'),
(12, 'OWN-11', 'The Dink Space Management', 'The Dink Space Management', 'owner_dinkspace@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09531371242', 'All Levels'),
(13, 'OWN-12', 'SportsLink A57 Management', 'SportsLink A57 Management', 'owner_sportslink@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09985691785', 'All Levels'),
(14, 'OWN-13', '701 Friends Hub Management', '701 Friends Hub Management', 'owner_701hub@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09289794116', 'All Levels'),
(15, 'OWN-14', 'Kikx Pickleball Management', 'Kikx Pickleball Management', 'owner_kikx@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner', 'active', '09771170568', 'All Levels'),
(16, NULL, NULL, 'Renowee Beloy', 'player@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'player', 'active', '09197778899', 'Intermediate'),
(17, NULL, NULL, 'Jessa Mae Paulin', 'jessa@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'player', 'active', '09208889900', 'Beginner'),
(18, NULL, NULL, 'Cholo Angsinco', 'cholo@matipickle.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'player', 'active', '09176543210', 'Intermediate');

INSERT INTO `courts` (`court_id`, `owner_id`, `owner_name`, `court_code`, `court_name`, `category`, `barangay`, `barangay_address`, `contact_phone`, `latitude`, `longitude`, `surface_type`, `amenities`, `total_courts`, `available_courts`, `hourly_rate`, `open_play_fee`, `open_time`, `close_time`, `closed_days`, `rating`, `reviews_count`, `approval_status`, `status`, `updated_by`) VALUES
(1, 2, 'Horizon Pickleball Management', 'MPB-01', 'Horizon Pickleball Courts', 'Sports Club', 'Dahican', 'Barangay Dahican, City of Mati, Davao Oriental', '09173070670', 6.9509490, 126.2737360, 'Pro Cushioned Courts', 'Covered Roof,LED Lights,Paddle Rental,Parking,Drinking Water', 3, 3, 180.00, 160.00, '07:00:00', '23:00:00', 'None', 5.0, 2, 'approved', 'Open', 2),
(2, 3, 'The Picklebase Management', 'MPB-02', 'The Picklebase - Pickleball Center Mati', 'Sports Club', 'Sainz', '745 Don Mariano Marcos Avenue, Barangay Sainz, City of Mati, Davao Oriental', '09182223344', 6.9586380, 126.2198740, 'Indoor Acrylic Court', 'Indoor,LED Lights,Paddle Rental,Restrooms,Parking', 3, 3, 180.00, 180.00, '16:00:00', '23:59:00', 'None', 5.0, 1, 'approved', 'Open', 3),
(3, 4, 'The Family Court Management', 'MPB-03', 'The Family Court - Pickleball Center', 'Pickleball Court', 'Central', 'Bilawan Bridge, Barangay Central, City of Mati, Davao Oriental', '09204445566', 6.9585000, 126.2025000, 'Covered Hardcourt', 'Covered Roof,LED Lights,Parking,Drinking Water', 3, 3, 180.00, 100.00, '15:00:00', '23:00:00', 'Sun', 5.0, 2, 'approved', 'Open', 4),
(4, 5, 'The Compound Management', 'MPB-04', 'The Compound (Pickleball Court)', 'Pickleball Court', 'Central', 'Cara Subdivision, Lower Sudlon, Barangay Central, City of Mati, Davao Oriental', '09468012136', 6.9634630, 126.2010640, 'Outdoor Pickleball Courts', 'LED Lights,Parking,Paddle Rental,Snacks & Drinks', 5, 5, 225.00, 100.00, '08:00:00', '22:00:00', 'None', 4.5, 3, 'approved', 'Open', 5),
(5, 6, 'OB''S Pickle Court Management', 'MPB-05', 'OB''S Pickle Court Sports Center', 'Sports Club', 'Dahican', 'Phase 3, Guang-guang, Martinez Ave Subd., Barangay Dahican, City of Mati, Davao Oriental', '09184445566', 6.9338000, 126.2538000, 'Covered Sports Center Court', 'Covered Roof,LED Lights,Restrooms,Parking', 3, 3, 180.00, 100.00, '15:00:00', '23:59:00', 'None', 5.0, 1, 'approved', 'Open', 6),
(6, 7, 'Court A Mati Management', 'MPB-06', 'Court A Pickleball Mati', 'Pickleball Court', 'Dahican', 'Phase 13, Martinez Ave Subdivision, Barangay Dahican, City of Mati, Davao Oriental', '09452682588', 6.9355000, 126.2515000, 'Outdoor Pickleball Court', 'LED Lights,Parking,Paddle Rental', 4, 4, 180.00, 100.00, '16:00:00', '23:59:00', 'None', 5.0, 1, 'approved', 'Open', 7),
(7, 8, 'Courtside Pickleball Management', 'MPB-07', 'Courtside Pickleball', 'Pickleball Court', 'Matiao', 'Purok Sambuokan, Lower Kapayas, Barangay Matiao, City of Mati, Davao Oriental', '09104109711', 6.9535000, 126.2055000, 'Covered Acrylic Court', 'Covered Roof,LED Lights,Drinking Water,Parking', 2, 2, 180.00, 100.00, '04:00:00', '23:59:00', 'None', 5.0, 2, 'approved', 'Open', 8),
(8, 9, 'Pikubo Pickleball Management', 'MPB-08', 'Pikubo Pickleball Court', 'Sports Club', 'Don Martin Marundan', 'Barangay Don Martin Marundan, City of Mati, Davao Oriental', '09215556677', 6.9589000, 126.2699000, 'Covered Acrylic Court', 'Covered Roof,LED Lights,Parking', 2, 2, 180.00, 100.00, '08:00:00', '22:00:00', 'Mon', 4.9, 1, 'approved', 'Open', 9),
(9, 10, 'Pickle Frolic Management', 'MPB-09', 'Pickle Frolic', 'Pickleball Court', 'Dahican', 'FGR Village, Barangay Dahican, City of Mati, Davao Oriental', '09481668185', 6.9364000, 126.2792000, 'Open-Air LED Court', 'LED Lights,Parking,Drinking Water', 2, 2, 160.00, 95.00, '08:00:00', '22:00:00', 'None', 4.8, 1, 'approved', 'Open', 10),
(10, 11, 'The Picklebeats Management', 'MPB-10', 'The Picklebeats', 'Pickleball Court', 'Dahican', 'Bangunay, Barangay Dahican, City of Mati, Davao Oriental', '09278504746', 6.9255000, 126.2555000, 'Covered Night Court', 'Covered Roof,LED Lights,Paddle Rental,Parking', 2, 2, 180.00, 100.00, '06:00:00', '23:59:00', 'None', 5.0, 1, 'approved', 'Open', 11),
(11, 3, 'The Picklebase Management', 'MPB-11', 'PicklePort', 'Pickleball Court', 'Central', 'Rabat St., BGR Compound Doña Rosa, Madang, Barangay Central, City of Mati, Davao Oriental', '09182223344', 6.9532000, 126.2315000, 'Covered Compound Court', 'Covered Roof,LED Lights,Parking', 2, 2, 180.00, 100.00, '08:00:00', '22:00:00', 'None', 4.9, 1, 'approved', 'Open', 3),
(12, 15, 'Kikx Pickleball Management', 'MPB-12', 'Kikx Pickle Ball Court', 'Pickleball Court', 'Central', 'Purok Paradise 2, Lemente Village, Barangay Central, City of Mati, Davao Oriental', '09771170568', 6.9572000, 126.2048000, 'Indoor Acrylic Court', 'Indoor,LED Lights,Restrooms,Drinking Water', 1, 1, 150.00, 100.00, '06:00:00', '22:00:00', 'None', 5.0, 1, 'approved', 'Open', 15),
(13, 12, 'The Dink Space Management', 'MPB-13', 'The Dink Space', 'Pickleball Court', 'Matiao', 'Upper Capayas, Purok Bagong Anyo, Barangay Matiao, City of Mati, Davao Oriental', '09531371242', 6.9628000, 126.2085000, 'Cushioned Acrylic Court', 'Covered Roof,LED Lights,Paddle Rental,Parking', 3, 3, 180.00, 100.00, '08:00:00', '22:00:00', 'None', 5.0, 6, 'approved', 'Open', 12),
(14, 9, 'Pikubo Pickleball Management', 'MPB-14', 'D'' Pickelle Grounds', 'Pickleball Court', 'Don Martin Marundan', 'Purok 8-7 Menzi Highway, Barangay Don Martin Marundan, City of Mati, Davao Oriental', '09215556677', 6.9665000, 126.2450000, 'Highway Covered Court', 'Covered Roof,LED Lights,Parking', 2, 2, 180.00, 95.00, '08:00:00', '22:00:00', 'None', 5.0, 1, 'approved', 'Open', 9),
(15, 7, 'Court A Mati Management', 'MPB-15', 'Rafa''s Paddle Court', 'Pickleball Court', 'Central', 'Pres. Diosdado P. Macapagal Hwy, Barangay Central, City of Mati, Davao Oriental', '09452682588', 6.9515000, 126.2155000, 'Indoor Pickleball Court', 'Indoor,LED Lights,Parking', 2, 2, 180.00, 95.00, '08:00:00', '22:00:00', 'Sun', 4.0, 1, 'approved', 'Open', 7),
(16, 14, '701 Friends Hub Management', 'MPB-16', '701 Friends Hub', 'Pickleball Court', 'Matiao', 'Lower Kapayas, Barangay Matiao, City of Mati, Davao Oriental', '09289794116', 6.9548000, 126.2072000, 'Outdoor Pickleball Courts', 'LED Lights,Parking,Snacks & Drinks,Paddle Rental', 5, 5, 250.00, 100.00, '08:00:00', '22:00:00', 'None', 4.9, 1, 'approved', 'Open', 14),
(17, 11, 'The Picklebeats Management', 'MPB-17', 'The Fitscape', 'Sports Club', 'Matiao', 'Tua-tua Drive, Purok Mangga, Barangay Matiao, City of Mati, Davao Oriental', '09278504746', 6.9502000, 126.2268000, 'Outdoor Sports Club Court', 'LED Lights,Parking,Restrooms,Drinking Water', 3, 3, 200.00, 100.00, '07:00:00', '22:00:00', 'None', 5.0, 2, 'approved', 'Open', 11),
(18, 2, 'Horizon Pickleball Management', 'MPB-18', 'Sangguniang Panlalawigan Indoor Pickleball Court', 'Indoor Court', 'Central', 'Sangguniang Panlalawigan Office, Pres. Diosdado P. Macapagal Hwy, Barangay Central, City of Mati, Davao Oriental', '09173070670', 6.9485300, 126.2323700, 'Indoor Hard Court', 'Indoor,LED Lights,Restrooms,Parking', 3, 3, 200.00, 100.00, '08:00:00', '22:00:00', 'Sun', 5.0, 2, 'approved', 'Open', 2),
(19, 8, 'Courtside Pickleball Management', 'MPB-19', 'PickleShots Hideout', 'Pickleball Court', 'Matiao', 'Purok Matahimik-1, Barangay Matiao, City of Mati, Davao Oriental', '09104109711', 6.9465000, 126.2185000, 'Covered Pickleball Court', 'Covered Roof,LED Lights,Drinking Water', 2, 2, 180.00, 100.00, '08:00:00', '22:00:00', 'None', 5.0, 1, 'approved', 'Open', 8),
(20, 13, 'SportsLink A57 Management', 'MPB-20', 'SportsLink (A57 Techno Park)', 'Sports Club', 'Don Martin Marundan', 'A57 Techno Park, Surigao-Davao Coastal Rd, Barangay Don Martin Marundan, City of Mati, Davao Oriental', '09985691785', 6.9608000, 126.2645000, 'Modern Multi-Court Hub', 'Covered Roof,LED Lights,Paddle Rental,Restrooms,Parking,Snacks & Drinks', 3, 3, 200.00, 120.00, '09:00:00', '23:59:00', 'None', 4.6, 29, 'approved', 'Open', 13),
(21, 6, 'OB''S Pickle Court Management', 'MPB-21', 'NHA Dahican Covered Court', 'Covered Court', 'Dahican', 'National Housing Authority, Barangay Dahican, City of Mati, Davao Oriental', '09184445566', 6.9305000, 126.2520000, 'Public Covered Multi-Sport Court', 'Covered Roof,LED Lights,Parking', 2, 2, 150.00, 80.00, '08:00:00', '21:00:00', 'None', 4.2, 11, 'approved', 'Open', 6);

INSERT INTO `court_photos` (`court_id`, `file_path`, `caption`, `is_cover`, `uploaded_by`) VALUES
(1, 'uploads/courts/court_arena_4.jpg', 'Horizon Pickleball Courts Main Arena', 1, 2),
(1, 'uploads/courts/court_night_3.jpg', 'Horizon Evening LED Lighting', 0, 2),
(2, 'uploads/courts/court_indoor_1.jpg', 'The Picklebase Don Mariano Marcos Ave Main Court', 1, 3),
(2, 'uploads/courts/court_arena_4.jpg', 'The Picklebase Player Area', 0, 3),
(3, 'uploads/courts/court_arena_4.jpg', 'The Family Court Bilawan Bridge', 1, 4),
(4, 'uploads/courts/court_outdoor_2.jpg', 'The Compound Cara Subdivision 5 Outdoor Courts', 1, 5),
(5, 'uploads/courts/court_arena_4.jpg', 'OB''S Pickle Court Sports Center Guang-guang', 1, 6),
(5, 'uploads/courts/court_indoor_1.jpg', 'OB''S Covered Playing Court', 0, 6),
(6, 'uploads/courts/court_outdoor_2.jpg', 'Court A Pickleball Mati Dahican', 1, 7),
(7, 'uploads/courts/court_indoor_1.jpg', 'Courtside Pickleball Lower Kapayas Matiao', 1, 8),
(8, 'uploads/courts/court_outdoor_2.jpg', 'Pikubo Pickleball Court Don Martin Marundan', 1, 9),
(9, 'uploads/courts/court_night_3.jpg', 'Pickle Frolic FGR Village Dahican', 1, 10),
(10, 'uploads/courts/court_night_3.jpg', 'The Picklebeats Bangunay Covered Court', 1, 11),
(11, 'uploads/courts/court_indoor_1.jpg', 'PicklePort Rabat St Madang', 1, 3),
(12, 'uploads/courts/court_indoor_1.jpg', 'Kikx Pickle Ball Court Lemente Village', 1, 15),
(13, 'uploads/courts/court_arena_4.jpg', 'The Dink Space Upper Capayas', 1, 12),
(14, 'uploads/courts/court_outdoor_2.jpg', 'D'' Pickelle Grounds Menzi Highway', 1, 9),
(15, 'uploads/courts/court_indoor_1.jpg', 'Rafa''s Paddle Court Macapagal Hwy', 1, 7),
(16, 'uploads/courts/court_outdoor_2.jpg', '701 Friends Hub Lower Kapayas 5 Courts', 1, 14),
(17, 'uploads/courts/court_arena_4.jpg', 'The Fitscape Matiao Sports Club', 1, 11),
(18, 'uploads/courts/court_indoor_1.jpg', 'Sangguniang Panlalawigan Indoor Pickleball Court', 1, 2),
(19, 'uploads/courts/court_night_3.jpg', 'PickleShots Hideout Barangay Matiao', 1, 8),
(20, 'uploads/courts/court_arena_4.jpg', 'SportsLink A57 Techno Park Mati', 1, 13),
(21, 'uploads/courts/court_outdoor_2.jpg', 'NHA Dahican Covered Court', 1, 6);

INSERT INTO `open_plays` (`session_id`, `court_id`, `title`, `skill_level`, `session_date`, `start_time`, `end_time`, `entrance_fee`, `max_players`, `walkin_players`, `joined_players`, `status`) VALUES
(1, 1, 'Horizon Daytime Open Play', 'All Levels', CURDATE(), '08:00:00', '17:00:00', 160.00, 24, 10, 12, 'Open'),
(2, 2, 'The Picklebase Afternoon Social Play', 'Intermediate', CURDATE(), '16:00:00', '22:00:00', 180.00, 20, 9, 10, 'Open'),
(3, 4, 'The Compound Cara Subd Open Rally', 'Intermediate', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:00:00', '21:00:00', 100.00, 24, 10, 11, 'Open'),
(4, 18, 'SP Indoor Community Open Play', 'All Levels', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:00:00', '20:00:00', 100.00, 20, 8, 9, 'Open'),
(5, 20, 'SportsLink A57 Night Open Play', 'All Levels', DATE_ADD(CURDATE(), INTERVAL 2 DAY), '17:00:00', '23:00:00', 120.00, 24, 12, 13, 'Open');

INSERT INTO `open_play_participants` (`session_id`, `user_id`, `payment_method`, `payment_status`) VALUES
(1, 17, 'Pay at Venue', 'Unpaid'),
(1, 18, 'GCash', 'Paid'),
(2, 18, 'Pay at Venue', 'Unpaid'),
(3, 17, 'Pay at Venue', 'Unpaid'),
(4, 17, 'Pay at Venue', 'Unpaid'),
(5, 18, 'GCash', 'Paid');

INSERT INTO `bookings` (`booking_ref`, `receipt_no`, `court_id`, `user_id`, `court_number`, `booking_type`, `pricing_mode`, `booking_date`, `start_time`, `end_time`, `players_count`, `total_amount`, `payment_method`, `payment_reference`, `payment_status`, `paid_at`, `status`, `owner_remarks`) VALUES
('PB-2026-001', 'RCPT-2026-0001', 1, 16, 1, 'Court Rental', 'standard_hourly', CURDATE(), '08:00:00', '10:00:00', 4, 360.00, 'Pay at Venue', 'CASH-DESK', 'Paid', NOW(), 'Approved', 'Confirmed & Paid at Venue. Court #1 is ready.'),
('PB-2026-002', NULL, 2, 17, 2, 'Court Rental', 'peak_hourly', CURDATE(), '18:00:00', '19:00:00', 4, 220.00, 'GCash', 'GCASH-88291044', 'Unpaid', NULL, 'Pending', 'Waiting for Court Owner payment verification.'),
('PB-2026-003', NULL, 4, 18, 2, 'Court Rental', 'standard_hourly', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:00:00', '15:00:00', 4, 450.00, 'Pay at Venue', NULL, 'Unpaid', NULL, 'Pending', 'Waiting for Court Owner approval.'),
('PB-2026-004', NULL, 20, 16, 1, 'Open Play Entrance', 'open_play_head', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '17:00:00', '19:00:00', 2, 240.00, 'Maya', 'MAYA-44901233', 'Unpaid', NULL, 'Pending', 'Waiting for Court Owner approval.');

INSERT INTO `favorite_courts` (`user_id`, `court_id`) VALUES (16, 1), (16, 20);

INSERT INTO `court_reviews` (`court_id`, `user_id`, `booking_id`, `rating`, `comment`) VALUES
(1, 16, 1, 5, 'Clean cushioned courts, great lighting, and smooth check-in with Horizon staff!');

INSERT INTO `notifications` (`user_id`, `type`, `title`, `message`, `reference_code`, `is_read`) VALUES
(16, 'booking_approved', 'Booking Approved & Receipt Ready', 'Horizon Pickleball Management approved your reservation PB-2026-001 (Court #1). Receipt RCPT-2026-0001 is ready.', 'PB-2026-001', 0),
(3, 'booking_new', 'New Booking Request', 'Jessa Mae Paulin requested Court #2 at The Picklebase - Pickleball Center Mati (GCash Ref: GCASH-88291044).', 'PB-2026-002', 0),
(5, 'booking_new', 'New Booking Request', 'Cholo Angsinco requested Court #2 at The Compound (Pickleball Court) — Pay at Venue.', 'PB-2026-003', 0),
(13, 'booking_new', 'New Booking Request', 'Renowee Beloy requested Open Play Entrance at SportsLink (A57 Techno Park).', 'PB-2026-004', 0);

INSERT INTO `audit_logs` (`court_id`, `event_type`, `reference_code`, `details`, `actor_name`) VALUES
(1, 'BOOKING_APPROVED', 'PB-2026-001', 'Approved Court #1 booking at Horizon Pickleball Courts (₱360.00 Paid, Receipt RCPT-2026-0001).', 'Horizon Pickleball Management'),
(20, 'ADMIN_ACCEPTED_COURT', 'MPB-20', 'Verified and published SportsLink (A57 Techno Park) on the City of Mati map.', 'MatiPickle System Admin'),
(19, 'ADMIN_ACCEPTED_COURT', 'MPB-19', 'Verified and published PickleShots Hideout in Brgy. Matiao on the City of Mati map.', 'MatiPickle System Admin');
