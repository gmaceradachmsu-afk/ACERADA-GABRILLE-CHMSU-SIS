<?php
require_permission('students.view');
$pdo = get_db();
$user = current_user();
$canManage = has_permission('students.manage');
$pageTitle = 'BSIS 4th Year Student Management';

$bsisCourse = get_bsis_course($pdo);
$authorizedSections = get_authorized_sections($pdo);

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_student' || $action === 'update_student') {
        $studentNo = trim($_POST['student_no'] ?? '');
        $firstName = trim($_POST['first_name'] ?? '');
        $middleName = trim($_POST['middle_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $suffix = trim($_POST['suffix'] ?? '');
        $sex = $_POST['sex'] ?? 'Male';
        $dob = $_POST['date_of_birth'] ?? '';
        $email = trim($_POST['email'] ?? '');
        $contact = trim($_POST['contact_number'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $sectionId = (int)($_POST['section_id'] ?? 0);
        $acadStatus = $_POST['academic_status'] ?? 'Regular';
        $enrollStatus = $_POST['enrollment_status'] ?? 'Enrolled';
        $admissionAyId = !empty($_POST['admission_academic_year_id']) ? (int)$_POST['admission_academic_year_id'] : null;

        // Reject any spoofed course or year level attempt
        $postedCourse = isset($_POST['course_code']) ? strtoupper(trim((string)$_POST['course_code'])) : 'BSIS';
        $postedYear = isset($_POST['year_level']) ? (int)$_POST['year_level'] : 4;
        $validSection = validate_authorized_section($pdo, $sectionId);

        if ($postedCourse !== 'BSIS' || $postedYear !== 4 || !$validSection) {
            set_flash('danger', 'Scope Violation: Students must belong exclusively to BSIS, 4th Year, and Section A, B, or C.');
        } elseif (!$studentNo || !$firstName || !$lastName || !$dob || !$email) {
            set_flash('danger', 'Please fill in all required student fields.');
        } elseif (!in_array($sex, ['Male', 'Female', 'Other'], true)
            || !in_array($acadStatus, ['Regular', 'Irregular', 'Probation', 'Graduated'], true)
            || !in_array($enrollStatus, ['Enrolled', 'Inactive', 'Leave of Absence'], true)) {
            set_flash('danger', 'Invalid student status or demographic value supplied.');
        } else {
            // Automatically enforce Course = BSIS and Year Level = 4th Year
            $courseId = (int)$bsisCourse['id'];
            $courseCode = 'BSIS';
            $yearLevel = 4;
            $sectionCode = $validSection['section_code'];

            try {
                if ($action === 'create_student') {
                    $stmt = $pdo->prepare('
                        INSERT INTO students (
                            student_no, first_name, middle_name, last_name, suffix, sex, date_of_birth,
                            email, contact_number, address, course_id, course_code, year_level,
                            section_id, section_code, academic_status, enrollment_status, admission_academic_year_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $stmt->execute([
                        $studentNo, $firstName, $middleName ?: null, $lastName, $suffix ?: null,
                        $sex, $dob, $email, $contact ?: null, $address ?: null,
                        $courseId, $courseCode, $yearLevel,
                        (int)$validSection['id'], $sectionCode,
                        $acadStatus, $enrollStatus, $admissionAyId
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    evaluate_student_monitoring($pdo, $newId, (int)$user['id']);
                    log_audit((int)$user['id'], $user['username'], 'CREATE_STUDENT', 'Students', (string)$newId, "Registered BSIS 4th Year student $studentNo ({$validSection['name']})");
                    create_notification('university_admin', null, 'New BSIS 4th Year Student Registered', "$firstName $lastName ($studentNo) registered in {$validSection['name']}.", 'info', "index.php?page=student_profile&id=$newId");
                    set_flash('success', "Student $studentNo registered under {$validSection['name']}.");
                } else {
                    $id = (int)($_POST['student_id'] ?? 0);
                    $stmt = $pdo->prepare('
                        UPDATE students
                        SET student_no=?, first_name=?, middle_name=?, last_name=?, suffix=?, sex=?, date_of_birth=?,
                            email=?, contact_number=?, address=?, course_id=?, course_code=?, year_level=?,
                            section_id=?, section_code=?, academic_status=?, enrollment_status=?, admission_academic_year_id=?,
                            updated_at=CURRENT_TIMESTAMP
                        WHERE id=?
                    ');
                    $stmt->execute([
                        $studentNo, $firstName, $middleName ?: null, $lastName, $suffix ?: null,
                        $sex, $dob, $email, $contact ?: null, $address ?: null,
                        $courseId, $courseCode, $yearLevel,
                        (int)$validSection['id'], $sectionCode,
                        $acadStatus, $enrollStatus, $admissionAyId, $id
                    ]);
                    log_audit((int)$user['id'], $user['username'], 'UPDATE_STUDENT', 'Students', (string)$id, "Updated BSIS 4th Year student $studentNo ({$validSection['name']})");
                    set_flash('success', "Student $studentNo updated ({$validSection['name']}).");
                }
            } catch (PDOException $e) {
                set_flash('danger', 'Database validation error: Duplicate Student ID or unauthorized academic scope.');
            }
        }
        header('Location: index.php?page=students');
        exit;
    }

    if ($action === 'toggle_archive') {
        $id = (int)($_POST['student_id'] ?? 0);
        $archive = (int)($_POST['archive_state'] ?? 1);
        $newStatus = $archive ? 'Archived' : 'Enrolled';
        $pdo->prepare("UPDATE students SET is_archived = ?, enrollment_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND course_code = 'BSIS' AND year_level = 4")->execute([$archive, $newStatus, $id]);
        log_audit((int)$user['id'], $user['username'], $archive ? 'ARCHIVE_STUDENT' : 'RESTORE_STUDENT', 'Students', (string)$id, "Set archive=$archive");
        set_flash('success', $archive ? 'BSIS 4th Year student record archived.' : 'BSIS 4th Year student record restored.');
        header('Location: index.php?page=students');
        exit;
    }
}

// Search, Filter, Sort, Pagination (Strictly BSIS 4th Year Sections A, B, C)
$search = trim($_GET['q'] ?? '');
$sectionFilter = $_GET['section_id'] ?? '';
$statusFilter = $_GET['enrollment_status'] ?? '';
$showArchived = ($_GET['show_archived'] ?? '0') === '1';
$sort = $_GET['sort'] ?? 'last_name';
$dir = strtoupper($_GET['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
$allowedSorts = [
    'student_no'        => 'st.student_no',
    'last_name'         => 'st.last_name',
    'section'           => 'sec.section_code',
    'enrollment_status' => 'st.enrollment_status',
];
$sortCol = $allowedSorts[$sort] ?? 'st.last_name';

$where = [
    'st.is_archived = ?',
    "st.course_code = 'BSIS'",
    'st.year_level = 4',
    "st.section_code IN ('A', 'B', 'C')",
];
$params = [$showArchived ? 1 : 0];

if ($user['role_slug'] === 'faculty' && $user['faculty_id']) {
    $where[] = 'st.id IN (SELECT DISTINCT student_id FROM enrollments WHERE faculty_id = ?)';
    $params[] = $user['faculty_id'];
}

if ($search !== '') {
    $where[] = '(st.student_no LIKE ? OR st.first_name LIKE ? OR st.last_name LIKE ? OR st.email LIKE ?)';
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}
if ($sectionFilter !== '') {
    $where[] = 'st.section_id = ?';
    $params[] = (int)$sectionFilter;
}
if ($statusFilter !== '') {
    $where[] = 'st.enrollment_status = ?';
    $params[] = $statusFilter;
}

$whereSql = implode(' AND ', $where);
$countSql = "SELECT COUNT(*) FROM students st JOIN sections sec ON sec.id = st.section_id WHERE $whereSql";
$dataSql = "
    SELECT st.*, c.name AS course_name,
           sec.name AS section_name, sec.section_code,
           am.classification AS monitoring_class
    FROM students st
    JOIN courses c ON c.id = st.course_id
    JOIN sections sec ON sec.id = st.section_id
    LEFT JOIN academic_monitoring am ON am.student_id = st.id
    WHERE $whereSql
    ORDER BY $sortCol $dir, st.last_name ASC
";

$pageNum = (int)($_GET['p'] ?? 1);
$pager = paginate_query($pdo, $countSql, $dataSql, $params, $pageNum, 12);

$academicYears = $pdo->query('SELECT id, year_label FROM academic_years ORDER BY year_label DESC')->fetchAll();

// If editing a specific student
$editStudent = null;
if ($canManage && !empty($_GET['edit_id'])) {
    $stStmt = $pdo->prepare("SELECT * FROM students WHERE id = ? AND course_code = 'BSIS' AND year_level = 4 AND section_code IN ('A', 'B', 'C')");
    $stStmt->execute([(int)$_GET['edit_id']]);
    $editStudent = $stStmt->fetch();
}

include BASE_PATH . '/includes/layout_header.php';
?>

<div class="page-header">
    <div>
        <h2>BSIS 4th Year Student Information Management</h2>
        <p><?= e(PROGRAM_NAME) ?> — 4th Year Directory (Sections A, B, and C Only).</p>
    </div>
    <?php if ($canManage): ?>
        <button type="button" class="btn btn-primary" onclick="openModal('studentModal')">+ Register BSIS 4th Year Student</button>
    <?php endif; ?>
</div>

<form method="GET" action="index.php" class="filter-bar">
    <input type="hidden" name="page" value="students">
    <div class="form-group" style="min-width:240px;">
        <label>Search BSIS 4th Year Student</label>
        <input type="text" name="q" class="form-control" placeholder="Student ID, Name, or Email..." value="<?= e($search) ?>">
    </div>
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
        <label>Enrollment Status</label>
        <select name="enrollment_status" class="form-control">
            <option value="">All Statuses</option>
            <?php foreach (['Enrolled', 'Inactive', 'Leave of Absence', 'Archived'] as $stOpt): ?>
                <option value="<?= $stOpt ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="max-width:140px;">
        <label>Record View</label>
        <select name="show_archived" class="form-control">
            <option value="0" <?= !$showArchived ? 'selected' : '' ?>>Active</option>
            <option value="1" <?= $showArchived ? 'selected' : '' ?>>Archived</option>
        </select>
    </div>
    <div style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="index.php?page=students" class="btn btn-outline">Reset</a>
    </div>
</form>

<div class="card">
    <div class="card-header">
        <h3>BSIS 4th Year Student Directory (<?= number_format($pager['total']) ?> records)</h3>
        <div style="font-size:12px;color:var(--text-muted);">Course: BSIS • Year Level: 4th Year</div>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th><a href="<?= e(build_query_url(['sort' => 'student_no', 'dir' => ($sort === 'student_no' && $dir === 'ASC') ? 'DESC' : 'ASC'])) ?>">Student ID</a></th>
                    <th><a href="<?= e(build_query_url(['sort' => 'last_name', 'dir' => ($sort === 'last_name' && $dir === 'ASC') ? 'DESC' : 'ASC'])) ?>">Full Name</a></th>
                    <th>Program &amp; Year</th>
                    <th><a href="<?= e(build_query_url(['sort' => 'section', 'dir' => ($sort === 'section' && $dir === 'ASC') ? 'DESC' : 'ASC'])) ?>">Authorized Section</a></th>
                    <th>Academic Status</th>
                    <th>Monitoring</th>
                    <th><a href="<?= e(build_query_url(['sort' => 'enrollment_status', 'dir' => ($sort === 'enrollment_status' && $dir === 'ASC') ? 'DESC' : 'ASC'])) ?>">Enrollment</a></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr><td colspan="8" style="text-align:center;padding:24px;color:var(--text-muted);">No BSIS 4th Year student records found matching your criteria.</td></tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
                        <?php
                            $monClass = $row['monitoring_class'] ?? 'Normal Monitoring';
                            $monBadge = $monClass === 'High Academic Concern' ? 'badge-danger' : ($monClass === 'Needs Attention' ? 'badge-warning' : 'badge-success');
                            $enrBadge = $row['enrollment_status'] === 'Enrolled' ? 'badge-success' : ($row['enrollment_status'] === 'Archived' ? 'badge-neutral' : 'badge-warning');
                        ?>
                        <tr>
                            <td><strong><?= e($row['student_no']) ?></strong></td>
                            <td>
                                <a href="index.php?page=student_profile&id=<?= $row['id'] ?>" style="font-weight:600;"><?= e(format_student_name($row)) ?></a>
                                <div style="font-size:11px;color:var(--text-muted);"><?= e($row['email']) ?></div>
                            </td>
                            <td><strong>BSIS</strong> • 4th Year</td>
                            <td><span class="badge badge-gold"><?= e($row['section_name']) ?></span></td>
                            <td><?= e($row['academic_status']) ?></td>
                            <td><span class="badge <?= $monBadge ?>"><?= e($monClass) ?></span></td>
                            <td><span class="badge <?= $enrBadge ?>"><?= e($row['enrollment_status']) ?></span></td>
                            <td style="white-space:nowrap;">
                                <a href="index.php?page=student_profile&id=<?= $row['id'] ?>" class="btn btn-outline btn-sm">Profile</a>
                                <?php if ($canManage): ?>
                                    <a href="index.php?page=students&edit_id=<?= $row['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="POST" action="index.php?page=students" style="display:inline;" onsubmit="return confirm('Are you sure you want to <?= $row['is_archived'] ? 'restore' : 'archive' ?> this BSIS 4th Year student record?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_archive">
                                        <input type="hidden" name="student_id" value="<?= $row['id'] ?>">
                                        <input type="hidden" name="archive_state" value="<?= $row['is_archived'] ? '0' : '1' ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);"><?= $row['is_archived'] ? 'Restore' : 'Archive' ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body" style="padding-top:8px;">
        <div class="pagination">
            <div style="font-size:12px;color:var(--text-muted);">Showing page <?= $pager['page'] ?> of <?= $pager['total_pages'] ?> (<?= $pager['total'] ?> BSIS 4th Year students)</div>
            <div class="page-links">
                <?php for ($i = 1; $i <= $pager['total_pages']; $i++): ?>
                    <?php if ($i === $pager['page']): ?>
                        <span class="active"><?= $i ?></span>
                    <?php else: ?>
                        <a href="<?= e(build_query_url(['p' => $i])) ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<!-- Add / Edit BSIS 4th Year Student Modal -->
<div class="modal-backdrop <?= $editStudent ? 'open' : '' ?>" id="studentModal">
    <div class="modal-box" style="max-width:760px;">
        <div class="modal-header">
            <h3><?= $editStudent ? 'Edit BSIS 4th Year Student Record' : 'Register New BSIS 4th Year Student' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('studentModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="alert alert-info" style="margin-bottom:14px;">
                <strong>Automatic Academic Scope Assignment:</strong> Course is automatically locked to <strong>Bachelor of Science in Information Systems (BSIS)</strong> and Year Level is locked to <strong>4th Year</strong>. Select Section A, B, or C below.
            </div>
            <form method="POST" action="index.php?page=students">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editStudent ? 'update_student' : 'create_student' ?>">
                <?php if ($editStudent): ?>
                    <input type="hidden" name="student_id" value="<?= (int)$editStudent['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Student ID *</label>
                        <input type="text" name="student_no" class="form-control" required placeholder="e.g. 2022-0110" value="<?= e($editStudent['student_no'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>First Name *</label>
                        <input type="text" name="first_name" class="form-control" required value="<?= e($editStudent['first_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Middle Name</label>
                        <input type="text" name="middle_name" class="form-control" value="<?= e($editStudent['middle_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Last Name *</label>
                        <input type="text" name="last_name" class="form-control" required value="<?= e($editStudent['last_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Suffix</label>
                        <input type="text" name="suffix" class="form-control" placeholder="Jr., III" value="<?= e($editStudent['suffix'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Sex *</label>
                        <select name="sex" class="form-control" required>
                            <?php foreach (['Male', 'Female', 'Other'] as $sx): ?>
                                <option value="<?= $sx ?>" <?= ($editStudent['sex'] ?? '') === $sx ? 'selected' : '' ?>><?= $sx ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date of Birth *</label>
                        <input type="date" name="date_of_birth" class="form-control" required value="<?= e($editStudent['date_of_birth'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Email Address *</label>
                        <input type="email" name="email" class="form-control" required value="<?= e($editStudent['email'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Contact Number</label>
                        <input type="text" name="contact_number" class="form-control" value="<?= e($editStudent['contact_number'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="grid-column:span 2;">
                        <label>Address</label>
                        <input type="text" name="address" class="form-control" value="<?= e($editStudent['address'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Course / Program (Auto-Assigned)</label>
                        <input type="text" class="form-control locked-field" value="BSIS — Bachelor of Science in Information Systems" readonly>
                    </div>
                    <div class="form-group">
                        <label>Year Level (Auto-Assigned)</label>
                        <input type="text" class="form-control locked-field" value="4th Year" readonly>
                    </div>
                    <div class="form-group">
                        <label>Authorized Section (A, B, or C Only) *</label>
                        <select name="section_id" class="form-control" required>
                            <?php foreach ($authorizedSections as $sec): ?>
                                <option value="<?= $sec['id'] ?>" <?= (string)($editStudent['section_id'] ?? '') === (string)$sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Academic Status</label>
                        <select name="academic_status" class="form-control">
                            <?php foreach (['Regular', 'Irregular', 'Probation', 'Graduated'] as $as): ?>
                                <option value="<?= $as ?>" <?= ($editStudent['academic_status'] ?? 'Regular') === $as ? 'selected' : '' ?>><?= $as ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Enrollment Status</label>
                        <select name="enrollment_status" class="form-control">
                            <?php foreach (['Enrolled', 'Inactive', 'Leave of Absence'] as $es): ?>
                                <option value="<?= $es ?>" <?= ($editStudent['enrollment_status'] ?? 'Enrolled') === $es ? 'selected' : '' ?>><?= $es ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Admission Academic Year</label>
                        <select name="admission_academic_year_id" class="form-control">
                            <option value="">-- Select --</option>
                            <?php foreach ($academicYears as $ay): ?>
                                <option value="<?= $ay['id'] ?>" <?= (string)($editStudent['admission_academic_year_id'] ?? '') === (string)$ay['id'] ? 'selected' : '' ?>><?= e($ay['year_label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="margin-top:18px;display:flex;justify-content:flex-end;gap:8px;">
                    <button type="button" class="btn btn-outline" onclick="closeModal('studentModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary"><?= $editStudent ? 'Save Changes' : 'Register BSIS 4th Year Student' ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . '/includes/layout_footer.php'; ?>
