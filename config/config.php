<?php
/**
 * CHMSU SIS – BSIS 4th Year Student Information System
 * Bachelor of Science in Information Systems
 * Carlos Hilado Memorial State University (CHMSU)
 * Core Application Configuration
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

define('APP_NAME', 'CHMSU – BSIS 4th Year Student Information System');
define('APP_SHORT_NAME', 'CHMSU SIS');
define('PROGRAM_NAME', 'Bachelor of Science in Information Systems');
define('PROGRAM_CODE', 'BSIS');
define('TARGET_YEAR_LEVEL', 4);
define('TARGET_YEAR_LABEL', '4th Year');
define('AUTHORIZED_SECTIONS', [
    'A' => 'BSIS 4th Year – Section A',
    'B' => 'BSIS 4th Year – Section B',
    'C' => 'BSIS 4th Year – Section C',
]);
define('INSTITUTION_NAME', 'Carlos Hilado Memorial State University');
define('INSTITUTION_SHORT', 'CHMSU');
define('APP_VERSION', '2.0.0');

// Paths
define('BASE_PATH', dirname(__DIR__));
define('DB_SQLITE_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'acerada.sqlite');

// Database Configuration
// Default: 'sqlite' (works out-of-the-box; set ACERADA_DB_DRIVER=mysql when MySQL/MariaDB is active)
define('DB_DRIVER', getenv('ACERADA_DB_DRIVER') ?: 'sqlite');
define('DB_HOST', getenv('ACERADA_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('ACERADA_DB_PORT') ?: '3306');
define('DB_NAME', getenv('ACERADA_DB_NAME') ?: 'acerada_chmsu');
define('DB_USER', getenv('ACERADA_DB_USER') ?: 'root');
define('DB_PASS', getenv('ACERADA_DB_PASS') ?: '');

date_default_timezone_set('Asia/Manila');
