-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 30, 2026 at 02:14 PM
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
-- Database: `visitor_slideshow`
--

-- --------------------------------------------------------

--
-- Table structure for table `photos`
--

CREATE TABLE `photos` (
  `id` int(11) NOT NULL,
  `visitor_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `delete_token` char(32) NOT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `photos`
--

INSERT INTO `photos` (`id`, `visitor_id`, `file_path`, `delete_token`, `uploaded_at`, `expires_at`) VALUES
(10, 4, 'uploads/43b30a88e509b637d2bab30a95f616ab.jpg', '4e7d0cab4266c130a495390638fd461c', '2026-11-30 18:44:24', '2026-12-30 18:44:24');

-- --------------------------------------------------------

--
-- Table structure for table `slideshow_queue`
--

CREATE TABLE `slideshow_queue` (
  `id` int(11) NOT NULL,
  `visitor_id` int(11) NOT NULL,
  `is_returning` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','played') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `slideshow_queue`
--

INSERT INTO `slideshow_queue` (`id`, `visitor_id`, `is_returning`, `status`, `created_at`) VALUES
(10, 4, 0, 'played', '2026-11-30 18:44:24');

-- --------------------------------------------------------

--
-- Table structure for table `visitors`
--

CREATE TABLE `visitors` (
  `id` int(11) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `identifier_hash` char(64) NOT NULL,
  `consent_given` tinyint(1) NOT NULL DEFAULT 1,
  `consent_timestamp` datetime NOT NULL DEFAULT current_timestamp(),
  `visit_count` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `visitors`
--

INSERT INTO `visitors` (`id`, `display_name`, `identifier_hash`, `consent_given`, `consent_timestamp`, `visit_count`, `created_at`) VALUES
(4, 'Test', '3d569d05b8bd4ef714f0d1f9f948e662855809a90299695839d52754fa753a75', 1, '2026-11-30 18:44:24', 1, '2026-11-30 18:44:24');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `photos`
--
ALTER TABLE `photos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_visitor_uploaded` (`visitor_id`,`uploaded_at`);

--
-- Indexes for table `slideshow_queue`
--
ALTER TABLE `slideshow_queue`
  ADD PRIMARY KEY (`id`),
  ADD KEY `visitor_id` (`visitor_id`),
  ADD KEY `idx_status_id` (`status`,`id`);

--
-- Indexes for table `visitors`
--
ALTER TABLE `visitors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `identifier_hash` (`identifier_hash`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `photos`
--
ALTER TABLE `photos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `slideshow_queue`
--
ALTER TABLE `slideshow_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `visitors`
--
ALTER TABLE `visitors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `photos`
--
ALTER TABLE `photos`
  ADD CONSTRAINT `photos_ibfk_1` FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `slideshow_queue`
--
ALTER TABLE `slideshow_queue`
  ADD CONSTRAINT `slideshow_queue_ibfk_1` FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
