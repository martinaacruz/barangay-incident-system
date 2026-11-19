-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 16, 2026 at 10:27 AM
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
-- Database: `barangay_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `incidents`
--

CREATE TABLE `incidents` (
  `incident_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `category` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `location` varchar(255) NOT NULL,
  `priority` varchar(20) NOT NULL DEFAULT 'Minor',
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `ambulance_status` varchar(20) NOT NULL DEFAULT 'none',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_emergency` tinyint(1) NOT NULL DEFAULT 0,
  `inside_malagasang` varchar(3) NOT NULL DEFAULT 'Yes',
  `date_time` datetime DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `resolved_notified` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `incidents`
--

INSERT INTO `incidents` (`incident_id`, `user_id`, `category`, `description`, `location`, `priority`, `status`, `ambulance_status`, `created_at`, `is_emergency`, `inside_malagasang`, `date_time`, `photo`, `resolved_notified`) VALUES
(1, 3, 'Noise Complaint', 'karaoke at 12am', 'malagasang', 'Minor', 'pending', 'none', '2026-11-02 14:28:43', 0, 'Yes', NULL, NULL, 0),
(2, 3, 'Road Damage', 'fssvddsvd', 'malagasang', 'Critical', 'resolved', 'dispatched', '2026-11-02 14:30:32', 0, 'Yes', NULL, NULL, 0),
(3, 3, 'Theft', '32223', 'malagasang', 'Minor', 'pending', 'none', '2026-11-03 02:22:48', 0, 'Yes', NULL, NULL, 0),
(4, 4, 'Noise Complaint', 'mm', 'jade', 'Minor', 'pending', 'none', '2026-11-08 16:35:53', 0, 'Yes', NULL, NULL, 0),
(5, 4, 'Flooding / Drainage', 'dzsd', 'jade', 'Minor', 'pending', 'none', '2026-11-08 16:36:12', 0, 'Yes', NULL, NULL, 0),
(6, 4, 'Noise Complaint', 'ff', 'Malagasang (Lat: 14.420201, Lng: 120.924016)', 'Minor', 'resolved', 'none', '2026-11-08 16:40:40', 0, 'Yes', NULL, NULL, 0),
(7, 4, 'Flooding / Drainage', 'dad', 'Malagasang (Lat: 14.416859, Lng: 120.928213)', 'Critical', 'resolved', 'requested', '2026-11-08 16:50:52', 0, 'Yes', NULL, NULL, 0),
(8, 4, 'Theft', 'dh', 'Malagasang (Lat: 14.418487, Lng: 120.924780)', 'Urgent', 'invalid', 'dispatched', '2026-11-08 16:56:55', 0, 'Yes', NULL, NULL, 0),
(9, 4, 'Fire', 'firee', 'Malagasang (Lat: 14.416859, Lng: 120.928213)', 'Minor', 'resolved', 'en_route', '2026-11-09 10:52:42', 1, 'Yes', '2026-11-09 11:51:00', '1794221562_RobloxScreenShot20261006_004310485.png', 0),
(10, 4, 'Fire', 'Mobile: Not provided', 'Malagasang (Lat: 14.416859, Lng: 120.928213)', 'Minor', 'resolved', 'none', '2026-11-09 10:53:30', 1, 'Yes', NULL, NULL, 0),
(11, 4, 'Theft', 'fsf', 'jade', 'Minor', 'pending', 'dispatched', '2026-11-09 11:29:51', 0, 'Yes', '2026-11-09 12:29:00', '1794223791_Roblox-2026-10-27T14_55_10.887Z.mp4', 0);

-- --------------------------------------------------------

--
-- Table structure for table `status_logs`
--

CREATE TABLE `status_logs` (
  `log_id` int(11) NOT NULL,
  `incident_id` int(11) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `new_status` varchar(20) NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `status_logs`
--

INSERT INTO `status_logs` (`log_id`, `incident_id`, `changed_by`, `new_status`, `remarks`, `changed_at`) VALUES
(1, 1, 3, 'pending', 'Report submitted', '2026-11-02 14:28:43'),
(2, 2, 3, 'pending', 'Report submitted', '2026-11-02 14:30:32'),
(3, 2, 1, 'resolved', 'hvhvjhbjk', '2026-11-02 14:31:02'),
(4, 3, 3, 'pending', 'Report submitted', '2026-11-03 02:22:48'),
(5, 3, 1, 'in_progress', '', '2026-11-03 02:23:28'),
(6, 3, 1, 'resolved', 'nhfbg', '2026-11-03 02:23:45'),
(7, 3, 1, 'pending', 'ewefwfw', '2026-11-03 02:24:03'),
(8, 2, 1, 'in_progress', '', '2026-11-08 16:07:46'),
(9, 2, 1, 'pending', '', '2026-11-08 16:07:49'),
(10, 2, 1, 'resolved', '', '2026-11-08 16:08:09'),
(11, 4, 4, 'pending', 'Report submitted', '2026-11-08 16:35:53'),
(12, 5, 4, 'pending', 'Report submitted', '2026-11-08 16:36:12'),
(13, 6, 4, 'pending', 'Report submitted', '2026-11-08 16:40:40'),
(14, 6, 1, 'in_progress', 'Assigned to: ynah. ', '2026-11-08 16:49:37'),
(15, 2, 1, 'resolved', 'Assigned to: ynah. ', '2026-11-08 16:49:56'),
(16, 6, 1, 'resolved', '', '2026-11-08 16:50:19'),
(17, 6, 1, 'resolved', '', '2026-11-08 16:50:21'),
(18, 7, 4, 'pending', 'Report submitted', '2026-11-08 16:50:52'),
(19, 7, 1, 'pending', 'Assigned to: ynah. on the way', '2026-11-08 16:51:32'),
(20, 7, 1, 'pending', '', '2026-11-08 16:51:49'),
(21, 8, 4, 'pending', 'Report submitted', '2026-11-08 16:56:55'),
(22, 8, 1, 'in_progress', '', '2026-11-08 16:57:16'),
(23, 7, 1, 'resolved', '', '2026-11-08 16:57:30'),
(24, 2, 1, 'resolved', '', '2026-11-09 11:00:02'),
(25, 10, 1, 'resolved', '', '2026-11-09 11:00:20'),
(26, 9, 1, 'resolved', '', '2026-11-09 11:00:47'),
(27, 9, 1, 'resolved', 'Assigned to: ynah. wrfg', '2026-11-09 11:00:54'),
(28, 8, 1, 'invalid', '', '2026-11-09 11:03:28'),
(29, 8, 1, 'invalid', '', '2026-11-09 11:03:29'),
(30, 7, 1, 'pending', '', '2026-11-09 11:14:51'),
(31, 7, 1, 'duplicate', '', '2026-11-09 11:23:44'),
(32, 7, 1, 'duplicate', '', '2026-11-09 11:23:47'),
(33, 7, 1, 'pending', '', '2026-11-09 11:23:48'),
(34, 7, 1, 'resolved', '', '2026-11-09 16:18:19'),
(35, 11, 1, 'pending', '', '2026-11-10 02:27:11');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('resident','staff') DEFAULT 'resident',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'ynah', 'ynahcruz555@gmail.com', '$2y$10$puCW4CF4YCL12inFRwaGaOXF/QpYsI.N4x3KqMk75UtVeMsWr4kxi', 'staff', '2026-11-02 06:26:52'),
(3, 'resi', 'resident@gmail.com', '$2y$10$UB0JkuI6KZv7nYkuSflz.OH95ENsBKCfSOunpUgQgrQ1ZF5.5j6xS', 'resident', '2026-11-02 14:28:03'),
(4, 'test', 'test@gmail.com', '$2y$10$kOny1OKZSj2zdYv7V1KB4ORmAzc3B/UKJyqeRt6xUDUiPTZ1z.m2m', 'resident', '2026-11-08 16:11:28');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `incidents`
--
ALTER TABLE `incidents`
  ADD PRIMARY KEY (`incident_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `status_logs`
--
ALTER TABLE `status_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `incident_id` (`incident_id`),
  ADD KEY `changed_by` (`changed_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `incidents`
--
ALTER TABLE `incidents`
  MODIFY `incident_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `status_logs`
--
ALTER TABLE `status_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `incidents`
--
ALTER TABLE `incidents`
  ADD CONSTRAINT `incidents_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `status_logs`
--
ALTER TABLE `status_logs`
  ADD CONSTRAINT `status_logs_ibfk_1` FOREIGN KEY (`incident_id`) REFERENCES `incidents` (`incident_id`),
  ADD CONSTRAINT `status_logs_ibfk_2` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;