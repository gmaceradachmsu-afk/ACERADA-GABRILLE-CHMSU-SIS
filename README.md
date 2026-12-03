# ACERADA – BSIS 4th Year Academic Management System

**Program:** Bachelor of Science in Information Systems (BSIS) — 4th Year  
**Institution:** Carlos Hilado Memorial State University (CHMSU)

> **Exclusive Academic Scope:** ACERADA exclusively manages and analyzes **BSIS 4th Year – Section A**, **BSIS 4th Year – Section B**, and **BSIS 4th Year – Section C**. All analytics and academic monitoring use historical database records, mathematical calculations, statistical aggregations, and transparent rule-based conditions ONLY (No AI or Machine Learning).

---

## Authorized Academic Groups
- **BSIS 4th Year – Section A**
- **BSIS 4th Year – Section B**
- **BSIS 4th Year – Section C**

---

## Technology Stack
- **Backend:** PHP 8.2+ (PDO, Session Auth, CSRF Protection, RBAC, Audit Trail)
- **Database:** MySQL / MariaDB (`acerada_chmsu`, `database/schema_mysql.sql`) with `CHECK` and composite foreign-key constraints enforcing `Course = BSIS`, `Year Level = 4`, and `Section IN ('A', 'B', 'C')` (SQLite fallback also supported via `ACERADA_DB_DRIVER=sqlite`)
- **Frontend:** HTML5, CSS3 (CHMSU Dark Green, White & Gold theme), Vanilla JavaScript, Chart.js 4

---

## Running the System
1. Ensure XAMPP MySQL/MariaDB is running (`C:\xampp\mysql\bin\mysqld.exe`).
2. Start the PHP server from `GAB MANACQ`:
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000
   ```
3. Open **http://localhost:8000** in your browser. `config/database.php` automatically creates `acerada_chmsu`, applies `database/schema_mysql.sql`, and seeds BSIS 4th Year Sections A, B, and C records via `database/seed.php`.

---

## Default Accounts

| Role | Username | Password |
| :--- | :--- | :--- |
| **Super Administrator** | `superadmin` | `Admin@123` |
| **University Administrator** | `univadmin` | `Univ@123` |
| **Faculty Member** | `faculty1` | `Faculty@123` |
| **Academic Personnel** | `acadstaff` | `Acad@123` |
