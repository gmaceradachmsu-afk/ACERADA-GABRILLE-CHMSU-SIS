<?php
require_permission('academics.view');
$pdo = get_db();
$user = current_user();
$canManage = has_permission('academics.manage');
$tab = $_GET['tab'] ?? 'periods';
$allowedTabs = ['periods', 'subjects', 'sections', 'assignments', 'enrollments'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'periods';
}
$pageTitle = 'BSIS 4th Year Academic Record Management';

$bsisCourse = get_bsis_course($pdo);
$authorizedSections = get_authorized_sections($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_ay') {
            $label = trim($_POST['year_label'] ?? '');
            $isCurr = isset($_POST['is_current']) ? 1 : 0;
            if ($isCurr) {
                $pdo->exec('UPDATE academic_years SET is_current = 0');
            }
            $pdo->prepare('INSERT INTO academic_years (year_label, start_date, end_date, is_current) VALUES (?, ?, ?, ?)')
                ->execute([$label, $_POST['start_date'] ?: null, $_POST['end_date'] ?: null, $isCurr]);
            log_audit((int)$user['id'], $user['username'], 'CREATE_AY', 'Academics', null, "Added Academic Year $label");
            set_flash('success', "Academic Year $label added.");
        } elseif ($action === 'add_sem') {
            $ayId = (int)$_POST['academic_year_id'];
            $name = trim($_POST['name']);
            $order = $name === '1st Semester' ? 1 : ($name === '2nd Semester' ? 2 : 3);
            $isCurr = isset($_POST['is_current']) ? 1 : 0;
            if ($isCurr) {
                $pdo->exec('UPDATE semesters SET is_current = 0');
            }
            $pdo->prepare('INSERT INTO semesters (academic_year_id, name, sort_order, is_current) VALUES (?, ?, ?, ?)')
                ->execute([$ayId, $name, $order, $isCurr]);
            set_flash('success', "Semester $name added.");
        } elseif ($action === 'add_subject') {
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            $units = (float)($_POST['units'] ?? 3.0);
            $desc = trim($_POST['description'] ?? '');
            // Strictly locked to BSIS 4th Year
            $pdo->prepare('INSERT INTO subjects (course_id, course_code, code, name, units, year_level, description) VALUES (?, ?, ?, ?, ?, 4, ?)')
                ->execute([(int)$bsisCourse['id'], 'BSIS', $code, $name, $units, $desc ?: null]);
            log_audit((int)$user['id'], $user['username'], 'CREATE_SUBJECT', 'Academics', $code, "Added BSIS 4th Year subject $code ($name)");
            set_flash('success', "BSIS 4th Year subject $code added.");
        } elseif ($action === 'update_section_capacity') {
            $secId = (int)($_POST['section_id'] ?? 0);
            $maxCap = max(1, (int)($_POST['max_capacity'] ?? 45));
            $validSec = validate_authorized_section($pdo, $secId);
            if (!$validSec) {
                set_flash('danger', 'Unauthorized section update rejected.');
            } else {
                $pdo->prepare('UPDATE sections SET max_capacity = ? WHERE id = ?')->execute([$maxCap, $secId]);
                log_audit((int)$user['id'], $user['username'], 'UPDATE_SECTION_CAP', 'Academics', (string)$secId, "Updated {$validSec['name']} capacity to $maxCap");
                set_flash('success', "Capacity for {$validSec['name']} updated to $maxCap.");
            }
        } elseif ($action === 'add_assignment') {
            $secId = (int)$_POST['section_id'];
            $validSec = validate_authorized_section($pdo, $secId);
            if (!$validSec) {
                set_flash('danger', 'Faculty assignments are restricted to BSIS 4th Year Sections A, B, and C.');
            } else {
                $pdo->prepare('INSERT INTO faculty_assignments (faculty_id, subject_id, section_id, academic_year_id, semester_id, schedule, room) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([(int)$_POST['faculty_id'], (int)$_POST['subject_id'], $secId, (int)$_POST['academic_year_id'], (int)$_POST['semester_id'], trim($_POST['schedule']) ?: null, trim($_POST['room']) ?: null]);
                set_flash('success', "Faculty assigned to {$validSec['name']}.");
            }
        } elseif ($action === 'add_enrollment') {
            $stuId = (int)$_POST['student_id'];
            $subjId = (int)$_POST['subject_id'];
            $facId = !empty($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : null;
            $ayId = (int)$_POST['academic_year_id'];
            $semId = (int)$_POST['semester_id'];

            // Verify student belongs to BSIS 4th Year Sections A, B, or C and bind their exact section_id
            $stuStmt = $pdo->prepare("SELECT id, student_no, section_id, section_code FROM students WHERE id = ? AND is_archived = 0 AND course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')");
            $stuStmt->execute([$stuId]);
            $stuRow = $stuStmt->fetch();

            if (!$stuRow) {
                set_flash('danger', 'Enrollment rejected: Student is not an active BSIS 4th Year student in Section A, B, or C.');
            } else {
                $pdo->prepare('INSERT INTO enrollments (student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$stuId, $subjId, (int)$stuRow['section_id'], $facId, $ayId, $semId]);
                log_audit((int)$user['id'], $user['username'], 'ENROLL_STUDENT', 'Academics', (string)$stuId, "Enrolled BSIS 4th Year student {$stuRow['student_no']} (Section {$stuRow['section_code']}) in subject #$subjId");
                set_flash('success', "Student {$stuRow['student_no']} enrolled in BSIS 4th Year – Section {$stuRow['section_code']}.");
            }
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Duplicate or unauthorized academic record prevented.');
    }
    header("Location: index.php?page=academics&tab=$tab");
    exit;
}

// Fetch BSIS 4th Year scoped lists
$academicYears = $pdo->query('SELECT * FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.*, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order ASC')->fetchAll();
$subjects = $pdo->query("SELECT * FROM subjects WHERE course_code = 'BSIS' AND year_level = 4 ORDER BY code ASC")->fetchAll();
$sectionsWithCounts = $pdo->query("
    SELECT sec.*,
           COUNT(st.id) AS enrolled_students
    FROM sections sec
    LEFT JOIN students st ON st.section_id = sec.id AND st.is_archived = 0 AND st.course_code = 'BSIS' AND st.year_level = 4
    WHERE sec.course_code = 'BSIS' AND sec.year_level = 4 AND sec.section_code IN ('A', 'B', 'C')
    GROUP BY sec.id, sec.course_id, sec.course_code, sec.year_level, sec.section_code, sec.name, sec.max_capacity, sec.created_at
    ORDER BY sec.section_code ASC
")->fetchAll();
$facultyList = $pdo->query("SELECT * FROM faculty WHERE is_active = 1 AND program_code = 'BSIS' ORDER BY last_name")->fetchAll();
$assignments = $pdo->query("
    SELECT fa.*, f.first_name, f.last_name, sub.code AS subj_code, sub.name AS subj_name,
           sec.name AS sec_name, ay.year_label, sem.name AS sem_name
    FROM faculty_assignments fa
    JOIN faculty f ON f.id = fa.faculty_id
    JOIN subjects sub ON sub.id = fa.subject_id AND sub.course_code = 'BSIS' AND sub.year_level = 4
    JOIN sections sec ON sec.id = fa.section_id AND sec.section_code IN ('A', 'B', 'C')
    JOIN academic_years ay ON ay.id = fa.academic_year_id
    JOIN semesters sem ON sem.id = fa.semester_id
    ORDER BY ay.year_label DESC, sec.section_code ASC, sub.code ASC
")->fetchAll();
$enrollments = $pdo->query("
    SELECT e.*, st.student_no, st.first_name, st.last_name, sub.code AS subj_code, sub.name AS subj_name,
           sec.name AS sec_name, ay.year_label, sem.name AS sem_name
    FROM enrollments e
    JOIN students st ON st.id = e.student_id AND st.course_code = 'BSIS' AND st.year_level = 4
    JOIN subjects sub ON sub.id = e.subject_id
    JOIN sections sec ON sec.id = e.section_id AND sec.section_code IN ('A', 'B', 'C')
    JOIN academic_years ay ON ay.id = e.academic_year_id
    JOIN semesters sem ON sem.id = e.semester_id
    ORDER BY e.enrolled_at DESC, st.last_name ASC
    LIMIT 80
")->fetchAll();
$students = $pdo->query("
    SELECT st.id, st.student_no, st.first_name, st.last_name, sec.name AS section_name
    FROM students st
    JOIN sections sec ON sec.id = st.section_id
    WHERE st.is_archived = 0 AND st.course_code = 'BSIS' AND st.year_level = 4 AND st.section_code IN ('A', 'B', 'C')
    ORDER BY sec.section_code ASC, st.last_name ASC
")->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Academic Record Management</h2>
        <p><?= e(PROGRAM_NAME) ?> — Manage academic periods, BSIS 4th Year subjects, Sections A/B/C, faculty loads, and enrollments.</p>
    </div>
</div>

<div class="tabs">
    <a href="index.php?page=academics&tab=periods" class="tab-link <?= $tab === 'periods' ? 'active' : '' ?>">Academic Years &amp; Semesters</a>
    <a href="index.php?page=academics&tab=subjects" class="tab-link <?= $tab === 'subjects' ? 'active' : '' ?>">BSIS 4th Year Subjects</a>
    <a href="index.php?page=academics&tab=sections" class="tab-link <?= $tab === 'sections' ? 'active' : '' ?>">Authorized Sections (A, B, C)</a>
    <a href="index.php?page=academics&tab=assignments" class="tab-link <?= $tab === 'assignments' ? 'active' : '' ?>">Faculty Assignments</a>
    <a href="index.php?page=academics&tab=enrollments" class="tab-link <?= $tab === 'enrollments' ? 'active' : '' ?>">Student Enrollments</a>
</div>

<?php if ($tab === 'periods'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><h3>Academic Years</h3></div>
        <div class="card-body">
            <?php if ($canManage): ?>
            <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_ay">
                <input type="text" name="year_label" class="form-control" style="flex:1;" required placeholder="e.g. 2026-2027">
                <input type="date" name="start_date" class="form-control" style="width:140px;">
                <input type="date" name="end_date" class="form-control" style="width:140px;">
                <label style="display:flex;align-items:center;gap:4px;font-size:12px;"><input type="checkbox" name="is_current"> Current</label>
                <button type="submit" class="btn btn-primary btn-sm">Add AY</button>
            </form>
            <?php endif; ?>
            <table class="data-table">
                <thead><tr><th>Academic Year</th><th>Start</th><th>End</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($academicYears as $ay): ?>
                        <tr>
                            <td><strong><?= e($ay['year_label']) ?></strong></td>
                            <td><?= e($ay['start_date'] ?: '—') ?></td>
                            <td><?= e($ay['end_date'] ?: '—') ?></td>
                            <td><?= $ay['is_current'] ? '<span class="badge badge-success">Current</span>' : '<span class="badge badge-neutral">Historical / Planned</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Semesters</h3></div>
        <div class="card-body">
            <?php if ($canManage): ?>
            <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_sem">
                <select name="academic_year_id" class="form-control" style="flex:1;">
                    <?php foreach ($academicYears as $ay): ?><option value="<?= $ay['id'] ?>"><?= e($ay['year_label']) ?></option><?php endforeach; ?>
                </select>
                <select name="name" class="form-control" style="flex:1;">
                    <option>1st Semester</option><option>2nd Semester</option><option>Summer</option>
                </select>
                <label style="display:flex;align-items:center;gap:4px;font-size:12px;"><input type="checkbox" name="is_current"> Current</label>
                <button type="submit" class="btn btn-primary btn-sm">Add Sem</button>
            </form>
            <?php endif; ?>
            <table class="data-table">
                <thead><tr><th>Academic Year</th><th>Semester</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($semesters as $sem): ?>
                        <tr>
                            <td><?= e($sem['year_label']) ?></td>
                            <td><strong><?= e($sem['name']) ?></strong></td>
                            <td><?= $sem['is_current'] ? '<span class="badge badge-success">Current</span>' : '<span class="badge badge-neutral">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'subjects'): ?>
<div class="card">
    <div class="card-header">
        <h3>BSIS 4th Year Curriculum Subjects</h3>
        <span class="badge badge-gold"><?= e(PROGRAM_NAME) ?> • 4th Year Only</span>
    </div>
    <div class="card-body">
        <?php if ($canManage): ?>
        <form method="POST" class="form-grid" style="margin-bottom:16px;">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_subject">
            <div class="form-group">
                <label>Program &amp; Level (Locked)</label>
                <input type="text" class="form-control locked-field" value="BSIS • 4th Year" readonly>
            </div>
            <div class="form-group">
                <label>Subject Code *</label>
                <input type="text" name="code" class="form-control" required placeholder="e.g. IS409">
            </div>
            <div class="form-group">
                <label>Subject Title *</label>
                <input type="text" name="name" class="form-control" required placeholder="e.g. Emerging IS Technologies">
            </div>
            <div class="form-group">
                <label>Units *</label>
                <input type="number" step="0.5" min="1" max="9" name="units" class="form-control" value="3.0" required>
            </div>
            <div class="form-group" style="grid-column:span 2;">
                <label>Description</label>
                <input type="text" name="description" class="form-control" placeholder="Course description">
            </div>
            <div style="display:flex;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Add BSIS 4th Year Subject</button>
            </div>
        </form>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Subject Code</th><th>Subject Name</th><th>Program &amp; Year</th><th>Units</th><th>Description</th></tr></thead>
                <tbody>
                    <?php foreach ($subjects as $sb): ?>
                        <tr>
                            <td><strong><?= e($sb['code']) ?></strong></td>
                            <td><?= e($sb['name']) ?></td>
                            <td>BSIS • 4th Year</td>
                            <td><?= number_format((float)$sb['units'], 1) ?></td>
                            <td style="color:var(--text-muted);font-size:12px;"><?= e($sb['description'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'sections'): ?>
<div class="alert alert-info">
    <strong>Exclusive Academic Groups:</strong> CHMSU SIS strictly accommodates only the three official BSIS 4th Year sections below. Creation of additional courses, year levels, or sections is disabled by system policy and database constraints.
</div>
<div class="card">
    <div class="card-header"><h3>Authorized BSIS 4th Year Sections</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Section Code</th><th>Official Section Name</th><th>Program</th><th>Year Level</th><th>Active Students</th><th>Max Capacity</th><?php if ($canManage): ?><th>Update Capacity</th><?php endif; ?></tr></thead>
            <tbody>
                <?php foreach ($sectionsWithCounts as $sc): ?>
                    <tr>
                        <td><span class="badge badge-gold">Section <?= e($sc['section_code']) ?></span></td>
                        <td><strong><?= e($sc['name']) ?></strong></td>
                        <td><?= e(PROGRAM_NAME) ?> (BSIS)</td>
                        <td>4th Year</td>
                        <td><strong><?= (int)$sc['enrolled_students'] ?></strong></td>
                        <td><?= (int)$sc['max_capacity'] ?></td>
                        <?php if ($canManage): ?>
                        <td>
                            <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_section_capacity">
                                <input type="hidden" name="section_id" value="<?= (int)$sc['id'] ?>">
                                <input type="number" name="max_capacity" class="form-control" style="width:90px;padding:5px 8px;" min="1" max="100" value="<?= (int)$sc['max_capacity'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm">Save</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'assignments'): ?>
<div class="card">
    <div class="card-header"><h3>BSIS 4th Year Faculty Teaching Assignments</h3></div>
    <div class="card-body">
        <?php if ($canManage): ?>
        <form method="POST" class="form-grid" style="margin-bottom:18px;">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_assignment">
            <div class="form-group">
                <label>BSIS Faculty *</label>
                <select name="faculty_id" class="form-control" required><?php foreach ($facultyList as $f): ?><option value="<?= $f['id'] ?>"><?= e($f['last_name'] . ', ' . $f['first_name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>BSIS 4th Year Subject *</label>
                <select name="subject_id" class="form-control" required><?php foreach ($subjects as $sb): ?><option value="<?= $sb['id'] ?>"><?= e($sb['code'] . ' - ' . $sb['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Authorized Section *</label>
                <select name="section_id" class="form-control" required><?php foreach ($authorizedSections as $sc): ?><option value="<?= $sc['id'] ?>"><?= e($sc['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Academic Year *</label>
                <select name="academic_year_id" class="form-control" required><?php foreach ($academicYears as $ay): ?><option value="<?= $ay['id'] ?>"><?= e($ay['year_label']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Semester *</label>
                <select name="semester_id" class="form-control" required><?php foreach ($semesters as $sem): ?><option value="<?= $sem['id'] ?>"><?= e($sem['year_label'] . ' - ' . $sem['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Schedule</label>
                <input type="text" name="schedule" class="form-control" placeholder="e.g. MWF 08:00-09:00">
            </div>
            <div class="form-group">
                <label>Room</label>
                <input type="text" name="room" class="form-control" placeholder="e.g. IS-Lab 1">
            </div>
            <div style="display:flex;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Assign Faculty</button>
            </div>
        </form>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Faculty</th><th>BSIS 4th Year Subject</th><th>Authorized Section</th><th>Academic Period</th><th>Schedule</th><th>Room</th></tr></thead>
                <tbody>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td><strong><?= e($a['last_name'] . ', ' . $a['first_name']) ?></strong></td>
                            <td><?= e($a['subj_code'] . ' - ' . $a['subj_name']) ?></td>
                            <td><span class="badge badge-gold"><?= e($a['sec_name']) ?></span></td>
                            <td><?= e($a['year_label'] . ' • ' . $a['sem_name']) ?></td>
                            <td><?= e($a['schedule'] ?: '—') ?></td>
                            <td><?= e($a['room'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'enrollments'): ?>
<div class="card">
    <div class="card-header"><h3>BSIS 4th Year Student Subject Enrollments</h3></div>
    <div class="card-body">
        <?php if ($canManage): ?>
        <form method="POST" class="form-grid" style="margin-bottom:18px;">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_enrollment">
            <div class="form-group" style="grid-column:span 2;">
                <label>BSIS 4th Year Student (Section Auto-Matched) *</label>
                <select name="student_id" class="form-control" required>
                    <?php foreach ($students as $st): ?>
                        <option value="<?= $st['id'] ?>"><?= e($st['student_no'] . ' — ' . $st['last_name'] . ', ' . $st['first_name'] . ' (' . $st['section_name'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>BSIS 4th Year Subject *</label>
                <select name="subject_id" class="form-control" required><?php foreach ($subjects as $sb): ?><option value="<?= $sb['id'] ?>"><?= e($sb['code'] . ' - ' . $sb['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Assigned Faculty</label>
                <select name="faculty_id" class="form-control"><option value="">-- Select Faculty --</option><?php foreach ($facultyList as $f): ?><option value="<?= $f['id'] ?>"><?= e($f['last_name'] . ', ' . $f['first_name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Academic Year *</label>
                <select name="academic_year_id" class="form-control" required><?php foreach ($academicYears as $ay): ?><option value="<?= $ay['id'] ?>"><?= e($ay['year_label']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="form-group">
                <label>Semester *</label>
                <select name="semester_id" class="form-control" required><?php foreach ($semesters as $sem): ?><option value="<?= $sem['id'] ?>"><?= e($sem['year_label'] . ' - ' . $sem['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div style="display:flex;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Enroll Student</button>
            </div>
        </form>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Student</th><th>Authorized Section</th><th>BSIS Subject</th><th>Academic Period</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($enrollments as $en): ?>
                        <tr>
                            <td><strong><?= e($en['student_no']) ?></strong> — <?= e($en['last_name'] . ', ' . $en['first_name']) ?></td>
                            <td><span class="badge badge-gold"><?= e($en['sec_name']) ?></span></td>
                            <td><?= e($en['subj_code'] . ' - ' . $en['subj_name']) ?></td>
                            <td><?= e($en['year_label'] . ' • ' . $en['sem_name']) ?></td>
                            <td><span class="badge badge-success"><?= e($en['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
