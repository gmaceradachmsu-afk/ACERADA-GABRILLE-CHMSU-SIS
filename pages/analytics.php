<?php
require_permission('analytics.view');
$pdo = get_db();
$pageTitle = 'BSIS 4th Year Historical Data Analytics';

// Strictly restricted filters: Academic Year, Semester, and Section (A, B, C)
$filters = [
    'academic_year_id' => $_GET['academic_year_id'] ?? '',
    'semester_id'      => $_GET['semester_id'] ?? '',
    'section_id'       => $_GET['section_id'] ?? '',
];

$authorizedSections = get_authorized_sections($pdo);

// Support quick section_code filter ('A', 'B', 'C') as well
if (!empty($_GET['section_code']) && in_array($_GET['section_code'], ['A', 'B', 'C'], true)) {
    foreach ($authorizedSections as $sec) {
        if ($sec['section_code'] === $_GET['section_code']) {
            $filters['section_id'] = (string)$sec['id'];
            break;
        }
    }
}

$kpis = get_dashboard_kpis($pdo, $filters);
$gradeTrends = get_historical_grade_trends($pdo, $filters);
$attTrends = get_attendance_trends($pdo, $filters);
$subjPerf = get_subject_performance($pdo, $filters);
// Always compute full Section A vs B vs C comparison for the comparison chart/table (respecting AY & Semester filters)
$sectionCompFilters = [
    'academic_year_id' => $filters['academic_year_id'],
    'semester_id'      => $filters['semester_id'],
];
$sectionComp = get_section_comparison($pdo, $sectionCompFilters);
$lowAtt = get_low_attendance_students($pdo, $filters);

// Historical Comparison: Latest 2 Semesters
$semCount = count($gradeTrends);
$currTerm = $semCount >= 1 ? $gradeTrends[$semCount - 1] : null;
$prevTerm = $semCount >= 2 ? $gradeTrends[$semCount - 2] : null;
$termDelta = ($currTerm && $prevTerm) ? round((float)$currTerm['avg_grade'] - (float)$prevTerm['avg_grade'], 2) : null;

// Students Requiring Academic Attention (strictly BSIS 4th Year Sections A, B, C)
$attStuWhere = [
    'st.is_archived = 0',
    "st.course_code = 'BSIS'",
    'st.year_level = 4',
    "st.section_code IN ('A', 'B', 'C')",
    "am.classification IN ('Needs Attention', 'High Academic Concern')",
];
$attStuParams = [];
if (!empty($filters['section_id'])) {
    $attStuWhere[] = 'st.section_id = ?';
    $attStuParams[] = (int)$filters['section_id'];
}
$attStuStmt = $pdo->prepare("
    SELECT am.*, st.student_no, st.first_name, st.last_name, sec.name AS section_name, sec.section_code
    FROM academic_monitoring am
    JOIN students st ON st.id = am.student_id
    JOIN sections sec ON sec.id = st.section_id
    WHERE " . implode(' AND ', $attStuWhere) . "
    ORDER BY CASE am.classification WHEN 'High Academic Concern' THEN 1 ELSE 2 END, sec.section_code ASC, st.last_name ASC
");
$attStuStmt->execute($attStuParams);
$attentionStudents = $attStuStmt->fetchAll();

// Drilldown if ?drill_subject=ID (strictly BSIS 4th Year students)
$drillSubject = null;
$drillRows = [];
if (!empty($_GET['drill_subject'])) {
    $dSubId = (int)$_GET['drill_subject'];
    $sInfo = $pdo->prepare("SELECT * FROM subjects WHERE id = ? AND course_code = 'BSIS' AND year_level = 4");
    $sInfo->execute([$dSubId]);
    $drillSubject = $sInfo->fetch();
    if ($drillSubject) {
        [$dWhere, $dParams] = build_analytics_filter_sql($filters, 'st', 'gr');
        $dStmt = $pdo->prepare("
            SELECT gr.*, st.id AS sid, st.student_no, st.first_name, st.last_name,
                   sec.name AS section_name, ay.year_label, sem.name AS semester_name
            FROM grade_records gr
            JOIN students st ON st.id = gr.student_id
            JOIN sections sec ON sec.id = st.section_id
            JOIN academic_years ay ON ay.id = gr.academic_year_id
            JOIN semesters sem ON sem.id = gr.semester_id
            WHERE gr.subject_id = ? AND $dWhere
            ORDER BY gr.final_grade ASC
        ");
        $dStmt->execute(array_merge([$dSubId], $dParams));
        $drillRows = $dStmt->fetchAll();
    }
}

$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.id, s.name, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order')->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Historical Data Analytics</h2>
        <p><?= e(PROGRAM_NAME) ?> — Historical grade, attendance, subject, and Section A vs. B vs. C analysis (No AI/ML).</p>
    </div>
    <a href="index.php?page=reports&report_type=analytics" class="btn btn-primary">Generate Analytics Report</a>
</div>

<!-- Restricted Filter Bar: Academic Year, Semester, Section A / B / C -->
<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="analytics">
    <div class="form-group">
        <label>Academic Year</label>
        <select name="academic_year_id" class="form-control">
            <option value="">All Academic Years</option>
            <?php foreach ($academicYears as $ay): ?>
                <option value="<?= $ay['id'] ?>" <?= (string)$filters['academic_year_id'] === (string)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Semester</label>
        <select name="semester_id" class="form-control">
            <option value="">All Semesters</option>
            <?php foreach ($semesters as $s): ?>
                <option value="<?= $s['id'] ?>" <?= (string)$filters['semester_id'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['year_label'] . ' - ' . $s['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Authorized Section</label>
        <select name="section_id" class="form-control">
            <option value="">All Sections (A, B, and C)</option>
            <?php foreach ($authorizedSections as $sc): ?>
                <option value="<?= $sc['id'] ?>" <?= (string)$filters['section_id'] === (string)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <button type="submit" class="btn btn-primary">Apply</button>
        <a href="index.php?page=analytics" class="btn btn-outline">Reset</a>
    </div>
</form>

<!-- Quick Section Filter Pills -->
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px;">
    <a href="<?= e(build_query_url(['section_id' => '', 'section_code' => ''])) ?>" class="btn btn-sm <?= $filters['section_id'] === '' ? 'btn-primary' : 'btn-outline' ?>">All BSIS 4th Year Sections</a>
    <?php foreach ($authorizedSections as $sc): ?>
        <a href="<?= e(build_query_url(['section_id' => $sc['id'], 'section_code' => ''])) ?>" class="btn btn-sm <?= (string)$filters['section_id'] === (string)$sc['id'] ? 'btn-primary' : 'btn-outline' ?>"><?= e($sc['name']) ?></a>
    <?php endforeach; ?>
</div>

<!-- KPI Summary -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Historical Avg Grade</div>
            <div class="kpi-value"><?= number_format($kpis['avg_grade'], 2) ?></div>
            <div class="kpi-sub">BSIS 4th Year Mean</div>
        </div>
    </div>
    <div class="kpi-card gold">
        <div>
            <div class="kpi-label">Semester Comparison</div>
            <div class="kpi-value"><?= $termDelta !== null ? (($termDelta >= 0 ? '+' : '') . number_format($termDelta, 2)) : 'N/A' ?></div>
            <div class="kpi-sub"><?= $currTerm ? e($currTerm['year_label'] . ' ' . $currTerm['semester_name']) : 'Single term' ?></div>
        </div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Passing vs. Failing Rate</div>
            <div class="kpi-value" style="color:var(--success);"><?= $kpis['pass_rate_pct'] ?>% <span style="font-size:14px;color:var(--danger);">/ <?= $kpis['fail_rate_pct'] ?>%</span></div>
            <div class="kpi-sub"><?= $kpis['passing_records'] ?> passed • <?= $kpis['failing_records'] ?> failed</div>
        </div>
    </div>
    <div class="kpi-card info">
        <div>
            <div class="kpi-label">Attendance Analysis</div>
            <div class="kpi-value"><?= number_format($kpis['attendance_pct'], 1) ?>%</div>
            <div class="kpi-sub"><?= count($lowAtt) ?> below <?= e(get_setting('attendance_threshold', '80')) ?>% threshold</div>
        </div>
    </div>
    <div class="kpi-card warning">
        <div>
            <div class="kpi-label">Academic Attention Cases</div>
            <div class="kpi-value"><?= count($attentionStudents) ?></div>
            <div class="kpi-sub">Rule-based flags</div>
        </div>
    </div>
</div>

<!-- Section A vs Section B vs Section C Comparison -->
<div class="card">
    <div class="card-header">
        <h3>1. Section A vs. Section B vs. Section C Performance Comparison</h3>
        <span class="badge badge-gold">BSIS 4th Year Exclusive Comparison</span>
    </div>
    <div class="card-body">
        <div class="grid-2" style="align-items:center;">
            <div class="chart-box"><canvas id="anSectionComp"></canvas></div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Authorized Section</th>
                            <th>Students</th>
                            <th>Avg Grade</th>
                            <th>Pass Rate</th>
                            <th>Fail Rate</th>
                            <th>Attendance</th>
                            <th>Attention</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sectionComp as $sc): ?>
                            <tr>
                                <td><strong><?= e($sc['section_name']) ?></strong></td>
                                <td><?= (int)$sc['student_count'] ?></td>
                                <td><strong><?= number_format($sc['avg_grade'], 2) ?></strong></td>
                                <td style="color:var(--success);font-weight:700;"><?= number_format($sc['pass_rate'], 1) ?>%</td>
                                <td style="color:var(--danger);font-weight:700;"><?= number_format($sc['fail_rate'], 1) ?>%</td>
                                <td><?= number_format($sc['attendance_pct'], 1) ?>%</td>
                                <td><span class="badge <?= $sc['attention_count'] > 0 ? 'badge-warning' : 'badge-success' ?>"><?= (int)$sc['attention_count'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Historical Grade Trends + Semester Performance & Attendance Analysis -->
<div class="grid-2">
    <div class="card">
        <div class="card-header"><h3>2. Academic Performance Trends &amp; Semester Comparisons</h3></div>
        <div class="card-body"><div class="chart-box"><canvas id="anGradeTrend"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header"><h3>3. Attendance Rate Analysis (%)</h3></div>
        <div class="card-body"><div class="chart-box"><canvas id="anAttTrend"></canvas></div></div>
    </div>
</div>

<!-- Semester Comparison Breakdown + Passing/Failing Distribution -->
<div class="grid-2">
    <div class="card">
        <div class="card-header"><h3>4. Historical Semester Performance Summary</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Academic Year</th><th>Semester</th><th>Records</th><th>Avg Grade</th><th>Passed</th><th>Failed</th><th>Pass Rate</th></tr></thead>
                <tbody>
                    <?php foreach ($gradeTrends as $gt): ?>
                        <tr>
                            <td><strong><?= e($gt['year_label']) ?></strong></td>
                            <td><?= e($gt['semester_name']) ?></td>
                            <td><?= (int)$gt['total_records'] ?></td>
                            <td><strong><?= number_format((float)$gt['avg_grade'], 2) ?></strong></td>
                            <td style="color:var(--success);font-weight:700;"><?= (int)$gt['pass_count'] ?></td>
                            <td style="color:var(--danger);font-weight:700;"><?= (int)$gt['fail_count'] ?></td>
                            <td><span class="badge badge-success"><?= number_format((float)$gt['pass_rate'], 1) ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>5. Passing &amp; Failing Rate Distribution</h3></div>
        <div class="card-body"><div class="chart-box"><canvas id="anPassFail"></canvas></div></div>
    </div>
</div>

<!-- Subject Performance Comparisons (Clickable Drill-Down) -->
<div class="card">
    <div class="card-header">
        <h3>6. BSIS 4th Year Subject Performance Comparisons (Click to inspect records)</h3>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>BSIS 4th Year Subject</th><th>Records</th><th>Avg Grade</th><th>Min</th><th>Max</th><th>Passed</th><th>Failed</th><th>Failure Rate</th><th>Inspect</th></tr></thead>
            <tbody>
                <?php if (empty($subjPerf)): ?>
                    <tr><td colspan="9" style="text-align:center;padding:20px;color:var(--text-muted);">No grade records found for the selected filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($subjPerf as $sp): ?>
                        <tr>
                            <td><strong><?= e($sp['subject_code']) ?></strong> — <?= e($sp['subject_name']) ?></td>
                            <td><?= (int)$sp['total_students'] ?></td>
                            <td><strong><?= number_format((float)$sp['avg_grade'], 2) ?></strong></td>
                            <td><?= number_format((float)$sp['min_grade'], 2) ?></td>
                            <td><?= number_format((float)$sp['max_grade'], 2) ?></td>
                            <td style="color:var(--success);font-weight:700;"><?= (int)$sp['pass_count'] ?></td>
                            <td style="color:var(--danger);font-weight:700;"><?= (int)$sp['fail_count'] ?></td>
                            <td><span class="badge <?= (float)$sp['failure_rate'] > 20 ? 'badge-danger' : 'badge-neutral' ?>"><?= number_format((float)$sp['failure_rate'], 1) ?>%</span></td>
                            <td><a href="<?= e(build_query_url(['drill_subject' => $sp['subject_id']])) ?>" class="btn btn-outline btn-sm">Inspect Records</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($drillSubject): ?>
<div class="card" style="border-left:4px solid var(--chmsu-gold-500);">
    <div class="card-header">
        <h3>Underlying BSIS 4th Year Records: <?= e($drillSubject['code'] . ' — ' . $drillSubject['name']) ?></h3>
        <a href="<?= e(build_query_url(['drill_subject' => ''])) ?>" class="btn btn-outline btn-sm">Close Drill-Down</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Student</th><th>Section</th><th>Period</th><th>Final Grade</th><th>Remarks</th></tr></thead>
            <tbody>
                <?php foreach ($drillRows as $dr): ?>
                    <tr>
                        <td><a href="index.php?page=student_profile&id=<?= $dr['sid'] ?>&tab=grades"><strong><?= e($dr['student_no']) ?></strong> — <?= e($dr['last_name'] . ', ' . $dr['first_name']) ?></a></td>
                        <td><span class="badge badge-gold"><?= e($dr['section_name']) ?></span></td>
                        <td><?= e($dr['year_label'] . ' • ' . $dr['semester_name']) ?></td>
                        <td><strong><?= number_format((float)$dr['final_grade'], 2) ?></strong></td>
                        <td><span class="badge <?= $dr['remarks'] === 'Passed' ? 'badge-success' : 'badge-danger' ?>"><?= e($dr['remarks']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Students Requiring Academic Attention & Low Attendance -->
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>7. Students Requiring Academic Attention</h3>
            <a href="index.php?page=monitoring" class="btn btn-outline btn-sm">Open Monitoring</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Student</th><th>Authorized Section</th><th>Classification</th></tr></thead>
                <tbody>
                    <?php if (empty($attentionStudents)): ?>
                        <tr><td colspan="3" style="text-align:center;padding:16px;color:var(--text-muted);">No students flagged in this scope.</td></tr>
                    <?php else: ?>
                        <?php foreach ($attentionStudents as $as): ?>
                            <tr>
                                <td><a href="index.php?page=student_profile&id=<?= $as['student_id'] ?>&tab=monitoring"><strong><?= e($as['student_no']) ?></strong> — <?= e($as['last_name'] . ', ' . $as['first_name']) ?></a></td>
                                <td><?= e($as['section_name']) ?></td>
                                <td><span class="badge <?= $as['classification'] === 'High Academic Concern' ? 'badge-danger' : 'badge-warning' ?>"><?= e($as['classification']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>BSIS 4th Year Students Below Attendance Threshold</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Student</th><th>Section</th><th>Present / Total</th><th>Rate</th></tr></thead>
                <tbody>
                    <?php if (empty($lowAtt)): ?>
                        <tr><td colspan="4" style="text-align:center;padding:16px;color:var(--text-muted);">No students below attendance threshold.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lowAtt as $la): ?>
                            <tr>
                                <td><a href="index.php?page=student_profile&id=<?= $la['student_id'] ?>&tab=attendance"><strong><?= e($la['student_no']) ?></strong> — <?= e($la['last_name'] . ', ' . $la['first_name']) ?></a></td>
                                <td>Section <?= e($la['section_code']) ?></td>
                                <td><?= (int)$la['present_days'] ?> / <?= (int)$la['total_days'] ?> (<?= (int)$la['absent_days'] ?> absent)</td>
                                <td><span class="badge badge-danger"><?= number_format((float)$la['attendance_pct'], 1) ?>%</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const gTrends = <?= json_encode($gradeTrends) ?>;
const aTrends = <?= json_encode($attTrends) ?>;
const sComp = <?= json_encode($sectionComp) ?>;

if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('anSectionComp'), {
        type: 'bar',
        data: {
            labels: sComp.map(r => 'Section ' + r.section_code),
            datasets: [
                { label: 'Avg Grade', data: sComp.map(r => Number(r.avg_grade || 0)), backgroundColor: '#0b4619' },
                { label: 'Pass Rate %', data: sComp.map(r => Number(r.pass_rate || 0)), backgroundColor: '#d4af37' },
                { label: 'Attendance %', data: sComp.map(r => Number(r.attendance_pct || 0)), backgroundColor: '#0284c7' }
            ]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } }
    });

    new Chart(document.getElementById('anGradeTrend'), {
        type: 'line',
        data: {
            labels: gTrends.map(r => r.year_label + ' ' + r.semester_name),
            datasets: [{ label: 'Avg Grade', data: gTrends.map(r => Number(r.avg_grade)), borderColor: '#0b4619', fill: true, backgroundColor: 'rgba(11,70,25,0.1)', tension: 0.3 }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 60, max: 100 } } }
    });

    new Chart(document.getElementById('anAttTrend'), {
        type: 'line',
        data: {
            labels: aTrends.map(r => r.attendance_date),
            datasets: [{ label: 'Attendance %', data: aTrends.map(r => Number(r.attendance_pct)), borderColor: '#0284c7', fill: true, backgroundColor: 'rgba(2,132,199,0.1)', tension: 0.25 }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } }
    });

    new Chart(document.getElementById('anPassFail'), {
        type: 'doughnut',
        data: {
            labels: ['Passing Records (<?= $kpis['pass_rate_pct'] ?>%)', 'Failing Records (<?= $kpis['fail_rate_pct'] ?>%)'],
            datasets: [{
                data: [<?= (int)$kpis['passing_records'] ?>, <?= (int)$kpis['failing_records'] ?>],
                backgroundColor: ['#15803d', '#dc2626']
            }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });
}
</script>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
