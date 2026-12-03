<?php
require_permission('settings.manage');
$pdo = get_db();
$user = current_user();
$pageTitle = 'System Settings & Database Backup';

// Handle Database Backup Download (Supports both MySQL SQL Dump and SQLite File)
if (isset($_GET['download_backup'])) {
    log_audit((int)$user['id'], $user['username'], 'DB_BACKUP', 'Settings', null, 'Downloaded CHMSU SIS BSIS 4th Year database backup');
    if (DB_DRIVER === 'mysql') {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="chmsu_sis_bsis4_backup_' . date('Ymd_His') . '.sql"');
        echo "-- " . APP_NAME . "\n";
        echo "-- " . PROGRAM_NAME . " | " . INSTITUTION_NAME . "\n";
        echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
        echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $tbl) {
            $createRow = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch(PDO::FETCH_NUM);
            echo "DROP TABLE IF EXISTS `$tbl`;\n" . $createRow[1] . ";\n\n";
            $rows = $pdo->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = array_map(fn($c) => "`$c`", array_keys($row));
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
                echo "INSERT INTO `$tbl` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
            }
            echo "\n";
        }
        echo "SET FOREIGN_KEY_CHECKS = 1;\n";
        exit;
    }
    if (DB_DRIVER === 'sqlite' && file_exists(DB_SQLITE_PATH)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="chmsu_sis_bsis4_backup_' . date('Ymd_His') . '.sqlite"');
        readfile(DB_SQLITE_PATH);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_settings') {
        foreach ($_POST['settings'] ?? [] as $k => $v) {
            $pdo->prepare('UPDATE system_settings SET setting_value = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_key = ?')->execute([trim((string)$v), $k]);
        }
        foreach ($_POST['rules'] ?? [] as $rk => $rv) {
            $active = isset($rv['is_active']) ? 1 : 0;
            $thresh = (float)($rv['threshold_value'] ?? 0);
            $pdo->prepare('UPDATE monitoring_rules SET threshold_value = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE rule_key = ?')->execute([$thresh, $active, $rk]);
        }
        evaluate_all_students_monitoring($pdo, (int)$user['id']);
        log_audit((int)$user['id'], $user['username'], 'UPDATE_SETTINGS', 'Settings', null, 'Updated BSIS 4th Year grading, attendance, and monitoring rules.');
        set_flash('success', 'System configurations saved and BSIS 4th Year monitoring rules re-evaluated.');
        header('Location: index.php?page=settings');
        exit;
    }
}

$settings = $pdo->query('SELECT * FROM system_settings ORDER BY setting_key')->fetchAll();
$rules = $pdo->query('SELECT * FROM monitoring_rules ORDER BY id')->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>System Configuration &amp; Database Backup</h2>
        <p><?= e(APP_NAME) ?> — Configure grading thresholds, monitoring rules, and database backups.</p>
    </div>
    <a href="index.php?page=settings&download_backup=1" class="btn btn-gold">Download Database Backup</a>
</div>

<form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>BSIS 4th Year Grading &amp; Institutional Settings</h3></div>
            <div class="card-body">
                <?php foreach ($settings as $st): ?>
                    <div class="form-group" style="margin-bottom:12px;">
                        <label><?= e($st['description'] ?: $st['setting_key']) ?></label>
                        <input type="text" name="settings[<?= e($st['setting_key']) ?>]" class="form-control" value="<?= e($st['setting_value']) ?>">
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Rule-Based Monitoring Thresholds</h3></div>
            <div class="card-body">
                <?php foreach ($rules as $rl): ?>
                    <div style="border:1px solid var(--border-color);padding:12px;border-radius:8px;margin-bottom:10px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <strong><?= e($rl['rule_name']) ?></strong>
                            <label style="font-size:12px;"><input type="checkbox" name="rules[<?= e($rl['rule_key']) ?>][is_active]" <?= $rl['is_active'] ? 'checked' : '' ?>> Active</label>
                        </div>
                        <p style="font-size:12px;color:var(--text-muted);margin:4px 0 8px;"><?= e($rl['description']) ?></p>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span style="font-size:12px;font-weight:600;">Threshold:</span>
                            <input type="number" step="0.1" name="rules[<?= e($rl['rule_key']) ?>][threshold_value]" class="form-control" style="max-width:120px;" value="<?= e((string)$rl['threshold_value']) ?>">
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div style="text-align:right;margin-bottom:20px;">
        <button type="submit" class="btn btn-primary">Save All Configurations &amp; Re-evaluate Rules</button>
    </div>
</form>

<div class="card">
    <div class="card-header"><h3>Academic Scope &amp; Data Privacy Compliance (RA 10173)</h3></div>
    <div class="card-body">
        <p style="margin:0;color:var(--text-muted);">
            <strong><?= e(APP_NAME) ?></strong> exclusively manages and analyzes <strong><?= e(PROGRAM_NAME) ?> (BSIS) — 4th Year</strong> students assigned to <strong>Section A</strong>, <strong>Section B</strong>, and <strong>Section C</strong> at <strong><?= e(INSTITUTION_NAME) ?></strong>. Strict database constraints, role-based access control, CSRF protection, parameterized queries, and audit logging are enforced in compliance with Republic Act No. 10173.
        </p>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
