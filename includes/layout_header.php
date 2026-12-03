<?php
$user = current_user();
$pdoHeader = get_db();
$currentPage = $_GET['page'] ?? 'dashboard';
$unreadNotifs = $user ? get_unread_notifications_count($user) : 0;
$recentNotifs = $user ? get_recent_notifications($user, 6) : [];
$flashes = get_flashes();
$activeTermLabel = get_current_academic_period_label($pdoHeader);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? APP_SHORT_NAME) ?> | <?= e(APP_SHORT_NAME) ?> — <?= e(INSTITUTION_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/img/chmsu-logo.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a href="index.php?page=dashboard" class="sidebar-brand" style="text-decoration:none;">
            <div class="brand-seal-wrap">
                <?= render_chmsu_seal(36) ?>
            </div>
            <div class="brand-text">
                <h1>SIS</h1>
                <span>CHMSU • BSIS 4th Year</span>
            </div>
        </a>

        <?php if ($user): ?>
        <div class="sidebar-user-panel">
            <div class="sidebar-user-avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
            <div class="sidebar-user-info">
                <div class="sidebar-user-name"><?= e($user['full_name']) ?></div>
                <div class="sidebar-user-status"><span class="online-dot"></span> <?= e($user['role_name']) ?></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="sidebar-scope-banner">
            <div class="scope-program"><?= e(PROGRAM_NAME) ?></div>
            <div class="scope-sections">BSIS 4th Year • Sections A, B &amp; C</div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-title">MAIN NAVIGATION</div>
            <a href="index.php?page=dashboard" class="nav-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                <span class="nav-label">SIS Dashboard</span>
            </a>

            <div class="nav-section-title">ACADEMIC RECORDS &amp; GRADING</div>
            <?php if (has_permission('students.view')): ?>
            <a href="index.php?page=students" class="nav-link <?= in_array($currentPage, ['students', 'student_profile']) ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span class="nav-label">Student Directory</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('academics.view')): ?>
            <a href="index.php?page=academics" class="nav-link <?= $currentPage === 'academics' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                <span class="nav-label">Subjects &amp; Enrollment</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('grades.view')): ?>
            <a href="index.php?page=grades" class="nav-link <?= $currentPage === 'grades' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span class="nav-label">Grading Portal</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('attendance.view')): ?>
            <a href="index.php?page=attendance" class="nav-link <?= $currentPage === 'attendance' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="m9 16 2 2 4-4"/></svg>
                <span class="nav-label">Attendance Monitoring</span>
            </a>
            <?php endif; ?>

            <div class="nav-section-title">ANALYTICS &amp; SUPPORT</div>
            <?php if (has_permission('analytics.view')): ?>
            <a href="index.php?page=analytics" class="nav-link <?= $currentPage === 'analytics' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                <span class="nav-label">Historical Analytics</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('monitoring.view')): ?>
            <a href="index.php?page=monitoring" class="nav-link <?= $currentPage === 'monitoring' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span class="nav-label">Academic Monitoring</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('reports.view')): ?>
            <a href="index.php?page=reports" class="nav-link <?= $currentPage === 'reports' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span class="nav-label">Official SIS Reports</span>
            </a>
            <?php endif; ?>

            <div class="nav-section-title">SYSTEM ADMINISTRATION</div>
            <a href="index.php?page=notifications" class="nav-link <?= $currentPage === 'notifications' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span class="nav-label">Announcements</span>
            </a>

            <?php if (has_permission('users.manage')): ?>
            <a href="index.php?page=users" class="nav-link <?= $currentPage === 'users' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span class="nav-label">User Accounts &amp; Logs</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('settings.manage')): ?>
            <a href="index.php?page=settings" class="nav-link <?= $currentPage === 'settings' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span class="nav-label">SIS Configuration</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-footer-text">
                <strong>CHMSU ICT • MIS Office</strong><br>
                RA 10173 Compliant • No AI/ML
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn topbar-toggle" id="sidebarToggle" title="Toggle Navigation">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <div>
                    <div class="topbar-title"><?= e(INSTITUTION_NAME) ?></div>
                    <div class="topbar-subtitle">CHMSU Student Information System (SIS) • <?= e(PROGRAM_NAME) ?></div>
                </div>
            </div>

            <div class="topbar-right">
                <span class="sis-term-pill scope-pill-desktop"><?= e($activeTermLabel) ?></span>
                <span class="sis-scope-pill scope-pill-desktop">BSIS 4th Year (A, B, C)</span>

                <div class="notif-wrapper">
                    <button type="button" class="icon-btn topbar-icon-btn" id="notifBtn" title="Notifications">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <?php if ($unreadNotifs > 0): ?>
                            <span class="notif-badge"><?= $unreadNotifs ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="notif-dropdown" id="notifDropdown">
                        <div style="padding:10px 14px;border-bottom:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;color:var(--text-main);">
                            <strong>SIS Notifications</strong>
                            <a href="index.php?page=notifications" style="font-size:12px;">View all</a>
                        </div>
                        <?php if (empty($recentNotifs)): ?>
                            <div style="padding:16px;text-align:center;color:var(--text-muted);">No notifications.</div>
                        <?php else: ?>
                            <?php foreach ($recentNotifs as $nf): ?>
                                <a href="<?= e($nf['link_url'] ?: 'index.php?page=notifications') ?>" class="notif-item <?= !$nf['is_read'] ? 'unread' : '' ?>">
                                    <div style="font-weight:600;font-size:12px;"><?= e($nf['title']) ?></div>
                                    <div style="font-size:11px;color:var(--text-muted);"><?= e($nf['message']) ?></div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($user): ?>
                <div class="user-pill">
                    <div class="user-avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
                    <div class="user-meta">
                        <strong><?= e($user['full_name']) ?></strong>
                        <span><?= e($user['role_name']) ?></span>
                    </div>
                </div>
                <a href="index.php?page=logout" class="btn btn-sis-logout btn-sm" title="Sign Out">Sign Out</a>
                <?php endif; ?>
            </div>
        </header>

        <div class="sis-breadcrumb-bar no-print">
            <div class="sis-breadcrumb-left">
                <a href="index.php?page=dashboard">CHMSU SIS</a>
                <span>/</span>
                <span>BSIS 4th Year</span>
                <span>/</span>
                <strong><?= e($pageTitle ?? 'Dashboard') ?></strong>
            </div>
            <div class="sis-breadcrumb-right">
                College of Computer Studies • Sections A, B &amp; C
            </div>
        </div>

        <main class="page-content">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
            <?php endforeach; ?>
