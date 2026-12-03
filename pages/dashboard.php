<?php
require_permission('dashboard.view');
$pdo = get_db();
$user = current_user();
$pageTitle = 'BSIS 4th Year Dashboard';

// Strictly restricted filters: Academic Year, Semester, and Authorized Section (A, B, C)
$filters = [
    'academic_year_id' => $_GET['academic_year_id'] ?? '',
    'semester_id'      => $_GET['semester_id'] ?? '',
    'section_id'       => $_GET['section_id'] ?? '',
];

// Faculty role scopes analytics to their assigned BSIS 4th Year classes
$scopedFacultyId = ($user['role_slug'] === 'faculty') ? $user['faculty_id'] : null;

$kpis = get_dashboard_kpis($pdo, $filters, $scopedFacultyId);
$gradeTrends = get_historical_grade_trends($pdo, $filters, $scopedFacultyId);
$attTrends = get_attendance_trends($pdo, $filters, $scopedFacultyId);
$subjPerf = get_subject_performance($pdo, $filters, $scopedFacultyId);
$sectionDist = get_section_distribution($pdo, [], $scopedFacultyId);

// Filter dropdown options (only Academic Years, Semesters, and the 3 Authorized Sections)
$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();
$semesters = $pdo->query('SELECT s.id, s.name, ay.year_label FROM semesters s JOIN academic_years ay ON ay.id = s.academic_year_id ORDER BY ay.year_label DESC, s.sort_order ASC')->fetchAll();
$authorizedSections = get_authorized_sections($pdo);

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2><?= e($user['role_name']) ?> Dashboard — BSIS 4th Year</h2>
        <p><?= e(PROGRAM_NAME) ?> • Exclusive metrics for BSIS 4th Year – Sections A, B, and C computed from database records.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if (has_permission('analytics.view')): ?>
            <a href="index.php?page=analytics" class="btn btn-outline">BSIS 4th Year Analytics</a>
        <?php endif; ?>
        <?php if (has_permission('monitoring.view')): ?>
            <a href="index.php?page=monitoring" class="btn btn-gold">Academic Monitoring (<?= (int)$kpis['attention_count'] ?>)</a>
        <?php endif; ?>
    </div>
</div>

<!-- Dashboard Filters (Restricted to Academic Year, Semester, and Sections A, B, C) -->
<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="dashboard">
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
            <?php foreach ($semesters as $sem): ?>
                <option value="<?= $sem['id'] ?>" <?= (string)$filters['semester_id'] === (string)$sem['id'] ? 'selected' : '' ?>><?= e($sem['year_label'] . ' - ' . $sem['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Authorized Section</label>
        <select name="section_id" class="form-control">
            <option value="">All Sections (A, B, and C)</option>
            <?php foreach ($authorizedSections as $sec): ?>
                <option value="<?= $sec['id'] ?>" <?= (string)$filters['section_id'] === (string)$sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Apply Filter</button>
        <a href="index.php?page=dashboard" class="btn btn-outline">Reset</a>
    </div>
</form>

<!-- Row 1: BSIS 4th Year Population Breakdown (Total + Section A + Section B + Section C) -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total BSIS 4th Year Students</div>
            <div class="kpi-value"><?= number_format($kpis['total_students']) ?></div>
            <div class="kpi-sub">Active Enrolled: <?= number_format($kpis['active_students']) ?></div>
        </div>
        <div class="kpi-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
    </div>

    <div class="kpi-card gold">
        <div>
            <div class="kpi-label">BSIS 4th Year – Section A</div>
            <div class="kpi-value"><?= number_format($kpis['sec_a_pop']) ?></div>
            <div class="kpi-sub">Section A Student Population</div>
        </div>
        <div class="kpi-icon"><strong style="font-size:18px;">A</strong></div>
    </div>

    <div class="kpi-card gold">
        <div>
            <div class="kpi-label">BSIS 4th Year – Section B</div>
            <div class="kpi-value"><?= number_format($kpis['sec_b_pop']) ?></div>
            <div class="kpi-sub">Section B Student Population</div>
        </div>
        <div class="kpi-icon"><strong style="font-size:18px;">B</strong></div>
    </div>

    <div class="kpi-card gold">
        <div>
            <div class="kpi-label">BSIS 4th Year – Section C</div>
            <div class="kpi-value"><?= number_format($kpis['sec_c_pop']) ?></div>
            <div class="kpi-sub">Section C Student Population</div>
        </div>
        <div class="kpi-icon"><strong style="font-size:18px;">C</strong></div>
    </div>
</div>

<!-- Row 2: Academic Performance, Attendance, Passing, Failing, and Monitoring KPIs -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Academic Performance Overview</div>
            <div class="kpi-value"><?= number_format($kpis['avg_grade'], 2) ?></div>
            <div class="kpi-sub">Overall Avg Grade (Pass: <?= e(get_setting('passing_grade', '75')) ?>)</div>
        </div>
    </div>

    <div class="kpi-card info">
        <div>
            <div class="kpi-label">Overall Attendance %</div>
            <div class="kpi-value"><?= number_format($kpis['attendance_pct'], 1) ?>%</div>
            <div class="kpi-sub">Threshold: <?= e(get_setting('attendance_threshold', '80')) ?>%</div>
        </div>
    </div>

    <div class="kpi-card">
        <div>
            <div class="kpi-label">Passing Students</div>
            <div class="kpi-value" style="color:var(--success);"><?= number_format($kpis['students_passing']) ?></div>
            <div class="kpi-sub"><?= number_format($kpis['passing_records']) ?> passed subject records (<?= $kpis['pass_rate_pct'] ?>%)</div>
        </div>
    </div>

    <div class="kpi-card danger">
        <div>
            <div class="kpi-label">Failing Students</div>
            <div class="kpi-value" style="color:var(--danger);"><?= number_format($kpis['students_failing']) ?></div>
            <div class="kpi-sub"><?= number_format($kpis['failing_records']) ?> failed subject records (<?= $kpis['fail_rate_pct'] ?>%)</div>
        </div>
    </div>

    <div class="kpi-card warning">
        <div>
            <div class="kpi-label">Students Requiring Attention</div>
            <div class="kpi-value" style="color:var(--warning);"><?= number_format($kpis['attention_count']) ?></div>
            <div class="kpi-sub">Rule-based academic flags</div>
        </div>
    </div>
</div>

<!-- Student Distribution Chart: Section A, Section B, Section C -->
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>BSIS 4th Year Student Distribution by Section</h3>
            <span class="badge badge-gold">Sections A, B &amp; C</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartSectionDist"></canvas></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Passing vs. Failing Grade Records</h3>
            <span class="badge badge-success">BSIS 4th Year</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartPassFail"></canvas></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Historical Academic Performance Trend</h3>
            <span class="badge badge-neutral">Semester Avg Grade</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartGradeTrend"></canvas></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Attendance Trend (%)</h3>
            <span class="badge badge-info">Daily Rate</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartAttTrend"></canvas></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>BSIS 4th Year Subject Performance Overview</h3>
        <span class="badge badge-gold">Average Final Grade by Subject</span>
    </div>
    <div class="card-body">
        <div class="chart-box"><canvas id="chartSubjectPerf"></canvas></div>
    </div>
</div>

<script>
const sectionDist = <?= json_encode($sectionDist) ?>;
const gradeTrends = <?= json_encode($gradeTrends) ?>;
const attTrends = <?= json_encode($attTrends) ?>;
const subjPerf = <?= json_encode($subjPerf) ?>;

if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('chartSectionDist'), {
        type: 'bar',
        data: {
            labels: sectionDist.map(r => r.section_name),
            datasets: [{
                label: 'BSIS 4th Year Students',
                data: sectionDist.map(r => Number(r.student_count)),
                backgroundColor: ['#0b4619', '#15803d', '#d4af37'],
                borderColor: ['#052e11', '#0b4619', '#b48a1e'],
                borderWidth: 1,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });

    new Chart(document.getElementById('chartPassFail'), {
        type: 'doughnut',
        data: {
            labels: ['Passing Records', 'Failing Records'],
            datasets: [{
                data: [<?= (int)$kpis['passing_records'] ?>, <?= (int)$kpis['failing_records'] ?>],
                backgroundColor: ['#15803d', '#dc2626']
            }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });

    new Chart(document.getElementById('chartGradeTrend'), {
        type: 'line',
        data: {
            labels: gradeTrends.map(r => r.year_label + ' ' + r.semester_name),
            datasets: [{
                label: 'Average Grade',
                data: gradeTrends.map(r => Number(r.avg_grade)),
                borderColor: '#0b4619',
                backgroundColor: 'rgba(11, 70, 25, 0.12)',
                fill: true,
                tension: 0.3
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 60, max: 100 } } }
    });

    new Chart(document.getElementById('chartAttTrend'), {
        type: 'line',
        data: {
            labels: attTrends.map(r => r.attendance_date),
            datasets: [{
                label: 'Attendance %',
                data: attTrends.map(r => Number(r.attendance_pct)),
                borderColor: '#0284c7',
                backgroundColor: 'rgba(2, 132, 199, 0.12)',
                fill: true,
                tension: 0.25
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } }
    });

    new Chart(document.getElementById('chartSubjectPerf'), {
        type: 'bar',
        data: {
            labels: subjPerf.map(r => r.subject_code + ' - ' + r.subject_name),
            datasets: [{
                label: 'Average Grade',
                data: subjPerf.map(r => Number(r.avg_grade)),
                backgroundColor: '#d4af37',
                borderColor: '#0b4619',
                borderWidth: 1,
                borderRadius: 5
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 50, max: 100 } } }
    });
}
</script>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
