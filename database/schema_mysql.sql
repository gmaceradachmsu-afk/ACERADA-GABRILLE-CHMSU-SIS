-- ACERADA – BSIS 4th Year Academic Management System
-- Bachelor of Science in Information Systems | Carlos Hilado Memorial State University (CHMSU)
-- Normalized Relational Database Schema (MySQL / MariaDB)
-- Strictly enforces BSIS 4th Year – Sections A, B, and C only.

CREATE DATABASE IF NOT EXISTS acerada_chmsu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE acerada_chmsu;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS monitoring_notes;
DROP TABLE IF EXISTS academic_monitoring;
DROP TABLE IF EXISTS monitoring_rules;
DROP TABLE IF EXISTS attendance_records;
DROP TABLE IF EXISTS grade_history;
DROP TABLE IF EXISTS grade_records;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS faculty_assignments;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS academic_personnel;
DROP TABLE IF EXISTS faculty;
DROP TABLE IF EXISTS sections;
DROP TABLE IF EXISTS subjects;
DROP TABLE IF EXISTS semesters;
DROP TABLE IF EXISTS academic_years;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS colleges;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(60) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(100) NOT NULL UNIQUE,
    module VARCHAR(60) NOT NULL,
    description TEXT
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    role_id INT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

-- Strictly locked to Bachelor of Science in Information Systems (BSIS) - 4th Year
CREATE TABLE courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE DEFAULT 'BSIS',
    name VARCHAR(150) NOT NULL DEFAULT 'Bachelor of Science in Information Systems',
    years_required INT NOT NULL DEFAULT 4,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_course_scope (id, code),
    CONSTRAINT chk_course_bsis_only CHECK (code = 'BSIS' AND name = 'Bachelor of Science in Information Systems' AND years_required = 4)
) ENGINE=InnoDB;

CREATE TABLE academic_years (
    id INT AUTO_INCREMENT PRIMARY KEY,
    year_label VARCHAR(30) NOT NULL UNIQUE,
    start_date DATE NULL,
    end_date DATE NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE semesters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    academic_year_id INT NOT NULL,
    name VARCHAR(50) NOT NULL,
    sort_order INT NOT NULL DEFAULT 1,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ay_sem (academic_year_id, name),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Strictly locked to BSIS 4th Year subjects
CREATE TABLE subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    course_code VARCHAR(10) NOT NULL DEFAULT 'BSIS',
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    units DECIMAL(4,2) NOT NULL DEFAULT 3.00,
    year_level INT NOT NULL DEFAULT 4,
    description TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_subject_bsis_4th CHECK (course_code = 'BSIS' AND year_level = 4),
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Strictly locked to the ONLY three authorized sections: A, B, and C
CREATE TABLE sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    course_code VARCHAR(10) NOT NULL DEFAULT 'BSIS',
    year_level INT NOT NULL DEFAULT 4,
    section_code CHAR(1) NOT NULL UNIQUE,
    name VARCHAR(80) NOT NULL UNIQUE,
    max_capacity INT NOT NULL DEFAULT 45,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_section_scope (id, course_id, year_level, section_code),
    CONSTRAINT chk_section_authorized CHECK (
        course_code = 'BSIS'
        AND year_level = 4
        AND section_code IN ('A', 'B', 'C')
        AND (
            (section_code = 'A' AND name = 'BSIS 4th Year – Section A') OR
            (section_code = 'B' AND name = 'BSIS 4th Year – Section B') OR
            (section_code = 'C' AND name = 'BSIS 4th Year – Section C')
        )
    ),
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE faculty (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL UNIQUE,
    employee_no VARCHAR(40) NOT NULL UNIQUE,
    first_name VARCHAR(80) NOT NULL,
    middle_name VARCHAR(80),
    last_name VARCHAR(80) NOT NULL,
    program_code VARCHAR(10) NOT NULL DEFAULT 'BSIS',
    specialization VARCHAR(150),
    email VARCHAR(150) NOT NULL,
    contact_number VARCHAR(30),
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_faculty_bsis CHECK (program_code = 'BSIS'),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE academic_personnel (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL UNIQUE,
    employee_no VARCHAR(40) NOT NULL UNIQUE,
    first_name VARCHAR(80) NOT NULL,
    middle_name VARCHAR(80),
    last_name VARCHAR(80) NOT NULL,
    office VARCHAR(120) NOT NULL,
    position_title VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    contact_number VARCHAR(30),
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Strictly enforces Course = BSIS, Year Level = 4, Section = A, B, or C
CREATE TABLE students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_no VARCHAR(40) NOT NULL UNIQUE,
    first_name VARCHAR(80) NOT NULL,
    middle_name VARCHAR(80),
    last_name VARCHAR(80) NOT NULL,
    suffix VARCHAR(20),
    sex ENUM('Male', 'Female', 'Other') NOT NULL,
    date_of_birth DATE NOT NULL,
    email VARCHAR(150) NOT NULL,
    contact_number VARCHAR(30),
    address TEXT,
    course_id INT NOT NULL,
    course_code VARCHAR(10) NOT NULL DEFAULT 'BSIS',
    year_level INT NOT NULL DEFAULT 4,
    section_id INT NOT NULL,
    section_code CHAR(1) NOT NULL,
    academic_status ENUM('Regular', 'Irregular', 'Probation', 'Graduated') NOT NULL DEFAULT 'Regular',
    enrollment_status ENUM('Enrolled', 'Inactive', 'Leave of Absence', 'Archived') NOT NULL DEFAULT 'Enrolled',
    admission_academic_year_id INT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_section (id, section_id),
    CONSTRAINT chk_student_course_bsis CHECK (course_code = 'BSIS'),
    CONSTRAINT chk_student_year_4 CHECK (year_level = 4),
    CONSTRAINT chk_student_section_abc CHECK (section_code IN ('A', 'B', 'C')),
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT,
    FOREIGN KEY (section_id, course_id, year_level, section_code) REFERENCES sections(id, course_id, year_level, section_code) ON DELETE RESTRICT,
    FOREIGN KEY (admission_academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE faculty_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    faculty_id INT NOT NULL,
    subject_id INT NOT NULL,
    section_id INT NOT NULL,
    academic_year_id INT NOT NULL,
    semester_id INT NOT NULL,
    schedule VARCHAR(100),
    room VARCHAR(60),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assign (subject_id, section_id, academic_year_id, semester_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    section_id INT NOT NULL,
    faculty_id INT NULL,
    academic_year_id INT NOT NULL,
    semester_id INT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Enrolled',
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enroll (student_id, subject_id, academic_year_id, semester_id),
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE grade_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    enrollment_id INT NOT NULL UNIQUE,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    section_id INT NOT NULL,
    faculty_id INT NULL,
    academic_year_id INT NOT NULL,
    semester_id INT NOT NULL,
    units DECIMAL(4,2) NOT NULL,
    final_grade DECIMAL(5,2) NOT NULL,
    remarks VARCHAR(30) NOT NULL,
    date_recorded TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    recorded_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_grade_range CHECK (final_grade >= 0 AND final_grade <= 100),
    FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE grade_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grade_record_id INT NOT NULL,
    old_grade DECIMAL(5,2) NULL,
    new_grade DECIMAL(5,2) NOT NULL,
    old_remarks VARCHAR(30),
    new_remarks VARCHAR(30) NOT NULL,
    reason TEXT,
    changed_by INT NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (grade_record_id) REFERENCES grade_records(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE attendance_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    section_id INT NOT NULL,
    faculty_id INT NULL,
    academic_year_id INT NOT NULL,
    semester_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('Present', 'Absent', 'Excused') NOT NULL,
    remarks TEXT,
    recorded_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_att (student_id, subject_id, attendance_date),
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE monitoring_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_key VARCHAR(60) NOT NULL UNIQUE,
    rule_name VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    threshold_value DECIMAL(6,2) NOT NULL,
    severity ENUM('Needs Attention', 'High Academic Concern') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE academic_monitoring (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL UNIQUE,
    classification ENUM('Normal Monitoring', 'Needs Attention', 'High Academic Concern') NOT NULL,
    triggered_conditions TEXT,
    case_status ENUM('Open', 'Under Review', 'Resolved') NOT NULL DEFAULT 'Open',
    last_evaluated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_by INT NULL,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE monitoring_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    monitoring_id INT NOT NULL,
    student_id INT NOT NULL,
    author_id INT NULL,
    note TEXT NOT NULL,
    action_taken TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (monitoring_id) REFERENCES academic_monitoring(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE system_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    target_role_slug VARCHAR(60) NULL,
    target_user_id INT NULL,
    title VARCHAR(180) NOT NULL,
    message TEXT NOT NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'info',
    link_url VARCHAR(255),
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    username VARCHAR(80),
    action VARCHAR(80) NOT NULL,
    module VARCHAR(80) NOT NULL,
    record_id VARCHAR(60),
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_students_section ON students(section_id, section_code, is_archived);
CREATE INDEX idx_grades_student_sem ON grade_records(student_id, academic_year_id, semester_id);
CREATE INDEX idx_grades_section_sem ON grade_records(section_id, academic_year_id, semester_id);
CREATE INDEX idx_attendance_student_sem ON attendance_records(student_id, academic_year_id, semester_id);
CREATE INDEX idx_attendance_section_date ON attendance_records(section_id, attendance_date);
