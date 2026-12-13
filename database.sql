-- Layer: Database.
CREATE DATABASE IF NOT EXISTS student_assistant_dtr
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_assistant_dtr;

CREATE TABLE IF NOT EXISTS users (
  user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'admin',
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_assistants (
  sa_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  student_no VARCHAR(20) NOT NULL,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  course VARCHAR(50) NOT NULL,
  year_level TINYINT UNSIGNED NOT NULL,
  contact_no VARCHAR(20) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'Active',
  PRIMARY KEY (sa_id),
  UNIQUE KEY uq_assistant_student_no (student_no),
  UNIQUE KEY uq_assistant_user (user_id),
  CONSTRAINT fk_assistant_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_assistant_year CHECK (year_level BETWEEN 1 AND 8),
  CONSTRAINT chk_assistant_status CHECK (status IN ('Active', 'Inactive'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS schedules (
  schedule_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sa_id INT UNSIGNED NOT NULL,
  day_of_week VARCHAR(3) NOT NULL,
  time_in TIME NOT NULL,
  time_out TIME NOT NULL,
  PRIMARY KEY (schedule_id),
  KEY ix_schedule_assistant_day (sa_id, day_of_week),
  CONSTRAINT fk_schedule_assistant FOREIGN KEY (sa_id)
    REFERENCES student_assistants (sa_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_schedule_day CHECK (day_of_week IN ('Mon','Tue','Wed','Thu','Fri','Sat','Sun')),
  CONSTRAINT chk_schedule_time CHECK (time_out > time_in)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  attendance_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sa_id INT UNSIGNED NOT NULL,
  schedule_id INT UNSIGNED NULL,
  attendance_date DATE NOT NULL,
  time_in TIME NULL,
  time_out TIME NULL,
  minutes_late INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL,
  PRIMARY KEY (attendance_id),
  UNIQUE KEY uq_attendance_assistant_day (sa_id, attendance_date),
  KEY ix_attendance_date_status (attendance_date, status),
  CONSTRAINT fk_attendance_assistant FOREIGN KEY (sa_id)
    REFERENCES student_assistants (sa_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_schedule FOREIGN KEY (schedule_id)
    REFERENCES schedules (schedule_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_attendance_status CHECK (status IN ('Present', 'Late', 'Absent')),
  CONSTRAINT chk_attendance_minutes CHECK (status = 'Late' OR minutes_late = 0),
  CONSTRAINT chk_attendance_time CHECK (time_in IS NULL OR time_out IS NULL OR time_out >= time_in)
) ENGINE=InnoDB;

