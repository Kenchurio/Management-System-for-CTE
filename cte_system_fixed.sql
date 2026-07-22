-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 24, 2026 at 10:21 AM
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
-- Database: `cte_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `alarms`
--

CREATE TABLE `alarms` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `alarm_date` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deadline_groups`
--

CREATE TABLE `deadline_groups` (
  `id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st','2nd') NOT NULL,
  `deadline_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('pending','completed','overdue') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deadline_requirement_groups`
--

CREATE TABLE `deadline_requirement_groups` (
  `id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st','2nd') NOT NULL,
  `deadline_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('pending','in-progress','completed') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `deadline_requirement_groups`
--

INSERT INTO `deadline_requirement_groups` (`id`, `academic_year`, `semester`, `deadline_date`, `description`, `status`, `created_at`) VALUES
(30, '2025-2026', '2nd', '2026-01-21', '', 'pending', '2026-05-20 07:40:08'),
(31, '2026-2027', '1st', '2026-09-10', '', 'pending', '2026-05-20 09:01:21'),
(32, '2026-2027', '1st', '2026-08-07', '', 'pending', '2026-05-20 09:01:21'),
(33, '2026-2027', '1st', '2026-08-01', '', 'pending', '2026-05-20 09:38:57'),
(34, '2025-2026', '1st', '2025-08-01', '', 'pending', '2026-05-21 06:04:01');

-- --------------------------------------------------------

--
-- Table structure for table `faculty_submissions`
--

CREATE TABLE `faculty_submissions` (
  `id` int(11) NOT NULL,
  `requirement_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `faculty_id` varchar(30) NOT NULL,
  `faculty_name` varchar(255) NOT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `submission_date` datetime DEFAULT current_timestamp(),
  `status` enum('submitted','approved','rejected') DEFAULT 'submitted',
  `submission_type` enum('requirement','task') NOT NULL DEFAULT 'requirement',
  `admin_feedback` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `faculty_submissions`
--

INSERT INTO `faculty_submissions` (`id`, `requirement_id`, `task_id`, `faculty_id`, `faculty_name`, `file_path`, `file_name`, `notes`, `submission_date`, `status`, `submission_type`, `admin_feedback`) VALUES
(32, 81, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_81_1777961265_wildrift.jpg', NULL, '', '2026-05-05 14:07:45', 'rejected', 'requirement', 'fdsfsd'),
(33, 86, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_86_1779094028_sentiment_lab_reflections.docx', NULL, '', '2026-05-18 16:47:08', 'approved', 'requirement', NULL),
(34, 82, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_82_1779042251_sentiment_lab_reflections.docx', NULL, '', '2026-05-18 02:24:11', 'submitted', 'requirement', NULL),
(35, 88, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_88_1779262887_T124_82_1779042251_sentiment_lab_reflections.docx', NULL, 'aksd', '2026-05-20 15:41:27', 'approved', 'requirement', NULL),
(36, 91, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_91_1779269994_T124_82_1779042251_sentiment_lab_reflections.docx', NULL, 'awrwa', '2026-05-20 17:39:54', 'rejected', 'requirement', 'No Signature'),
(37, 93, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_93_1779355589_T124_82_1779042251_sentiment_lab_reflections.docx', NULL, 'ksd', '2026-05-21 17:26:29', 'approved', 'requirement', NULL),
(38, 94, NULL, 'T124', 'Kenjie Autajay', 'uploads/requirements/T124_94_1779357442_T124_82_1779042251_sentiment_lab_reflections.docx', NULL, 'Reubmitted Docx', '2026-05-21 17:57:22', 'rejected', 'requirement', 'No Signature');

-- --------------------------------------------------------

--
-- Table structure for table `flag_raising_attendance`
--

CREATE TABLE `flag_raising_attendance` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `faculty_id` varchar(30) NOT NULL,
  `faculty_name` varchar(255) NOT NULL,
  `status` enum('present','absent','excused') NOT NULL DEFAULT 'absent',
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `flag_raising_attendance`
--

INSERT INTO `flag_raising_attendance` (`id`, `event_id`, `faculty_id`, `faculty_name`, `status`, `remarks`, `recorded_by`, `recorded_at`) VALUES
(4, 2, 'T124', 'Kenjie Autajay', 'absent', '', 20, '2026-05-23 17:21:40'),
(5, 2, 'TTT324', 'Almie Operiano', 'absent', '', 20, '2026-05-23 18:14:26'),
(6, 2, 'TRT367', 'Aldrex Barrientos', 'present', '', 20, '2026-05-23 18:53:18');

-- --------------------------------------------------------

--
-- Table structure for table `flag_raising_events`
--

CREATE TABLE `flag_raising_events` (
  `id` int(11) NOT NULL,
  `event_date` date NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st','2nd') NOT NULL DEFAULT '1st',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `flag_raising_events`
--

INSERT INTO `flag_raising_events` (`id`, `event_date`, `academic_year`, `semester`, `notes`, `created_by`, `created_at`) VALUES
(2, '2026-05-24', '2026-2027', '1st', '', 20, '2026-05-23 17:13:44');

-- --------------------------------------------------------

--
-- Table structure for table `manual_ratings`
--

CREATE TABLE `manual_ratings` (
  `id` int(11) NOT NULL,
  `faculty_id` varchar(30) NOT NULL,
  `category` varchar(100) NOT NULL,
  `score` decimal(3,1) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st','2nd') NOT NULL,
  `notes` text DEFAULT NULL,
  `rated_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `manual_ratings`
--

INSERT INTO `manual_ratings` (`id`, `faculty_id`, `category`, `score`, `academic_year`, `semester`, `notes`, `rated_by`, `created_at`, `updated_at`) VALUES
(1, 'T124', 'SA3_actual_teaching', 5.0, '2026-2027', '1st', 'dsds', 20, '2026-05-23 17:11:07', '2026-05-23 18:45:31'),
(5, 'TRT367', 'SA3_actual_teaching', 4.0, '2026-2027', '1st', 'dsadas', 20, '2026-05-23 19:33:50', '2026-05-23 19:33:50');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `faculty_id` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('task_assigned','task_updated','task_deadline','deadline_added','deadline_updated','general','submission','announcement','deadline_reminder','task_overdue') NOT NULL DEFAULT 'general',
  `task_id` int(11) DEFAULT NULL,
  `requirement_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `accepted` tinyint(1) DEFAULT 0,
  `accepted_at` datetime DEFAULT NULL,
  `is_seen_by_admin` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `faculty_id`, `title`, `message`, `type`, `task_id`, `requirement_id`, `created_at`, `is_read`, `accepted`, `accepted_at`, `is_seen_by_admin`) VALUES
(154, 'T124', 'dadsa', 'dsadsadas', 'announcement', NULL, NULL, '2025-12-13 11:09:56', 1, 1, '2025-12-13 13:56:59', 1),
(155, 'TEO124', 'dadsa', 'dsadsadas', 'announcement', NULL, NULL, '2025-12-13 11:09:56', 0, 0, NULL, 0),
(156, 'T124', 'freefefe', 'fefefe', 'announcement', NULL, NULL, '2025-12-13 11:11:14', 1, 1, '2025-12-13 13:56:47', 1),
(157, 'TEO124', 'freefefe', 'fefefe', 'announcement', NULL, NULL, '2025-12-13 11:11:14', 0, 0, NULL, 0),
(158, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 73, '2025-12-13 13:40:48', 1, 1, '2025-12-13 13:57:51', 1),
(159, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 73, '2025-12-13 13:40:48', 0, 0, NULL, 0),
(160, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 74, '2025-12-13 13:48:18', 1, 1, '2025-12-13 13:56:50', 1),
(161, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 74, '2025-12-13 13:48:18', 0, 0, NULL, 0),
(162, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 75, '2025-12-13 13:49:24', 1, 1, '2025-12-13 13:59:53', 1),
(163, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 75, '2025-12-13 13:49:24', 0, 0, NULL, 0),
(165, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 76, '2025-12-13 13:50:24', 0, 0, NULL, 0),
(167, 'TEO124', 'dasd', 'asdas', 'announcement', NULL, NULL, '2025-12-13 13:50:45', 0, 0, NULL, 0),
(169, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 77, '2025-12-13 14:01:57', 1, 1, '2025-12-13 14:04:50', 1),
(170, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 77, '2025-12-13 14:01:57', 0, 0, NULL, 0),
(172, 'T124', 'geeee', 'geeeeee', 'announcement', NULL, NULL, '2025-12-13 14:02:37', 1, 1, '2025-12-13 14:04:49', 1),
(173, 'TEO124', 'geeee', 'geeeeee', 'announcement', NULL, NULL, '2025-12-13 14:02:37', 0, 0, NULL, 0),
(181, 'T124', 'meeting', 'tttttt', 'announcement', NULL, NULL, '2025-12-13 14:43:17', 1, 1, '2025-12-13 14:43:45', 1),
(182, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 78, '2025-12-13 14:43:34', 1, 1, '2025-12-13 14:43:45', 1),
(183, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 78, '2025-12-13 14:43:34', 0, 0, NULL, 0),
(185, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: July 01, 2025\n', 'deadline_added', NULL, 79, '2025-12-13 14:56:14', 0, 0, NULL, 0),
(186, 'T124', 'Office Meeting', 'Meet me At 12:30', 'announcement', NULL, NULL, '2025-12-15 19:28:25', 1, 1, '2025-12-15 19:32:10', 1),
(187, 'TEO124', 'Office Meeting', 'Meet me At 12:30', 'announcement', NULL, NULL, '2025-12-15 19:28:25', 0, 0, NULL, 0),
(188, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: December 16, 2025\n\nDescription:\nPass As soon as Possible', 'deadline_added', NULL, 80, '2025-12-15 19:29:40', 1, 1, '2025-12-15 19:32:15', 1),
(189, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: December 16, 2025\n\nDescription:\nPass As soon as Possible', 'deadline_added', NULL, 80, '2025-12-15 19:29:40', 0, 0, NULL, 0),
(190, 'T124', 'New Task Assigned: tetetreterterter', 'You have been assigned a new task.\n\nTask: tetetreterterter\nDue Date: December 18, 2025\n\nMessage from Admin:\nadssdzczx', 'task_assigned', 63, NULL, '2025-12-15 21:55:57', 1, 1, '2025-12-15 21:56:47', 1),
(191, 'T124', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 20, 2025\n\nDescription:\nsdazczxcxz', 'deadline_added', NULL, 81, '2025-12-15 22:00:22', 1, 1, '2026-01-03 16:47:32', 1),
(192, 'TEO124', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 20, 2025\n\nDescription:\nsdazczxcxz', 'deadline_added', NULL, 81, '2025-12-15 22:00:22', 0, 0, NULL, 0),
(193, 'TTT323', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 20, 2025\n\nDescription:\nsdazczxcxz', 'deadline_added', NULL, 81, '2025-12-15 22:00:22', 0, 0, NULL, 0),
(194, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: December 25, 2025\n', 'deadline_added', NULL, 82, '2025-12-15 22:00:46', 1, 1, '2026-01-03 16:47:32', 1),
(195, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: December 25, 2025\n', 'deadline_added', NULL, 82, '2025-12-15 22:00:46', 0, 0, NULL, 0),
(196, 'TTT323', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: December 25, 2025\n', 'deadline_added', NULL, 82, '2025-12-15 22:00:46', 0, 0, NULL, 0),
(197, 'T124', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 30, 2025\n', 'deadline_added', NULL, 83, '2025-12-15 22:00:46', 1, 1, '2026-01-03 16:47:32', 1),
(198, 'TEO124', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 30, 2025\n', 'deadline_added', NULL, 83, '2025-12-15 22:00:46', 0, 0, NULL, 0),
(199, 'TTT323', 'New Deadline Added: Final Exam', 'A new requirement deadline has been set.\n\nRequirement: Final Exam\nDeadline: December 30, 2025\n', 'deadline_added', NULL, 83, '2025-12-15 22:00:46', 0, 0, NULL, 0),
(200, 'T124', 'eqweqw', 'eqweqweqw', 'announcement', NULL, NULL, '2026-01-03 16:47:12', 1, 1, '2026-01-03 16:47:26', 1),
(201, 'TEO124', 'eqweqw', 'eqweqweqw', 'announcement', NULL, NULL, '2026-01-03 16:47:12', 0, 0, NULL, 0),
(202, 'TTT323', 'eqweqw', 'eqweqweqw', 'announcement', NULL, NULL, '2026-01-03 16:47:12', 0, 0, NULL, 0),
(203, 'TTT324', 'eqweqw', 'eqweqweqw', 'announcement', NULL, NULL, '2026-01-03 16:47:12', 0, 0, NULL, 0),
(204, 'T124', 'New Task Assigned: Kenjie', 'You have been assigned a new task.\n\nTask: Kenjie\nDue Date: January 16, 2026\n', 'task_assigned', 64, NULL, '2026-01-14 01:05:06', 1, 1, '2026-01-14 09:24:47', 1),
(205, 'TTT324', 'New Task Assigned: Birthday', 'You have been assigned a new task.\n\nTask: Birthday\nDue Date: January 24, 2026\n', 'task_assigned', 65, NULL, '2026-01-14 09:31:23', 0, 0, NULL, 0),
(206, 'T124', 'New Task Assigned: Design', 'You have been assigned a new task.\n\nTask: Design\nDue Date: January 23, 2026\n', 'task_assigned', 66, NULL, '2026-01-16 12:58:32', 1, 1, '2026-01-16 13:39:58', 1),
(207, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: January 23, 2026\n', 'deadline_added', NULL, 84, '2026-01-16 17:14:22', 1, 1, '2026-02-07 02:11:19', 1),
(208, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: January 23, 2026\n', 'deadline_added', NULL, 84, '2026-01-16 17:14:22', 0, 0, NULL, 0),
(209, 'TTT324', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: January 23, 2026\n', 'deadline_added', NULL, 84, '2026-01-16 17:14:22', 0, 0, NULL, 0),
(210, 'T124', 'Meeting', 'Tom', 'announcement', NULL, NULL, '2026-01-16 17:36:35', 1, 1, '2026-04-05 20:12:08', 1),
(211, 'TEO124', 'Meeting', 'Tom', 'announcement', NULL, NULL, '2026-01-16 17:36:35', 0, 0, NULL, 0),
(212, 'TTT324', 'Meeting', 'Tom', 'announcement', NULL, NULL, '2026-01-16 17:36:35', 0, 0, NULL, 0),
(213, 'TRT367', 'Meeting', 'Tom', 'announcement', NULL, NULL, '2026-01-16 17:36:35', 1, 1, '2026-01-16 17:36:55', 1),
(214, 'TRT367', 'New Task Assigned: Meeting', 'You have been assigned a new task.\n\nTask: Meeting\nDue Date: January 24, 2026\n', 'task_assigned', 67, NULL, '2026-01-16 17:37:47', 1, 1, '2026-01-16 17:37:58', 1),
(215, 'T124', 'meeting', 'tom', 'announcement', NULL, NULL, '2026-01-19 20:53:18', 1, 1, '2026-01-19 20:54:49', 1),
(216, 'TEO124', 'meeting', 'tom', 'announcement', NULL, NULL, '2026-01-19 20:53:18', 0, 0, NULL, 0),
(217, 'TTT324', 'meeting', 'tom', 'announcement', NULL, NULL, '2026-01-19 20:53:18', 0, 0, NULL, 0),
(218, 'TRT367', 'meeting', 'tom', 'announcement', NULL, NULL, '2026-01-19 20:53:18', 0, 0, NULL, 0),
(219, 'TEO124', 'New Task Assigned: dadas', 'You have been assigned a new task.\n\nTask: dadas\nDue Date: March 28, 2026\n', 'task_assigned', 68, NULL, '2026-03-14 16:20:46', 0, 0, NULL, 0),
(220, 'T124', 'New Deadline Added: Quiz', 'A new requirement deadline has been set.\n\nRequirement: Quiz\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 85, '2026-04-08 22:42:28', 1, 1, '2026-05-10 23:41:10', 1),
(221, 'TEO124', 'New Deadline Added: Quiz', 'A new requirement deadline has been set.\n\nRequirement: Quiz\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 85, '2026-04-08 22:42:28', 0, 0, NULL, 0),
(222, 'TTT324', 'New Deadline Added: Quiz', 'A new requirement deadline has been set.\n\nRequirement: Quiz\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 85, '2026-04-08 22:42:28', 0, 0, NULL, 0),
(223, 'TRT367', 'New Deadline Added: Quiz', 'A new requirement deadline has been set.\n\nRequirement: Quiz\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 85, '2026-04-08 22:42:28', 0, 0, NULL, 0),
(224, 'T124', 'Meeting', 'jiojsd', 'announcement', NULL, NULL, '2026-05-05 13:52:00', 1, 1, '2026-05-05 14:02:59', 1),
(225, 'TEO124', 'Meeting', 'jiojsd', 'announcement', NULL, NULL, '2026-05-05 13:52:00', 0, 0, NULL, 0),
(226, 'TTT324', 'Meeting', 'jiojsd', 'announcement', NULL, NULL, '2026-05-05 13:52:00', 0, 0, NULL, 0),
(227, 'TRT367', 'Meeting', 'jiojsd', 'announcement', NULL, NULL, '2026-05-05 13:52:00', 0, 0, NULL, 0),
(229, '22', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dadasds', 'submission', NULL, NULL, '2026-05-14 09:54:01', 0, 0, NULL, 0),
(230, '22', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dadasds', 'submission', NULL, NULL, '2026-05-14 09:55:24', 0, 0, NULL, 0),
(231, '22', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dasdas', 'submission', NULL, NULL, '2026-05-14 09:55:28', 0, 0, NULL, 0),
(232, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dasdas', 'submission', NULL, NULL, '2026-05-14 10:01:55', 1, 1, '2026-05-14 10:02:20', 1),
(233, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dadas', 'submission', NULL, NULL, '2026-05-14 10:04:10', 1, 1, '2026-05-14 12:01:50', 1),
(234, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: sfdfsd', 'submission', NULL, NULL, '2026-05-14 10:13:37', 1, 1, '2026-05-14 12:01:50', 1),
(235, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: ewewqewq', 'submission', NULL, NULL, '2026-05-14 10:13:49', 1, 1, '2026-05-14 10:18:29', 1),
(236, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: dasdas', 'submission', NULL, NULL, '2026-05-14 10:18:48', 1, 1, '2026-05-14 12:00:46', 1),
(237, 'T124', '↩ Resubmission Required', 'Your submission for \"Final Exam\" needs revision.\n\nFeedback: fdsfsd', 'submission', NULL, NULL, '2026-05-14 10:31:19', 1, 1, '2026-05-14 11:51:24', 1),
(238, 'TEO124', 'MEETING', 'Around 7:30', 'announcement', NULL, NULL, '2026-05-14 15:01:29', 0, 0, NULL, 0),
(239, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 86, '2026-05-18 02:00:57', 1, 1, '2026-05-18 02:25:01', 1),
(240, 'TEO124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 86, '2026-05-18 02:00:58', 0, 0, NULL, 0),
(241, 'TTT324', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 86, '2026-05-18 02:00:58', 0, 0, NULL, 0),
(242, 'TRT367', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 86, '2026-05-18 02:00:59', 0, 0, NULL, 0),
(243, 'T124', 'meeting tomorrow', 'dfefe', 'announcement', NULL, NULL, '2026-05-18 16:23:21', 1, 1, '2026-05-18 16:26:39', 1),
(244, 'TEO124', 'meeting tomorrow', 'dfefe', 'announcement', NULL, NULL, '2026-05-18 16:23:21', 0, 0, NULL, 0),
(245, 'TTT324', 'meeting tomorrow', 'dfefe', 'announcement', NULL, NULL, '2026-05-18 16:23:21', 0, 0, NULL, 0),
(246, 'TRT367', 'meeting tomorrow', 'dfefe', 'announcement', NULL, NULL, '2026-05-18 16:23:21', 0, 0, NULL, 0),
(247, 'T124', 'Meeting', '9:30 am', 'announcement', NULL, NULL, '2026-05-19 08:08:02', 1, 1, '2026-05-19 08:08:27', 1),
(248, 'TTT324', 'Meeting', '9:30 am', 'announcement', NULL, NULL, '2026-05-19 08:08:02', 0, 0, NULL, 0),
(249, 'TRT367', 'Meeting', '9:30 am', 'announcement', NULL, NULL, '2026-05-19 08:08:02', 0, 0, NULL, 0),
(250, 'T124', '↩ Resubmission Required', 'Your submission for \"Exam Final\" needs revision.\n\nFeedback: Resubmit', 'submission', NULL, NULL, '2026-05-19 08:18:30', 0, 0, NULL, 0),
(251, 'T124', '✅ Submission Approved', 'Your submission for \"Exam Final\" has been approved.', 'submission', NULL, NULL, '2026-05-19 08:18:33', 0, 0, NULL, 0),
(252, 'T124', 'New Deadline Added: Student Output Collection', 'A new requirement deadline has been set.\n\nRequirement: Student Output Collection\nDeadline: January 15, 2026\n', 'deadline_added', NULL, 87, '2026-05-19 08:19:06', 0, 0, NULL, 0),
(253, 'TTT324', 'New Deadline Added: Student Output Collection', 'A new requirement deadline has been set.\n\nRequirement: Student Output Collection\nDeadline: January 15, 2026\n', 'deadline_added', NULL, 87, '2026-05-19 08:19:06', 0, 0, NULL, 0),
(254, 'TRT367', 'New Deadline Added: Student Output Collection', 'A new requirement deadline has been set.\n\nRequirement: Student Output Collection\nDeadline: January 15, 2026\n', 'deadline_added', NULL, 87, '2026-05-19 08:19:06', 0, 0, NULL, 0),
(255, 'T124', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: January 21, 2026\n\nDescription:\nDUMMY', 'deadline_added', NULL, 88, '2026-05-20 15:40:08', 0, 0, NULL, 0),
(256, 'TTT324', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: January 21, 2026\n\nDescription:\nDUMMY', 'deadline_added', NULL, 88, '2026-05-20 15:40:08', 0, 0, NULL, 0),
(257, 'TRT367', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: January 21, 2026\n\nDescription:\nDUMMY', 'deadline_added', NULL, 88, '2026-05-20 15:40:08', 0, 0, NULL, 0),
(258, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: send me the signed Requirements', 'submission', NULL, NULL, '2026-05-20 15:45:49', 0, 0, NULL, 0),
(259, 'T124', 'Meeting tommorow', 'LEGJFKLSDJGKL', 'announcement', NULL, NULL, '2026-05-20 16:12:00', 0, 0, NULL, 0),
(260, 'TTT324', 'Meeting tommorow', 'LEGJFKLSDJGKL', 'announcement', NULL, NULL, '2026-05-20 16:12:00', 0, 0, NULL, 0),
(261, 'TRT367', 'Meeting tommorow', 'LEGJFKLSDJGKL', 'announcement', NULL, NULL, '2026-05-20 16:12:00', 0, 0, NULL, 0),
(262, 'T124', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: September 10, 2026\n', 'deadline_added', NULL, 89, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(263, 'TTT324', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: September 10, 2026\n', 'deadline_added', NULL, 89, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(264, 'TRT367', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: September 10, 2026\n', 'deadline_added', NULL, 89, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(265, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 07, 2026\n', 'deadline_added', NULL, 90, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(266, 'TTT324', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 07, 2026\n', 'deadline_added', NULL, 90, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(267, 'TRT367', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 07, 2026\n', 'deadline_added', NULL, 90, '2026-05-20 17:01:21', 0, 0, NULL, 0),
(268, 'T124', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 91, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(269, 'TTT324', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 91, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(270, 'TRT367', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 91, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(271, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 92, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(272, 'TTT324', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 92, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(273, 'TRT367', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2026\n', 'deadline_added', NULL, 92, '2026-05-20 17:38:57', 0, 0, NULL, 0),
(274, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-20 17:40:45', 0, 0, NULL, 0),
(275, 'T124', '✅ Submission Approved', 'Your submission for \"Activity\" has been approved.', 'submission', NULL, NULL, '2026-05-20 17:40:54', 0, 0, NULL, 0),
(276, 'T124', 'Meeting', 'This afternoon', 'announcement', NULL, NULL, '2026-05-21 14:01:46', 0, 0, NULL, 0),
(277, 'TTT324', 'Meeting', 'This afternoon', 'announcement', NULL, NULL, '2026-05-21 14:01:46', 0, 0, NULL, 0),
(278, 'TRT367', 'Meeting', 'This afternoon', 'announcement', NULL, NULL, '2026-05-21 14:01:46', 0, 0, NULL, 0),
(279, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 14:03:00', 0, 0, NULL, 0),
(280, 'T124', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 93, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(281, 'TTT324', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 93, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(282, 'TRT367', 'New Deadline Added: Activity', 'A new requirement deadline has been set.\n\nRequirement: Activity\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 93, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(283, 'T124', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 94, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(284, 'TTT324', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 94, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(285, 'TRT367', 'New Deadline Added: Exam Final', 'A new requirement deadline has been set.\n\nRequirement: Exam Final\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 94, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(286, 'T124', 'New Deadline Added: Grade Sheet', 'A new requirement deadline has been set.\n\nRequirement: Grade Sheet\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 95, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(287, 'TTT324', 'New Deadline Added: Grade Sheet', 'A new requirement deadline has been set.\n\nRequirement: Grade Sheet\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 95, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(288, 'TRT367', 'New Deadline Added: Grade Sheet', 'A new requirement deadline has been set.\n\nRequirement: Grade Sheet\nDeadline: August 01, 2025\n', 'deadline_added', NULL, 95, '2026-05-21 14:04:01', 0, 0, NULL, 0),
(289, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 14:51:05', 0, 0, NULL, 0),
(290, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: no signature', 'submission', NULL, NULL, '2026-05-21 15:30:00', 1, 1, '2026-05-21 15:32:53', 1),
(291, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No signature', 'submission', NULL, NULL, '2026-05-21 16:04:58', 0, 0, NULL, 0),
(292, 'T124', 'Meeting', 'lsd;jfak', 'announcement', NULL, NULL, '2026-05-21 16:59:43', 0, 0, NULL, 0),
(293, 'TTT324', 'Meeting', 'lsd;jfak', 'announcement', NULL, NULL, '2026-05-21 16:59:43', 0, 0, NULL, 0),
(294, 'TRT367', 'Meeting', 'lsd;jfak', 'announcement', NULL, NULL, '2026-05-21 16:59:43', 0, 0, NULL, 0),
(295, 'T124', 'Meeting', 'Today', 'announcement', NULL, NULL, '2026-05-21 17:01:56', 0, 0, NULL, 0),
(296, 'TTT324', 'Meeting', 'Today', 'announcement', NULL, NULL, '2026-05-21 17:01:56', 0, 0, NULL, 0),
(297, 'TRT367', 'Meeting', 'Today', 'announcement', NULL, NULL, '2026-05-21 17:01:56', 0, 0, NULL, 0),
(298, 'T124', 'meeting', 'ksdnfklnf', 'announcement', NULL, NULL, '2026-05-21 17:10:40', 1, 1, '2026-05-21 17:11:31', 1),
(299, 'TTT324', 'meeting', 'ksdnfklnf', 'announcement', NULL, NULL, '2026-05-21 17:10:40', 0, 0, NULL, 0),
(300, 'TRT367', 'meeting', 'ksdnfklnf', 'announcement', NULL, NULL, '2026-05-21 17:10:40', 0, 0, NULL, 0),
(301, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 17:13:13', 0, 0, NULL, 0),
(302, 'T124', 'Meeting', 'kfjsk', 'announcement', NULL, NULL, '2026-05-21 17:23:49', 1, 1, '2026-05-21 17:24:21', 1),
(303, 'TTT324', 'Meeting', 'kfjsk', 'announcement', NULL, NULL, '2026-05-21 17:23:49', 0, 0, NULL, 0),
(304, 'TRT367', 'Meeting', 'kfjsk', 'announcement', NULL, NULL, '2026-05-21 17:23:49', 0, 0, NULL, 0),
(305, 'T124', '↩ Resubmission Required', 'Your submission for \"Activity\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 17:25:46', 0, 0, NULL, 0),
(306, 'T124', '✅ Submission Approved', 'Your submission for \"Activity\" has been approved.', 'submission', NULL, NULL, '2026-05-21 17:27:02', 0, 0, NULL, 0),
(307, 'T124', 'Meeting', 'Today 4;00 pm', 'announcement', NULL, NULL, '2026-05-21 17:37:27', 1, 1, '2026-05-21 17:37:50', 1),
(308, 'TTT324', 'Meeting', 'Today 4;00 pm', 'announcement', NULL, NULL, '2026-05-21 17:37:27', 0, 0, NULL, 0),
(309, 'TRT367', 'Meeting', 'Today 4;00 pm', 'announcement', NULL, NULL, '2026-05-21 17:37:27', 0, 0, NULL, 0),
(310, 'T124', '↩ Resubmission Required', 'Your submission for \"Exam Final\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 17:39:31', 1, 1, '2026-05-21 17:40:46', 1),
(311, 'T124', 'Meeting', 'Today 4\'00 pm', 'announcement', NULL, NULL, '2026-05-21 17:56:16', 0, 0, NULL, 0),
(312, 'TTT324', 'Meeting', 'Today 4\'00 pm', 'announcement', NULL, NULL, '2026-05-21 17:56:16', 0, 0, NULL, 0),
(313, 'TRT367', 'Meeting', 'Today 4\'00 pm', 'announcement', NULL, NULL, '2026-05-21 17:56:16', 0, 0, NULL, 0),
(314, 'T124', '↩ Resubmission Required', 'Your submission for \"Exam Final\" needs revision.\n\nFeedback: No Signature', 'submission', NULL, NULL, '2026-05-21 17:58:28', 0, 0, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `push_subscriptions`
--

CREATE TABLE `push_subscriptions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subscription` mediumtext NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `requirements_deadlines`
--

CREATE TABLE `requirements_deadlines` (
  `id` int(11) NOT NULL,
  `requirement_name` varchar(255) NOT NULL,
  `requirement_library_id` int(11) DEFAULT NULL,
  `deadline_date` date NOT NULL,
  `program` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `semester` enum('1st','2nd') NOT NULL,
  `deadline_group_id` int(11) DEFAULT NULL,
  `group_id` int(11) DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `status` enum('pending','in-progress','completed') DEFAULT 'pending',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `requirements_deadlines`
--

INSERT INTO `requirements_deadlines` (`id`, `requirement_name`, `requirement_library_id`, `deadline_date`, `program`, `description`, `academic_year`, `semester`, `deadline_group_id`, `group_id`, `started_at`, `completed_at`, `status`, `created_at`) VALUES
(88, 'Activity', 19, '2026-01-21', NULL, 'DUMMY', '2025-2026', '2nd', NULL, 30, NULL, NULL, 'pending', '2026-05-20 15:40:08'),
(89, 'Activity', 19, '2026-09-10', NULL, '', '2026-2027', '1st', NULL, 31, NULL, NULL, 'pending', '2026-05-20 17:01:21'),
(90, 'Exam Final', 4, '2026-08-07', NULL, '', '2026-2027', '1st', NULL, 32, NULL, NULL, 'pending', '2026-05-20 17:01:21'),
(91, 'Activity', 19, '2026-08-01', NULL, '', '2026-2027', '1st', NULL, 33, NULL, NULL, 'pending', '2026-05-20 17:38:57'),
(92, 'Exam Final', 4, '2026-08-01', NULL, '', '2026-2027', '1st', NULL, 33, NULL, NULL, 'pending', '2026-05-20 17:38:57'),
(93, 'Activity', 19, '2025-08-01', NULL, '', '2025-2026', '1st', NULL, 34, NULL, NULL, 'pending', '2026-05-21 14:04:01'),
(94, 'Exam Final', 4, '2025-08-01', NULL, '', '2025-2026', '1st', NULL, 34, NULL, NULL, 'pending', '2026-05-21 14:04:01'),
(95, 'Grade Sheet', 16, '2025-08-01', NULL, '', '2025-2026', '1st', NULL, 34, NULL, NULL, 'pending', '2026-05-21 14:04:01');

-- --------------------------------------------------------

--
-- Table structure for table `requirement_library`
--

CREATE TABLE `requirement_library` (
  `id` int(11) NOT NULL,
  `requirement_name` varchar(255) NOT NULL,
  `semester` enum('1st','2nd') DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `category` varchar(100) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `requirement_library`
--

INSERT INTO `requirement_library` (`id`, `requirement_name`, `semester`, `created_at`, `updated_at`, `category`, `weight`) VALUES
(3, 'Final Exam', NULL, '2025-12-12 13:59:58', '2026-05-18 18:39:05', 'SA4_assessment', 10.00),
(4, 'Exam Final', NULL, '2025-12-12 13:59:59', '2026-05-18 18:39:05', 'SA4_assessment', 10.00),
(8, 'Quiz', NULL, '2026-04-08 14:38:12', '2026-05-18 18:39:05', 'SA4_assessment', 10.00),
(9, 'Syllabus', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA1_instructional_materials', 10.00),
(10, 'Teaching Guide', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA1_instructional_materials', 10.00),
(11, 'Instructional Materials', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA1_instructional_materials', 10.00),
(12, 'LMS Course Activation', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA2_classroom_instruction', 10.00),
(13, 'Lesson Plan', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA3_actual_teaching', 20.00),
(14, 'Student Output Collection', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA3_actual_teaching', 20.00),
(15, 'Table of Specifications', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA4_assessment', 10.00),
(16, 'Grade Sheet', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA4_assessment', 10.00),
(17, 'Item Analysis', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA4_assessment', 10.00),
(18, 'Flag Raising Attendance', NULL, '2026-05-18 18:39:06', '2026-05-18 18:39:06', 'SA5_flag_raising', 2.00),
(19, 'Activity', NULL, '2026-05-19 00:18:47', '2026-05-19 00:18:47', 'SA1_instructional_materials', 10.00),
(20, 'Grades', NULL, '2026-05-20 09:38:47', '2026-05-20 09:38:47', 'SA4_assessment', 10.00);

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('active_semester', '{\"academic_year\":\"2026-2027\",\"semester\":\"1st\"}', '2026-05-21 17:39:47');

-- --------------------------------------------------------

--
-- Table structure for table `tasks`
--

CREATE TABLE `tasks` (
  `id` int(11) NOT NULL,
  `faculty_id` varchar(50) NOT NULL,
  `faculty_name` varchar(255) NOT NULL,
  `requirement_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `custom_message` text DEFAULT NULL,
  `priority` enum('HIGH','MODERATE','LOW') DEFAULT 'MODERATE',
  `status` enum('Pending','In Progress','Completed','Overdue') DEFAULT 'Pending',
  `due_date` date NOT NULL,
  `program` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tasks`
--

INSERT INTO `tasks` (`id`, `faculty_id`, `faculty_name`, `requirement_id`, `title`, `description`, `custom_message`, `priority`, `status`, `due_date`, `program`, `created_at`) VALUES
(63, 'T124', 'Kenjie Autajay', NULL, 'tetetreterterter', 'tretretertg', 'adssdzczx', 'HIGH', 'Completed', '2025-12-18', 'BSED', '2025-12-15 13:55:57'),
(64, 'T124', 'Kenjie Autajay', NULL, 'Kenjie', 'complete', '', 'HIGH', 'Completed', '2026-01-16', 'BSED', '2026-01-13 17:05:06'),
(65, 'TTT324', 'Almie Operiano', NULL, 'Birthday', 'ddfsd', '', 'MODERATE', 'Overdue', '2026-01-24', 'BSIT', '2026-01-14 01:31:23'),
(66, 'T124', 'Kenjie Autajay', NULL, 'Design', 'Formatting ', '', 'HIGH', 'Completed', '2026-01-23', 'BSED', '2026-01-16 04:58:32'),
(67, 'TRT367', 'Aldrex Barrientos', NULL, 'Meeting', 'Tom', '', 'MODERATE', 'Overdue', '2026-01-24', 'CTE', '2026-01-16 09:37:47'),
(68, 'TEO124', 'Ben Autajay', NULL, 'dadas', 'dasdasdsa', '', 'MODERATE', 'Overdue', '2026-03-28', 'BSCS', '2026-03-14 08:20:46');

-- --------------------------------------------------------

--
-- Table structure for table `task_submissions`
--

CREATE TABLE `task_submissions` (
  `id` int(11) NOT NULL,
  `task_id` int(11) NOT NULL,
  `faculty_id` varchar(50) NOT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `submission_date` datetime DEFAULT current_timestamp(),
  `is_final` tinyint(1) DEFAULT 0,
  `comments` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `task_submissions`
--

INSERT INTO `task_submissions` (`id`, `task_id`, `faculty_id`, `file_path`, `file_name`, `submission_date`, `is_final`, `comments`) VALUES
(8, 63, 'T124', 'uploads/tasks/T124_63_1768323773_Kenjie_narrative_report.docx', 'Kenjie_narrative_report.docx', '2026-01-14 01:02:53', 1, ''),
(9, 64, 'T124', 'uploads/tasks/T124_64_1768324053_Kenjie_narrative_report.docx', 'Kenjie_narrative_report.docx', '2026-01-14 01:07:33', 1, ''),
(10, 66, 'T124', 'uploads/tasks/T124_66_1768541294_T124_82_1768323219_Kenjie_narrative_report.docx', 'T124_82_1768323219_Kenjie_narrative_report.docx', '2026-01-16 13:28:14', 0, '');

-- --------------------------------------------------------

--
-- Table structure for table `task_views`
--

CREATE TABLE `task_views` (
  `id` int(11) NOT NULL,
  `task_id` int(11) NOT NULL,
  `faculty_id` varchar(50) NOT NULL,
  `first_viewed` datetime DEFAULT current_timestamp(),
  `last_viewed` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `firstname` varchar(50) NOT NULL,
  `lastname` varchar(50) NOT NULL,
  `faculty_id` varchar(30) DEFAULT NULL,
  `program` varchar(10) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','faculty','secretary') DEFAULT 'faculty',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `otp_code` varchar(6) DEFAULT NULL,
  `otp_expires_at` datetime DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL COMMENT 'PH mobile number for Semaphore SMS, e.g. 09171234567'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `firstname`, `lastname`, `faculty_id`, `program`, `email`, `password`, `role`, `created_at`, `otp_code`, `otp_expires_at`, `remember_token`, `phone_number`) VALUES
(20, 'Kenjie', 'Autajay', 'T123', NULL, 'jokestersshorts@gmail.com', '$2y$10$Vtp4cw8Ubcq2FVsVdXT/Furc2jFVmgpErF9zuUO5QIlOvNRyab5V6', 'admin', '2025-11-27 18:03:07', NULL, NULL, '$2y$10$DAsAkFjwQ5BTG8O70uczterDytpeykl8VT8a21zL5yP9QaaPkuaNW', NULL),
(22, 'Kenjie', 'Autajay', 'T124', 'BSED', 'kenjie030901@gmail.com', '$2y$10$M2siVgi9R4LZdl9nNRW8.OLY9afZT91aNqjptABRPmvCx7Lrbq2la', 'faculty', '2025-12-01 07:47:15', NULL, NULL, '$2y$10$VLYaoey3PAi3fOyQjkElY.ES7hiIp6RdTLgZSU1NmgYcm30oV3Fu.', '09513203517'),
(26, 'Ben', 'Autajay', 'TEO124', 'BSCS', 'kenjie030999@gmail.com', '$2y$10$GE4rG/qtm0ocq0Z932lcHuRKSlKxXXahyySGmLXZg.XqYE/ovHmva', 'secretary', '2025-12-07 21:17:22', NULL, NULL, NULL, '09763582502'),
(28, 'Almie', 'Operiano', 'TTT324', 'BSIT', 'almiegraceoperiano@gmail.com', '$2y$10$mWwy4BV3/ljl2GBVi0p4uud85L31xNgfMV3DF4vg22YQWohsQ4poq', 'faculty', '2025-12-15 14:05:12', NULL, NULL, NULL, NULL),
(29, 'Aldrex', 'Barrientos', 'TRT367', 'CTE', 'technophile32@gmail.com', '$2y$10$IlJ7uTT5XAaUmdOB3.12x.odJ7vad8Ak9W9beA2WkTjhD0f74goJq', 'faculty', '2026-01-16 09:24:14', NULL, NULL, NULL, NULL),
(31, 'Secretary', 'Office', NULL, NULL, 'secretary@notifi.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'secretary', '2026-05-18 23:52:45', NULL, NULL, NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `alarms`
--
ALTER TABLE `alarms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `deadline_groups`
--
ALTER TABLE `deadline_groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_year_semester` (`academic_year`,`semester`),
  ADD KEY `idx_deadline` (`deadline_date`);

--
-- Indexes for table `deadline_requirement_groups`
--
ALTER TABLE `deadline_requirement_groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_year_semester_deadline` (`academic_year`,`semester`,`deadline_date`);

--
-- Indexes for table `faculty_submissions`
--
ALTER TABLE `faculty_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `requirement_id` (`requirement_id`),
  ADD KEY `idx_submission_type` (`submission_type`),
  ADD KEY `idx_faculty_requirement` (`faculty_id`,`requirement_id`,`submission_type`);

--
-- Indexes for table `flag_raising_attendance`
--
ALTER TABLE `flag_raising_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_faculty_event` (`event_id`,`faculty_id`);

--
-- Indexes for table `flag_raising_events`
--
ALTER TABLE `flag_raising_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_event_date` (`event_date`);

--
-- Indexes for table `manual_ratings`
--
ALTER TABLE `manual_ratings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_rating` (`faculty_id`,`category`,`academic_year`,`semester`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `faculty_id` (`faculty_id`),
  ADD KEY `task_id` (`task_id`),
  ADD KEY `is_read` (`is_read`),
  ADD KEY `created_at` (`created_at`),
  ADD KEY `idx_faculty_unread` (`faculty_id`,`is_read`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `push_subscriptions`
--
ALTER TABLE `push_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_sub` (`user_id`);

--
-- Indexes for table `requirements_deadlines`
--
ALTER TABLE `requirements_deadlines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_semester` (`semester`),
  ADD KEY `idx_deadline_group` (`deadline_group_id`),
  ADD KEY `idx_requirement_library` (`requirement_library_id`),
  ADD KEY `idx_group` (`group_id`);

--
-- Indexes for table `requirement_library`
--
ALTER TABLE `requirement_library`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_requirement` (`requirement_name`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `tasks`
--
ALTER TABLE `tasks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_tasks_requirement` (`requirement_id`);

--
-- Indexes for table `task_submissions`
--
ALTER TABLE `task_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `task_id` (`task_id`);

--
-- Indexes for table `task_views`
--
ALTER TABLE `task_views`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_view` (`task_id`,`faculty_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `alarms`
--
ALTER TABLE `alarms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `deadline_groups`
--
ALTER TABLE `deadline_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `deadline_requirement_groups`
--
ALTER TABLE `deadline_requirement_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `faculty_submissions`
--
ALTER TABLE `faculty_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `flag_raising_attendance`
--
ALTER TABLE `flag_raising_attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=52;

--
-- AUTO_INCREMENT for table `flag_raising_events`
--
ALTER TABLE `flag_raising_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `manual_ratings`
--
ALTER TABLE `manual_ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=315;

--
-- AUTO_INCREMENT for table `push_subscriptions`
--
ALTER TABLE `push_subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `requirements_deadlines`
--
ALTER TABLE `requirements_deadlines`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=96;

--
-- AUTO_INCREMENT for table `requirement_library`
--
ALTER TABLE `requirement_library`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `tasks`
--
ALTER TABLE `tasks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=69;

--
-- AUTO_INCREMENT for table `task_submissions`
--
ALTER TABLE `task_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `task_views`
--
ALTER TABLE `task_views`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `flag_raising_attendance`
--
ALTER TABLE `flag_raising_attendance`
  ADD CONSTRAINT `fk_att_event` FOREIGN KEY (`event_id`) REFERENCES `flag_raising_events` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `requirements_deadlines`
--
ALTER TABLE `requirements_deadlines`
  ADD CONSTRAINT `fk_deadline_group` FOREIGN KEY (`deadline_group_id`) REFERENCES `deadline_groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_deadline_requirement_group` FOREIGN KEY (`group_id`) REFERENCES `deadline_requirement_groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_requirement_library` FOREIGN KEY (`requirement_library_id`) REFERENCES `requirement_library` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `tasks`
--
ALTER TABLE `tasks`
  ADD CONSTRAINT `fk_tasks_requirement` FOREIGN KEY (`requirement_id`) REFERENCES `requirements_deadlines` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `task_submissions`
--
ALTER TABLE `task_submissions`
  ADD CONSTRAINT `task_submissions_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `task_views`
--
ALTER TABLE `task_views`
  ADD CONSTRAINT `task_views_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- --------------------------------------------------------
-- Performance fix: index on users.role for frequent WHERE role = 'faculty' queries
-- --------------------------------------------------------
ALTER TABLE `users` ADD INDEX `idx_role` (`role`);

-- --------------------------------------------------------
-- Fix: faculty_submissions.faculty_id was varchar(10), truncating IDs > 10 chars.
-- Align with users.faculty_id which is varchar(30).
-- Safe to run on existing installs.
-- --------------------------------------------------------
ALTER TABLE `faculty_submissions` MODIFY `faculty_id` varchar(30) NOT NULL;
