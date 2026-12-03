<?php
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $res = attempt_login($username, $password);
    if ($res['success']) {
        header('Location: index.php?page=dashboard');
        exit;
    }
    $error = $res['message'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | <?= e(APP_SHORT_NAME) ?> — <?= e(INSTITUTION_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/img/chmsu-logo.png">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="sis-login-body">
    <div class="sis-top-stripe"></div>

    <div class="sis-login-wrapper">
        <div class="sis-login-shell">
            <!-- Left CHMSU Institutional Branding Panel -->
            <div class="sis-login-banner">
                <div class="sis-banner-seal">
                    <?= render_chmsu_seal(92) ?>
                </div>
                <div class="sis-republic">Republic of the Philippines</div>
                <h1 class="sis-univ-name">CARLOS HILADO MEMORIAL<br>STATE UNIVERSITY</h1>
                <div class="sis-portal-subtitle">STUDENT INFORMATION SYSTEM (SIS)</div>
                <div class="sis-gold-divider"></div>

                <div class="sis-scope-box">
                    <div class="sis-scope-dept">College of Computer Studies</div>
                    <div class="sis-scope-prog"><?= e(PROGRAM_NAME) ?> (BSIS)</div>
                    <div class="sis-scope-pills">
                        <span>BSIS 4th Year – Section A</span>
                        <span>BSIS 4th Year – Section B</span>
                        <span>BSIS 4th Year – Section C</span>
                    </div>
                </div>

                <div class="sis-banner-footer">
                    Information and Communications Technology (ICT) • MIS Portal<br>
                    Historical Data Analytics &amp; Rule-Based Decision Support
                </div>
            </div>

            <!-- Right CHMSU SIS Authentication Panel -->
            <div class="sis-login-form-pane">
                <div class="sis-form-header">
                    <div class="sis-form-brand">
                        <?= render_chmsu_seal(42) ?>
                        <div>
                            <h2>CHMSU – BSIS 4th Year</h2>
                            <span>Student Information System Portal</span>
                        </div>
                    </div>
                    <p class="sis-signin-hint">Sign in with your CHMSU institutional account to start your session</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="index.php?page=login">
                    <?= csrf_field() ?>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>Academic Portal Scope</label>
                        <div class="sis-input-group">
                            <span class="sis-input-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                            </span>
                            <input type="text" class="form-control locked-field" value="CHMSU • BSIS 4th Year (Sections A, B, C)" readonly>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label for="username">Username or Institutional Email</label>
                        <div class="sis-input-group">
                            <span class="sis-input-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                            <input type="text" id="username" name="username" class="form-control" required autofocus placeholder="Enter username or @chmsu.edu.ph email" value="<?= e($_POST['username'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:18px;">
                        <label for="password">Password</label>
                        <div class="sis-input-group">
                            <span class="sis-input-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            </span>
                            <input type="password" id="password" name="password" class="form-control" required placeholder="Enter your password">
                            <button type="button" class="sis-pw-toggle" onclick="togglePassword()" title="Show/Hide Password">Show</button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary sis-submit-btn">
                        Sign In to CHMSU SIS
                    </button>
                </form>

                <div class="sis-demo-box">
                    <div class="sis-demo-title">Authorized Portal Accounts (Quick Fill):</div>
                    <div class="sis-demo-grid">
                        <button type="button" class="btn btn-outline btn-sm" onclick="fillLogin('superadmin','Admin@123')">Super Admin</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="fillLogin('univadmin','Univ@123')">University Admin</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="fillLogin('faculty1','Faculty@123')">Faculty Portal</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="fillLogin('acadstaff','Acad@123')">Registrar / Staff</button>
                    </div>
                </div>

                <div class="sis-privacy-note">
                    Protected under <strong>Republic Act No. 10173</strong> (Data Privacy Act of 2012).<br>
                    &copy; <?= date('Y') ?> <?= e(INSTITUTION_NAME) ?>. All Rights Reserved.
                </div>
            </div>
        </div>
    </div>

    <script>
        function fillLogin(u, p) {
            document.getElementById('username').value = u;
            document.getElementById('password').value = p;
        }
        function togglePassword() {
            const pw = document.getElementById('password');
            const btn = document.querySelector('.sis-pw-toggle');
            if (pw.type === 'password') {
                pw.type = 'text';
                btn.textContent = 'Hide';
            } else {
                pw.type = 'password';
                btn.textContent = 'Show';
            }
        }
    </script>
</body>
</html>
