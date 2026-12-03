<?php
/**
 * CHMSU SIS – BSIS 4th Year Student Information System
 * Shared Helper, Official Seal SVG & Academic Scope Validation Utilities
 */

function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function render_chmsu_seal(int $size = 44): string
{
    return '<img src="assets/img/chmsu-logo.png" alt="Carlos Hilado Memorial State University Official Seal" width="' . $size . '" height="' . $size . '" class="chmsu-seal-svg" style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain;border-radius:50%;">';
}

function get_current_academic_period_label(PDO $pdo): string
{
    static $label = null;
    if ($label !== null) {
        return $label;
    }
    try {
        $row = $pdo->query('
            SELECT ay.year_label, s.name AS sem_name
            FROM semesters s
            JOIN academic_years ay ON ay.id = s.academic_year_id
            WHERE s.is_current = 1
            LIMIT 1
        ')->fetch();
        $label = $row ? ('AY ' . $row['year_label'] . ' • ' . $row['sem_name']) : 'Current Academic Term';
    } catch (Throwable $e) {
        $label = 'Current Academic Term';
    }
    return $label;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $msgs = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $msgs;
}

function get_setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        $pdo = get_db();
        $settings = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $settings[$key] ?? $default;
}

function refresh_settings_cache(): void
{
    // Settings are read per request; redirect after POST naturally refreshes.
}

function get_bsis_course(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT * FROM courses WHERE code = 'BSIS' AND years_required = 4 LIMIT 1");
    $stmt->execute();
    $course = $stmt->fetch();
    if (!$course) {
        throw new RuntimeException('Authorized BSIS course configuration is missing.');
    }
    return $course;
}

function get_authorized_sections(PDO $pdo): array
{
    return $pdo->query("
        SELECT id, course_id, course_code, year_level, section_code, name, max_capacity
        FROM sections
        WHERE course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')
        ORDER BY section_code ASC
    ")->fetchAll();
}

function validate_authorized_section(PDO $pdo, int $sectionId): ?array
{
    if ($sectionId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT id, course_id, course_code, year_level, section_code, name
        FROM sections
        WHERE id = ? AND course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')
        LIMIT 1
    ");
    $stmt->execute([$sectionId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function format_student_name(array $s): string
{
    $name = trim(($s['last_name'] ?? '') . ', ' . ($s['first_name'] ?? ''));
    if (!empty($s['middle_name'])) {
        $name .= ' ' . mb_substr(trim($s['middle_name']), 0, 1) . '.';
    }
    if (!empty($s['suffix'])) {
        $name .= ' ' . trim($s['suffix']);
    }
    return $name;
}

function paginate_query(PDO $pdo, string $countSql, string $dataSql, array $params, int $page, int $perPage = 15): array
{
    $page = max(1, $page);
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmtData = $pdo->prepare($dataSql . " LIMIT $perPage OFFSET $offset");
    $stmtData->execute($params);
    $rows = $stmtData->fetchAll();

    return [
        'rows' => $rows,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
    ];
}

function build_query_url(array $overrides = []): string
{
    $params = array_merge($_GET, $overrides);
    return 'index.php?' . http_build_query($params);
}

function export_csv(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [INSTITUTION_NAME . ' — ' . APP_SHORT_NAME]);
    fputcsv($out, [PROGRAM_NAME . ' (BSIS 4th Year – Sections A, B, and C)']);
    fputcsv($out, []);
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

function export_excel_xls(string $filename, string $title, string $subtitle, array $headers, array $rows): void
{
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo '<html><head><meta charset="UTF-8"></head><body>';
    echo '<h3>' . e(INSTITUTION_NAME) . ' — ' . e(APP_SHORT_NAME) . '</h3>';
    echo '<h4>' . e(PROGRAM_NAME) . ' (BSIS 4th Year)</h4>';
    echo '<p><strong>' . e($title) . '</strong> | ' . e($subtitle) . ' | Generated: ' . date('Y-m-d H:i:s') . '</p>';
    echo '<table border="1" cellpadding="5" cellspacing="0">';
    echo '<tr style="background-color:#006837;color:#ffffff;font-weight:bold;">';
    foreach ($headers as $h) {
        echo '<th>' . e((string)$h) . '</th>';
    }
    echo '</tr>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $cell) {
            echo '<td>' . e((string)$cell) . '</td>';
        }
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}
