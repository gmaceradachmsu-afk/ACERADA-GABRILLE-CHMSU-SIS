<?php
require_permission('monitoring.view');
$pdo = get_db();
$user = current_user();
$canManage = has_permission('monitoring.manage');
$pageTitle = 'BSIS 4th Year Academic Monitoring';

$authorizedSections = get_authorized_sections($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'reevaluate_all') {
        evaluate_all_students_monitoring($pdo, (int)$user['id']);
        log_audit((int)$user['id'], $user['username'], 'REEVALUATE_MONITORING', 'Monitoring', null, 'Re-evaluated all BSIS 4th Year students using historical rules.');
        set_flash('success', 'All active BSIS 4th Year students (Sections A, B, and C) have been re-evaluated against configured historical rules.');
        header('Location: index.php?page=monitoring');
        exit;
    }
}

$sectionFilter = $_GET['section_id'] ?? '';
$classFilter = $_GET['classification'] ?? '';
$statusFilter = $_GET['case_status'] ?? '';

$where = [
    'st.is_archived = 0',
    "st.course_code = 'BSIS'",
    'st.year_level = 4',
    "st.section_code IN ('A', 'B', 'C')",
];
$params = [];
if ($user['role_slug'] === 'faculty' && $user['faculty_id']) {
    $where[] = 'st.id IN (SELECT DISTINCT student_id FROM enrollments WHERE faculty_id = ?)';
    $params[] = $user['faculty_id'];
}
if ($sectionFilter !== '') {
    $where[] = 'st.section_id = ?';
    $params[] = (int)$sectionFilter;
}
if ($classFilter !== '') {
    $where[] = 'am.classification = ?';
    $params[] = $classFilter;
}
if ($statusFilter !== '') {
    $where[] = 'am.case_status = ?';
    $params[] = $statusFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT am.*, st.student_no, st.first_name, st.last_name,
           sec.name AS section_name, sec.section_code
    FROM academic_monitoring am
    JOIN students st ON st.id = am.student_id
    JOIN sections sec ON sec.id = st.section_id
    WHERE $whereSql
    ORDER BY CASE am.classification
        WHEN 'High Academic Concern' THEN 1
        WHEN 'Needs Attention' THEN 2
        ELSE 3 END, sec.section_code ASC, st.last_name ASC
");
$stmt->execute($params);
$cases = $stmt->fetchAll();

$rules = $pdo->query('SELECT * FROM monitoring_rules ORDER BY id')->fetchAll();

// Counts strictly for BSIS 4th Year Sections A, B, C
$counts = ['Normal Monitoring' => 0, 'Needs Attention' => 0, 'High Academic Concern' => 0];
$cntSql = "
    SELECT am.classification, COUNT(*) AS cnt
    FROM academic_monitoring am
    JOIN students st ON st.id = am.student_id
    WHERE st.is_archived = 0 AND st.course_code = 'BSIS' AND st.year_level = 4 AND st.section_code IN ('A', 'B', 'C')
    GROUP BY am.classification
";
foreach ($pdo->query($cntSql)->fetchAll() as $r) {
    $counts[$r['classification']] = (int)$r['cnt'];
}

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Rule-Based Academic Monitoring</h2>
        <p><?= e(PROGRAM_NAME) ?> — Transparent decision-support flags for Sections A, B, and C (No AI/ML).</p>
    </div>
    <div style="display:flex;gap:8px;">
        <?php if ($canManage): ?>
        <form method="POST" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reevaluate_all">
            <button type="submit" class="btn btn-primary">Re-evaluate All BSIS 4th Year Students</button>
        </form>
        <?php endif; ?>
        <a href="index.php?page=reports&report_type=monitoring" class="btn btn-outline">Export Attention Report</a>
    </div>
</div>

<div class="alert alert-info">
    <strong>Transparency &amp; Ethics Notice:</strong> Classifications are rule-based decision-support indicators computed exclusively for BSIS 4th Year – Sections A, B, and C. They never automatically impose academic sanctions or permanently label students.
</div>

<div class="kpi-grid">
    <div class="kpi-card danger">
        <div><div class="kpi-label">High Academic Concern</div><div class="kpi-value" style="color:var(--danger);"><?= $counts['High Academic Concern'] ?></div><div class="kpi-sub">Repeated fails or multiple warnings</div></div>
    </div>
    <div class="kpi-card warning">
        <div><div class="kpi-label">Needs Attention</div><div class="kpi-value" style="color:var(--warning);"><?= $counts['Needs Attention'] ?></div><div class="kpi-sub">Single warning condition triggered</div></div>
    </div>
    <div class="kpi-card">
        <div><div class="kpi-label">Normal Monitoring</div><div class="kpi-value" style="color:var(--success);"><?= $counts['Normal Monitoring'] ?></div><div class="kpi-sub">No warning conditions triggered</div></div>
    </div>
</div>

<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="monitoring">
    <div class="form-group">
        <label>Authorized Section</label>
        <select name="section_id" class="form-control">
            <option value="">All Sections (A, B, C)</option>
            <?php foreach ($authorizedSections as $sec): ?>
                <option value="<?= $sec['id'] ?>" <?= (string)$sectionFilter === (string)$sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Classification</label>
        <select name="classification" class="form-control">
            <option value="">All Classifications</option>
            <option value="High Academic Concern" <?= $classFilter === 'High Academic Concern' ? 'selected' : '' ?>>High Academic Concern</option>
            <option value="Needs Attention" <?= $classFilter === 'Needs Attention' ? 'selected' : '' ?>>Needs Attention</option>
            <option value="Normal Monitoring" <?= $classFilter === 'Normal Monitoring' ? 'selected' : '' ?>>Normal Monitoring</option>
        </select>
    </div>
    <div class="form-group">
        <label>Case Status</label>
        <select name="case_status" class="form-control">
            <option value="">All Statuses</option>
            <option value="Open" <?= $statusFilter === 'Open' ? 'selected' : '' ?>>Open</option>
            <option value="Under Review" <?= $statusFilter === 'Under Review' ? 'selected' : '' ?>>Under Review</option>
            <option value="Resolved" <?= $statusFilter === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
        </select>
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="index.php?page=monitoring" class="btn btn-outline">Reset</a>
    </div>
</form>

<div class="card">
    <div class="card-header"><h3>Monitored BSIS 4th Year Students (<?= count($cases) ?>)</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr><th>Student</th><th>Program &amp; Section</th><th>Classification</th><th>Exact Triggered Conditions</th><th>Case Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($cases)): ?>
                    <tr><td colspan="6" style="text-align:center;padding:20px;color:var(--text-muted);">No BSIS 4th Year monitoring records match your filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($cases as $c): ?>
                        <?php
                            $conds = json_decode($c['triggered_conditions'] ?? '[]', true) ?: [];
                            $badge = $c['classification'] === 'High Academic Concern' ? 'badge-danger' : ($c['classification'] === 'Needs Attention' ? 'badge-warning' : 'badge-success');
                        ?>
                        <tr>
                            <td><strong><?= e($c['student_no']) ?></strong><br><?= e($c['last_name'] . ', ' . $c['first_name']) ?></td>
                            <td><strong>BSIS • 4th Year</strong><br><span class="badge badge-gold"><?= e($c['section_name']) ?></span></td>
                            <td><span class="badge <?= $badge ?>"><?= e($c['classification']) ?></span></td>
                            <td>
                                <?php if (empty($conds)): ?>
                                    <span style="color:var(--text-muted);font-size:12px;">No warning conditions triggered.</span>
                                <?php else: ?>
                                    <ul style="margin:0;padding-left:16px;font-size:12px;color:var(--danger);">
                                        <?php foreach ($conds as $cd): ?><li><?= e($cd) ?></li><?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-info"><?= e($c['case_status']) ?></span></td>
                            <td>
                                <a href="index.php?page=student_profile&id=<?= $c['student_id'] ?>&tab=monitoring" class="btn btn-outline btn-sm">Inspect &amp; Notes</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Active Rule Configuration</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Rule Name</th><th>Description</th><th>Threshold</th><th>Severity</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($rules as $rl): ?>
                    <tr>
                        <td><strong><?= e($rl['rule_name']) ?></strong></td>
                        <td><?= e($rl['description']) ?></td>
                        <td><?= e((string)$rl['threshold_value']) ?></td>
                        <td><span class="badge <?= $rl['severity'] === 'High Academic Concern' ? 'badge-danger' : 'badge-warning' ?>"><?= e($rl['severity']) ?></span></td>
                        <td><?= $rl['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Disabled</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
