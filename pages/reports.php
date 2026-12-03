<?php
require_permission('reports.view');
$pdo = get_db();
$user = current_user();
$pageTitle = 'BSIS 4th Year Reports & Exports';

$reportType = $_GET['report_type'] ?? 'master_list';
$ayId = $_GET['academic_year_id'] ?? '';
$semId = $_GET['semester_id'] ?? '';
$sectionId = $_GET['section_id'] ?? '';
$studentId = (int)($_GET['student_id'] ?? 0);
$search = trim($_GET['q'] ?? '');
$export = $_GET['export'] ?? '';

$reportTitles = [
    'master_list'        => 'BSIS 4th Year Student Master List Report',
    'student_profile'    => 'BSIS 4th Year Student Profile Report',
    'student_transcript' => 'BSIS 4th Year Individual Student Semester Grade Report',
    'grades'             => 'BSIS 4th Year Academic Grade Report',
    'semester_grades'   => 'BSIS 4th Year Semester Grade Report',
    'attendance'        => 'BSIS 4th Year Attendance Report',
    'academic_history'  => 'BSIS 4th Year Student Academic History Report',
    'passing_failing'   => 'BSIS 4th Year Passing and Failing Report',
    'section_perf'      => 'Section A vs. B vs. C Performance Comparison Report',
    'subject_perf'      => 'BSIS 4th Year Subject Performance Report',
    'analytics'         => 'BSIS 4th Year Historical Academic Analytics Report',
    'monitoring'        => 'BSIS 4th Year Students Requiring Academic Attention Report',
];
if (!isset($reportTitles[$reportType])) {
    $reportType = 'master_list';
}
$currentTitle = $reportTitles[$reportType];

$scopeSql = build_bsis_student_scope_sql('st');
$headers = [];
$rows = [];
$transcriptStudents = [];

if ($reportType === 'student_transcript') {
    $headers = ['Student ID', 'Student Name', 'Section', 'Academic Year', 'Semester', 'Subject Code', 'Subject Description', 'Units', 'Final Grade', 'Remarks'];
    $stuSql = "SELECT st.id, st.student_no, st.first_name, st.middle_name, st.last_name, st.suffix,
                      st.academic_status, st.enrollment_status, sec.name AS section_name, sec.section_code
               FROM students st
               JOIN sections sec ON sec.id = st.section_id
               WHERE $scopeSql";
    $sp = [];
    if ($studentId > 0) {
        $stuSql .= ' AND st.id = ?';
        $sp[] = $studentId;
    }
    if ($sectionId !== '') {
        $stuSql .= ' AND st.section_id = ?';
        $sp[] = (int)$sectionId;
    }
    if ($search !== '') {
        $stuSql .= ' AND (st.student_no LIKE ? OR st.first_name LIKE ? OR st.last_name LIKE ?)';
        $sp[] = "%$search%";
        $sp[] = "%$search%";
        $sp[] = "%$search%";
    }
    $stuSql .= ' ORDER BY sec.section_code ASC, st.last_name ASC, st.first_name ASC';
    $stuStmt = $pdo->prepare($stuSql);
    $stuStmt->execute($sp);
    $matchedStudents = $stuStmt->fetchAll();

    // Build strict Academic Year & Semester filter for grade_records
    $grWhere = ['gr.student_id = ?'];
    if ($ayId !== '') {
        $grWhere[] = 'gr.academic_year_id = ?';
    }
    if ($semId !== '') {
        $grWhere[] = 'gr.semester_id = ?';
    }
    $grWhereSql = implode(' AND ', $grWhere);

    $grStmt = $pdo->prepare("
        SELECT gr.*, sub.code AS subj_code, sub.name AS subj_name,
               ay.year_label, sem.name AS sem_name, sem.sort_order
        FROM grade_records gr
        JOIN subjects sub ON sub.id = gr.subject_id AND sub.course_code = 'BSIS' AND sub.year_level = 4
        JOIN academic_years ay ON ay.id = gr.academic_year_id
        JOIN semesters sem ON sem.id = gr.semester_id
        WHERE $grWhereSql
        ORDER BY ay.year_label ASC, sem.sort_order ASC, sub.code ASC
    ");

    // Resolve selected period label when AY or Semester is chosen
    $selectedPeriodLabel = 'All Semesters';
    if ($semId !== '') {
        $semInfoStmt = $pdo->prepare('SELECT ay.year_label, s.name AS sem_name FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id WHERE s.id = ?');
        $semInfoStmt->execute([(int)$semId]);
        if ($si = $semInfoStmt->fetch()) {
            $selectedPeriodLabel = $si['sem_name'] . ' — S.Y. ' . $si['year_label'];
        }
    } elseif ($ayId !== '') {
        $ayInfoStmt = $pdo->prepare('SELECT year_label FROM academic_years WHERE id = ?');
        $ayInfoStmt->execute([(int)$ayId]);
        if ($ayLbl = $ayInfoStmt->fetchColumn()) {
            $selectedPeriodLabel = 'S.Y. ' . $ayLbl . ' (All Semesters)';
        }
    }

    // Require an individual student selection (or search match) before rendering individual printable report,
    // or if multiple students match, only include those with grades in the selected semester when AY/Sem is filtered.
    foreach ($matchedStudents as $stu) {
        $grParams = [(int)$stu['id']];
        if ($ayId !== '') {
            $grParams[] = (int)$ayId;
        }
        if ($semId !== '') {
            $grParams[] = (int)$semId;
        }
        $grStmt->execute($grParams);
        $stuGrades = $grStmt->fetchAll();

        // If filtering by specific AY/Sem and no specific student was picked, skip students with no grades in that period
        if (($ayId !== '' || $semId !== '') && $studentId === 0 && $search === '' && empty($stuGrades)) {
            continue;
        }

        $terms = [];
        $cumWeighted = 0.0;
        $cumUnits = 0.0;
        $totalSubjects = 0;
        $passedCount = 0;
        $failedCount = 0;

        foreach ($stuGrades as $g) {
            $termKey = $g['year_label'] . ' — ' . $g['sem_name'];
            if (!isset($terms[$termKey])) {
                $terms[$termKey] = [
                    'year_label' => $g['year_label'],
                    'sem_name'   => $g['sem_name'],
                    'grades'     => [],
                    'units'      => 0.0,
                    'weighted'   => 0.0,
                    'gwa'        => 0.0,
                    'passed'     => 0,
                    'failed'     => 0,
                    'remarks'    => 'Passed All Enrolled Subjects',
                ];
            }
            $u = (float)$g['units'];
            $fg = (float)$g['final_grade'];
            $terms[$termKey]['grades'][] = $g;
            $terms[$termKey]['units'] += $u;
            $terms[$termKey]['weighted'] += ($fg * $u);
            if ($g['remarks'] === 'Passed') {
                $terms[$termKey]['passed']++;
                $passedCount++;
            } else {
                $terms[$termKey]['failed']++;
                $failedCount++;
            }
            $totalSubjects++;
            $cumUnits += $u;
            $cumWeighted += ($fg * $u);

            $rows[] = [
                $stu['student_no'],
                format_student_name($stu),
                $stu['section_name'],
                $g['year_label'],
                $g['sem_name'],
                $g['subj_code'],
                $g['subj_name'],
                number_format($u, 1),
                number_format($fg, 2),
                $g['remarks'],
            ];
        }
        foreach ($terms as &$t) {
            $t['gwa'] = $t['units'] > 0 ? round($t['weighted'] / $t['units'], 2) : 0.0;
            $t['remarks'] = $t['failed'] > 0
                ? sprintf('%d Failed Subject(s) — Requires Academic Attention', $t['failed'])
                : 'All Subjects Passed';
        }
        unset($t);

        $transcriptStudents[] = [
            'student'        => $stu,
            'terms'          => $terms,
            'total_subjects' => $totalSubjects,
            'cum_units'      => $cumUnits,
            'cum_gwa'        => $cumUnits > 0 ? round($cumWeighted / $cumUnits, 2) : null,
            'period_label'   => $selectedPeriodLabel,
            'overall_remark' => $totalSubjects === 0
                ? 'No Grades Recorded for Selected Period'
                : ($failedCount > 0 ? sprintf('%d Failed Subject(s) — Requires Academic Attention', $failedCount) : 'All Subjects Passed'),
        ];
    }
} elseif ($reportType === 'master_list' || $reportType === 'student_profile') {
    $headers = ['Student ID', 'Full Name', 'Sex', 'Course', 'Year Level', 'Authorized Section', 'Academic Status', 'Enrollment Status', 'Email'];
    $sql = "SELECT st.student_no, st.last_name, st.first_name, st.middle_name, st.suffix, st.sex,
                   sec.name AS section_name, st.academic_status, st.enrollment_status, st.email
            FROM students st
            JOIN sections sec ON sec.id = st.section_id
            WHERE $scopeSql";
    $p = [];
    if ($studentId && $reportType === 'student_profile') {
        $sql .= ' AND st.id = ?';
        $p[] = $studentId;
    }
    if ($sectionId !== '') {
        $sql .= ' AND st.section_id = ?';
        $p[] = (int)$sectionId;
    }
    if ($search !== '') {
        $sql .= ' AND (st.student_no LIKE ? OR st.first_name LIKE ? OR st.last_name LIKE ?)';
        $p[] = "%$search%";
        $p[] = "%$search%";
        $p[] = "%$search%";
    }
    $sql .= ' ORDER BY sec.section_code ASC, st.last_name ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [$r['student_no'], format_student_name($r), $r['sex'], 'BSIS', '4th Year', $r['section_name'], $r['academic_status'], $r['enrollment_status'], $r['email']];
    }
} elseif (in_array($reportType, ['grades', 'semester_grades', 'passing_failing'], true)) {
    $headers = ['Student ID', 'Student Name', 'Section', 'Subject Code', 'Subject Name', 'Academic Year', 'Semester', 'Units', 'Final Grade', 'Remarks'];
    $sql = "SELECT st.student_no, st.first_name, st.last_name, sec.name AS section_name,
                   sub.code AS subj_code, sub.name AS subj_name, ay.year_label, sem.name AS sem_name,
                   gr.units, gr.final_grade, gr.remarks
            FROM grade_records gr
            JOIN students st ON st.id = gr.student_id
            JOIN sections sec ON sec.id = st.section_id
            JOIN subjects sub ON sub.id = gr.subject_id AND sub.course_code = 'BSIS' AND sub.year_level = 4
            JOIN academic_years ay ON ay.id = gr.academic_year_id
            JOIN semesters sem ON sem.id = gr.semester_id
            WHERE $scopeSql";
    $p = [];
    if ($ayId !== '') {
        $sql .= ' AND gr.academic_year_id = ?';
        $p[] = (int)$ayId;
    }
    if ($semId !== '') {
        $sql .= ' AND gr.semester_id = ?';
        $p[] = (int)$semId;
    }
    if ($sectionId !== '') {
        $sql .= ' AND st.section_id = ?';
        $p[] = (int)$sectionId;
    }
    if ($search !== '') {
        $sql .= ' AND (st.student_no LIKE ? OR st.last_name LIKE ? OR sub.code LIKE ?)';
        $p[] = "%$search%";
        $p[] = "%$search%";
        $p[] = "%$search%";
    }
    $sql .= ' ORDER BY ay.year_label DESC, sem.sort_order DESC, sec.section_code ASC, st.last_name ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [$r['student_no'], $r['last_name'] . ', ' . $r['first_name'], $r['section_name'], $r['subj_code'], $r['subj_name'], $r['year_label'], $r['sem_name'], $r['units'], number_format((float)$r['final_grade'], 2), $r['remarks']];
    }
} elseif ($reportType === 'attendance') {
    $headers = ['Student ID', 'Student Name', 'Section', 'Present Days', 'Absent Days', 'Excused Days', 'Total Recorded', 'Attendance %'];
    $sql = "SELECT st.student_no, st.first_name, st.last_name, sec.name AS section_name,
                   SUM(CASE WHEN ar.status='Present' THEN 1 ELSE 0 END) AS present_d,
                   SUM(CASE WHEN ar.status='Absent' THEN 1 ELSE 0 END) AS absent_d,
                   SUM(CASE WHEN ar.status='Excused' THEN 1 ELSE 0 END) AS excused_d,
                   COUNT(*) AS total_d,
                   ROUND((SUM(CASE WHEN ar.status='Present' THEN 1.0 ELSE 0.0 END)/COUNT(*))*100.0, 1) AS pct
            FROM attendance_records ar
            JOIN students st ON st.id = ar.student_id
            JOIN sections sec ON sec.id = st.section_id
            WHERE $scopeSql";
    $p = [];
    if ($ayId !== '') {
        $sql .= ' AND ar.academic_year_id = ?';
        $p[] = (int)$ayId;
    }
    if ($semId !== '') {
        $sql .= ' AND ar.semester_id = ?';
        $p[] = (int)$semId;
    }
    if ($sectionId !== '') {
        $sql .= ' AND st.section_id = ?';
        $p[] = (int)$sectionId;
    }
    $sql .= ' GROUP BY st.id, st.student_no, st.first_name, st.last_name, sec.name ORDER BY pct ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [$r['student_no'], $r['last_name'] . ', ' . $r['first_name'], $r['section_name'], $r['present_d'], $r['absent_d'], $r['excused_d'], $r['total_d'], $r['pct'] . '%'];
    }
} elseif ($reportType === 'academic_history') {
    $headers = ['Student ID', 'Student Name', 'Section', 'Academic Year', 'Semester', 'Subjects', 'Units', 'Semester GWA'];
    $sql = "SELECT st.student_no, st.first_name, st.last_name, sec.name AS section_name,
                   ay.year_label, sem.name AS sem_name, COUNT(*) AS subjs, SUM(gr.units) AS units,
                   ROUND(SUM(gr.final_grade*gr.units)/NULLIF(SUM(gr.units),0), 2) AS gwa
            FROM grade_records gr
            JOIN students st ON st.id = gr.student_id
            JOIN sections sec ON sec.id = st.section_id
            JOIN academic_years ay ON ay.id = gr.academic_year_id
            JOIN semesters sem ON sem.id = gr.semester_id
            WHERE $scopeSql";
    $p = [];
    if ($sectionId !== '') {
        $sql .= ' AND st.section_id = ?';
        $p[] = (int)$sectionId;
    }
    $sql .= ' GROUP BY st.id, st.student_no, st.first_name, st.last_name, sec.name, ay.year_label, sem.name, sem.sort_order ORDER BY sec.section_code, st.last_name, ay.year_label, sem.sort_order';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [$r['student_no'], $r['last_name'] . ', ' . $r['first_name'], $r['section_name'], $r['year_label'], $r['sem_name'], $r['subjs'], $r['units'], number_format((float)$r['gwa'], 2)];
    }
} elseif ($reportType === 'section_perf') {
    $headers = ['Section', 'Registered Students', 'Grade Records', 'Average Grade', 'Pass Rate %', 'Fail Rate %', 'Attendance %', 'Attention Cases'];
    foreach (get_section_comparison($pdo, ['academic_year_id' => $ayId, 'semester_id' => $semId, 'section_id' => $sectionId]) as $r) {
        $rows[] = [$r['section_name'], $r['student_count'], $r['grade_count'], number_format($r['avg_grade'], 2), $r['pass_rate'] . '%', $r['fail_rate'] . '%', $r['attendance_pct'] . '%', $r['attention_count']];
    }
} elseif ($reportType === 'subject_perf') {
    $headers = ['Subject Code', 'Subject Name', 'Records', 'Avg Grade', 'Min', 'Max', 'Passed', 'Failed', 'Failure Rate %'];
    foreach (get_subject_performance($pdo, ['academic_year_id' => $ayId, 'semester_id' => $semId, 'section_id' => $sectionId]) as $r) {
        $rows[] = [$r['subject_code'], $r['subject_name'], $r['total_students'], $r['avg_grade'], $r['min_grade'], $r['max_grade'], $r['pass_count'], $r['fail_count'], $r['failure_rate'] . '%'];
    }
} elseif ($reportType === 'analytics') {
    $headers = ['Academic Year', 'Semester', 'Total Grade Records', 'Average Grade', 'Passed', 'Failed', 'Pass Rate %'];
    foreach (get_historical_grade_trends($pdo, ['section_id' => $sectionId]) as $r) {
        $rows[] = [$r['year_label'], $r['semester_name'], $r['total_records'], $r['avg_grade'], $r['pass_count'], $r['fail_count'], $r['pass_rate'] . '%'];
    }
} elseif ($reportType === 'monitoring') {
    $headers = ['Student ID', 'Student Name', 'Program & Year', 'Section', 'Classification', 'Case Status', 'Triggered Conditions'];
    $sql = "SELECT am.*, st.student_no, st.first_name, st.last_name, sec.name AS section_name
            FROM academic_monitoring am
            JOIN students st ON st.id = am.student_id
            JOIN sections sec ON sec.id = st.section_id
            WHERE $scopeSql AND am.classification != 'Normal Monitoring'";
    $p = [];
    if ($sectionId !== '') {
        $sql .= ' AND st.section_id = ?';
        $p[] = (int)$sectionId;
    }
    $sql .= ' ORDER BY am.classification, sec.section_code, st.last_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    foreach ($stmt->fetchAll() as $r) {
        $conds = implode('; ', json_decode($r['triggered_conditions'] ?? '[]', true) ?: []);
        $rows[] = [$r['student_no'], $r['last_name'] . ', ' . $r['first_name'], 'BSIS • 4th Year', $r['section_name'], $r['classification'], $r['case_status'], $conds];
    }
}

// Handle Exports
if ($export === 'csv') {
    log_audit((int)$user['id'], $user['username'], 'EXPORT_CSV', 'Reports', $reportType, "Exported $currentTitle as CSV");
    export_csv("chmsu_sis_bsis4_{$reportType}_" . date('Ymd') . '.csv', $headers, $rows);
} elseif ($export === 'excel') {
    log_audit((int)$user['id'], $user['username'], 'EXPORT_EXCEL', 'Reports', $reportType, "Exported $currentTitle as Excel");
    export_excel_xls("chmsu_sis_bsis4_{$reportType}_" . date('Ymd') . '.xls', $currentTitle, 'BSIS 4th Year – Sections A, B, and C', $headers, $rows);
}

$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.id, s.name, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order')->fetchAll();
$authorizedSections = get_authorized_sections($pdo);
$studentOptions = $pdo->query("
    SELECT st.id, st.student_no, st.first_name, st.last_name, sec.section_code
    FROM students st
    JOIN sections sec ON sec.id = st.section_id
    WHERE $scopeSql
    ORDER BY sec.section_code ASC, st.last_name ASC
")->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="print-header">
    <?= render_chmsu_seal(56) ?>
    <div>
        <h2 style="margin:0;color:#006837;"><?= e(INSTITUTION_NAME) ?></h2>
        <div style="font-size:13px;font-weight:700;color:#004d26;margin-top:2px;">Student Information System (CHMSU SIS) • <?= e(PROGRAM_NAME) ?></div>
        <div style="font-size:14px;font-weight:700;margin-top:6px;"><?= e($currentTitle) ?></div>
        <div style="font-size:12px;color:#555;">Generated on <?= date('F d, Y h:i A') ?> • Prepared by <?= e($user['full_name']) ?></div>
    </div>
</div>

<div class="page-header no-print">
    <div>
        <h2>BSIS 4th Year Reports &amp; Exports</h2>
        <p><?= e(PROGRAM_NAME) ?> — Generate printable PDF, Excel (.xls), and CSV reports restricted to Sections A, B, and C.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        <a href="<?= e(build_query_url(['export' => 'excel'])) ?>" class="btn btn-gold">Export Excel</a>
        <a href="<?= e(build_query_url(['export' => 'csv'])) ?>" class="btn btn-outline">Export CSV</a>
    </div>
</div>

<form method="GET" action="index.php" class="filter-bar no-print">
    <input type="hidden" name="page" value="reports">
    <div class="form-group" style="min-width:250px;">
        <label>Report Type</label>
        <select name="report_type" class="form-control">
            <?php foreach ($reportTitles as $k => $lbl): ?>
                <option value="<?= $k ?>" <?= $reportType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group"><label>Academic Year</label><select name="academic_year_id" class="form-control"><option value="">All</option><?php foreach ($academicYears as $ay): ?><option value="<?= $ay['id'] ?>" <?= (string)$ayId === (string)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label>Semester</label><select name="semester_id" class="form-control"><option value="">All</option><?php foreach ($semesters as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$semId === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['year_label'] . ' - ' . $s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label>Authorized Section</label><select name="section_id" class="form-control"><option value="">All Sections (A, B, C)</option><?php foreach ($authorizedSections as $sc): ?><option value="<?= $sc['id'] ?>" <?= (string)$sectionId === (string)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group" style="min-width:210px;">
        <label>Student (For Grade Sheet)</label>
        <select name="student_id" class="form-control">
            <option value="">All BSIS 4th Year Students</option>
            <?php foreach ($studentOptions as $so): ?>
                <option value="<?= $so['id'] ?>" <?= $studentId === (int)$so['id'] ? 'selected' : '' ?>><?= e($so['student_no'] . ' — ' . $so['last_name'] . ', ' . $so['first_name'] . ' (Sec ' . $so['section_code'] . ')') ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group"><label>Search</label><input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Student ID / Name..."></div>
    <button type="submit" class="btn btn-primary">Generate</button>
</form>

<?php if ($reportType === 'student_transcript'): ?>
    <?php if ($studentId === 0 && $search === '' && $ayId === '' && $semId === ''): ?>
        <div class="alert alert-info no-print">
            <strong>Tip:</strong> Select a specific <strong>Academic Year</strong>, <strong>Semester</strong>, and <strong>Student</strong> above (or search by Student ID/Name) to generate and print an individual semester grade report.
        </div>
    <?php endif; ?>
    <?php if (empty($transcriptStudents)): ?>
        <div class="card"><div class="card-body" style="text-align:center;padding:24px;color:var(--text-muted);">No BSIS 4th Year grade records found for the selected student, academic year, and semester.</div></div>
    <?php else: ?>
        <?php foreach ($transcriptStudents as $ts): $stu = $ts['student']; ?>
        <div class="card" style="page-break-inside:avoid;">
            <div class="card-header">
                <div>
                    <h3 style="margin:0;">Academic Grade Report — <?= e(format_student_name($stu)) ?> <span style="color:var(--text-muted);font-weight:600;">(<?= e($stu['student_no']) ?>)</span></h3>
                    <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
                        Period: <strong><?= e($ts['period_label']) ?></strong>
                    </div>
                </div>
                <span class="badge badge-gold"><?= e($stu['section_name']) ?></span>
            </div>
            <div class="card-body">
                <div class="sis-info-box">
                    <div class="sis-info-label">Student ID &amp; Name:</div>
                    <div class="sis-info-value"><strong><?= e($stu['student_no']) ?></strong> — <?= e(format_student_name($stu)) ?></div>
                    <div class="sis-info-label">Program:</div>
                    <div class="sis-info-value"><?= e(PROGRAM_NAME) ?> (BSIS)</div>
                    <div class="sis-info-label">Year Level &amp; Section:</div>
                    <div class="sis-info-value">4th Year • <?= e($stu['section_name']) ?></div>
                    <div class="sis-info-label">Academic Period:</div>
                    <div class="sis-info-value"><?= e($ts['period_label']) ?></div>
                </div>

                <?php if (empty($ts['terms'])): ?>
                    <p style="color:var(--text-muted);margin:12px 0;text-align:center;">No grade records encoded for <?= e($ts['period_label']) ?>.</p>
                <?php else: ?>
                    <?php foreach ($ts['terms'] as $termLabel => $term): ?>
                        <div style="margin-bottom:16px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin:10px 4px 6px;">
                                <strong style="color:var(--text-main);font-size:14px;"><?= e($term['sem_name']) ?> of S.Y. <?= e($term['year_label']) ?></strong>
                            </div>
                            <div class="sis-table-box">
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th style="width:130px;">Subject Code</th>
                                                <th>Subject Description</th>
                                                <th style="width:80px;text-align:center;">Units</th>
                                                <th style="width:110px;text-align:center;">Final Grade</th>
                                                <th style="width:110px;text-align:center;">Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($term['grades'] as $g): ?>
                                                <tr>
                                                    <td><strong><?= e($g['subj_code']) ?></strong></td>
                                                    <td><?= e($g['subj_name']) ?></td>
                                                    <td style="text-align:center;"><?= number_format((float)$g['units'], 1) ?></td>
                                                    <td style="text-align:center;"><strong><?= number_format((float)$g['final_grade'], 2) ?></strong></td>
                                                    <td style="text-align:center;"><span class="badge <?= $g['remarks'] === 'Passed' ? 'badge-success' : 'badge-danger' ?>"><?= e($g['remarks']) ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- SUMMARY SECTION -->
                <div style="margin-top:18px;padding:14px 18px;background:#f8f9fb;border:1px solid #e5e7eb;border-radius:12px;">
                    <div style="font-size:13px;font-weight:800;color:var(--chmsu-green-900);letter-spacing:0.4px;margin-bottom:10px;">SUMMARY:</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;font-size:13px;">
                        <div><span style="color:var(--text-muted);">Total Subjects:</span> <strong><?= (int)$ts['total_subjects'] ?></strong></div>
                        <div><span style="color:var(--text-muted);">Total Units:</span> <strong><?= number_format($ts['cum_units'], 1) ?></strong></div>
                        <div><span style="color:var(--text-muted);">Semester GWA:</span> <strong><?= $ts['cum_gwa'] !== null ? number_format($ts['cum_gwa'], 2) : 'N/A' ?></strong></div>
                        <div><span style="color:var(--text-muted);">Semester Academic Remarks:</span> <strong><?= e($ts['overall_remark']) ?></strong></div>
                    </div>
                </div>

                <!-- SIGNATURE SECTION -->
                <div style="margin-top:22px;padding-top:16px;border-top:1px dashed #cbd5e1;">
                    <div style="font-size:12.5px;font-weight:800;color:var(--text-main);letter-spacing:0.4px;margin-bottom:18px;">SIGNATURE SECTION:</div>
                    <div style="display:grid;grid-template-columns:repeat(4,minmax(140px,1fr));gap:18px;font-size:12.5px;">
                        <div>
                            <div style="color:var(--text-muted);font-size:11px;margin-bottom:20px;">Prepared by:</div>
                            <div style="border-top:1px solid #374151;padding-top:4px;font-weight:700;"><?= e($user['full_name']) ?></div>
                            <div style="font-size:11px;color:var(--text-muted);"><?= e($user['role_name']) ?></div>
                        </div>
                        <div>
                            <div style="color:var(--text-muted);font-size:11px;margin-bottom:20px;">Checked by:</div>
                            <div style="border-top:1px solid #374151;padding-top:4px;font-weight:700;">Program Chairperson / Adviser</div>
                            <div style="font-size:11px;color:var(--text-muted);">BSIS Program</div>
                        </div>
                        <div>
                            <div style="color:var(--text-muted);font-size:11px;margin-bottom:20px;">Authorized Signature:</div>
                            <div style="border-top:1px solid #374151;padding-top:4px;font-weight:700;">University Registrar / Dean</div>
                            <div style="font-size:11px;color:var(--text-muted);"><?= e(INSTITUTION_SHORT) ?></div>
                        </div>
                        <div>
                            <div style="color:var(--text-muted);font-size:11px;margin-bottom:20px;">Date Printed:</div>
                            <div style="border-top:1px solid #374151;padding-top:4px;font-weight:700;"><?= date('F d, Y') ?></div>
                            <div style="font-size:11px;color:var(--text-muted);"><?= date('h:i A') ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
<?php else: ?>
<div class="card">
    <div class="card-header">
        <h3><?= e($currentTitle) ?> (<?= count($rows) ?> rows)</h3>
        <span style="font-size:12px;color:var(--text-muted);">BSIS 4th Year • <?= e(INSTITUTION_SHORT) ?> • <?= date('Y-m-d') ?></span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?= count($headers) ?>" style="text-align:center;padding:24px;color:var(--text-muted);">No BSIS 4th Year records found for this report.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr><?php foreach ($row as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
