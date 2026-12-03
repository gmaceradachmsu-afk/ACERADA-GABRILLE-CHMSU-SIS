<?php
/**
 * ACERADA - Central Application Router
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/analytics.php';

$page = $_GET['page'] ?? (is_logged_in() ? 'dashboard' : 'login');

if ($page === 'logout') {
    logout_user();
    header('Location: index.php?page=login');
    exit;
}

if ($page === 'login') {
    if (is_logged_in()) {
        header('Location: index.php?page=dashboard');
        exit;
    }
    include BASE_PATH . '/pages/login.php';
    exit;
}

// All other pages require authentication
require_login();

$routes = [
    'dashboard'       => 'pages/dashboard.php',
    'students'        => 'pages/students.php',
    'student_profile' => 'pages/student_profile.php',
    'academics'       => 'pages/academics.php',
    'grades'          => 'pages/grades.php',
    'attendance'      => 'pages/attendance.php',
    'analytics'       => 'pages/analytics.php',
    'monitoring'      => 'pages/monitoring.php',
    'reports'         => 'pages/reports.php',
    'notifications'   => 'pages/notifications.php',
    'users'           => 'pages/users.php',
    'settings'        => 'pages/settings.php',
];

if (!isset($routes[$page]) || !file_exists(BASE_PATH . '/' . $routes[$page])) {
    http_response_code(404);
    $pageTitle = 'Page Not Found';
    include BASE_PATH . '/includes/layout_header.php';
    echo '<div class="card"><div class="card-body"><h3>404 — Page Not Found</h3><p>The requested module does not exist.</p><a href="index.php?page=dashboard" class="btn btn-primary">Go to Dashboard</a></div></div>';
    include BASE_PATH . '/includes/layout_footer.php';
    exit;
}

include BASE_PATH . '/' . $routes[$page];
