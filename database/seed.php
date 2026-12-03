<?php
/**
 * ACERADA – BSIS 4th Year Academic Management System
 * Bachelor of Science in Information Systems | Carlos Hilado Memorial State University (CHMSU)
 * Exclusive Sample Data Seeder for BSIS 4th Year – Sections A, B, and C ONLY.
 */

function seed_acerada_database(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        // 1. Roles
        $roles = [
            ['Super Administrator', 'super_admin', 'Full system access, user management, configuration, logs, and database backups.'],
            ['University Administrator', 'university_admin', 'BSIS 4th Year dashboards, student management, historical analytics, monitoring, and reports.'],
            ['Faculty Member', 'faculty', 'Assigned BSIS 4th Year classes, grade encoding, attendance recording, class monitoring, and class reports.'],
            ['Academic Personnel', 'academic_personnel', 'BSIS 4th Year academic structure management, student records viewing, historical summaries, and reports.'],
        ];
        $stmtRole = $pdo->prepare('INSERT INTO roles (name, slug, description) VALUES (?, ?, ?)');
        foreach ($roles as $r) {
            $stmtRole->execute($r);
        }

        $roleIds = [];
        foreach ($pdo->query('SELECT id, slug FROM roles')->fetchAll() as $row) {
            $roleIds[$row['slug']] = (int)$row['id'];
        }

        // 2. Permissions
        $permissions = [
            ['View Dashboard', 'dashboard.view', 'Dashboard', 'Access BSIS 4th Year dashboard'],
            ['Manage Students', 'students.manage', 'Students', 'Create, edit, and archive BSIS 4th Year students'],
            ['View Students', 'students.view', 'Students', 'View BSIS 4th Year student profiles and listings'],
            ['Manage Academics', 'academics.manage', 'Academics', 'Manage AY, semesters, BSIS 4th Year subjects, sections, assignments, and enrollments'],
            ['View Academics', 'academics.view', 'Academics', 'View BSIS 4th Year academic structure'],
            ['Manage Grades', 'grades.manage', 'Grades', 'Encode and edit authorized BSIS 4th Year grade records'],
            ['View Grades', 'grades.view', 'Grades', 'View grade records and history'],
            ['Manage Attendance', 'attendance.manage', 'Attendance', 'Record and edit BSIS 4th Year attendance'],
            ['View Attendance', 'attendance.view', 'Attendance', 'View attendance records'],
            ['View Analytics', 'analytics.view', 'Analytics', 'Access BSIS 4th Year historical data analytics'],
            ['Manage Monitoring', 'monitoring.manage', 'Monitoring', 'Update monitoring cases, add notes, resolve'],
            ['View Monitoring', 'monitoring.view', 'Monitoring', 'View rule-based academic monitoring'],
            ['Generate Reports', 'reports.view', 'Reports', 'Generate and export BSIS 4th Year reports'],
            ['Manage Users', 'users.manage', 'Administration', 'Create, edit, deactivate users and assign roles'],
            ['Manage Settings', 'settings.manage', 'Administration', 'Configure grading/attendance/monitoring rules and backups'],
            ['View Audit Logs', 'audit.view', 'Administration', 'View system activity and audit logs'],
        ];
        $stmtPerm = $pdo->prepare('INSERT INTO permissions (name, slug, module, description) VALUES (?, ?, ?, ?)');
        foreach ($permissions as $p) {
            $stmtPerm->execute($p);
        }

        $permIds = [];
        foreach ($pdo->query('SELECT id, slug FROM permissions')->fetchAll() as $row) {
            $permIds[$row['slug']] = (int)$row['id'];
        }

        $rolePermMap = [
            'super_admin' => array_keys($permIds),
            'university_admin' => [
                'dashboard.view', 'students.manage', 'students.view', 'academics.view',
                'grades.view', 'attendance.view', 'analytics.view', 'monitoring.manage',
                'monitoring.view', 'reports.view'
            ],
            'faculty' => [
                'dashboard.view', 'students.view', 'grades.manage', 'grades.view',
                'attendance.manage', 'attendance.view', 'monitoring.manage', 'monitoring.view', 'reports.view'
            ],
            'academic_personnel' => [
                'dashboard.view', 'students.view', 'academics.manage', 'academics.view',
                'grades.view', 'attendance.view', 'analytics.view', 'reports.view'
            ],
        ];
        $stmtRP = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
        foreach ($rolePermMap as $slug => $pSlugs) {
            foreach ($pSlugs as $pSlug) {
                $stmtRP->execute([$roleIds[$slug], $permIds[$pSlug]]);
            }
        }

        // 3. Users
        $users = [
            ['superadmin', 'superadmin@chmsu.edu.ph', password_hash('Admin@123', PASSWORD_DEFAULT), 'Dr. Alejandro Mendoza', $roleIds['super_admin']],
            ['univadmin', 'univadmin@chmsu.edu.ph', password_hash('Univ@123', PASSWORD_DEFAULT), 'Dr. Ma. Elena Villanueva', $roleIds['university_admin']],
            ['faculty1', 'j.delacruz@chmsu.edu.ph', password_hash('Faculty@123', PASSWORD_DEFAULT), 'Prof. Juan Dela Cruz', $roleIds['faculty']],
            ['faculty2', 'm.santos@chmsu.edu.ph', password_hash('Faculty@123', PASSWORD_DEFAULT), 'Prof. Maricel Santos', $roleIds['faculty']],
            ['acadstaff', 'registrar@chmsu.edu.ph', password_hash('Acad@123', PASSWORD_DEFAULT), 'Engr. Roberto Bautista', $roleIds['academic_personnel']],
        ];
        $stmtUser = $pdo->prepare('INSERT INTO users (username, email, password_hash, full_name, role_id) VALUES (?, ?, ?, ?, ?)');
        foreach ($users as $u) {
            $stmtUser->execute($u);
        }

        $userIds = [];
        foreach ($pdo->query('SELECT id, username FROM users')->fetchAll() as $row) {
            $userIds[$row['username']] = (int)$row['id'];
        }

        // 4. Exclusive Program: Bachelor of Science in Information Systems (BSIS)
        $pdo->prepare('INSERT INTO courses (code, name, years_required) VALUES (?, ?, ?)')
            ->execute(['BSIS', 'Bachelor of Science in Information Systems', 4]);
        $bsisId = (int)$pdo->lastInsertId();

        // 5. Academic Years & Semesters
        $ays = [
            ['2023-2024', '2023-08-14', '2024-05-30', 0],
            ['2024-2025', '2024-08-12', '2025-05-28', 0],
            ['2025-2026', '2025-08-11', '2026-05-29', 1],
        ];
        $stmtAY = $pdo->prepare('INSERT INTO academic_years (year_label, start_date, end_date, is_current) VALUES (?, ?, ?, ?)');
        foreach ($ays as $ay) {
            $stmtAY->execute($ay);
        }

        $ayIds = [];
        foreach ($pdo->query('SELECT id, year_label FROM academic_years')->fetchAll() as $r) {
            $ayIds[$r['year_label']] = (int)$r['id'];
        }

        $stmtSem = $pdo->prepare('INSERT INTO semesters (academic_year_id, name, sort_order, is_current) VALUES (?, ?, ?, ?)');
        $semList = [];
        foreach (['2023-2024', '2024-2025', '2025-2026'] as $ayLabel) {
            $stmtSem->execute([$ayIds[$ayLabel], '1st Semester', 1, 0]);
            $isCurr = ($ayLabel === '2025-2026') ? 1 : 0;
            $stmtSem->execute([$ayIds[$ayLabel], '2nd Semester', 2, $isCurr]);
        }
        foreach ($pdo->query('SELECT s.id, ay.year_label, s.name, s.academic_year_id FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label, s.sort_order')->fetchAll() as $r) {
            $semList[$r['year_label'] . '|' . $r['name']] = ['id' => (int)$r['id'], 'ay_id' => (int)$r['academic_year_id']];
        }

        // 6. Exclusive Three Authorized Sections: BSIS 4th Year – Sections A, B, and C
        $sectionsData = [
            [$bsisId, 'BSIS', 4, 'A', 'BSIS 4th Year – Section A', 45],
            [$bsisId, 'BSIS', 4, 'B', 'BSIS 4th Year – Section B', 45],
            [$bsisId, 'BSIS', 4, 'C', 'BSIS 4th Year – Section C', 45],
        ];
        $stmtSec = $pdo->prepare('INSERT INTO sections (course_id, course_code, year_level, section_code, name, max_capacity) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($sectionsData as $sc) {
            $stmtSec->execute($sc);
        }

        $secIds = [];
        foreach ($pdo->query('SELECT id, section_code, name FROM sections')->fetchAll() as $r) {
            $secIds[$r['section_code']] = (int)$r['id'];
        }

        // 7. BSIS 4th Year Subjects ONLY
        $subjects = [
            [$bsisId, 'BSIS', 'IS401', 'Capstone Project 1', 3.0, 4, 'Information Systems Capstone Proposal and Prototype Development'],
            [$bsisId, 'BSIS', 'IS402', 'Capstone Project 2', 3.0, 4, 'Information Systems Capstone Implementation, Deployment, and Defense'],
            [$bsisId, 'BSIS', 'IS403', 'IS Strategy, Management, and Acquisition', 3.0, 4, 'Strategic alignment, governance, procurement, and IS lifecycle management'],
            [$bsisId, 'BSIS', 'IS404', 'Enterprise Architecture', 3.0, 4, 'Business, data, application, and technology architecture frameworks'],
            [$bsisId, 'BSIS', 'IS405', 'IS Project Management', 3.0, 4, 'Planning, scheduling, risk management, and quality control for IS projects'],
            [$bsisId, 'BSIS', 'IS406', 'Business Intelligence and Analytics', 3.0, 4, 'Data warehousing, historical analytics, KPI reporting, and decision support'],
            [$bsisId, 'BSIS', 'IS407', 'Information Security and Assurance', 3.0, 4, 'Organizational security policies, risk auditing, and data privacy compliance'],
            [$bsisId, 'BSIS', 'IS408', 'IS Practicum / Internship', 6.0, 4, 'Supervised industry immersion in Information Systems'],
        ];
        $stmtSubj = $pdo->prepare('INSERT INTO subjects (course_id, course_code, code, name, units, year_level, description) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($subjects as $sb) {
            $stmtSubj->execute($sb);
        }

        $subjIds = [];
        foreach ($pdo->query('SELECT id, code, units FROM subjects')->fetchAll() as $r) {
            $subjIds[$r['code']] = ['id' => (int)$r['id'], 'units' => (float)$r['units']];
        }

        // 8. BSIS Faculty & Academic Personnel
        $stmtFac = $pdo->prepare('INSERT INTO faculty (user_id, employee_no, first_name, middle_name, last_name, program_code, specialization, email, contact_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmtFac->execute([$userIds['faculty1'], 'FAC-2019-001', 'Juan', 'Reyes', 'Dela Cruz', 'BSIS', 'IS Strategy, Capstone & Project Management', 'j.delacruz@chmsu.edu.ph', '09171234501']);
        $stmtFac->execute([$userIds['faculty2'], 'FAC-2020-014', 'Maricel', 'Lopez', 'Santos', 'BSIS', 'Enterprise Architecture & Business Analytics', 'm.santos@chmsu.edu.ph', '09171234502']);
        $stmtFac->execute([null, 'FAC-2021-009', 'Carlo', 'Villareal', 'Tolentino', 'BSIS', 'Information Security & Industry Practicum', 'c.tolentino@chmsu.edu.ph', '09171234503']);

        $facIds = [];
        foreach ($pdo->query('SELECT id, employee_no FROM faculty')->fetchAll() as $r) {
            $facIds[$r['employee_no']] = (int)$r['id'];
        }

        $stmtAP = $pdo->prepare('INSERT INTO academic_personnel (user_id, employee_no, first_name, middle_name, last_name, office, position_title, email, contact_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmtAP->execute([$userIds['acadstaff'], 'AP-2017-003', 'Roberto', 'Cruz', 'Bautista', 'Office of the University Registrar', 'BSIS Records & Enrollment Officer', 'registrar@chmsu.edu.ph', '09181234501']);
        $stmtAP->execute([null, 'AP-2022-011', 'Angelica', 'Mendoza', 'Flores', 'BSIS Program Office', 'Academic Records Specialist', 'a.flores@chmsu.edu.ph', '09181234502']);

        // Faculty Assignments (Current Semester: AY 2025-2026 2nd Semester across Sections A, B, and C)
        $currSem = $semList['2025-2026|2nd Semester'];
        $stmtAssign = $pdo->prepare('INSERT INTO faculty_assignments (faculty_id, subject_id, section_id, academic_year_id, semester_id, schedule, room) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $assignments = [
            // Section A
            [$facIds['FAC-2019-001'], $subjIds['IS402']['id'], $secIds['A'], $currSem['ay_id'], $currSem['id'], 'MWF 08:00-09:00', 'IS-Lab 1'],
            [$facIds['FAC-2019-001'], $subjIds['IS403']['id'], $secIds['A'], $currSem['ay_id'], $currSem['id'], 'TTH 09:00-10:30', 'IS-301'],
            [$facIds['FAC-2020-014'], $subjIds['IS406']['id'], $secIds['A'], $currSem['ay_id'], $currSem['id'], 'MWF 10:00-11:00', 'IS-Lab 2'],
            // Section B
            [$facIds['FAC-2019-001'], $subjIds['IS402']['id'], $secIds['B'], $currSem['ay_id'], $currSem['id'], 'MWF 09:00-10:00', 'IS-Lab 1'],
            [$facIds['FAC-2020-014'], $subjIds['IS403']['id'], $secIds['B'], $currSem['ay_id'], $currSem['id'], 'TTH 10:30-12:00', 'IS-302'],
            [$facIds['FAC-2021-009'], $subjIds['IS407']['id'], $secIds['B'], $currSem['ay_id'], $currSem['id'], 'MWF 13:00-14:00', 'IS-303'],
            // Section C
            [$facIds['FAC-2020-014'], $subjIds['IS402']['id'], $secIds['C'], $currSem['ay_id'], $currSem['id'], 'TTH 13:00-14:30', 'IS-Lab 2'],
            [$facIds['FAC-2019-001'], $subjIds['IS403']['id'], $secIds['C'], $currSem['ay_id'], $currSem['id'], 'MWF 14:00-15:00', 'IS-301'],
            [$facIds['FAC-2021-009'], $subjIds['IS408']['id'], $secIds['C'], $currSem['ay_id'], $currSem['id'], 'SAT 08:00-12:00', 'Industry Partner'],
        ];
        foreach ($assignments as $a) {
            $stmtAssign->execute($a);
        }

        // 9. Students: 24 Exclusive BSIS 4th Year Students across Sections A (9), B (8), and C (7)
        $studentsData = [
            // BSIS 4th Year – Section A (9 students)
            ['2022-0101', 'Gabriel', 'Cruz', 'Manacquiz', null, 'Male', '2004-05-12', 'g.manacquiz@student.chmsu.edu.ph', '09170001001', 'Talisay City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0102', 'Sofia', 'Reyes', 'Villanueva', null, 'Female', '2004-08-21', 's.villanueva@student.chmsu.edu.ph', '09170001002', 'Bacolod City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0103', 'Miguel', 'Santos', 'Alvarez', 'Jr.', 'Male', '2004-02-14', 'm.alvarez@student.chmsu.edu.ph', '09170001003', 'Silay City, Negros Occidental', 'A', 'Probation', 'Enrolled', '2023-2024'],
            ['2022-0104', 'Bianca', 'Lopez', 'Fernandez', null, 'Female', '2004-11-03', 'b.fernandez@student.chmsu.edu.ph', '09170001004', 'Bago City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0105', 'Rafael', 'Torres', 'Mendoza', null, 'Male', '2003-12-19', 'r.mendoza@student.chmsu.edu.ph', '09170001005', 'Victorias City, Negros Occidental', 'A', 'Irregular', 'Enrolled', '2023-2024'],
            ['2022-0106', 'Camille', 'Diaz', 'Navarro', null, 'Female', '2004-04-28', 'c.navarro@student.chmsu.edu.ph', '09170001006', 'Talisay City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0107', 'Adrian', 'Delos Reyes', 'Pascual', null, 'Male', '2004-04-19', 'a.pascual@student.chmsu.edu.ph', '09170001007', 'Bacolod City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0108', 'Patricia', 'Bautista', 'Castro', null, 'Female', '2004-06-15', 'p.castro@student.chmsu.edu.ph', '09170001008', 'Talisay City, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0109', 'Joshua', 'Aquino', 'Ramos', null, 'Male', '2004-03-10', 'j.ramos@student.chmsu.edu.ph', '09170001009', 'Murcia, Negros Occidental', 'A', 'Regular', 'Enrolled', '2023-2024'],

            // BSIS 4th Year – Section B (8 students)
            ['2022-0201', 'Christian', 'Ocampo', 'Perez', null, 'Male', '2004-07-04', 'c.perez@student.chmsu.edu.ph', '09170002001', 'Silay City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0202', 'Denise', 'Flores', 'Mercado', null, 'Female', '2004-10-17', 'd.mercado@student.chmsu.edu.ph', '09170002002', 'Bacolod City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0203', 'Marco', 'Rivera', 'Salazar', null, 'Male', '2004-01-30', 'm.salazar@student.chmsu.edu.ph', '09170002003', 'Talisay City, Negros Occidental', 'B', 'Probation', 'Enrolled', '2023-2024'],
            ['2022-0204', 'Hannah', 'Gonzales', 'Chua', null, 'Female', '2004-05-25', 'h.chua@student.chmsu.edu.ph', '09170002004', 'Bacolod City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0205', 'Kenneth', 'Garcia', 'Lim', null, 'Male', '2004-01-22', 'k.lim@student.chmsu.edu.ph', '09170002005', 'Bago City, Negros Occidental', 'B', 'Irregular', 'Enrolled', '2023-2024'],
            ['2022-0206', 'Alyssa', 'Morales', 'Tan', null, 'Female', '2004-09-08', 'a.tan@student.chmsu.edu.ph', '09170002006', 'Bacolod City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0207', 'Daniel', 'Rojas', 'Vargas', null, 'Male', '2004-02-11', 'd.vargas@student.chmsu.edu.ph', '09170002007', 'La Carlota City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0208', 'Nicole', 'Padilla', 'Sy', null, 'Female', '2004-12-01', 'n.sy@student.chmsu.edu.ph', '09170002008', 'Talisay City, Negros Occidental', 'B', 'Regular', 'Enrolled', '2023-2024'],

            // BSIS 4th Year – Section C (7 students)
            ['2022-0301', 'Katrina', 'Magsaysay', 'Uy', null, 'Female', '2004-03-14', 'k.uy@student.chmsu.edu.ph', '09170003001', 'Bacolod City, Negros Occidental', 'C', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0302', 'Jomar', 'Santiago', 'Abad', null, 'Male', '2004-07-23', 'j.abad@student.chmsu.edu.ph', '09170003002', 'Bago City, Negros Occidental', 'C', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0303', 'Paolo', 'Soriano', 'Magno', null, 'Male', '2004-08-09', 'p.magno@student.chmsu.edu.ph', '09170003003', 'Silay City, Negros Occidental', 'C', 'Irregular', 'Enrolled', '2023-2024'],
            ['2022-0304', 'Andrea', 'Tolentino', 'Co', null, 'Female', '2004-11-18', 'a.co@student.chmsu.edu.ph', '09170003004', 'Bacolod City, Negros Occidental', 'C', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0305', 'Bea', 'Castillo', 'Roque', null, 'Female', '2004-01-05', 'b.roque@student.chmsu.edu.ph', '09170003005', 'Talisay City, Negros Occidental', 'C', 'Regular', 'Enrolled', '2023-2024'],
            ['2022-0306', 'Carlo', 'Navarro', 'Dizon', null, 'Male', '2004-06-29', 'c.dizon@student.chmsu.edu.ph', '09170003006', 'Bacolod City, Negros Occidental', 'C', 'Probation', 'Enrolled', '2023-2024'],
            ['2022-0307', 'Luis', 'Valdez', 'Quinto', null, 'Male', '2003-09-12', 'l.quinto@student.chmsu.edu.ph', '09170003007', 'Kabankalan, Negros Occidental', 'C', 'Regular', 'Inactive', '2023-2024'],
        ];

        $stmtStu = $pdo->prepare('
            INSERT INTO students (
                student_no, first_name, middle_name, last_name, suffix, sex, date_of_birth,
                email, contact_number, address, course_id, course_code, year_level,
                section_id, section_code, academic_status, enrollment_status, admission_academic_year_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        foreach ($studentsData as $s) {
            $secCode = $s[10];
            $stmtStu->execute([
                $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6],
                $s[7], $s[8], $s[9],
                $bsisId, 'BSIS', 4,
                $secIds[$secCode], $secCode,
                $s[11], $s[12], $ayIds[$s[13]]
            ]);
        }

        $stuIds = [];
        foreach ($pdo->query('SELECT id, student_no, section_id, section_code FROM students')->fetchAll() as $r) {
            $stuIds[$r['student_no']] = [
                'id' => (int)$r['id'],
                'section_id' => (int)$r['section_id'],
                'section_code' => $r['section_code'],
            ];
        }

        // 10. Multi-semester Enrollments & Grade Records (exclusively BSIS 4th Year students & subjects)
        $stmtEnr = $pdo->prepare('INSERT INTO enrollments (student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmtGrd = $pdo->prepare('INSERT INTO grade_records (enrollment_id, student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, units, final_grade, remarks, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

        $addGrade = function(string $stuNo, string $subjCode, string $facNo, string $semKey, float $grade) use ($pdo, $stmtEnr, $stmtGrd, $stuIds, $subjIds, $facIds, $semList, $userIds) {
            $stu = $stuIds[$stuNo];
            $subj = $subjIds[$subjCode];
            $sem = $semList[$semKey];
            $facId = $facIds[$facNo];
            $status = ($semKey === '2025-2026|2nd Semester') ? 'Enrolled' : 'Completed';
            $stmtEnr->execute([$stu['id'], $subj['id'], $stu['section_id'], $facId, $sem['ay_id'], $sem['id'], $status]);
            $enrId = (int)$pdo->lastInsertId();
            $remarks = $grade >= 75.0 ? 'Passed' : 'Failed';
            $stmtGrd->execute([$enrId, $stu['id'], $subj['id'], $stu['section_id'], $facId, $sem['ay_id'], $sem['id'], $subj['units'], $grade, $remarks, $userIds['faculty1']]);
        };

        $progression = [
            // SECTION A
            '2022-0101' => [
                ['2023-2024|1st Semester', 'IS404', 'FAC-2020-014', 90.0],
                ['2023-2024|2nd Semester', 'IS405', 'FAC-2019-001', 91.5],
                ['2024-2025|1st Semester', 'IS406', 'FAC-2020-014', 92.5],
                ['2024-2025|2nd Semester', 'IS407', 'FAC-2021-009', 93.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 94.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 94.5],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 93.0],
            ],
            '2022-0102' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 87.0],
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 88.5],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 89.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 90.5],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 89.5],
            ],
            // High Academic Concern (Section A): Repeated fails + consecutive decline
            '2022-0103' => [
                ['2023-2024|2nd Semester', 'IS404', 'FAC-2020-014', 82.0],
                ['2024-2025|1st Semester', 'IS405', 'FAC-2019-001', 78.0],
                ['2024-2025|2nd Semester', 'IS407', 'FAC-2021-009', 73.5],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 70.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 72.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 74.0],
            ],
            '2022-0104' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 85.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 86.5],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 88.0],
            ],
            // Needs Attention / High Concern (Section A)
            '2022-0105' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 84.0],
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 79.5],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 74.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 77.0],
            ],
            '2022-0106' => [
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 89.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 90.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 91.5],
            ],
            '2022-0107' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 86.0],
                ['2025-2026|2nd Semester', 'IS406', 'FAC-2020-014', 87.5],
            ],
            '2022-0108' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 91.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 92.0],
            ],
            '2022-0109' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 84.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 85.5],
            ],

            // SECTION B
            '2022-0201' => [
                ['2023-2024|1st Semester', 'IS404', 'FAC-2020-014', 86.0],
                ['2024-2025|1st Semester', 'IS405', 'FAC-2019-001', 87.5],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 88.5],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 89.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2020-014', 88.0],
            ],
            '2022-0202' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 84.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 85.5],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 86.5],
            ],
            // High Academic Concern (Section B)
            '2022-0203' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 81.0],
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 74.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 71.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 73.0],
            ],
            '2022-0204' => [
                ['2024-2025|2nd Semester', 'IS406', 'FAC-2020-014', 90.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 91.5],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2020-014', 92.0],
            ],
            // Needs Attention (Section B): 1 fail
            '2022-0205' => [
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 79.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 74.0],
                ['2025-2026|2nd Semester', 'IS407', 'FAC-2021-009', 78.5],
            ],
            '2022-0206' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 88.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2019-001', 89.5],
            ],
            '2022-0207' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 82.5],
                ['2025-2026|2nd Semester', 'IS407', 'FAC-2021-009', 84.0],
            ],
            '2022-0208' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2019-001', 87.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2020-014', 88.5],
            ],

            // SECTION C
            '2022-0301' => [
                ['2023-2024|2nd Semester', 'IS404', 'FAC-2020-014', 89.0],
                ['2024-2025|1st Semester', 'IS405', 'FAC-2019-001', 90.5],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 92.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2020-014', 93.0],
                ['2025-2026|2nd Semester', 'IS408', 'FAC-2021-009', 94.0],
            ],
            '2022-0302' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 84.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 85.0],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 86.0],
            ],
            // Needs Attention (Section C): Low attendance (seeded below)
            '2022-0303' => [
                ['2024-2025|2nd Semester', 'IS405', 'FAC-2019-001', 80.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 78.5],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 79.0],
            ],
            '2022-0304' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 89.0],
                ['2025-2026|2nd Semester', 'IS402', 'FAC-2020-014', 90.0],
            ],
            '2022-0305' => [
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 87.5],
                ['2025-2026|2nd Semester', 'IS408', 'FAC-2021-009', 91.0],
            ],
            // High Academic Concern (Section C): 2 failing grades
            '2022-0306' => [
                ['2024-2025|2nd Semester', 'IS406', 'FAC-2020-014', 74.0],
                ['2025-2026|1st Semester', 'IS401', 'FAC-2020-014', 72.5],
                ['2025-2026|2nd Semester', 'IS403', 'FAC-2019-001', 76.0],
            ],
            '2022-0307' => [
                ['2024-2025|1st Semester', 'IS404', 'FAC-2020-014', 81.0],
            ],
        ];

        foreach ($progression as $stuNo => $records) {
            foreach ($records as $rec) {
                $addGrade($stuNo, $rec[1], $rec[2], $rec[0], $rec[3]);
            }
        }

        // 11. Attendance Records (AY 2025-2026 2nd Semester across Sections A, B, and C)
        $stmtAtt = $pdo->prepare('
            INSERT INTO attendance_records (student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, attendance_date, status, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $dates = [
            '2026-02-02', '2026-02-04', '2026-02-06', '2026-02-09', '2026-02-11',
            '2026-02-13', '2026-02-16', '2026-02-18', '2026-02-20', '2026-02-23'
        ];

        $attProfiles = [
            // Section A
            '2022-0101' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0102' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Excused']],
            '2022-0103' => ['IS402', 'FAC-2019-001', ['Present','Absent','Absent','Present','Absent','Present','Absent','Absent','Present','Absent']], // 40%
            '2022-0104' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Absent','Present']],
            '2022-0105' => ['IS403', 'FAC-2019-001', ['Present','Present','Absent','Present','Absent','Present','Present','Absent','Present','Present']], // 70%
            '2022-0106' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0107' => ['IS406', 'FAC-2020-014', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0108' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            // Section B
            '2022-0201' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0202' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Excused','Present','Present','Present','Present','Present']],
            '2022-0203' => ['IS402', 'FAC-2019-001', ['Absent','Present','Absent','Present','Absent','Present','Absent','Present','Absent','Present']], // 50%
            '2022-0204' => ['IS403', 'FAC-2020-014', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0205' => ['IS407', 'FAC-2021-009', ['Present','Present','Present','Absent','Present','Present','Present','Present','Present','Present']],
            '2022-0206' => ['IS402', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            // Section C
            '2022-0301' => ['IS402', 'FAC-2020-014', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0302' => ['IS403', 'FAC-2019-001', ['Present','Present','Present','Present','Present','Present','Present','Absent','Present','Present']],
            '2022-0303' => ['IS403', 'FAC-2019-001', ['Present','Absent','Present','Absent','Present','Present','Absent','Present','Absent','Present']], // 60%
            '2022-0304' => ['IS402', 'FAC-2020-014', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0305' => ['IS408', 'FAC-2021-009', ['Present','Present','Present','Present','Present','Present','Present','Present','Present','Present']],
            '2022-0306' => ['IS403', 'FAC-2019-001', ['Present','Absent','Present','Present','Absent','Present','Absent','Present','Present','Present']], // 70%
        ];

        foreach ($attProfiles as $stuNo => $prof) {
            $stu = $stuIds[$stuNo];
            $subj = $subjIds[$prof[0]];
            $facId = $facIds[$prof[1]];
            foreach ($dates as $i => $d) {
                $stmtAtt->execute([
                    $stu['id'], $subj['id'], $stu['section_id'], $facId,
                    $currSem['ay_id'], $currSem['id'], $d, $prof[2][$i], $userIds['faculty1']
                ]);
            }
        }

        // 12. System Settings
        $settings = [
            ['passing_grade', '75', 'Minimum passing final grade (0-100 scale)'],
            ['attendance_threshold', '80', 'Minimum acceptable attendance percentage (%)'],
            ['decline_semesters_threshold', '2', 'Consecutive semesters of declining average to trigger warning'],
            ['decline_points_threshold', '2.0', 'Minimum grade point drop between semesters to count as decline'],
            ['repeated_fail_threshold', '2', 'Number of failing grades to trigger High Academic Concern'],
            ['institution_name', 'Carlos Hilado Memorial State University', 'Official institution name for reports'],
        ];
        $stmtSet = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, description) VALUES (?, ?, ?)');
        foreach ($settings as $st) {
            $stmtSet->execute($st);
        }

        // 13. Monitoring Rules
        $rules = [
            ['low_attendance', 'Attendance Below Threshold', 'Triggered when overall attendance percentage falls below the configured minimum threshold.', 80.0, 'Needs Attention'],
            ['failing_grade', 'One or More Failing Grades', 'Triggered when BSIS 4th Year student has at least 1 failing grade below the configured passing grade.', 1.0, 'Needs Attention'],
            ['consecutive_decline', 'Consecutive Semester Grade Decline', 'Triggered when semester average declines across consecutive semesters.', 2.0, 'Needs Attention'],
            ['repeated_failing', 'Repeated Failing Grades', 'Triggered when BSIS 4th Year student accumulates 2 or more failing grades across historical records.', 2.0, 'High Academic Concern'],
            ['multiple_warnings', 'Multiple Concurrent Warning Conditions', 'Triggered when 2 or more distinct academic/attendance warning conditions apply.', 2.0, 'High Academic Concern'],
        ];
        $stmtMR = $pdo->prepare('INSERT INTO monitoring_rules (rule_key, rule_name, description, threshold_value, severity) VALUES (?, ?, ?, ?, ?)');
        foreach ($rules as $mr) {
            $stmtMR->execute($mr);
        }

        // 14. Initial Notifications & Audit Log
        $stmtNotif = $pdo->prepare('INSERT INTO notifications (target_role_slug, title, message, category, link_url) VALUES (?, ?, ?, ?, ?)');
        $stmtNotif->execute(['super_admin', 'CHMSU SIS Initialized', 'CHMSU – BSIS 4th Year Student Information System is active for Sections A, B, and C.', 'info', 'index.php?page=dashboard']);
        $stmtNotif->execute(['university_admin', 'BSIS 4th Year Monitoring Summary', 'Rule-based historical evaluation identified BSIS 4th Year students needing academic support.', 'warning', 'index.php?page=monitoring']);
        $stmtNotif->execute(['faculty', 'BSIS 4th Year Grade Encoding Open', 'Faculty members may now encode and update 2nd Semester AY 2025-2026 grades for Sections A, B, and C.', 'grade', 'index.php?page=grades']);
        $stmtNotif->execute(['academic_personnel', 'BSIS 4th Year Section Verification', 'Please verify BSIS 4th Year Sections A, B, and C capacities and enrollments for AY 2025-2026.', 'info', 'index.php?page=academics']);

        $stmtAudit = $pdo->prepare('INSERT INTO audit_logs (user_id, username, action, module, record_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmtAudit->execute([$userIds['superadmin'], 'superadmin', 'SYSTEM_INIT', 'System', null, 'Initialized CHMSU – BSIS 4th Year Student Information System (Sections A, B, C).', '127.0.0.1']);

        $pdo->commit();

        // Evaluate monitoring rules for all seeded BSIS 4th Year students
        require_once BASE_PATH . '/includes/analytics.php';
        evaluate_all_students_monitoring($pdo);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
