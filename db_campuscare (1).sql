-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 26, 2025 at 07:13 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_campuscare`
--

-- --------------------------------------------------------

--
-- Table structure for table `tb_admins`
--

CREATE TABLE `tb_admins` (
  `admin_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `admin_role` enum('super_admin','review_admin') NOT NULL,
  `department` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_admins`
--

INSERT INTO `tb_admins` (`admin_id`, `user_id`, `admin_role`, `department`, `is_active`, `created_at`, `last_login`) VALUES
(1, 2, 'super_admin', 'cs', 1, '2025-11-03 22:19:46', '2025-11-19 17:01:10');

-- --------------------------------------------------------

--
-- Table structure for table `tb_appointments`
--

CREATE TABLE `tb_appointments` (
  `appointment_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `appointment_date` datetime NOT NULL,
  `appointment_notes` text DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_appointments`
--

INSERT INTO `tb_appointments` (`appointment_id`, `request_id`, `admin_id`, `appointment_date`, `appointment_notes`, `status`, `created_at`) VALUES
(19, 16, 1, '2025-11-19 11:41:00', 'Jones hall 406', 'completed', '2025-11-19 14:39:57'),
(20, 17, 1, '2025-11-20 18:01:29', 'Student called for initial appointment discussion for request #17', 'completed', '2025-11-19 17:01:29');

-- --------------------------------------------------------

--
-- Table structure for table `tb_categories_v2`
--

CREATE TABLE `tb_categories_v2` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_categories_v2`
--

INSERT INTO `tb_categories_v2` (`category_id`, `category_name`) VALUES
(5, 'Emergency Financial Assistance'),
(3, 'Housing and Living Expenses'),
(4, 'Research and Academic Projects'),
(2, 'Textbooks and Course Materials'),
(1, 'Tuition and Fees');

-- --------------------------------------------------------

--
-- Table structure for table `tb_requests_v2`
--

CREATE TABLE `tb_requests_v2` (
  `request_id` int(11) NOT NULL,
  `student_user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `request_title` varchar(255) NOT NULL,
  `request_description` text DEFAULT NULL,
  `amount_requested` decimal(10,2) NOT NULL,
  `student_need_date` date DEFAULT NULL,
  `funding_deadline` date DEFAULT NULL,
  `status` enum('Pending Review','Called for Appointment','Ready for Final Decision','Needs Funding','Funded - Pending Release','Completed','Rejected') NOT NULL,
  `date_submitted` timestamp NOT NULL DEFAULT current_timestamp(),
  `called_by_admin` int(11) DEFAULT NULL,
  `approved_by_admin` int(11) DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `review_outcome` enum('pending','approved','rejected') DEFAULT 'pending',
  `admin_review_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_requests_v2`
--

INSERT INTO `tb_requests_v2` (`request_id`, `student_user_id`, `category_id`, `request_title`, `request_description`, `amount_requested`, `student_need_date`, `funding_deadline`, `status`, `date_submitted`, `called_by_admin`, `approved_by_admin`, `admin_notes`, `review_outcome`, `admin_review_notes`) VALUES
(16, 1, 3, 'Spring 2026', 'I need help', 500.00, '2025-11-28', '2025-11-26', 'Completed', '2025-11-19 14:38:15', 1, 1, 'Funds released and request completed.', 'pending', NULL),
(17, 7, 1, 'Help', 'Help', 500.00, '2025-11-29', '2025-11-21', 'Needs Funding', '2025-11-19 17:00:47', 1, 1, '', 'pending', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `tb_transactions_v2`
--

CREATE TABLE `tb_transactions_v2` (
  `transaction_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `source_user_id` int(11) NOT NULL,
  `transaction_type` enum('Donation','Fund Release') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `admin_verified` tinyint(1) NOT NULL DEFAULT 0,
  `transaction_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_transactions_v2`
--

INSERT INTO `tb_transactions_v2` (`transaction_id`, `request_id`, `source_user_id`, `transaction_type`, `amount`, `admin_verified`, `transaction_date`) VALUES
(9, 16, 3, 'Donation', 60.00, 1, '2025-11-19 14:45:24'),
(10, 16, 3, 'Donation', 400.00, 1, '2025-11-19 14:45:49'),
(11, 16, 3, 'Donation', 40.00, 1, '2025-11-19 14:46:03'),
(12, 17, 3, 'Donation', 50.00, 1, '2025-11-19 17:02:49');

-- --------------------------------------------------------

--
-- Table structure for table `tb_users_v2`
--

CREATE TABLE `tb_users_v2` (
  `user_id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('student','donor','admin') NOT NULL,
  `major` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `profile_picture` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_users_v2`
--

INSERT INTO `tb_users_v2` (`user_id`, `username`, `full_name`, `password_hash`, `email`, `phone`, `role`, `major`, `created_at`, `profile_picture`) VALUES
(1, 'test', 'Danial Jonnes', '$2y$10$ZuMEK9Ni7tHO1oaBHuGlwuy7.sXIvkgwntJvEczwfpVYEqRJrsrHa', 'test1@gmail.com', NULL, 'student', 'test', '2025-11-03 22:17:42', 'uploads/profiles/profile_test_1762208294.png'),
(2, 'admin', 'admin', '$2y$10$EDHmrF.hGhs5oK6bTpI7M.MTl7yK8Enxm3yS5J0oMse0GMJl.cqEW', 'admin@gmail.com', NULL, 'admin', 'cs', '2025-11-03 22:18:58', NULL),
(3, 'donor', 'Donor', '$2y$10$0ot3HZXs0YBxU5w83jHM3u7pvkEZu1q6My93nu0ZRcvaHdcGVWLZa', 'donor@gmail.com', NULL, 'donor', 'cs', '2025-11-15 17:40:31', NULL),
(4, 'admin1', 'admin1', '$2y$10$xZKKsI5zc1f1oM3uCcWG9eEaYUWRM/Py0S.mj2eOiwQjscatGP3UK', 'admin1@gmail.com', NULL, 'admin', 'cs', '2025-11-15 20:25:04', NULL),
(7, 'Test2', 'Test 2', '$2y$10$Db8aVaVbNFjbZDrAhne45ucU1RogskM0V4YHIyXwqvEDC7UrbtCU.', 'test2@gmail.com', NULL, 'student', 'cs', '2025-11-19 16:59:25', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `tb_admins`
--
ALTER TABLE `tb_admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Indexes for table `tb_appointments`
--
ALTER TABLE `tb_appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `idx_request` (`request_id`),
  ADD KEY `idx_admin` (`admin_id`);

--
-- Indexes for table `tb_categories_v2`
--
ALTER TABLE `tb_categories_v2`
  ADD PRIMARY KEY (`category_id`),
  ADD UNIQUE KEY `category_name` (`category_name`);

--
-- Indexes for table `tb_requests_v2`
--
ALTER TABLE `tb_requests_v2`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_student_user` (`student_user_id`),
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_called_by` (`called_by_admin`),
  ADD KEY `idx_approved_by` (`approved_by_admin`);

--
-- Indexes for table `tb_transactions_v2`
--
ALTER TABLE `tb_transactions_v2`
  ADD PRIMARY KEY (`transaction_id`),
  ADD KEY `idx_request` (`request_id`),
  ADD KEY `idx_source_user` (`source_user_id`);

--
-- Indexes for table `tb_users_v2`
--
ALTER TABLE `tb_users_v2`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `tb_admins`
--
ALTER TABLE `tb_admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `tb_appointments`
--
ALTER TABLE `tb_appointments`
  MODIFY `appointment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `tb_categories_v2`
--
ALTER TABLE `tb_categories_v2`
  MODIFY `category_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `tb_requests_v2`
--
ALTER TABLE `tb_requests_v2`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `tb_transactions_v2`
--
ALTER TABLE `tb_transactions_v2`
  MODIFY `transaction_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `tb_users_v2`
--
ALTER TABLE `tb_users_v2`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tb_admins`
--
ALTER TABLE `tb_admins`
  ADD CONSTRAINT `tb_admins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `tb_users_v2` (`user_id`);

--
-- Constraints for table `tb_appointments`
--
ALTER TABLE `tb_appointments`
  ADD CONSTRAINT `tb_appointments_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `tb_requests_v2` (`request_id`),
  ADD CONSTRAINT `tb_appointments_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `tb_admins` (`admin_id`);

--
-- Constraints for table `tb_requests_v2`
--
ALTER TABLE `tb_requests_v2`
  ADD CONSTRAINT `tb_requests_v2_ibfk_1` FOREIGN KEY (`student_user_id`) REFERENCES `tb_users_v2` (`user_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `tb_categories_v2` (`category_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_3` FOREIGN KEY (`called_by_admin`) REFERENCES `tb_admins` (`admin_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_4` FOREIGN KEY (`approved_by_admin`) REFERENCES `tb_admins` (`admin_id`);

--
-- Constraints for table `tb_transactions_v2`
--
ALTER TABLE `tb_transactions_v2`
  ADD CONSTRAINT `tb_transactions_v2_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `tb_requests_v2` (`request_id`),
  ADD CONSTRAINT `tb_transactions_v2_ibfk_2` FOREIGN KEY (`source_user_id`) REFERENCES `tb_users_v2` (`user_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
