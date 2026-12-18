-- Campus Care System - database schema with demo data
-- All accounts below are fictional demo users.
-- Demo password for every account: Demo@1234
--
--   Student : student_demo   / Demo@1234
--   Student : student_demo2  / Demo@1234
--   Donor   : donor_demo     / Demo@1234
--   Admin   : admin_demo     / Demo@1234  (super admin)
--   Admin   : reviewer_demo  / Demo@1234  (review admin)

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
-- Table structure for table `tb_admins`
-- --------------------------------------------------------

CREATE TABLE `tb_admins` (
  `admin_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `admin_role` enum('super_admin','review_admin') NOT NULL,
  `department` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `tb_appointments`
-- --------------------------------------------------------

CREATE TABLE `tb_appointments` (
  `appointment_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `appointment_date` datetime NOT NULL,
  `appointment_notes` text DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `tb_categories_v2`
-- --------------------------------------------------------

CREATE TABLE `tb_categories_v2` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `tb_requests_v2`
-- --------------------------------------------------------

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

-- --------------------------------------------------------
-- Table structure for table `tb_transactions_v2`
-- --------------------------------------------------------

CREATE TABLE `tb_transactions_v2` (
  `transaction_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `source_user_id` int(11) NOT NULL,
  `transaction_type` enum('Donation','Fund Release') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `admin_verified` tinyint(1) NOT NULL DEFAULT 0,
  `transaction_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `tb_users_v2`
-- --------------------------------------------------------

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

-- --------------------------------------------------------
-- Demo data
-- --------------------------------------------------------

INSERT INTO `tb_users_v2` (`user_id`, `username`, `full_name`, `password_hash`, `email`, `phone`, `role`, `major`, `created_at`, `profile_picture`) VALUES
(1, 'student_demo',  'Alex Student', '$2y$10$7I342MPsaV1/fu9MFcRGb.mnHKhjo3UydDb4Kob9qtRBi1i74Vjxm', 'student.demo@example.com',  NULL, 'student', 'Computer Science', '2025-11-03 22:17:42', NULL),
(2, 'admin_demo',    'Admin Demo',   '$2y$10$7I342MPsaV1/fu9MFcRGb.mnHKhjo3UydDb4Kob9qtRBi1i74Vjxm', 'admin.demo@example.com',    NULL, 'admin',   'Computer Science', '2025-11-03 22:18:58', NULL),
(3, 'donor_demo',    'Dana Donor',   '$2y$10$7I342MPsaV1/fu9MFcRGb.mnHKhjo3UydDb4Kob9qtRBi1i74Vjxm', 'donor.demo@example.com',    NULL, 'donor',   NULL,               '2025-11-15 17:40:31', NULL),
(4, 'reviewer_demo', 'Review Admin', '$2y$10$7I342MPsaV1/fu9MFcRGb.mnHKhjo3UydDb4Kob9qtRBi1i74Vjxm', 'reviewer.demo@example.com', NULL, 'admin',   'Computer Science', '2025-11-15 20:25:04', NULL),
(5, 'student_demo2', 'Sam Student',  '$2y$10$7I342MPsaV1/fu9MFcRGb.mnHKhjo3UydDb4Kob9qtRBi1i74Vjxm', 'student2.demo@example.com', NULL, 'student', 'Information Systems', '2025-11-19 16:59:25', NULL);

INSERT INTO `tb_admins` (`admin_id`, `user_id`, `admin_role`, `department`, `is_active`, `created_at`, `last_login`) VALUES
(1, 2, 'super_admin',  'Computer Science', 1, '2025-11-03 22:19:46', NULL),
(2, 4, 'review_admin', 'Computer Science', 1, '2025-11-15 20:26:00', NULL);

INSERT INTO `tb_categories_v2` (`category_id`, `category_name`) VALUES
(1, 'Tuition and Fees'),
(2, 'Textbooks and Course Materials'),
(3, 'Housing and Living Expenses'),
(4, 'Research and Academic Projects'),
(5, 'Emergency Financial Assistance');

INSERT INTO `tb_requests_v2` (`request_id`, `student_user_id`, `category_id`, `request_title`, `request_description`, `amount_requested`, `student_need_date`, `funding_deadline`, `status`, `date_submitted`, `called_by_admin`, `approved_by_admin`, `admin_notes`, `review_outcome`, `admin_review_notes`) VALUES
(1, 1, 3, 'Spring housing deposit', 'Need help covering a housing deposit before the spring term starts.', 500.00, '2025-12-10', '2025-12-05', 'Completed',      '2025-11-19 14:38:15', 1, 1, 'Funds released and request completed.', 'approved', 'Verified enrollment and housing invoice.'),
(2, 5, 2, 'Required course textbooks', 'Need the required textbooks for two courses this semester.', 300.00, '2025-12-15', '2025-12-10', 'Needs Funding', '2025-11-19 17:00:47', 2, 1, 'Approved for funding.', 'approved', NULL),
(3, 5, 1, 'Remaining tuition balance', 'Small tuition balance left after financial aid was applied.', 800.00, '2026-01-10', '2026-01-05', 'Pending Review', '2025-11-20 10:15:00', NULL, NULL, NULL, 'pending', NULL);

INSERT INTO `tb_appointments` (`appointment_id`, `request_id`, `admin_id`, `appointment_date`, `appointment_notes`, `status`, `created_at`) VALUES
(1, 1, 1, '2025-11-19 11:30:00', 'In-person meeting to review the request.', 'completed', '2025-11-19 14:39:57'),
(2, 2, 2, '2025-11-20 14:00:00', 'Phone call for initial discussion.',       'completed', '2025-11-19 17:01:29');

INSERT INTO `tb_transactions_v2` (`transaction_id`, `request_id`, `source_user_id`, `transaction_type`, `amount`, `admin_verified`, `transaction_date`) VALUES
(1, 1, 3, 'Donation', 60.00,  1, '2025-11-19 14:45:24'),
(2, 1, 3, 'Donation', 400.00, 1, '2025-11-19 14:45:49'),
(3, 1, 3, 'Donation', 40.00,  1, '2025-11-19 14:46:03'),
(4, 2, 3, 'Donation', 50.00,  1, '2025-11-19 17:02:49');

-- --------------------------------------------------------
-- Indexes
-- --------------------------------------------------------

ALTER TABLE `tb_admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD KEY `idx_user_id` (`user_id`);

ALTER TABLE `tb_appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `idx_request` (`request_id`),
  ADD KEY `idx_admin` (`admin_id`);

ALTER TABLE `tb_categories_v2`
  ADD PRIMARY KEY (`category_id`),
  ADD UNIQUE KEY `category_name` (`category_name`);

ALTER TABLE `tb_requests_v2`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_student_user` (`student_user_id`),
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_called_by` (`called_by_admin`),
  ADD KEY `idx_approved_by` (`approved_by_admin`);

ALTER TABLE `tb_transactions_v2`
  ADD PRIMARY KEY (`transaction_id`),
  ADD KEY `idx_request` (`request_id`),
  ADD KEY `idx_source_user` (`source_user_id`);

ALTER TABLE `tb_users_v2`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

-- --------------------------------------------------------
-- AUTO_INCREMENT
-- --------------------------------------------------------

ALTER TABLE `tb_admins`          MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
ALTER TABLE `tb_appointments`    MODIFY `appointment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
ALTER TABLE `tb_categories_v2`   MODIFY `category_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;
ALTER TABLE `tb_requests_v2`     MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;
ALTER TABLE `tb_transactions_v2` MODIFY `transaction_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;
ALTER TABLE `tb_users_v2`        MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

-- --------------------------------------------------------
-- Foreign keys
-- --------------------------------------------------------

ALTER TABLE `tb_admins`
  ADD CONSTRAINT `tb_admins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `tb_users_v2` (`user_id`);

ALTER TABLE `tb_appointments`
  ADD CONSTRAINT `tb_appointments_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `tb_requests_v2` (`request_id`),
  ADD CONSTRAINT `tb_appointments_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `tb_admins` (`admin_id`);

ALTER TABLE `tb_requests_v2`
  ADD CONSTRAINT `tb_requests_v2_ibfk_1` FOREIGN KEY (`student_user_id`) REFERENCES `tb_users_v2` (`user_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `tb_categories_v2` (`category_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_3` FOREIGN KEY (`called_by_admin`) REFERENCES `tb_admins` (`admin_id`),
  ADD CONSTRAINT `tb_requests_v2_ibfk_4` FOREIGN KEY (`approved_by_admin`) REFERENCES `tb_admins` (`admin_id`);

ALTER TABLE `tb_transactions_v2`
  ADD CONSTRAINT `tb_transactions_v2_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `tb_requests_v2` (`request_id`),
  ADD CONSTRAINT `tb_transactions_v2_ibfk_2` FOREIGN KEY (`source_user_id`) REFERENCES `tb_users_v2` (`user_id`);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
