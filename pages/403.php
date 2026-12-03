<?php
$pageTitle = 'Access Denied';
include BASE_PATH . '/includes/layout_header.php';
?>
<div class="card" style="max-width:560px;margin:40px auto;text-align:center;">
    <div class="card-body">
        <h2 style="color:var(--danger);margin-top:0;">403 — Access Denied</h2>
        <p style="color:var(--text-muted);">You do not have permission to access this module or academic record under your assigned role (<strong><?= e(current_user()['role_name'] ?? 'Guest') ?></strong>).</p>
        <p style="font-size:12px;color:var(--text-muted);">Protected under CHMSU Role-Based Access Control and the Data Privacy Act of 2012 (RA 10173).</p>
        <a href="index.php?page=dashboard" class="btn btn-primary">Return to Dashboard</a>
    </div>
</div>
<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
