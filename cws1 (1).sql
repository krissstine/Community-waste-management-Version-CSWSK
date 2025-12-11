-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2025 at 01:53 AM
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
-- Database: `cws1`
--

-- --------------------------------------------------------

--
-- Table structure for table `achievements`
--

CREATE TABLE `achievements` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `achievement_type` varchar(50) DEFAULT NULL,
  `points` int(11) DEFAULT 0,
  `awarded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `achievements`
--

INSERT INTO `achievements` (`id`, `user_id`, `title`, `description`, `achievement_type`, `points`, `awarded_at`) VALUES
(1, 3, 'First Cleanup', 'Completed first waste collection assignment', 'milestone', 100, '2025-12-10 14:14:20'),
(2, 2, 'Active Reporter', 'Submitted 10 waste reports', 'reporter', 50, '2025-12-10 14:14:20');

-- --------------------------------------------------------

--
-- Table structure for table `collection_schedule`
--

CREATE TABLE `collection_schedule` (
  `id` int(11) NOT NULL,
  `area_name` varchar(100) NOT NULL,
  `waste_type` varchar(50) DEFAULT NULL,
  `collection_day` varchar(20) NOT NULL,
  `collection_time` varchar(50) DEFAULT NULL,
  `assigned_collector` int(11) DEFAULT NULL,
  `status` enum('scheduled','completed','missed') DEFAULT 'scheduled'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `comments`
--

CREATE TABLE `comments` (
  `id` int(11) NOT NULL,
  `report_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comment` text NOT NULL,
  `comment_type` enum('achievement','general','suggestion') DEFAULT 'general',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `parent_comment_id` int(11) DEFAULT NULL,
  `likes` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `comments`
--

INSERT INTO `comments` (`id`, `report_id`, `user_id`, `comment`, `comment_type`, `created_at`, `parent_comment_id`, `likes`) VALUES
(1, 1, 3, 'Great job cleaning this area! The park looks amazing now!', 'achievement', '2025-12-10 14:14:20', NULL, 0),
(2, 1, 2, 'Thank you to the collection team for their hard work!', 'general', '2025-12-10 14:14:20', NULL, 0),
(3, 3, 4, 'kjasbad8adnabsdy8amsdksnid', 'general', '2025-12-10 23:24:56', NULL, 0),
(4, 1, 7, 'xcjvnsdfiolskdjnsoidf', 'general', '2025-12-11 00:48:16', NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `role` enum('admin','resident','collector') DEFAULT 'resident',
  `profile_image` varchar(255) DEFAULT 'default.png',
  `address` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('active','inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `email`, `full_name`, `role`, `profile_image`, `address`, `phone`, `created_at`, `status`) VALUES
(1, 'admin', '$2y$10$YourHashedPasswordHere', 'admin@cws.com', 'System Admin', 'admin', 'default.png', NULL, NULL, '2025-12-10 14:14:20', 'active'),
(2, 'john_doe', '$2y$10$YourHashedPasswordHere', 'john@email.com', 'John Doe', 'resident', 'default.png', NULL, NULL, '2025-12-10 14:14:20', 'active'),
(3, 'jane_smith', '$2y$10$YourHashedPasswordHere', 'jane@email.com', 'Jane Smith', 'collector', 'default.png', NULL, NULL, '2025-12-10 14:14:20', 'active'),
(4, 'rnrnqo', '$2y$10$HALxX4dIMPIDLczxT5z1b.ZXQIzbRO3oj3SUJ7gLHnQwDc/OZ/6MS', 'maekristine56@gmail.com', 'Kristine Mae Regidor', 'resident', 'default.png', NULL, NULL, '2025-12-10 14:26:25', 'active'),
(5, 'KM', '$2y$10$tFtW1eija.D33hYnhSecJeWvLO4ktH7U/8y6L3c3mIUJm10rHhjdm', '56@gmail.com', 'Kristine Mae ', 'resident', 'default.png', 'Lower Calarian Zamboanga City\r\nMahayahay Diay Zamboanga Sibugay', NULL, '2025-12-10 23:53:08', 'active'),
(6, 'ann', '123456', 'A@gmail.com', 'Alis', 'admin', 'default.png', 'jnausdansdkaksd', '12334324234', '2025-12-10 23:54:44', 'active'),
(7, 'Q', '$2y$10$1aj4hnPlnrhvorS2MjhfI.IoJcnO1PvKja3A.KflpspO4Li4iuWw2', 'kin@gmail.com', 'CWSQ', 'admin', 'default.png', 'ajhinsdwuefuwer', NULL, '2025-12-11 00:44:10', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `waste_reports`
--

CREATE TABLE `waste_reports` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `location` varchar(255) NOT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `waste_type` enum('organic','plastic','paper','metal','glass','hazardous','mixed') DEFAULT 'mixed',
  `status` enum('pending','assigned','in_progress','completed','verified') DEFAULT 'pending',
  `priority` enum('low','medium','high') DEFAULT 'medium',
  `image_url` varchar(255) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `reported_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL,
  `resolved_date` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `waste_reports`
--

INSERT INTO `waste_reports` (`id`, `user_id`, `title`, `description`, `location`, `latitude`, `longitude`, `waste_type`, `status`, `priority`, `image_url`, `assigned_to`, `reported_at`, `completed_at`, `resolved_date`) VALUES
(1, 2, 'Garbage pile near park', 'Large pile of mixed waste accumulating near central park', 'Central Park, Main Street', NULL, NULL, 'mixed', 'in_progress', 'medium', NULL, NULL, '2025-12-10 14:14:20', NULL, NULL),
(2, 2, 'Plastic bottles in river', 'Plastic bottles floating in the river', 'River Side Walkway', NULL, NULL, 'plastic', 'in_progress', 'medium', NULL, NULL, '2025-12-10 14:14:20', NULL, NULL),
(3, 4, 'dasdhnuisj', 'asjhdiaubsdhsdf', 'sdfsfsdf', NULL, NULL, 'mixed', 'pending', 'medium', NULL, NULL, '2025-12-10 14:26:50', NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `achievements`
--
ALTER TABLE `achievements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `collection_schedule`
--
ALTER TABLE `collection_schedule`
  ADD PRIMARY KEY (`id`),
  ADD KEY `assigned_collector` (`assigned_collector`);

--
-- Indexes for table `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `report_id` (`report_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `parent_comment_id` (`parent_comment_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `waste_reports`
--
ALTER TABLE `waste_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `assigned_to` (`assigned_to`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `achievements`
--
ALTER TABLE `achievements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `collection_schedule`
--
ALTER TABLE `collection_schedule`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `waste_reports`
--
ALTER TABLE `waste_reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `achievements`
--
ALTER TABLE `achievements`
  ADD CONSTRAINT `achievements_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `collection_schedule`
--
ALTER TABLE `collection_schedule`
  ADD CONSTRAINT `collection_schedule_ibfk_1` FOREIGN KEY (`assigned_collector`) REFERENCES `users` (`id`);

--
-- Constraints for table `comments`
--
ALTER TABLE `comments`
  ADD CONSTRAINT `comments_ibfk_1` FOREIGN KEY (`report_id`) REFERENCES `waste_reports` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `comments_ibfk_3` FOREIGN KEY (`parent_comment_id`) REFERENCES `comments` (`id`);

--
-- Constraints for table `waste_reports`
--
ALTER TABLE `waste_reports`
  ADD CONSTRAINT `waste_reports_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `waste_reports_ibfk_2` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
