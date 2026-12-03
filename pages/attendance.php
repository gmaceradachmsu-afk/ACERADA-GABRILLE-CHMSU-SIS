<?php
require_permission('attendance.view');
$pdo = get_db();
$user = current_user();
$canManage = has_permission('attendance.manage');
$attThreshold = (float)get_setting('attendance_threshold', '80');
$pageTitle = 'BSIS 4th Year Attendance Management';

$authorizedSections = get_authorized_sections($pdo);
$currSem = $pdo->query('SELECT id, academic_year_id FROM semesters WHERE is_current = 1 LIMIT 1')->fetch();
$defaultAyId = (int)($currSem['academic_year_id'] ?? 1);
$defaultSemId = (int)($currSem['id'] ?? 1);

// Handle Batch Attendance Recording
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_batch_attendance') {
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $sectionId = (int)($_POST['section_id'] ?? 0);
        $ayId = (int)($_POST['academic_year_id'] ?? $defaultAyId);
        $semId = (int)($_POST['semester_id'] ?? $defaultSemId);
        $attDate = $_POST['attendance_date'] ?? date('Y-m-d');
        $statuses = $_POST['status'] ?? [];
        $remarksArr = $_POST['remarks'] ?? [];
        $facId = $user['faculty_id'] ?: null;

        $validSec = validate_authorized_section($pdo, $sectionId);
        $subjCheck = $pdo->prepare("SELECT id FROM subjects WHERE id = ? AND course_code = 'BSIS' AND year_level = 4");
        $subjCheck->execute([$subjectId]);

        $facultyAuthorized = true;
        if ($user['role_slug'] === 'faculty' && $user['faculty_id']) {
            $faCheck = $pdo->prepare('SELECT id FROM faculty_assignments WHERE faculty_id = ? AND subject_id = ? AND section_id = ? AND academic_year_id = ? AND semester_id = ? LIMIT 1');
            $faCheck->execute([$user['faculty_id'], $subjectId, $sectionId, $ayId, $semId]);
            if (!$faCheck->fetch()) {
                $facultyAuthorized = false;
            }
        }

        if (!$validSec || !$subjCheck->fetch()) {
            set_flash('danger', 'Scope Violation: Attendance is restricted to BSIS 4th Year Sections A, B, and C.');
        } elseif (!$facultyAuthorized) {
            set_flash('danger', 'You are only authorized to record attendance for your assigned BSIS 4th Year classes.');
        } else {
            if (DB_DRIVER === 'mysql') {
                $upsertStmt = $pdo->prepare('
                    INSERT INTO attendance_records (student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, attendance_date, status, remarks, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        academic_year_id = VALUES(academic_year_id),
                        semester_id = VALUES(semester_id),
                        status = VALUES(status),
                        remarks = VALUES(remarks),
                        recorded_by = VALUES(recorded_by),
                        updated_at = CURRENT_TIMESTAMP
                ');
            } else {
                $upsertStmt = $pdo->prepare('
                    INSERT INTO attendance_records (student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, attendance_date, status, remarks, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT(student_id, subject_id, attendance_date)
                    DO UPDATE SET
                        academic_year_id = excluded.academic_year_id,
                        semester_id = excluded.semester_id,
                        status = excluded.status,
                        remarks = excluded.remarks,
                        recorded_by = excluded.recorded_by,
                        updated_at = CURRENT_TIMESTAMP
                ');
            }

            $savedCount = 0;
            $stuVerifyStmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND section_id = ? AND is_archived = 0 AND course_code = 'BSIS' AND year_level = 4");
            foreach ($statuses as $stuId => $stVal) {
                $stuId = (int)$stuId;
                if (!in_array($stVal, ['Present', 'Absent', 'Excused'], true)) {
                    continue;
                }
                $stuVerifyStmt->execute([$stuId, $sectionId]);
                if (!$stuVerifyStmt->fetch()) {
                    continue;
                }
                $rem = trim($remarksArr[$stuId] ?? '');
                $upsertStmt->execute([$stuId, $subjectId, $sectionId, $facId, $ayId, $semId, $attDate, $stVal, $rem ?: null, $user['id']]);
                evaluate_student_monitoring($pdo, $stuId, (int)$user['id']);
                $savedCount++;
            }
            log_audit((int)$user['id'], $user['username'], 'RECORD_ATTENDANCE', 'Attendance', "$subjectId:$attDate", "Recorded attendance for $savedCount BSIS 4th Year students ({$validSec['name']}).");
            set_flash('success', "Attendance for {$validSec['name']} on $attDate saved ($savedCount students).");
        }
        header("Location: index.php?page=attendance&academic_year_id=$ayId&semester_id=$semId&subject_id=$subjectId&section_id=$sectionId&attendance_date=$attDate");
        exit;
    }
}

$ayId = (int)($_GET['academic_year_id'] ?? $defaultAyId);
$semId = (int)($_GET['semester_id'] ?? $defaultSemId);
$subjId = (int)($_GET['subject_id'] ?? 0);
$secId = (int)($_GET['section_id'] ?? 0);
$attDate = $_GET['attendance_date'] ?? date('Y-m-d');

$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.id, s.name, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order')->fetchAll();
$subjects = $pdo->query("SELECT id, code, name FROM subjects WHERE course_code = 'BSIS' AND year_level = 4 ORDER BY code")->fetchAll();

// If subject & authorized section selected, load BSIS 4th Year students for batch marking
$classStudents = [];
$selectedSectionInfo = $secId ? validate_authorized_section($pdo, $secId) : null;
if ($subjId && $selectedSectionInfo) {
    $stStmt = $pdo->prepare("
        SELECT st.id, st.student_no, st.first_name, st.last_name,
               ar.status AS existing_status, ar.remarks AS existing_remarks
        FROM students st
        LEFT JOIN attendance_records ar ON ar.student_id = st.id AND ar.subject_id = ? AND ar.attendance_date = ?
        WHERE st.section_id = ? AND st.is_archived = 0 AND st.course_code = 'BSIS' AND st.year_level = 4
        ORDER BY st.last_name ASC
    ");
    $stStmt->execute([$subjId, $attDate, $secId]);
    $classStudents = $stStmt->fetchAll();
}

// Student Attendance Summary (Strictly BSIS 4th Year Sections A, B, C)
$summaryWhere = [
    'st.is_archived = 0',
    "st.course_code = 'BSIS'",
    'st.year_level = 4',
    "st.section_code IN ('A', 'B', 'C')",
];
$summaryParams = [];
if (!empty($_GET['academic_year_id'])) {
    $summaryWhere[] = 'ar.academic_year_id = ?';
    $summaryParams[] = $ayId;
}
if (!empty($_GET['semester_id'])) {
    $summaryWhere[] = 'ar.semester_id = ?';
    $summaryParams[] = $semId;
}
if ($subjId) {
    $summaryWhere[] = 'ar.subject_id = ?';
    $summaryParams[] = $subjId;
}
if ($secId) {
    $summaryWhere[] = 'ar.section_id = ?';
    $summaryParams[] = $secId;
}
if ($user['role_slug'] === 'faculty' && $user['faculty_id']) {
    $summaryWhere[] = 'ar.faculty_id = ?';
    $summaryParams[] = $user['faculty_id'];
}
$summarySql = implode(' AND ', $summaryWhere);

$sumStmt = $pdo->prepare("
    SELECT st.id AS student_id, st.student_no, st.first_name, st.last_name, sec.name AS section_name,
           COUNT(*) AS total_days,
           SUM(CASE WHEN ar.status = 'Present' THEN 1 ELSE 0 END) AS present_days,
           SUM(CASE WHEN ar.status = 'Absent' THEN 1 ELSE 0 END) AS absent_days,
           SUM(CASE WHEN ar.status = 'Excused' THEN 1 ELSE 0 END) AS excused_days,
           ROUND((SUM(CASE WHEN ar.status = 'Present' THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0, 1) AS attendance_pct
    FROM attendance_records ar
    JOIN students st ON st.id = ar.student_id
    JOIN sections sec ON sec.id = st.section_id
    WHERE $summarySql
    GROUP BY st.id, st.student_no, st.first_name, st.last_name, sec.name
    ORDER BY attendance_pct ASC
");
$sumStmt->execute($summaryParams);
$summaries = $sumStmt->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Attendance Management</h2>
        <p><?= e(PROGRAM_NAME) ?> — Attendance % = (Present / Total Recorded) &times; 100. Threshold: <strong><?= number_format($attThreshold, 1) ?>%</strong>.</p>
    </div>
    <a href="index.php?page=reports&report_type=attendance" class="btn btn-outline">Export Attendance Report</a>
</div>

<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="attendance">
    <div class="form-group">
        <label>Academic Year</label>
        <select name="academic_year_id" class="form-control">
            <?php foreach ($academicYears as $ay): ?>
                <option value="<?= $ay['id'] ?>" <?= $ayId === (int)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Semester</label>
        <select name="semester_id" class="form-control">
            <?php foreach ($semesters as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $semId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['year_label'] . ' - ' . $s['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Authorized Section *</label>
        <select name="section_id" class="form-control" required>
            <option value="">-- Select Section (A, B, C) --</option>
            <?php foreach ($authorizedSections as $sc): ?>
                <option value="<?= $sc['id'] ?>" <?= $secId === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>BSIS 4th Year Subject *</label>
        <select name="subject_id" class="form-control" required>
            <option value="">-- Select Subject --</option>
            <?php foreach ($subjects as $sb): ?>
                <option value="<?= $sb['id'] ?>" <?= $subjId === (int)$sb['id'] ? 'selected' : '' ?>><?= e($sb['code'] . ' - ' . $sb['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Date</label>
        <input type="date" name="attendance_date" class="form-control" value="<?= e($attDate) ?>">
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Load Class</button>
        <a href="index.php?page=attendance" class="btn btn-outline">Reset</a>
    </div>
</form>

<?php if ($subjId && $selectedSectionInfo && $canManage): ?>
<div class="card">
    <div class="card-header">
        <h3>Record Class Attendance — <?= e($selectedSectionInfo['name']) ?> (<?= e($attDate) ?>)</h3>
        <span class="badge badge-gold">BSIS • 4th Year</span>
    </div>
    <div class="card-body">
        <?php if (empty($classStudents)): ?>
            <p style="color:var(--text-muted);">No active BSIS 4th Year students found in <?= e($selectedSectionInfo['name']) ?>.</p>
        <?php else: ?>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_batch_attendance">
                <input type="hidden" name="subject_id" value="<?= $subjId ?>">
                <input type="hidden" name="section_id" value="<?= $secId ?>">
                <input type="hidden" name="academic_year_id" value="<?= $ayId ?>">
                <input type="hidden" name="semester_id" value="<?= $semId ?>">
                <input type="hidden" name="attendance_date" value="<?= e($attDate) ?>">
                <table class="data-table">
                    <thead><tr><th>Student ID</th><th>Student Name</th><th>Section</th><th>Status</th><th>Remarks</th></tr></thead>
                    <tbody>
                        <?php foreach ($classStudents as $cs): ?>
                            <?php $st = $cs['existing_status'] ?? 'Present'; ?>
                            <tr>
                                <td><strong><?= e($cs['student_no']) ?></strong></td>
                                <td><?= e($cs['last_name'] . ', ' . $cs['first_name']) ?></td>
                                <td><?= e($selectedSectionInfo['name']) ?></td>
                                <td>
                                    <select name="status[<?= $cs['id'] ?>]" class="form-control" style="max-width:140px;">
                                        <option value="Present" <?= $st === 'Present' ? 'selected' : '' ?>>Present</option>
                                        <option value="Absent" <?= $st === 'Absent' ? 'selected' : '' ?>>Absent</option>
                                        <option value="Excused" <?= $st === 'Excused' ? 'selected' : '' ?>>Excused</option>
                                    </select>
                                </td>
                                <td><input type="text" name="remarks[<?= $cs['id'] ?>]" class="form-control" value="<?= e($cs['existing_remarks'] ?? '') ?>" placeholder="Optional note"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="margin-top:14px;text-align:right;">
                    <button type="submit" class="btn btn-primary">Save Attendance Sheet</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>BSIS 4th Year Student Attendance Summary</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr><th>Student</th><th>Authorized Section</th><th>Present</th><th>Absent</th><th>Excused</th><th>Total Days</th><th>Attendance %</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php if (empty($summaries)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:20px;color:var(--text-muted);">No BSIS 4th Year attendance records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($summaries as $sm): ?>
                        <?php $below = (float)$sm['attendance_pct'] < $attThreshold; ?>
                        <tr>
                            <td><a href="index.php?page=student_profile&id=<?= $sm['student_id'] ?>&tab=attendance"><strong><?= e($sm['student_no']) ?></strong> — <?= e($sm['last_name'] . ', ' . $sm['first_name']) ?></a></td>
                            <td><span class="badge badge-gold"><?= e($sm['section_name']) ?></span></td>
                            <td style="color:var(--success);font-weight:700;"><?= (int)$sm['present_days'] ?></td>
                            <td style="color:var(--danger);font-weight:700;"><?= (int)$sm['absent_days'] ?></td>
                            <td><?= (int)$sm['excused_days'] ?></td>
                            <td><?= (int)$sm['total_days'] ?></td>
                            <td><strong><?= number_format((float)$sm['attendance_pct'], 1) ?>%</strong></td>
                            <td>
                                <span class="badge <?= $below ? 'badge-danger' : 'badge-success' ?>">
                                    <?= $below ? 'Below Threshold' : 'Satisfactory' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
