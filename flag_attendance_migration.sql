-- ============================================================
-- Flag Raising Attendance System
-- Run this SQL migration on your database before deploying
-- the flag_attendance.php page.
-- ============================================================

-- Table: flag_raising_events
-- Each row = one flag raising event (a specific Monday/date)
CREATE TABLE IF NOT EXISTS `flag_raising_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_date` date NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st','2nd') NOT NULL DEFAULT '1st',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_event_date` (`event_date`),
  KEY `idx_academic_year` (`academic_year`),
  KEY `idx_semester` (`semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: flag_raising_attendance
-- Each row = one faculty's attendance for one event
CREATE TABLE IF NOT EXISTS `flag_raising_attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `faculty_id` varchar(30) NOT NULL,
  `faculty_name` varchar(255) NOT NULL,
  `status` enum('present','absent','excused') NOT NULL DEFAULT 'absent',
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_faculty_event` (`event_id`,`faculty_id`),
  KEY `idx_event_id` (`event_id`),
  KEY `idx_faculty_id` (`faculty_id`),
  CONSTRAINT `fk_attendance_event` FOREIGN KEY (`event_id`) REFERENCES `flag_raising_events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
