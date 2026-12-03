<?php
$pdo = get_db();
$user = current_user();
$pageTitle = 'Notifications & Announcements';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE target_user_id = ? OR (target_user_id IS NULL AND (target_role_slug IS NULL OR target_role_slug = ?))')->execute([$user['id'], $user['role_slug']]);
        set_flash('success', 'All notifications marked as read.');
    } elseif ($action === 'post_announcement' && in_array($user['role_slug'], ['super_admin', 'university_admin'], true)) {
        $title = trim($_POST['title']);
        $msg = trim($_POST['message']);
        $role = $_POST['target_role_slug'] ?: null;
        if ($title && $msg) {
            create_notification($role, null, $title, $msg, 'info', 'index.php?page=notifications');
            set_flash('success', 'System announcement published.');
        }
    }
    header('Location: index.php?page=notifications');
    exit;
}

$notifs = get_recent_notifications($user, 50);
include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>Notifications &amp; Announcements</h2>
        <p>Role-scoped academic alerts, grade/attendance updates, and institutional announcements.</p>
    </div>
    <form method="POST" style="margin:0;">
        <?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read">
        <button type="submit" class="btn btn-outline">Mark All as Read</button>
    </form>
</div>

<?php if (in_array($user['role_slug'], ['super_admin', 'university_admin'], true)): ?>
<div class="card">
    <div class="card-header"><h3>Post System Announcement</h3></div>
    <div class="card-body">
        <form method="POST" class="form-grid">
            <?= csrf_field() ?><input type="hidden" name="action" value="post_announcement">
            <div class="form-group"><label>Title *</label><input type="text" name="title" class="form-control" required></div>
            <div class="form-group"><label>Target Role</label><select name="target_role_slug" class="form-control"><option value="">All Roles</option><option value="university_admin">University Administrators</option><option value="faculty">Faculty Members</option><option value="academic_personnel">Academic Personnel</option></select></div>
            <div class="form-group" style="grid-column:span 2;"><label>Message *</label><input type="text" name="message" class="form-control" required></div>
            <div><button type="submit" class="btn btn-primary">Publish Announcement</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Notification Feed</h3></div>
    <div class="card-body">
        <?php if (empty($notifs)): ?>
            <p style="color:var(--text-muted);">No notifications available.</p>
        <?php else: ?>
            <?php foreach ($notifs as $n): ?>
                <div style="padding:12px;border-bottom:1px solid var(--border-color);background:<?= !$n['is_read'] ? 'var(--chmsu-green-50)' : '#fff' ?>;">
                    <div style="display:flex;justify-content:space-between;">
                        <strong><?= e($n['title']) ?></strong>
                        <span style="font-size:11px;color:var(--text-muted);"><?= e($n['created_at']) ?></span>
                    </div>
                    <p style="margin:4px 0 0;color:var(--text-muted);"><?= e($n['message']) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
