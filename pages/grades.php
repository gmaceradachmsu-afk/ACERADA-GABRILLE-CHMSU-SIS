<?php
require_permission('grades.view');
$pdo = get_db();
$user = current_user();
$canManage = has_permission('grades.manage');
$passingGrade = (float)get_setting('passing_grade', '75');
$pageTitle = 'BSIS 4th Year Grade Management';

$authorizedSections = get_authorized_sections($pdo);

// Handle Grade Encoding / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_grade') {
        $enrollmentId = (int)($_POST['enrollment_id'] ?? 0);
        $finalGrade = (float)($_POST['final_grade'] ?? 0);
        $reason = trim($_POST['reason'] ?? 'Grade encoded/updated');

        if ($finalGrade < 0 || $finalGrade > 100) {
            set_flash('danger', 'Final grade must be between 0 and 100.');
        } else {
            $enStmt = $pdo->prepare("
                SELECT e.*, sub.units, st.course_code, st.year_level, st.section_code
                FROM enrollments e
                JOIN students st ON st.id = e.student_id
                JOIN subjects sub ON sub.id = e.subject_id
                WHERE e.id = ? AND st.course_code = 'BSIS' AND st.year_level = 4 AND st.section_code IN ('A', 'B', 'C')
            ");
            $enStmt->execute([$enrollmentId]);
            $en = $enStmt->fetch();

            if (!$en) {
                set_flash('danger', 'Authorized BSIS 4th Year enrollment record not found.');
            } elseif ($user['role_slug'] === 'faculty' && $user['faculty_id'] && (int)$en['faculty_id'] !== (int)$user['faculty_id']) {
                set_flash('danger', 'You are only authorized to encode grades for your assigned BSIS 4th Year classes.');
            } else {
                $remarks = $finalGrade >= $passingGrade ? 'Passed' : 'Failed';
                $exStmt = $pdo->prepare('SELECT * FROM grade_records WHERE enrollment_id = ?');
                $exStmt->execute([$enrollmentId]);
                $existing = $exStmt->fetch();

                if ($existing) {
                    $pdo->prepare('UPDATE grade_records SET final_grade = ?, remarks = ?, section_id = ?, recorded_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute([$finalGrade, $remarks, $en['section_id'], $user['id'], $existing['id']]);
                    $pdo->prepare('INSERT INTO grade_history (grade_record_id, old_grade, new_grade, old_remarks, new_remarks, reason, changed_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$existing['id'], $existing['final_grade'], $finalGrade, $existing['remarks'], $remarks, $reason, $user['id']]);
                    log_audit((int)$user['id'], $user['username'], 'UPDATE_GRADE', 'Grades', (string)$existing['id'], "Updated BSIS 4th Year grade for student #{$en['student_id']} from {$existing['final_grade']} to $finalGrade");
                } else {
                    $pdo->prepare('
                        INSERT INTO grade_records (enrollment_id, student_id, subject_id, section_id, faculty_id, academic_year_id, semester_id, units, final_grade, remarks, recorded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ')->execute([
                        $enrollmentId, $en['student_id'], $en['subject_id'], $en['section_id'],
                        $en['faculty_id'], $en['academic_year_id'], $en['semester_id'],
                        $en['units'], $finalGrade, $remarks, $user['id']
                    ]);
                    $newGrId = (int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO grade_history (grade_record_id, old_grade, new_grade, old_remarks, new_remarks, reason, changed_by) VALUES (?, NULL, ?, NULL, ?, ?, ?)')
                        ->execute([$newGrId, $finalGrade, $remarks, 'Initial grade encoding', $user['id']]);
                    log_audit((int)$user['id'], $user['username'], 'ENCODE_GRADE', 'Grades', (string)$newGrId, "Encoded BSIS 4th Year grade $finalGrade for student #{$en['student_id']}");
                }

                // Re-evaluate monitoring rules for this student
                $monRes = evaluate_student_monitoring($pdo, (int)$en['student_id'], (int)$user['id']);
                if ($monRes['classification'] !== 'Normal Monitoring') {
                    create_notification('university_admin', null, 'BSIS 4th Year Monitoring Alert', "Student #{$en['student_id']} flagged as {$monRes['classification']} after grade update.", 'warning', "index.php?page=student_profile&id={$en['student_id']}&tab=monitoring");
                }
                set_flash('success', "Grade saved ($finalGrade — $remarks).");
            }
        }
        header('Location: ' . build_query_url());
        exit;
    }
}

// Filters
$ayFilter = $_GET['academic_year_id'] ?? '';
$semFilter = $_GET['semester_id'] ?? '';
$secFilter = $_GET['section_id'] ?? '';
$subjFilter = $_GET['subject_id'] ?? '';

$where = [
    'st.is_archived = 0',
    "st.course_code = 'BSIS'",
    'st.year_level = 4',
    "st.section_code IN ('A', 'B', 'C')",
];
$params = [];
if ($user['role_slug'] === 'faculty' && $user['faculty_id']) {
    $where[] = 'e.faculty_id = ?';
    $params[] = $user['faculty_id'];
}
if ($ayFilter !== '') {
    $where[] = 'e.academic_year_id = ?';
    $params[] = (int)$ayFilter;
}
if ($semFilter !== '') {
    $where[] = 'e.semester_id = ?';
    $params[] = (int)$semFilter;
}
if ($secFilter !== '') {
    $where[] = 'e.section_id = ?';
    $params[] = (int)$secFilter;
}
if ($subjFilter !== '') {
    $where[] = 'e.subject_id = ?';
    $params[] = (int)$subjFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT e.id AS enrollment_id, e.student_id, st.student_no, st.first_name, st.last_name,
           sec.name AS section_name, sec.section_code,
           sub.code AS subject_code, sub.name AS subject_name, sub.units,
           ay.year_label, sem.name AS semester_name,
           f.first_name AS fac_first, f.last_name AS fac_last,
           gr.id AS grade_id, gr.final_grade, gr.remarks, gr.date_recorded
    FROM enrollments e
    JOIN students st ON st.id = e.student_id
    JOIN sections sec ON sec.id = e.section_id
    JOIN subjects sub ON sub.id = e.subject_id AND sub.course_code = 'BSIS' AND sub.year_level = 4
    JOIN academic_years ay ON ay.id = e.academic_year_id
    JOIN semesters sem ON sem.id = e.semester_id
    LEFT JOIN faculty f ON f.id = e.faculty_id
    LEFT JOIN grade_records gr ON gr.enrollment_id = e.id
    WHERE $whereSql
    ORDER BY ay.year_label DESC, sem.sort_order DESC, sec.section_code ASC, sub.code ASC, st.last_name ASC
");
$stmt->execute($params);
$records = $stmt->fetchAll();

// Recent grade history audit trail (strictly BSIS 4th Year)
$historyLogs = $pdo->query("
    SELECT gh.*, st.student_no, st.first_name, st.last_name, sec.name AS section_name, sub.code AS subject_code, u.full_name AS changed_by_name
    FROM grade_history gh
    JOIN grade_records gr ON gr.id = gh.grade_record_id
    JOIN students st ON st.id = gr.student_id AND st.course_code = 'BSIS' AND st.year_level = 4
    JOIN sections sec ON sec.id = gr.section_id
    JOIN subjects sub ON sub.id = gr.subject_id
    LEFT JOIN users u ON u.id = gh.changed_by
    ORDER BY gh.changed_at DESC
    LIMIT 15
")->fetchAll();

$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.id, s.name, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order')->fetchAll();
$subjects = $pdo->query("SELECT id, code, name FROM subjects WHERE course_code = 'BSIS' AND year_level = 4 ORDER BY code")->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Grade Management</h2>
        <p><?= e(PROGRAM_NAME) ?> — Encode and manage authorized grades for Sections A, B, and C. Passing grade: <strong><?= number_format($passingGrade, 2) ?></strong>.</p>
    </div>
    <div style="display:flex;gap:8px;">
        <a href="index.php?page=reports&report_type=student_transcript" class="btn btn-gold">Print Student Grade Sheets (All Semesters)</a>
        <a href="index.php?page=reports&report_type=grades" class="btn btn-outline">Export Grade Report</a>
    </div>
</div>

<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="grades">
    <div class="form-group">
        <label>Academic Year</label>
        <select name="academic_year_id" class="form-control">
            <option value="">All Academic Years</option>
            <?php foreach ($academicYears as $ay): ?>
                <option value="<?= $ay['id'] ?>" <?= (string)$ayFilter === (string)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Semester</label>
        <select name="semester_id" class="form-control">
            <option value="">All Semesters</option>
            <?php foreach ($semesters as $sem): ?>
                <option value="<?= $sem['id'] ?>" <?= (string)$semFilter === (string)$sem['id'] ? 'selected' : '' ?>><?= e($sem['year_label'] . ' - ' . $sem['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Authorized Section</label>
        <select name="section_id" class="form-control">
            <option value="">All Sections (A, B, C)</option>
            <?php foreach ($authorizedSections as $sec): ?>
                <option value="<?= $sec['id'] ?>" <?= (string)$secFilter === (string)$sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>BSIS Subject</label>
        <select name="subject_id" class="form-control">
            <option value="">All BSIS 4th Year Subjects</option>
            <?php foreach ($subjects as $sb): ?>
                <option value="<?= $sb['id'] ?>" <?= (string)$subjFilter === (string)$sb['id'] ? 'selected' : '' ?>><?= e($sb['code'] . ' - ' . $sb['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="index.php?page=grades" class="btn btn-outline">Reset</a>
    </div>
</form>

<div class="card">
    <div class="card-header"><h3>BSIS 4th Year Enrolled Grade Records (<?= count($records) ?>)</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Section</th>
                    <th>Subject</th>
                    <th>Period</th>
                    <th>Units</th>
                    <th>Faculty</th>
                    <th>Final Grade</th>
                    <th>Remarks</th>
                    <?php if ($canManage): ?><th>Encode / Update</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr><td colspan="9" style="text-align:center;padding:20px;color:var(--text-muted);">No BSIS 4th Year grade records match your filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td><a href="index.php?page=student_profile&id=<?= $r['student_id'] ?>&tab=grades"><strong><?= e($r['student_no']) ?></strong> — <?= e($r['last_name'] . ', ' . $r['first_name']) ?></a></td>
                            <td><span class="badge badge-gold">Section <?= e($r['section_code']) ?></span></td>
                            <td><strong><?= e($r['subject_code']) ?></strong> — <?= e($r['subject_name']) ?></td>
                            <td><?= e($r['year_label'] . ' • ' . $r['semester_name']) ?></td>
                            <td><?= number_format((float)$r['units'], 1) ?></td>
                            <td><?= e(trim(($r['fac_first'] ?? '') . ' ' . ($r['fac_last'] ?? '')) ?: 'TBA') ?></td>
                            <td><strong><?= $r['final_grade'] !== null ? number_format((float)$r['final_grade'], 2) : '—' ?></strong></td>
                            <td>
                                <?php if ($r['remarks']): ?>
                                    <span class="badge <?= $r['remarks'] === 'Passed' ? 'badge-success' : 'badge-danger' ?>"><?= e($r['remarks']) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Pending</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                            <td>
                                <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="save_grade">
                                    <input type="hidden" name="enrollment_id" value="<?= $r['enrollment_id'] ?>">
                                    <input type="number" step="0.01" min="0" max="100" name="final_grade" class="form-control" style="width:85px;padding:5px 8px;" required value="<?= $r['final_grade'] !== null ? e((string)$r['final_grade']) : '' ?>" placeholder="0-100">
                                    <input type="text" name="reason" class="form-control" style="width:120px;padding:5px 8px;" placeholder="Reason (opt)">
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Grade Change History &amp; Audit Trail</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Timestamp</th><th>Student</th><th>Section</th><th>Subject</th><th>Old Grade</th><th>New Grade</th><th>Remarks</th><th>Reason</th><th>Changed By</th></tr></thead>
            <tbody>
                <?php if (empty($historyLogs)): ?>
                    <tr><td colspan="9" style="text-align:center;padding:16px;color:var(--text-muted);">No grade modifications logged yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($historyLogs as $gh): ?>
                        <tr>
                            <td><?= e($gh['changed_at']) ?></td>
                            <td><strong><?= e($gh['student_no']) ?></strong> — <?= e($gh['last_name'] . ', ' . $gh['first_name']) ?></td>
                            <td><?= e($gh['section_name']) ?></td>
                            <td><?= e($gh['subject_code']) ?></td>
                            <td><?= $gh['old_grade'] !== null ? number_format((float)$gh['old_grade'], 2) : '—' ?></td>
                            <td><strong><?= number_format((float)$gh['new_grade'], 2) ?></strong></td>
                            <td><span class="badge <?= $gh['new_remarks'] === 'Passed' ? 'badge-success' : 'badge-danger' ?>"><?= e($gh['new_remarks']) ?></span></td>
                            <td><?= e($gh['reason'] ?: '—') ?></td>
                            <td><?= e($gh['changed_by_name'] ?: 'System') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
