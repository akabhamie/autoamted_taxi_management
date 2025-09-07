-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 05, 2025 at 01:49 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `atms`
--

-- --------------------------------------------------------

--
-- Table structure for table `drivers`
--

CREATE TABLE `drivers` (
  `driver_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `chairman_id` int(11) NOT NULL,
  `license_number` varchar(20) DEFAULT NULL,
  `vehicle_registration` varchar(20) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `park_officials`
--

CREATE TABLE `park_officials` (
  `official_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `badge_number` varchar(20) DEFAULT NULL,
  `date_appointed` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `park_officials`
--

INSERT INTO `park_officials` (`official_id`, `username`, `password`, `full_name`, `email`, `phone`, `badge_number`, `date_appointed`, `is_active`, `created_at`) VALUES
(1, 'official123', '$2y$10$1c7IjIxulnHg5/6SP44KA.BxTRrwh1XMh9QfKV6.aXHxndn6GY2qq', 'John Doe', 'johndoe@example.com', '1234567890', 'B12345', '2025-04-16', 1, '2025-04-16 11:48:14');

-- --------------------------------------------------------

--
-- Table structure for table `park_secretaries`
--

CREATE TABLE `park_secretaries` (
  `secretary_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `official_id` int(11) NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `badge_number` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stage_chairmen`
--

CREATE TABLE `stage_chairmen` (
  `chairman_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `secretary_id` int(11) NOT NULL,
  `stage_location` varchar(100) NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `badge_number` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_logs`
--

CREATE TABLE `system_logs` (
  `log_id` int(11) NOT NULL,
  `user_type` enum('official','secretary','chairman','driver') NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `log_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `ip_address` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `drivers`
--
ALTER TABLE `drivers`
  ADD PRIMARY KEY (`driver_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `license_number` (`license_number`),
  ADD UNIQUE KEY `vehicle_registration` (`vehicle_registration`),
  ADD KEY `chairman_id` (`chairman_id`);

--
-- Indexes for table `park_officials`
--
ALTER TABLE `park_officials`
  ADD PRIMARY KEY (`official_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `badge_number` (`badge_number`);

--
-- Indexes for table `park_secretaries`
--
ALTER TABLE `park_secretaries`
  ADD PRIMARY KEY (`secretary_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `badge_number` (`badge_number`),
  ADD KEY `official_id` (`official_id`);

--
-- Indexes for table `stage_chairmen`
--
ALTER TABLE `stage_chairmen`
  ADD PRIMARY KEY (`chairman_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `badge_number` (`badge_number`),
  ADD KEY `secretary_id` (`secretary_id`);

--
-- Indexes for table `system_logs`
--
ALTER TABLE `system_logs`
  ADD PRIMARY KEY (`log_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `drivers`
--
ALTER TABLE `drivers`
  MODIFY `driver_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `park_officials`
--
ALTER TABLE `park_officials`
  MODIFY `official_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `park_secretaries`
--
ALTER TABLE `park_secretaries`
  MODIFY `secretary_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stage_chairmen`
--
ALTER TABLE `stage_chairmen`
  MODIFY `chairman_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `system_logs`
--
ALTER TABLE `system_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `drivers`
--
ALTER TABLE `drivers`
  ADD CONSTRAINT `drivers_ibfk_1` FOREIGN KEY (`chairman_id`) REFERENCES `stage_chairmen` (`chairman_id`);

--
-- Constraints for table `park_secretaries`
--
ALTER TABLE `park_secretaries`
  ADD CONSTRAINT `park_secretaries_ibfk_1` FOREIGN KEY (`official_id`) REFERENCES `park_officials` (`official_id`);

--
-- Constraints for table `stage_chairmen`
--
ALTER TABLE `stage_chairmen`
  ADD CONSTRAINT `stage_chairmen_ibfk_1` FOREIGN KEY (`secretary_id`) REFERENCES `park_secretaries` (`secretary_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
