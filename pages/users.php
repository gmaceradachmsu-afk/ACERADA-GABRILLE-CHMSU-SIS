<?php
require_permission('users.manage');
$pdo = get_db();
$user = current_user();
$pageTitle = 'User Management & Audit Logs';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_user') {
            $uname = trim($_POST['username']);
            $email = trim($_POST['email']);
            $fname = trim($_POST['full_name']);
            $roleId = (int)$_POST['role_id'];
            $pass = $_POST['password'] ?: 'Chmsu@123';
            $pdo->prepare('INSERT INTO users (username, email, password_hash, full_name, role_id) VALUES (?, ?, ?, ?, ?)')->execute([$uname, $email, password_hash($pass, PASSWORD_DEFAULT), $fname, $roleId]);
            log_audit((int)$user['id'], $user['username'], 'CREATE_USER', 'Users', null, "Created user $uname");
            set_flash('success', "User account '$uname' created.");
        } elseif ($action === 'toggle_user') {
            $uid = (int)$_POST['user_id'];
            $active = (int)$_POST['is_active'];
            if ($uid === (int)$user['id']) {
                set_flash('danger', 'You cannot deactivate your own active session.');
            } else {
                $pdo->prepare('UPDATE users SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$active, $uid]);
                log_audit((int)$user['id'], $user['username'], $active ? 'ACTIVATE_USER' : 'DEACTIVATE_USER', 'Users', (string)$uid, "Set is_active=$active");
                set_flash('success', 'User account status updated.');
            }
        } elseif ($action === 'reset_password') {
            $uid = (int)$_POST['user_id'];
            $newPass = $_POST['new_password'] ?: 'Chmsu@123';
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
            log_audit((int)$user['id'], $user['username'], 'RESET_PASSWORD', 'Users', (string)$uid, 'Password reset by Super Administrator');
            set_flash('success', 'Password reset successfully.');
        } elseif ($action === 'change_role') {
            $uid = (int)$_POST['user_id'];
            $roleId = (int)$_POST['role_id'];
            $pdo->prepare('UPDATE users SET role_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$roleId, $uid]);
            log_audit((int)$user['id'], $user['username'], 'CHANGE_ROLE', 'Users', (string)$uid, "Assigned role_id=$roleId");
            set_flash('success', 'User role updated.');
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Error: Username or email already exists.');
    }
    header('Location: index.php?page=users');
    exit;
}

$usersList = $pdo->query('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id ASC')->fetchAll();
$roles = $pdo->query('SELECT * FROM roles ORDER BY id ASC')->fetchAll();
$auditLogs = $pdo->query('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 40')->fetchAll();

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>User Management &amp; System Audit Logs</h2>
        <p>Manage institutional accounts, role assignments, password resets, and security audit trails.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openModal('createUserModal')">+ Create User Account</button>
</div>

<div class="card">
    <div class="card-header"><h3>System User Accounts (<?= count($usersList) ?>)</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Username</th><th>Full Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($usersList as $u): ?>
                    <tr>
                        <td><strong><?= e($u['username']) ?></strong></td>
                        <td><?= e($u['full_name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td>
                            <form method="POST" style="display:flex;gap:4px;align-items:center;">
                                <?= csrf_field() ?><input type="hidden" name="action" value="change_role"><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <select name="role_id" class="form-control" style="padding:4px 8px;font-size:12px;" onchange="this.form.submit()">
                                    <?php foreach ($roles as $rl): ?>
                                        <option value="<?= $rl['id'] ?>" <?= (int)$u['role_id'] === (int)$rl['id'] ? 'selected' : '' ?>><?= e($rl['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td><span class="badge <?= $u['is_active'] ? 'badge-success' : 'badge-danger' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td style="font-size:12px;color:var(--text-muted);"><?= e($u['last_login'] ?: 'Never') ?></td>
                        <td style="white-space:nowrap;">
                            <form method="POST" style="display:inline;">
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_user"><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $u['is_active'] ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-outline btn-sm"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Reset password to Chmsu@123?');">
                                <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="new_password" value="Chmsu@123">
                                <button type="submit" class="btn btn-outline btn-sm">Reset PW</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Recent System Activity &amp; Audit Logs</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Timestamp</th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP</th></tr></thead>
            <tbody>
                <?php foreach ($auditLogs as $al): ?>
                    <tr>
                        <td style="font-size:12px;white-space:nowrap;"><?= e($al['created_at']) ?></td>
                        <td><strong><?= e($al['username'] ?: 'Guest') ?></strong></td>
                        <td><span class="badge badge-info"><?= e($al['action']) ?></span></td>
                        <td><?= e($al['module']) ?></td>
                        <td><?= e($al['details']) ?></td>
                        <td style="font-size:12px;color:var(--text-muted);"><?= e($al['ip_address']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="createUserModal">
    <div class="modal-box">
        <div class="modal-header"><h3>Create New User Account</h3><button type="button" class="modal-close" onclick="closeModal('createUserModal')">&times;</button></div>
        <div class="modal-body">
            <form method="POST">
                <?= csrf_field() ?><input type="hidden" name="action" value="create_user">
                <div class="form-grid">
                    <div class="form-group"><label>Username *</label><input type="text" name="username" class="form-control" required></div>
                    <div class="form-group"><label>Email *</label><input type="email" name="email" class="form-control" required></div>
                    <div class="form-group"><label>Full Name *</label><input type="text" name="full_name" class="form-control" required></div>
                    <div class="form-group"><label>Role *</label><select name="role_id" class="form-control"><?php foreach ($roles as $rl): ?><option value="<?= $rl['id'] ?>"><?= e($rl['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>Initial Password *</label><input type="password" name="password" class="form-control" required value="Chmsu@123"></div>
                </div>
                <div style="margin-top:16px;text-align:right;">
                    <button type="button" class="btn btn-outline" onclick="closeModal('createUserModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
