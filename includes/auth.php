<?php
/**
 * ACERADA - Authentication, RBAC, CSRF, Audit & Notifications
 */

require_once __DIR__ . '/../config/database.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die('Invalid or expired security token (CSRF). Please refresh and try again.');
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null && (int)$cached['id'] === (int)$_SESSION['user_id']) {
        return $cached;
    }

    $pdo = get_db();
    $stmt = $pdo->prepare('
        SELECT u.*, r.name AS role_name, r.slug AS role_slug
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE u.id = ? AND u.is_active = 1
    ');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    // Load permissions
    $pStmt = $pdo->prepare('
        SELECT p.slug
        FROM permissions p
        JOIN role_permissions rp ON rp.permission_id = p.id
        WHERE rp.role_id = ?
    ');
    $pStmt->execute([$user['role_id']]);
    $user['permissions'] = array_column($pStmt->fetchAll(), 'slug');

    // Load linked faculty_id if faculty
    $fStmt = $pdo->prepare('SELECT id FROM faculty WHERE user_id = ? LIMIT 1');
    $fStmt->execute([$user['id']]);
    $fac = $fStmt->fetch();
    $user['faculty_id'] = $fac ? (int)$fac['id'] : null;

    $cached = $user;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: index.php?page=login');
        exit;
    }
    return $user;
}

function has_permission(string $permissionSlug): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if ($user['role_slug'] === 'super_admin') {
        return true;
    }
    return in_array($permissionSlug, $user['permissions'], true);
}

function require_permission(string $permissionSlug): void
{
    require_login();
    if (!has_permission($permissionSlug)) {
        http_response_code(403);
        include BASE_PATH . '/pages/403.php';
        exit;
    }
}

function attempt_login(string $username, string $password): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('
        SELECT u.*, r.slug AS role_slug
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE u.username = ? OR u.email = ?
        LIMIT 1
    ');
    $stmt->execute([trim($username), trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        log_audit(null, $username, 'LOGIN_FAILED', 'Auth', null, 'Invalid username or password.');
        return ['success' => false, 'message' => 'Invalid username/email or password.'];
    }
    if ((int)$user['is_active'] !== 1) {
        log_audit((int)$user['id'], $user['username'], 'LOGIN_BLOCKED', 'Auth', (string)$user['id'], 'Inactive account attempted login.');
        return ['success' => false, 'message' => 'This account has been deactivated. Contact the Super Administrator.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $pdo->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?')->execute([$user['id']]);
    log_audit((int)$user['id'], $user['username'], 'LOGIN_SUCCESS', 'Auth', (string)$user['id'], 'User logged into CHMSU – BSIS 4th Year Student Information System.');

    return ['success' => true, 'user' => $user];
}

function logout_user(): void
{
    $user = current_user();
    if ($user) {
        log_audit((int)$user['id'], $user['username'], 'LOGOUT', 'Auth', (string)$user['id'], 'User logged out.');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function log_audit(?int $userId, ?string $username, string $action, string $module, ?string $recordId = null, ?string $details = null): void
{
    try {
        $pdo = get_db();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, username, action, module, record_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $username, $action, $module, $recordId, $details, $ip]);
    } catch (Throwable $e) {
        // Do not break primary flow if audit logging fails
    }
}

function create_notification(?string $targetRoleSlug, ?int $targetUserId, string $title, string $message, string $category = 'info', ?string $linkUrl = null): void
{
    try {
        $pdo = get_db();
        $stmt = $pdo->prepare('INSERT INTO notifications (target_role_slug, target_user_id, title, message, category, link_url) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$targetRoleSlug, $targetUserId, $title, $message, $category, $linkUrl]);
    } catch (Throwable $e) {
        // Ignore
    }
}

function get_unread_notifications_count(array $user): int
{
    $pdo = get_db();
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM notifications
        WHERE is_read = 0
          AND (target_user_id = ? OR (target_user_id IS NULL AND (target_role_slug IS NULL OR target_role_slug = ?)))
    ');
    $stmt->execute([$user['id'], $user['role_slug']]);
    return (int)$stmt->fetchColumn();
}

function get_recent_notifications(array $user, int $limit = 8): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('
        SELECT * FROM notifications
        WHERE (target_user_id = ? OR (target_user_id IS NULL AND (target_role_slug IS NULL OR target_role_slug = ?)))
        ORDER BY is_read ASC, created_at DESC
        LIMIT ?
    ');
    $stmt->bindValue(1, $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $user['role_slug'], PDO::PARAM_STR);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
