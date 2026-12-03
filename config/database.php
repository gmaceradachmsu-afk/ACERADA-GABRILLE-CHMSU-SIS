<?php
/**
 * ACERADA – BSIS 4th Year Academic Management System
 * Database Connection & Auto-Initialization (MySQL & SQLite)
 */

require_once __DIR__ . '/config.php';

function initialize_mysql_schema(PDO $pdo): void
{
    $rawSql = file_get_contents(BASE_PATH . '/database/schema_mysql.sql');
    $lines = preg_split('/\R/', $rawSql);
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);
    $statements = array_filter(array_map('trim', explode(';', $cleanSql)));
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }
    require_once BASE_PATH . '/database/seed.php';
    seed_acerada_database($pdo);
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    if (DB_DRIVER === 'mysql') {
        $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `$dbNameSafe` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $serverPdo = null;

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, $dbNameSafe);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Verify schema exists and matches the restricted BSIS 4th Year structure
        $needsInit = false;
        try {
            $colCheck = $pdo->query("SHOW COLUMNS FROM sections LIKE 'section_code'")->fetch();
            $secCount = $colCheck ? (int)$pdo->query('SELECT COUNT(*) FROM sections')->fetchColumn() : 0;
            if (!$colCheck || $secCount !== 3) {
                $needsInit = true;
            }
        } catch (Throwable $e) {
            $needsInit = true;
        }

        if ($needsInit) {
            initialize_mysql_schema($pdo);
        }

        return $pdo;
    }

    // SQLite fallback when ACERADA_DB_DRIVER=sqlite
    $dbDir = dirname(DB_SQLITE_PATH);
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0775, true);
    }

    $needsInit = !file_exists(DB_SQLITE_PATH) || filesize(DB_SQLITE_PATH) === 0;
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');

    if (!$needsInit) {
        try {
            $cols = array_column($pdo->query("PRAGMA table_info(sections)")->fetchAll(), 'name');
            if (!in_array('section_code', $cols, true)) {
                $pdo = null;
                @unlink(DB_SQLITE_PATH);
                $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA journal_mode = WAL;');
                $needsInit = true;
            }
        } catch (Throwable $e) {
            $needsInit = true;
        }
    }

    if ($needsInit) {
        $schemaSql = file_get_contents(BASE_PATH . '/database/schema_sqlite.sql');
        $pdo->exec($schemaSql);
        require_once BASE_PATH . '/database/seed.php';
        seed_acerada_database($pdo);
    }

    return $pdo;
}
