<?php
require_permission('students.view');
$pdo = get_db();
$user = current_user();
$studentId = (int)($_GET['id'] ?? 0);
$tab = $_GET['tab'] ?? 'personal';

$stmt = $pdo->prepare("
    SELECT st.*, c.name AS course_name, c.code AS course_code,
           sec.name AS section_name, sec.section_code, ay.year_label AS admission_ay
    FROM students st
    JOIN courses c ON c.id = st.course_id
    JOIN sections sec ON sec.id = st.section_id
    LEFT JOIN academic_years ay ON ay.id = st.admission_academic_year_id
    WHERE st.id = ? AND st.course_code = 'BSIS' AND st.year_level = 4 AND st.section_code IN ('A', 'B', 'C')
");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    set_flash('danger', 'Authorized BSIS 4th Year student record not found.');
    header('Location: index.php?page=students');
    exit;
}

// Handle Monitoring Note / Case Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('monitoring.manage')) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_monitoring_note') {
        $monId = (int)($_POST['monitoring_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        $actionTaken = trim($_POST['action_taken'] ?? '');
        $caseStatus = $_POST['case_status'] ?? 'Under Review';

        if ($monId && $note !== '' && in_array($caseStatus, ['Open', 'Under Review', 'Resolved'], true)) {
            $pdo->prepare('INSERT INTO monitoring_notes (monitoring_id, student_id, author_id, note, action_taken) VALUES (?, ?, ?, ?, ?)')->execute([$monId, $studentId, $user['id'], $note, $actionTaken ?: null]);
            $pdo->prepare('UPDATE academic_monitoring SET case_status = ?, updated_by = ? WHERE id = ?')->execute([$caseStatus, $user['id'], $monId]);
            log_audit((int)$user['id'], $user['username'], 'ADD_MONITORING_NOTE', 'Monitoring', (string)$studentId, "Updated case status to $caseStatus");
            set_flash('success', 'Monitoring note recorded and case status updated.');
        }
        header("Location: index.php?page=student_profile&id=$studentId&tab=monitoring");
        exit;
    }
    if ($action === 'reevaluate_monitoring') {
        evaluate_student_monitoring($pdo, $studentId, (int)$user['id']);
        set_flash('success', 'Student monitoring classification re-evaluated from historical records.');
        header("Location: index.php?page=student_profile&id=$studentId&tab=monitoring");
        exit;
    }
}

$pageTitle = 'Student Profile: ' . format_student_name($student);

// Grades
$gradesStmt = $pdo->prepare('
    SELECT gr.*, sub.code AS subject_code, sub.name AS subject_name,
           sec.name AS section_name,
           ay.year_label, sem.name AS semester_name, sem.sort_order,
           f.first_name AS fac_first, f.last_name AS fac_last
    FROM grade_records gr
    JOIN subjects sub ON sub.id = gr.subject_id
    JOIN sections sec ON sec.id = gr.section_id
    JOIN academic_years ay ON ay.id = gr.academic_year_id
    JOIN semesters sem ON sem.id = gr.semester_id
    LEFT JOIN faculty f ON f.id = gr.faculty_id
    WHERE gr.student_id = ?
    ORDER BY ay.year_label DESC, sem.sort_order DESC, sub.code ASC
');
$gradesStmt->execute([$studentId]);
$grades = $gradesStmt->fetchAll();

// GWA calculation
$totalWeighted = 0.0;
$totalUnits = 0.0;
foreach ($grades as $g) {
    $totalWeighted += ((float)$g['final_grade'] * (float)$g['units']);
    $totalUnits += (float)$g['units'];
}
$gwa = $totalUnits > 0 ? round($totalWeighted / $totalUnits, 2) : null;

// Attendance
$attStmt = $pdo->prepare('
    SELECT ar.*, sub.code AS subject_code, sub.name AS subject_name, sec.name AS section_name, ay.year_label, sem.name AS semester_name
    FROM attendance_records ar
    JOIN subjects sub ON sub.id = ar.subject_id
    JOIN sections sec ON sec.id = ar.section_id
    JOIN academic_years ay ON ay.id = ar.academic_year_id
    JOIN semesters sem ON sem.id = ar.semester_id
    WHERE ar.student_id = ?
    ORDER BY ar.attendance_date DESC
');
$attStmt->execute([$studentId]);
$attendance = $attStmt->fetchAll();

$attTotal = count($attendance);
$attPresent = count(array_filter($attendance, fn($a) => $a['status'] === 'Present'));
$attAbsent = count(array_filter($attendance, fn($a) => $a['status'] === 'Absent'));
$attExcused = count(array_filter($attendance, fn($a) => $a['status'] === 'Excused'));
$attPct = $attTotal > 0 ? round(($attPresent / $attTotal) * 100, 1) : 0.0;

// Academic History (by Semester)
$histStmt = $pdo->prepare('
    SELECT ay.year_label, sem.name AS semester_name,
           COUNT(*) AS subjects_taken,
           SUM(gr.units) AS total_units,
           ROUND(SUM(gr.final_grade * gr.units) / NULLIF(SUM(gr.units), 0), 2) AS sem_gwa,
           SUM(CASE WHEN gr.final_grade >= ? THEN 1 ELSE 0 END) AS passed_count,
           SUM(CASE WHEN gr.final_grade < ? THEN 1 ELSE 0 END) AS failed_count
    FROM grade_records gr
    JOIN academic_years ay ON ay.id = gr.academic_year_id
    JOIN semesters sem ON sem.id = gr.semester_id
    WHERE gr.student_id = ?
    GROUP BY gr.academic_year_id, gr.semester_id, ay.year_label, sem.name, sem.sort_order
    ORDER BY ay.year_label ASC, sem.sort_order ASC
');
$passingGrade = (float)get_setting('passing_grade', '75');
$histStmt->execute([$passingGrade, $passingGrade, $studentId]);
$history = $histStmt->fetchAll();

// Monitoring
$monStmt = $pdo->prepare('SELECT * FROM academic_monitoring WHERE student_id = ?');
$monStmt->execute([$studentId]);
$monitoring = $monStmt->fetch();
$triggeredConditions = $monitoring && $monitoring['triggered_conditions'] ? (json_decode($monitoring['triggered_conditions'], true) ?: []) : [];

$notesStmt = $pdo->prepare('
    SELECT mn.*, u.full_name AS author_name
    FROM monitoring_notes mn
    LEFT JOIN users u ON u.id = mn.author_id
    WHERE mn.student_id = ?
    ORDER BY mn.created_at DESC
');
$notesStmt->execute([$studentId]);
$monNotes = $notesStmt->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2><?= e(format_student_name($student)) ?> <span style="font-size:15px;color:var(--text-muted);font-weight:600;">(<?= e($student['student_no']) ?>)</span></h2>
        <p><?= e(PROGRAM_NAME) ?> (BSIS) • 4th Year • <strong><?= e($student['section_name']) ?></strong></p>
    </div>
    <div style="display:flex;gap:8px;">
        <a href="index.php?page=reports&report_type=student_transcript&student_id=<?= $studentId ?>" class="btn btn-gold">Print All-Semester Grade Sheet</a>
        <a href="index.php?page=reports&report_type=student_profile&student_id=<?= $studentId ?>" class="btn btn-outline">Print Profile Report</a>
        <a href="index.php?page=students" class="btn btn-outline">Back to Directory</a>
    </div>
</div>

<!-- 6 Tabs -->
<div class="tabs">
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=personal" class="tab-link <?= $tab === 'personal' ? 'active' : '' ?>">1. Personal Information</a>
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=academic" class="tab-link <?= $tab === 'academic' ? 'active' : '' ?>">2. Academic Information</a>
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=grades" class="tab-link <?= $tab === 'grades' ? 'active' : '' ?>">3. Grades (<?= count($grades) ?>)</a>
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=attendance" class="tab-link <?= $tab === 'attendance' ? 'active' : '' ?>">4. Attendance (<?= $attPct ?>%)</a>
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=history" class="tab-link <?= $tab === 'history' ? 'active' : '' ?>">5. Academic History</a>
    <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=monitoring" class="tab-link <?= $tab === 'monitoring' ? 'active' : '' ?>">6. Academic Monitoring</a>
</div>

<?php if ($tab === 'personal'): ?>
<div class="card">
    <div class="card-header"><h3>Personal Information</h3></div>
    <div class="card-body">
        <div class="form-grid">
            <div><span class="kpi-label">Student ID</span><div><strong><?= e($student['student_no']) ?></strong></div></div>
            <div><span class="kpi-label">Full Name</span><div><strong><?= e($student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'] . ($student['suffix'] ? ' ' . $student['suffix'] : '')) ?></strong></div></div>
            <div><span class="kpi-label">Sex</span><div><?= e($student['sex']) ?></div></div>
            <div><span class="kpi-label">Date of Birth</span><div><?= e($student['date_of_birth']) ?></div></div>
            <div><span class="kpi-label">Email Address</span><div><?= e($student['email']) ?></div></div>
            <div><span class="kpi-label">Contact Number</span><div><?= e($student['contact_number'] ?: 'N/A') ?></div></div>
            <div style="grid-column:span 2;"><span class="kpi-label">Home Address</span><div><?= e($student['address'] ?: 'N/A') ?></div></div>
        </div>
    </div>
</div>

<?php elseif ($tab === 'academic'): ?>
<div class="card">
    <div class="card-header"><h3>BSIS 4th Year Academic Information</h3></div>
    <div class="card-body">
        <div class="form-grid">
            <div><span class="kpi-label">Institution</span><div><strong><?= e(INSTITUTION_NAME) ?></strong></div></div>
            <div><span class="kpi-label">Academic Program</span><div><strong><?= e(PROGRAM_NAME) ?> (BSIS)</strong></div></div>
            <div><span class="kpi-label">Year Level</span><div><strong>4th Year</strong></div></div>
            <div><span class="kpi-label">Authorized Section</span><div><span class="badge badge-gold"><?= e($student['section_name']) ?></span></div></div>
            <div><span class="kpi-label">Academic Status</span><div><span class="badge badge-info"><?= e($student['academic_status']) ?></span></div></div>
            <div><span class="kpi-label">Enrollment Status</span><div><span class="badge badge-success"><?= e($student['enrollment_status']) ?></span></div></div>
            <div><span class="kpi-label">Admission Academic Year</span><div><?= e($student['admission_ay'] ?: 'N/A') ?></div></div>
            <div><span class="kpi-label">Cumulative GWA</span><div><strong><?= $gwa !== null ? number_format($gwa, 2) : 'N/A' ?></strong></div></div>
        </div>
    </div>
</div>

<?php elseif ($tab === 'grades'): ?>
<?php
    $filterAyId = $_GET['academic_year_id'] ?? '';
    $filterSemId = $_GET['semester_id'] ?? '';

    $ayOptions = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
    $semOptions = $pdo->query('SELECT s.id, s.name, s.academic_year_id, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order ASC')->fetchAll();

    // Group grades by Academic Year & Semester (respecting selected AY/Sem filters!)
    $groupedGrades = [];
    foreach ($grades as $g) {
        if ($filterAyId !== '' && (int)$g['academic_year_id'] !== (int)$filterAyId) {
            continue;
        }
        if ($filterSemId !== '' && (int)$g['semester_id'] !== (int)$filterSemId) {
            continue;
        }
        $tKey = $g['academic_year_id'] . '|' . $g['semester_id'];
        if (!isset($groupedGrades[$tKey])) {
            $groupedGrades[$tKey] = [
                'ay_id'      => (int)$g['academic_year_id'],
                'sem_id'     => (int)$g['semester_id'],
                'year_label' => $g['year_label'],
                'sem_name'   => $g['semester_name'],
                'items'      => [],
                'units'      => 0.0,
                'weighted'   => 0.0,
            ];
        }
        $u = (float)$g['units'];
        $groupedGrades[$tKey]['items'][] = $g;
        $groupedGrades[$tKey]['units'] += $u;
        $groupedGrades[$tKey]['weighted'] += ((float)$g['final_grade'] * $u);
    }
?>
<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="student_profile">
    <input type="hidden" name="id" value="<?= $studentId ?>">
    <input type="hidden" name="tab" value="grades">
    <div class="form-group">
        <label>Academic Year</label>
        <select name="academic_year_id" class="form-control">
            <option value="">All Academic Years</option>
            <?php foreach ($ayOptions as $ay): ?>
                <option value="<?= $ay['id'] ?>" <?= (string)$filterAyId === (string)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Semester</label>
        <select name="semester_id" class="form-control">
            <option value="">All Semesters</option>
            <?php foreach ($semOptions as $sm): ?>
                <option value="<?= $sm['id'] ?>" <?= (string)$filterSemId === (string)$sm['id'] ? 'selected' : '' ?>><?= e($sm['year_label'] . ' - ' . $sm['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Filter Grades</button>
        <a href="index.php?page=student_profile&id=<?= $studentId ?>&tab=grades" class="btn btn-outline">Reset</a>
    </div>
</form>

<div class="card">
    <div class="card-header">
        <div>
            <h3 style="margin:0;">Academic Record</h3>
            <div style="font-size:12.5px;color:var(--text-muted);margin-top:2px;">Displays the student's grades, program, section, and year level for the selected period.</div>
        </div>
        <a href="index.php?page=reports&report_type=student_transcript&student_id=<?= $studentId ?>&academic_year_id=<?= urlencode((string)$filterAyId) ?>&semester_id=<?= urlencode((string)$filterSemId) ?>" class="btn btn-primary btn-sm">Print Selected Grade Report</a>
    </div>
    <div class="card-body">
        <div class="sis-info-box">
            <div class="sis-info-label">Program:</div>
            <div class="sis-info-value"><?= e(PROGRAM_NAME) ?> (BSIS)</div>
            <div class="sis-info-label">Section:</div>
            <div class="sis-info-value"><?= e($student['section_name']) ?></div>
            <div class="sis-info-label">Year Level:</div>
            <div class="sis-info-value">4th</div>
            <div class="sis-info-label">Cumulative GWA:</div>
            <div class="sis-info-value"><strong><?= $gwa !== null ? number_format($gwa, 2) : 'N/A' ?></strong> (<?= number_format($totalUnits, 1) ?> units)</div>
        </div>

        <?php if (empty($groupedGrades)): ?>
            <div class="sis-table-box" style="padding:24px;text-align:center;color:var(--text-muted);">No grade records found for the selected academic year and semester.</div>
        <?php else: ?>
            <?php foreach ($groupedGrades as $grp): $semGwa = $grp['units'] > 0 ? round($grp['weighted'] / $grp['units'], 2) : 0.0; ?>
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin:16px 4px 8px;">
                    <strong style="font-size:14.5px;color:var(--text-main);"><?= e($grp['sem_name']) ?> of S.Y. <?= e($grp['year_label']) ?></strong>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <span style="font-size:12.5px;font-weight:700;color:var(--chmsu-green-900);">Semester GWA: <?= number_format($semGwa, 2) ?> • <?= number_format($grp['units'], 1) ?> units</span>
                        <a href="index.php?page=reports&report_type=student_transcript&student_id=<?= $studentId ?>&academic_year_id=<?= $grp['ay_id'] ?>&semester_id=<?= $grp['sem_id'] ?>" class="btn btn-gold btn-sm">Print This Semester Only</a>
                    </div>
                </div>
                <div class="sis-table-box">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Subject Code</th>
                                    <th>Subject Description</th>
                                    <th style="text-align:center;">Units</th>
                                    <th style="text-align:center;">Final Grade</th>
                                    <th style="text-align:center;">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($grp['items'] as $g): ?>
                                    <tr>
                                        <td><strong><?= e($g['subject_code']) ?></strong></td>
                                        <td><?= e($g['subject_name']) ?></td>
                                        <td style="text-align:center;"><?= number_format((float)$g['units'], 1) ?></td>
                                        <td style="text-align:center;"><strong><?= number_format((float)$g['final_grade'], 2) ?></strong></td>
                                        <td style="text-align:center;"><span class="badge <?= $g['remarks'] === 'Passed' ? 'badge-success' : 'badge-danger' ?>"><?= e($g['remarks']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php elseif ($tab === 'attendance'): ?>
<div class="kpi-grid">
    <div class="kpi-card"><div><div class="kpi-label">Total Recorded Days</div><div class="kpi-value"><?= $attTotal ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Present Days</div><div class="kpi-value" style="color:var(--success);"><?= $attPresent ?></div></div></div>
    <div class="kpi-card danger"><div><div class="kpi-label">Absent Days</div><div class="kpi-value" style="color:var(--danger);"><?= $attAbsent ?></div></div></div>
    <div class="kpi-card gold"><div><div class="kpi-label">Excused Absences</div><div class="kpi-value"><?= $attExcused ?></div></div></div>
    <div class="kpi-card info"><div><div class="kpi-label">Attendance Percentage</div><div class="kpi-value"><?= $attPct ?>%</div><div class="kpi-sub">(Present / Total) &times; 100</div></div></div>
</div>
<div class="card">
    <div class="card-header"><h3>Attendance History (<?= e($student['section_name']) ?>)</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr><th>Date</th><th>Academic Period</th><th>Section</th><th>Subject</th><th>Status</th><th>Remarks</th></tr>
            </thead>
            <tbody>
                <?php if (empty($attendance)): ?>
                    <tr><td colspan="6" style="text-align:center;padding:20px;color:var(--text-muted);">No attendance records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($attendance as $a): ?>
                        <?php $ab = $a['status'] === 'Present' ? 'badge-success' : ($a['status'] === 'Absent' ? 'badge-danger' : 'badge-warning'); ?>
                        <tr>
                            <td><?= e($a['attendance_date']) ?></td>
                            <td><?= e($a['year_label'] . ' • ' . $a['semester_name']) ?></td>
                            <td><?= e($a['section_name']) ?></td>
                            <td><strong><?= e($a['subject_code']) ?></strong> — <?= e($a['subject_name']) ?></td>
                            <td><span class="badge <?= $ab ?>"><?= e($a['status']) ?></span></td>
                            <td><?= e($a['remarks'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'history'): ?>
<div class="card">
    <div class="card-header"><h3>Semester-by-Semester Historical Academic Progression</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr><th>Academic Year</th><th>Semester</th><th>Subjects Taken</th><th>Total Units</th><th>Semester GWA</th><th>Passed</th><th>Failed</th><th>Trend vs Previous</th></tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:20px;color:var(--text-muted);">No historical semester records available.</td></tr>
                <?php else: ?>
                    <?php $prevGwa = null; foreach ($history as $h): ?>
                        <?php
                            $currGwa = (float)$h['sem_gwa'];
                            $trendHtml = '<span class="badge badge-neutral">Baseline</span>';
                            if ($prevGwa !== null) {
                                $diff = round($currGwa - $prevGwa, 2);
                                if ($diff > 0) $trendHtml = '<span class="badge badge-success">+' . $diff . ' Improved</span>';
                                elseif ($diff < 0) $trendHtml = '<span class="badge badge-danger">' . $diff . ' Declined</span>';
                                else $trendHtml = '<span class="badge badge-neutral">0.00 Stable</span>';
                            }
                            $prevGwa = $currGwa;
                        ?>
                        <tr>
                            <td><strong><?= e($h['year_label']) ?></strong></td>
                            <td><?= e($h['semester_name']) ?></td>
                            <td><?= (int)$h['subjects_taken'] ?></td>
                            <td><?= number_format((float)$h['total_units'], 1) ?></td>
                            <td><strong><?= number_format($currGwa, 2) ?></strong></td>
                            <td><?= (int)$h['passed_count'] ?></td>
                            <td><?= (int)$h['failed_count'] ?></td>
                            <td><?= $trendHtml ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'monitoring'): ?>
<?php
    $cls = $monitoring['classification'] ?? 'Normal Monitoring';
    $clsBadge = $cls === 'High Academic Concern' ? 'badge-danger' : ($cls === 'Needs Attention' ? 'badge-warning' : 'badge-success');
?>
<div class="alert alert-info">
    <strong>Decision-Support Notice:</strong> Classifications are computed transparently from historical BSIS 4th Year grade and attendance records using configurable institutional rules (No AI/ML). These indicators assist faculty and administrators and never impose automated academic decisions.
</div>
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Rule-Based Monitoring Classification</h3>
            <?php if (has_permission('monitoring.manage')): ?>
                <form method="POST" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reevaluate_monitoring">
                    <button type="submit" class="btn btn-outline btn-sm">Re-evaluate Rules</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <p><strong>Classification:</strong> <span class="badge <?= $clsBadge ?>"><?= e($cls) ?></span></p>
            <p><strong>Case Status:</strong> <span class="badge badge-info"><?= e($monitoring['case_status'] ?? 'Open') ?></span></p>
            <p><strong>Last Evaluated:</strong> <?= e($monitoring['last_evaluated_at'] ?? 'N/A') ?></p>
            <hr style="border:none;border-top:1px solid var(--border-color);margin:14px 0;">
            <strong>Triggered Conditions:</strong>
            <?php if (empty($triggeredConditions)): ?>
                <p style="color:var(--success);">No configured academic or attendance warning conditions are triggered.</p>
            <?php else: ?>
                <ul style="color:var(--danger);padding-left:18px;">
                    <?php foreach ($triggeredConditions as $tc): ?>
                        <li><?= e($tc) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Add Monitoring Note &amp; Update Case</h3></div>
        <div class="card-body">
            <?php if (has_permission('monitoring.manage') && $monitoring): ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_monitoring_note">
                    <input type="hidden" name="monitoring_id" value="<?= (int)$monitoring['id'] ?>">
                    <div class="form-group" style="margin-bottom:10px;">
                        <label>Case Status</label>
                        <select name="case_status" class="form-control">
                            <?php foreach (['Open', 'Under Review', 'Resolved'] as $cs): ?>
                                <option value="<?= $cs ?>" <?= ($monitoring['case_status'] ?? '') === $cs ? 'selected' : '' ?>><?= $cs ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:10px;">
                        <label>Monitoring Note *</label>
                        <textarea name="note" class="form-control" rows="3" required placeholder="Document observations, advising session, or follow-up..."></textarea>
                    </div>
                    <div class="form-group" style="margin-bottom:12px;">
                        <label>Action Taken / Recommendation</label>
                        <input type="text" name="action_taken" class="form-control" placeholder="e.g. Scheduled BSIS capstone advising">
                    </div>
                    <button type="submit" class="btn btn-primary">Save Monitoring Note</button>
                </form>
            <?php else: ?>
                <p style="color:var(--text-muted);">You have read-only access to monitoring notes.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Monitoring History &amp; Notes</h3></div>
    <div class="card-body">
        <?php if (empty($monNotes)): ?>
            <p style="color:var(--text-muted);">No monitoring notes recorded yet.</p>
        <?php else: ?>
            <?php foreach ($monNotes as $mn): ?>
                <div style="border-left:3px solid var(--chmsu-green-800);padding:8px 14px;margin-bottom:12px;background:#f8fafc;border-radius:0 6px 6px 0;">
                    <div style="font-size:12px;color:var(--text-muted);"><strong><?= e($mn['author_name'] ?: 'System') ?></strong> • <?= e($mn['created_at']) ?></div>
                    <div style="margin-top:4px;"><?= e($mn['note']) ?></div>
                    <?php if ($mn['action_taken']): ?>
                        <div style="font-size:12px;color:var(--chmsu-green-900);margin-top:4px;"><strong>Action:</strong> <?= e($mn['action_taken']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
