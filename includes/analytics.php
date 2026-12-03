<?php
/**
 * ACERADA – BSIS 4th Year Academic Management System
 * Historical Data Analytics & Rule-Based Academic Monitoring Engine
 * STRICTLY RESTRICTED TO: BSIS 4th Year – Sections A, B, and C ONLY.
 * STRICTLY NO AI/ML: Uses SQL aggregations, mathematical formulas, statistical
 * calculations, historical comparisons, and transparent rule-based conditions only.
 */

require_once __DIR__ . '/../config/database.php';

function build_bsis_student_scope_sql(string $studentAlias = 'st'): string
{
    return "{$studentAlias}.is_archived = 0 AND {$studentAlias}.course_code = 'BSIS' AND {$studentAlias}.year_level = 4 AND {$studentAlias}.section_code IN ('A', 'B', 'C')";
}

function build_analytics_filter_sql(array $filters, string $studentAlias = 'st', string $recordAlias = 'gr'): array
{
    $where = [build_bsis_student_scope_sql($studentAlias)];
    $params = [];

    if (!empty($filters['academic_year_id'])) {
        $where[] = "{$recordAlias}.academic_year_id = ?";
        $params[] = (int)$filters['academic_year_id'];
    }
    if (!empty($filters['semester_id'])) {
        $where[] = "{$recordAlias}.semester_id = ?";
        $params[] = (int)$filters['semester_id'];
    }
    if (!empty($filters['section_id'])) {
        $where[] = "{$studentAlias}.section_id = ?";
        $params[] = (int)$filters['section_id'];
    }
    if (!empty($filters['section_code']) && in_array($filters['section_code'], ['A', 'B', 'C'], true)) {
        $where[] = "{$studentAlias}.section_code = ?";
        $params[] = $filters['section_code'];
    }
    if (!empty($filters['subject_id'])) {
        $where[] = "{$recordAlias}.subject_id = ?";
        $params[] = (int)$filters['subject_id'];
    }

    return [implode(' AND ', $where), $params];
}

function get_rule_thresholds(PDO $pdo): array
{
    $settings = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll() as $r) {
        $settings[$r['setting_key']] = $r['setting_value'];
    }
    $rules = [];
    foreach ($pdo->query('SELECT rule_key, threshold_value, is_active FROM monitoring_rules')->fetchAll() as $r) {
        $rules[$r['rule_key']] = ['threshold' => (float)$r['threshold_value'], 'active' => (int)$r['is_active'] === 1];
    }

    return [
        'passing_grade' => (float)($settings['passing_grade'] ?? 75.0),
        'attendance_threshold' => (float)($rules['low_attendance']['threshold'] ?? $settings['attendance_threshold'] ?? 80.0),
        'low_attendance_active' => $rules['low_attendance']['active'] ?? true,
        'failing_grade_active' => $rules['failing_grade']['active'] ?? true,
        'consecutive_decline_active' => $rules['consecutive_decline']['active'] ?? true,
        'decline_semesters_threshold' => (int)($rules['consecutive_decline']['threshold'] ?? $settings['decline_semesters_threshold'] ?? 2),
        'decline_points_threshold' => (float)($settings['decline_points_threshold'] ?? 2.0),
        'repeated_failing_active' => $rules['repeated_failing']['active'] ?? true,
        'repeated_fail_threshold' => (int)($rules['repeated_failing']['threshold'] ?? $settings['repeated_fail_threshold'] ?? 2),
    ];
}

function evaluate_student_monitoring(PDO $pdo, int $studentId, ?int $updatedBy = null): array
{
    // Verify student belongs to BSIS 4th Year Sections A, B, or C
    $scopeCheck = $pdo->prepare("SELECT id FROM students WHERE id = ? AND course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')");
    $scopeCheck->execute([$studentId]);
    if (!$scopeCheck->fetch()) {
        return ['classification' => 'Normal Monitoring', 'conditions' => []];
    }

    $cfg = get_rule_thresholds($pdo);
    $conditions = [];
    $isHighConcern = false;

    // 1. Historical Failing Grades Check
    $stmtFail = $pdo->prepare('
        SELECT COUNT(*) AS fail_count
        FROM grade_records
        WHERE student_id = ? AND final_grade < ?
    ');
    $stmtFail->execute([$studentId, $cfg['passing_grade']]);
    $failCount = (int)$stmtFail->fetchColumn();

    if ($cfg['repeated_failing_active'] && $failCount >= $cfg['repeated_fail_threshold']) {
        $conditions[] = sprintf('Repeated failing grades (%d subjects below %.1f)', $failCount, $cfg['passing_grade']);
        $isHighConcern = true;
    } elseif ($cfg['failing_grade_active'] && $failCount >= 1) {
        $conditions[] = sprintf('Has %d failing grade(s) below %.1f', $failCount, $cfg['passing_grade']);
    }

    // 2. Historical Semester Average Decline Check
    $stmtSem = $pdo->prepare('
        SELECT ay.year_label, sem.name AS semester_name, sem.sort_order,
               SUM(gr.final_grade * gr.units) / NULLIF(SUM(gr.units), 0) AS weighted_avg
        FROM grade_records gr
        JOIN academic_years ay ON ay.id = gr.academic_year_id
        JOIN semesters sem ON sem.id = gr.semester_id
        WHERE gr.student_id = ?
        GROUP BY gr.academic_year_id, gr.semester_id, ay.year_label, sem.name, sem.sort_order
        ORDER BY ay.year_label ASC, sem.sort_order ASC
    ');
    $stmtSem->execute([$studentId]);
    $semAvgs = $stmtSem->fetchAll();

    $consecutiveDeclines = 0;
    $maxConsecutiveDeclines = 0;
    for ($i = 1; $i < count($semAvgs); $i++) {
        $prev = (float)$semAvgs[$i - 1]['weighted_avg'];
        $curr = (float)$semAvgs[$i]['weighted_avg'];
        if (($prev - $curr) >= $cfg['decline_points_threshold']) {
            $consecutiveDeclines++;
            $maxConsecutiveDeclines = max($maxConsecutiveDeclines, $consecutiveDeclines);
        } else {
            $consecutiveDeclines = 0;
        }
    }

    if ($cfg['consecutive_decline_active'] && $maxConsecutiveDeclines >= $cfg['decline_semesters_threshold']) {
        $conditions[] = sprintf('Declining semester average across %d consecutive term transitions (>= %.1f pts drop)', $maxConsecutiveDeclines, $cfg['decline_points_threshold']);
        if ($maxConsecutiveDeclines >= 2) {
            $isHighConcern = true;
        }
    }

    // 3. Attendance Percentage Check: (Present / Total Recorded) * 100
    $stmtAtt = $pdo->prepare("
        SELECT COUNT(*) AS total_days,
               SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_days
        FROM attendance_records
        WHERE student_id = ?
    ");
    $stmtAtt->execute([$studentId]);
    $att = $stmtAtt->fetch();
    $totalDays = (int)($att['total_days'] ?? 0);
    $presentDays = (int)($att['present_days'] ?? 0);

    if ($cfg['low_attendance_active'] && $totalDays > 0) {
        $attPct = ($presentDays / $totalDays) * 100.0;
        if ($attPct < $cfg['attendance_threshold']) {
            $conditions[] = sprintf('Attendance rate %.1f%% is below %.1f%% threshold (%d/%d days present)', $attPct, $cfg['attendance_threshold'], $presentDays, $totalDays);
        }
    }

    // Classification Logic (Transparent Rule-Based)
    if ($isHighConcern || count($conditions) >= 2) {
        $classification = 'High Academic Concern';
    } elseif (count($conditions) === 1) {
        $classification = 'Needs Attention';
    } else {
        $classification = 'Normal Monitoring';
    }

    $jsonConds = json_encode($conditions, JSON_UNESCAPED_UNICODE);

    $existing = $pdo->prepare('SELECT id, case_status FROM academic_monitoring WHERE student_id = ?');
    $existing->execute([$studentId]);
    $row = $existing->fetch();

    if ($row) {
        $newStatus = ($classification === 'Normal Monitoring') ? 'Resolved' : ($row['case_status'] === 'Resolved' ? 'Open' : $row['case_status']);
        $upd = $pdo->prepare('
            UPDATE academic_monitoring
            SET classification = ?, triggered_conditions = ?, case_status = ?, last_evaluated_at = CURRENT_TIMESTAMP, updated_by = ?
            WHERE id = ?
        ');
        $upd->execute([$classification, $jsonConds, $newStatus, $updatedBy, $row['id']]);
    } else {
        $newStatus = ($classification === 'Normal Monitoring') ? 'Resolved' : 'Open';
        $ins = $pdo->prepare('
            INSERT INTO academic_monitoring (student_id, classification, triggered_conditions, case_status, updated_by)
            VALUES (?, ?, ?, ?, ?)
        ');
        $ins->execute([$studentId, $classification, $jsonConds, $newStatus, $updatedBy]);
    }

    return [
        'classification' => $classification,
        'conditions' => $conditions,
    ];
}

function evaluate_all_students_monitoring(PDO $pdo, ?int $updatedBy = null): void
{
    $ids = $pdo->query("SELECT id FROM students WHERE is_archived = 0 AND course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        evaluate_student_monitoring($pdo, (int)$id, $updatedBy);
    }
}

function get_dashboard_kpis(PDO $pdo, array $filters = [], ?int $facultyId = null): array
{
    $passingGrade = (float)get_setting('passing_grade', '75');

    // Exclusive BSIS 4th Year student counts
    $stWhere = [build_bsis_student_scope_sql('st')];
    $stParams = [];
    if (!empty($filters['section_id'])) {
        $stWhere[] = 'st.section_id = ?';
        $stParams[] = (int)$filters['section_id'];
    }
    if (!empty($filters['section_code']) && in_array($filters['section_code'], ['A', 'B', 'C'], true)) {
        $stWhere[] = 'st.section_code = ?';
        $stParams[] = $filters['section_code'];
    }
    if ($facultyId !== null) {
        $stWhere[] = 'st.id IN (SELECT DISTINCT student_id FROM enrollments WHERE faculty_id = ?)';
        $stParams[] = $facultyId;
    }
    $stWhereSql = implode(' AND ', $stWhere);

    $stmtCounts = $pdo->prepare("
        SELECT
            COUNT(*) AS total_students,
            SUM(CASE WHEN st.enrollment_status = 'Enrolled' THEN 1 ELSE 0 END) AS active_students,
            SUM(CASE WHEN st.section_code = 'A' THEN 1 ELSE 0 END) AS section_a_count,
            SUM(CASE WHEN st.section_code = 'B' THEN 1 ELSE 0 END) AS section_b_count,
            SUM(CASE WHEN st.section_code = 'C' THEN 1 ELSE 0 END) AS section_c_count
        FROM students st
        WHERE $stWhereSql
    ");
    $stmtCounts->execute($stParams);
    $stuCounts = $stmtCounts->fetch();

    // Also compute unfiltered section population totals for BSIS 4th Year overview cards
    $secPopWhere = build_bsis_student_scope_sql('st');
    $secPopParams = [];
    if ($facultyId !== null) {
        $secPopWhere .= ' AND st.id IN (SELECT DISTINCT student_id FROM enrollments WHERE faculty_id = ?)';
        $secPopParams[] = $facultyId;
    }
    $stmtSecPop = $pdo->prepare("
        SELECT
            COUNT(*) AS all_bsis_total,
            SUM(CASE WHEN st.section_code = 'A' THEN 1 ELSE 0 END) AS sec_a_pop,
            SUM(CASE WHEN st.section_code = 'B' THEN 1 ELSE 0 END) AS sec_b_pop,
            SUM(CASE WHEN st.section_code = 'C' THEN 1 ELSE 0 END) AS sec_c_pop
        FROM students st
        WHERE $secPopWhere
    ");
    $stmtSecPop->execute($secPopParams);
    $secPop = $stmtSecPop->fetch();

    // Grade statistics
    [$grWhereSql, $grParams] = build_analytics_filter_sql($filters, 'st', 'gr');
    if ($facultyId !== null) {
        $grWhereSql .= ' AND gr.faculty_id = ?';
        $grParams[] = $facultyId;
    }

    $stmtGrade = $pdo->prepare("
        SELECT
            AVG(gr.final_grade) AS avg_grade,
            COUNT(gr.id) AS total_grade_records,
            SUM(CASE WHEN gr.final_grade >= ? THEN 1 ELSE 0 END) AS passing_records,
            SUM(CASE WHEN gr.final_grade < ? THEN 1 ELSE 0 END) AS failing_records
        FROM grade_records gr
        JOIN students st ON st.id = gr.student_id
        WHERE $grWhereSql
    ");
    $stmtGrade->execute(array_merge([$passingGrade, $passingGrade], $grParams));
    $gradeStats = $stmtGrade->fetch();

    // Distinct Passing vs Failing Students (mutually exclusive per student in selected scope)
    $stmtStuPF = $pdo->prepare("
        SELECT
            SUM(CASE WHEN min_grade >= (? + 0.0) THEN 1 ELSE 0 END) AS students_passing,
            SUM(CASE WHEN min_grade < (? + 0.0) THEN 1 ELSE 0 END) AS students_failing
        FROM (
            SELECT gr.student_id, MIN(gr.final_grade) AS min_grade
            FROM grade_records gr
            JOIN students st ON st.id = gr.student_id
            WHERE $grWhereSql
            GROUP BY gr.student_id
        ) stu_summary
    ");
    $stmtStuPF->execute(array_merge([$passingGrade, $passingGrade], $grParams));
    $stuPF = $stmtStuPF->fetch();

    $totalGradeRecs = (int)($gradeStats['total_grade_records'] ?? 0);
    $passingRecs = (int)($gradeStats['passing_records'] ?? 0);
    $failingRecs = (int)($gradeStats['failing_records'] ?? 0);
    $passRatePct = $totalGradeRecs > 0 ? round(($passingRecs / $totalGradeRecs) * 100.0, 1) : 0.0;
    $failRatePct = $totalGradeRecs > 0 ? round(($failingRecs / $totalGradeRecs) * 100.0, 1) : 0.0;

    // Attendance statistics
    [$attWhereSql, $attParams] = build_analytics_filter_sql($filters, 'st', 'ar');
    if ($facultyId !== null) {
        $attWhereSql .= ' AND ar.faculty_id = ?';
        $attParams[] = $facultyId;
    }
    $stmtAtt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_days,
            SUM(CASE WHEN ar.status = 'Present' THEN 1 ELSE 0 END) AS present_days,
            SUM(CASE WHEN ar.status = 'Absent' THEN 1 ELSE 0 END) AS absent_days,
            SUM(CASE WHEN ar.status = 'Excused' THEN 1 ELSE 0 END) AS excused_days
        FROM attendance_records ar
        JOIN students st ON st.id = ar.student_id
        WHERE $attWhereSql
    ");
    $stmtAtt->execute($attParams);
    $attStats = $stmtAtt->fetch();
    $totalDays = (int)($attStats['total_days'] ?? 0);
    $presentDays = (int)($attStats['present_days'] ?? 0);
    $attendancePct = $totalDays > 0 ? round(($presentDays / $totalDays) * 100.0, 1) : 0.0;

    // Monitoring attention count
    $stmtMon = $pdo->prepare("
        SELECT COUNT(*)
        FROM academic_monitoring am
        JOIN students st ON st.id = am.student_id
        WHERE $stWhereSql AND am.classification IN ('Needs Attention', 'High Academic Concern')
    ");
    $stmtMon->execute($stParams);
    $attentionCount = (int)$stmtMon->fetchColumn();

    return [
        'total_students'   => (int)($stuCounts['total_students'] ?? 0),
        'active_students'  => (int)($stuCounts['active_students'] ?? 0),
        'section_a_count'  => (int)($stuCounts['section_a_count'] ?? 0),
        'section_b_count'  => (int)($stuCounts['section_b_count'] ?? 0),
        'section_c_count'  => (int)($stuCounts['section_c_count'] ?? 0),
        'all_bsis_total'   => (int)($secPop['all_bsis_total'] ?? 0),
        'sec_a_pop'        => (int)($secPop['sec_a_pop'] ?? 0),
        'sec_b_pop'        => (int)($secPop['sec_b_pop'] ?? 0),
        'sec_c_pop'        => (int)($secPop['sec_c_pop'] ?? 0),
        'avg_grade'        => $gradeStats['avg_grade'] !== null ? round((float)$gradeStats['avg_grade'], 2) : 0.0,
        'attendance_pct'   => $attendancePct,
        'passing_records'  => $passingRecs,
        'failing_records'  => $failingRecs,
        'pass_rate_pct'    => $passRatePct,
        'fail_rate_pct'    => $failRatePct,
        'students_passing' => (int)($stuPF['students_passing'] ?? 0),
        'students_failing' => (int)($stuPF['students_failing'] ?? 0),
        'attention_count'  => $attentionCount,
    ];
}

function get_historical_grade_trends(PDO $pdo, array $filters = [], ?int $facultyId = null): array
{
    $passingGrade = (float)get_setting('passing_grade', '75');
    $trendFilters = $filters;
    unset($trendFilters['academic_year_id'], $trendFilters['semester_id']);
    [$whereSql, $params] = build_analytics_filter_sql($trendFilters, 'st', 'gr');
    if ($facultyId !== null) {
        $whereSql .= ' AND gr.faculty_id = ?';
        $params[] = $facultyId;
    }

    $stmt = $pdo->prepare("
        SELECT
            ay.id AS academic_year_id,
            sem.id AS semester_id,
            ay.year_label,
            sem.name AS semester_name,
            ROUND(AVG(gr.final_grade), 2) AS avg_grade,
            COUNT(*) AS total_records,
            SUM(CASE WHEN gr.final_grade >= ? THEN 1 ELSE 0 END) AS pass_count,
            SUM(CASE WHEN gr.final_grade < ? THEN 1 ELSE 0 END) AS fail_count,
            ROUND((SUM(CASE WHEN gr.final_grade >= ? THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0, 1) AS pass_rate
        FROM grade_records gr
        JOIN students st ON st.id = gr.student_id
        JOIN academic_years ay ON ay.id = gr.academic_year_id
        JOIN semesters sem ON sem.id = gr.semester_id
        WHERE $whereSql
        GROUP BY ay.id, sem.id, ay.year_label, sem.name, sem.sort_order
        ORDER BY ay.year_label ASC, sem.sort_order ASC
    ");
    $stmt->execute(array_merge([$passingGrade, $passingGrade, $passingGrade], $params));
    return $stmt->fetchAll();
}

function get_attendance_trends(PDO $pdo, array $filters = [], ?int $facultyId = null): array
{
    [$whereSql, $params] = build_analytics_filter_sql($filters, 'st', 'ar');
    if ($facultyId !== null) {
        $whereSql .= ' AND ar.faculty_id = ?';
        $attParams = array_merge($params, [$facultyId]);
    } else {
        $attParams = $params;
    }

    $stmt = $pdo->prepare("
        SELECT
            ar.attendance_date,
            COUNT(*) AS total_records,
            SUM(CASE WHEN ar.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN ar.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN ar.status = 'Excused' THEN 1 ELSE 0 END) AS excused_count,
            ROUND((SUM(CASE WHEN ar.status = 'Present' THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0, 1) AS attendance_pct
        FROM attendance_records ar
        JOIN students st ON st.id = ar.student_id
        WHERE $whereSql
        GROUP BY ar.attendance_date
        ORDER BY ar.attendance_date ASC
    ");
    $stmt->execute($attParams);
    return $stmt->fetchAll();
}

function get_subject_performance(PDO $pdo, array $filters = [], ?int $facultyId = null): array
{
    $passingGrade = (float)get_setting('passing_grade', '75');
    [$whereSql, $params] = build_analytics_filter_sql($filters, 'st', 'gr');
    if ($facultyId !== null) {
        $whereSql .= ' AND gr.faculty_id = ?';
        $params[] = $facultyId;
    }

    $stmt = $pdo->prepare("
        SELECT
            sub.id AS subject_id,
            sub.code AS subject_code,
            sub.name AS subject_name,
            COUNT(*) AS total_students,
            ROUND(AVG(gr.final_grade), 2) AS avg_grade,
            MIN(gr.final_grade) AS min_grade,
            MAX(gr.final_grade) AS max_grade,
            SUM(CASE WHEN gr.final_grade >= ? THEN 1 ELSE 0 END) AS pass_count,
            SUM(CASE WHEN gr.final_grade < ? THEN 1 ELSE 0 END) AS fail_count,
            ROUND((SUM(CASE WHEN gr.final_grade < ? THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0, 1) AS failure_rate
        FROM grade_records gr
        JOIN subjects sub ON sub.id = gr.subject_id AND sub.course_code = 'BSIS' AND sub.year_level = 4
        JOIN students st ON st.id = gr.student_id
        WHERE $whereSql
        GROUP BY sub.id, sub.code, sub.name
        ORDER BY avg_grade ASC
    ");
    $stmt->execute(array_merge([$passingGrade, $passingGrade, $passingGrade], $params));
    return $stmt->fetchAll();
}

function get_section_distribution(PDO $pdo, array $filters = [], ?int $facultyId = null): array
{
    $stConds = ["st.is_archived = 0 AND st.course_code = 'BSIS' AND st.year_level = 4"];
    $params = [];
    if (!empty($filters['section_id'])) {
        $stConds[] = 'st.section_id = ?';
        $params[] = (int)$filters['section_id'];
    }
    if ($facultyId !== null) {
        $stConds[] = 'st.id IN (SELECT DISTINCT student_id FROM enrollments WHERE faculty_id = ?)';
        $params[] = $facultyId;
    }
    $stJoinCond = implode(' AND ', $stConds);

    $stmt = $pdo->prepare("
        SELECT
            sec.id AS section_id,
            sec.section_code,
            sec.name AS section_name,
            COUNT(st.id) AS student_count
        FROM sections sec
        LEFT JOIN students st ON st.section_id = sec.id AND $stJoinCond
        WHERE sec.course_code = 'BSIS' AND sec.year_level = 4 AND sec.section_code IN ('A', 'B', 'C')
        GROUP BY sec.id, sec.section_code, sec.name
        ORDER BY sec.section_code ASC
    ");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_section_comparison(PDO $pdo, array $filters = []): array
{
    $passingGrade = (float)get_setting('passing_grade', '75');
    $sections = get_authorized_sections($pdo);
    $results = [];

    foreach ($sections as $sec) {
        $secId = (int)$sec['id'];
        if (!empty($filters['section_id']) && (int)$filters['section_id'] !== $secId) {
            continue;
        }
        if (!empty($filters['section_code']) && $filters['section_code'] !== $sec['section_code']) {
            continue;
        }

        // Population & monitoring count for this section
        $stStmt = $pdo->prepare("
            SELECT
                COUNT(*) AS student_count,
                SUM(CASE WHEN am.classification IN ('Needs Attention', 'High Academic Concern') THEN 1 ELSE 0 END) AS attention_count
            FROM students st
            LEFT JOIN academic_monitoring am ON am.student_id = st.id
            WHERE st.section_id = ? AND " . build_bsis_student_scope_sql('st')
        );
        $stStmt->execute([$secId]);
        $stRow = $stStmt->fetch();

        // Grade metrics for this section
        $grConds = ["st.section_id = ?", build_bsis_student_scope_sql('st')];
        $grParams = [$passingGrade, $passingGrade, $passingGrade, $passingGrade, $secId];
        if (!empty($filters['academic_year_id'])) {
            $grConds[] = 'gr.academic_year_id = ?';
            $grParams[] = (int)$filters['academic_year_id'];
        }
        if (!empty($filters['semester_id'])) {
            $grConds[] = 'gr.semester_id = ?';
            $grParams[] = (int)$filters['semester_id'];
        }
        if (!empty($filters['subject_id'])) {
            $grConds[] = 'gr.subject_id = ?';
            $grParams[] = (int)$filters['subject_id'];
        }
        $grWhere = implode(' AND ', $grConds);

        $grStmt = $pdo->prepare("
            SELECT
                COUNT(gr.id) AS grade_count,
                ROUND(AVG(gr.final_grade), 2) AS avg_grade,
                SUM(CASE WHEN gr.final_grade >= ? THEN 1 ELSE 0 END) AS pass_count,
                SUM(CASE WHEN gr.final_grade < ? THEN 1 ELSE 0 END) AS fail_count,
                ROUND((SUM(CASE WHEN gr.final_grade >= ? THEN 1.0 ELSE 0.0 END) / NULLIF(COUNT(gr.id), 0)) * 100.0, 1) AS pass_rate,
                ROUND((SUM(CASE WHEN gr.final_grade < ? THEN 1.0 ELSE 0.0 END) / NULLIF(COUNT(gr.id), 0)) * 100.0, 1) AS fail_rate
            FROM grade_records gr
            JOIN students st ON st.id = gr.student_id
            WHERE $grWhere
        ");
        $grStmt->execute($grParams);
        $grRow = $grStmt->fetch();

        // Attendance metrics for this section
        $attConds = ["st.section_id = ?", build_bsis_student_scope_sql('st')];
        $attParams = [$secId];
        if (!empty($filters['academic_year_id'])) {
            $attConds[] = 'ar.academic_year_id = ?';
            $attParams[] = (int)$filters['academic_year_id'];
        }
        if (!empty($filters['semester_id'])) {
            $attConds[] = 'ar.semester_id = ?';
            $attParams[] = (int)$filters['semester_id'];
        }
        $attWhere = implode(' AND ', $attConds);

        $attStmt = $pdo->prepare("
            SELECT
                COUNT(ar.id) AS total_att,
                ROUND((SUM(CASE WHEN ar.status = 'Present' THEN 1.0 ELSE 0.0 END) / NULLIF(COUNT(ar.id), 0)) * 100.0, 1) AS attendance_pct
            FROM attendance_records ar
            JOIN students st ON st.id = ar.student_id
            WHERE $attWhere
        ");
        $attStmt->execute($attParams);
        $attRow = $attStmt->fetch();

        $results[] = [
            'section_id'      => $secId,
            'section_code'    => $sec['section_code'],
            'section_name'    => $sec['name'],
            'student_count'   => (int)($stRow['student_count'] ?? 0),
            'attention_count' => (int)($stRow['attention_count'] ?? 0),
            'grade_count'     => (int)($grRow['grade_count'] ?? 0),
            'avg_grade'       => $grRow['avg_grade'] !== null ? (float)$grRow['avg_grade'] : 0.0,
            'pass_count'      => (int)($grRow['pass_count'] ?? 0),
            'fail_count'      => (int)($grRow['fail_count'] ?? 0),
            'pass_rate'       => $grRow['pass_rate'] !== null ? (float)$grRow['pass_rate'] : 0.0,
            'fail_rate'       => $grRow['fail_rate'] !== null ? (float)$grRow['fail_rate'] : 0.0,
            'attendance_pct'  => $attRow['attendance_pct'] !== null ? (float)$attRow['attendance_pct'] : 0.0,
        ];
    }

    return $results;
}

function get_low_attendance_students(PDO $pdo, array $filters = []): array
{
    $threshold = (float)get_setting('attendance_threshold', '80');
    [$whereSql, $params] = build_analytics_filter_sql($filters, 'st', 'ar');

    $stmt = $pdo->prepare("
        SELECT
            st.id AS student_id,
            st.student_no,
            st.first_name,
            st.last_name,
            st.section_code,
            sec.name AS section_name,
            COUNT(*) AS total_days,
            SUM(CASE WHEN ar.status = 'Present' THEN 1 ELSE 0 END) AS present_days,
            SUM(CASE WHEN ar.status = 'Absent' THEN 1 ELSE 0 END) AS absent_days,
            SUM(CASE WHEN ar.status = 'Excused' THEN 1 ELSE 0 END) AS excused_days,
            ROUND((SUM(CASE WHEN ar.status = 'Present' THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0, 1) AS attendance_pct
        FROM attendance_records ar
        JOIN students st ON st.id = ar.student_id
        JOIN sections sec ON sec.id = st.section_id
        WHERE $whereSql
        GROUP BY st.id, st.student_no, st.first_name, st.last_name, st.section_code, sec.name
        HAVING (SUM(CASE WHEN ar.status = 'Present' THEN 1.0 ELSE 0.0 END) / COUNT(*)) * 100.0 < ?
        ORDER BY attendance_pct ASC
    ");
    $stmt->execute(array_merge($params, [$threshold]));
    return $stmt->fetchAll();
}
