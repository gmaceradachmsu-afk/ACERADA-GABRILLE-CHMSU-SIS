-- ACERADA – BSIS 4th Year Academic Management System
-- Bachelor of Science in Information Systems | Carlos Hilado Memorial State University (CHMSU)
-- Normalized Relational Database Schema (SQLite)
-- Strictly enforces BSIS 4th Year – Sections A, B, and C only.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    slug TEXT NOT NULL UNIQUE,
    description TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    slug TEXT NOT NULL UNIQUE,
    module TEXT NOT NULL,
    description TEXT
);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INTEGER NOT NULL,
    permission_id INTEGER NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    full_name TEXT NOT NULL,
    role_id INTEGER NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id)
);

-- Strictly locked to Bachelor of Science in Information Systems (BSIS) - 4th Year
CREATE TABLE IF NOT EXISTS courses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE DEFAULT 'BSIS' CHECK (code = 'BSIS'),
    name TEXT NOT NULL DEFAULT 'Bachelor of Science in Information Systems' CHECK (name = 'Bachelor of Science in Information Systems'),
    years_required INTEGER NOT NULL DEFAULT 4 CHECK (years_required = 4),
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(id, code)
);

CREATE TABLE IF NOT EXISTS academic_years (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    year_label TEXT NOT NULL UNIQUE,
    start_date TEXT,
    end_date TEXT,
    is_current INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS semesters (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    academic_year_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 1,
    is_current INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(academic_year_id, name),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE
);

-- Strictly locked to BSIS 4th Year subjects
CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL,
    course_code TEXT NOT NULL DEFAULT 'BSIS' CHECK (course_code = 'BSIS'),
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    units REAL NOT NULL DEFAULT 3.0,
    year_level INTEGER NOT NULL DEFAULT 4 CHECK (year_level = 4),
    description TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT
);

-- Strictly locked to the ONLY three authorized sections: A, B, and C
CREATE TABLE IF NOT EXISTS sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL,
    course_code TEXT NOT NULL DEFAULT 'BSIS' CHECK (course_code = 'BSIS'),
    year_level INTEGER NOT NULL DEFAULT 4 CHECK (year_level = 4),
    section_code TEXT NOT NULL UNIQUE CHECK (section_code IN ('A', 'B', 'C')),
    name TEXT NOT NULL UNIQUE CHECK (
        (section_code = 'A' AND name = 'BSIS 4th Year – Section A') OR
        (section_code = 'B' AND name = 'BSIS 4th Year – Section B') OR
        (section_code = 'C' AND name = 'BSIS 4th Year – Section C')
    ),
    max_capacity INTEGER NOT NULL DEFAULT 45,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(id, course_id, year_level, section_code),
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS faculty (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER UNIQUE,
    employee_no TEXT NOT NULL UNIQUE,
    first_name TEXT NOT NULL,
    middle_name TEXT,
    last_name TEXT NOT NULL,
    program_code TEXT NOT NULL DEFAULT 'BSIS' CHECK (program_code = 'BSIS'),
    specialization TEXT,
    email TEXT NOT NULL,
    contact_number TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS academic_personnel (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER UNIQUE,
    employee_no TEXT NOT NULL UNIQUE,
    first_name TEXT NOT NULL,
    middle_name TEXT,
    last_name TEXT NOT NULL,
    office TEXT NOT NULL,
    position_title TEXT NOT NULL,
    email TEXT NOT NULL,
    contact_number TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Strictly enforces Course = BSIS, Year Level = 4, Section = A, B, or C
CREATE TABLE IF NOT EXISTS students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_no TEXT NOT NULL UNIQUE,
    first_name TEXT NOT NULL,
    middle_name TEXT,
    last_name TEXT NOT NULL,
    suffix TEXT,
    sex TEXT NOT NULL CHECK(sex IN ('Male', 'Female', 'Other')),
    date_of_birth TEXT NOT NULL,
    email TEXT NOT NULL,
    contact_number TEXT,
    address TEXT,
    course_id INTEGER NOT NULL,
    course_code TEXT NOT NULL DEFAULT 'BSIS' CHECK(course_code = 'BSIS'),
    year_level INTEGER NOT NULL DEFAULT 4 CHECK(year_level = 4),
    section_id INTEGER NOT NULL,
    section_code TEXT NOT NULL CHECK(section_code IN ('A', 'B', 'C')),
    academic_status TEXT NOT NULL DEFAULT 'Regular' CHECK(academic_status IN ('Regular', 'Irregular', 'Probation', 'Graduated')),
    enrollment_status TEXT NOT NULL DEFAULT 'Enrolled' CHECK(enrollment_status IN ('Enrolled', 'Inactive', 'Leave of Absence', 'Archived')),
    admission_academic_year_id INTEGER,
    is_archived INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(id, section_id),
    FOREIGN KEY (course_id, course_code) REFERENCES courses(id, code) ON DELETE RESTRICT,
    FOREIGN KEY (section_id, course_id, year_level, section_code) REFERENCES sections(id, course_id, year_level, section_code) ON DELETE RESTRICT,
    FOREIGN KEY (admission_academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS faculty_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    faculty_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    section_id INTEGER NOT NULL,
    academic_year_id INTEGER NOT NULL,
    semester_id INTEGER NOT NULL,
    schedule TEXT,
    room TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(subject_id, section_id, academic_year_id, semester_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    section_id INTEGER NOT NULL,
    faculty_id INTEGER,
    academic_year_id INTEGER NOT NULL,
    semester_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'Enrolled',
    enrolled_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, subject_id, academic_year_id, semester_id),
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS grade_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    enrollment_id INTEGER NOT NULL UNIQUE,
    student_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    section_id INTEGER NOT NULL,
    faculty_id INTEGER,
    academic_year_id INTEGER NOT NULL,
    semester_id INTEGER NOT NULL,
    units REAL NOT NULL,
    final_grade REAL NOT NULL CHECK(final_grade >= 0 AND final_grade <= 100),
    remarks TEXT NOT NULL,
    date_recorded TEXT DEFAULT CURRENT_TIMESTAMP,
    recorded_by INTEGER,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS grade_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    grade_record_id INTEGER NOT NULL,
    old_grade REAL,
    new_grade REAL NOT NULL,
    old_remarks TEXT,
    new_remarks TEXT NOT NULL,
    reason TEXT,
    changed_by INTEGER,
    changed_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (grade_record_id) REFERENCES grade_records(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS attendance_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    section_id INTEGER NOT NULL,
    faculty_id INTEGER,
    academic_year_id INTEGER NOT NULL,
    semester_id INTEGER NOT NULL,
    attendance_date TEXT NOT NULL,
    status TEXT NOT NULL CHECK(status IN ('Present', 'Absent', 'Excused')),
    remarks TEXT,
    recorded_by INTEGER,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, subject_id, attendance_date),
    FOREIGN KEY (student_id, section_id) REFERENCES students(id, section_id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS monitoring_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rule_key TEXT NOT NULL UNIQUE,
    rule_name TEXT NOT NULL,
    description TEXT NOT NULL,
    threshold_value REAL NOT NULL,
    severity TEXT NOT NULL CHECK(severity IN ('Needs Attention', 'High Academic Concern')),
    is_active INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS academic_monitoring (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL UNIQUE,
    classification TEXT NOT NULL CHECK(classification IN ('Normal Monitoring', 'Needs Attention', 'High Academic Concern')),
    triggered_conditions TEXT,
    case_status TEXT NOT NULL DEFAULT 'Open' CHECK(case_status IN ('Open', 'Under Review', 'Resolved')),
    last_evaluated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_by INTEGER,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS monitoring_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    monitoring_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    author_id INTEGER,
    note TEXT NOT NULL,
    action_taken TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (monitoring_id) REFERENCES academic_monitoring(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NOT NULL,
    description TEXT,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    target_role_slug TEXT,
    target_user_id INTEGER,
    title TEXT NOT NULL,
    message TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'info',
    link_url TEXT,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    username TEXT,
    action TEXT NOT NULL,
    module TEXT NOT NULL,
    record_id TEXT,
    details TEXT,
    ip_address TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_students_section ON students(section_id, section_code, is_archived);
CREATE INDEX IF NOT EXISTS idx_grades_student_sem ON grade_records(student_id, academic_year_id, semester_id);
CREATE INDEX IF NOT EXISTS idx_grades_section_sem ON grade_records(section_id, academic_year_id, semester_id);
CREATE INDEX IF NOT EXISTS idx_attendance_student_sem ON attendance_records(student_id, academic_year_id, semester_id);
CREATE INDEX IF NOT EXISTS idx_attendance_section_date ON attendance_records(section_id, attendance_date);
