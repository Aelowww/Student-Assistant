<!-- Layer: Documentation. -->

# Shiftline — Student Assistant DTR

A localhost PHP and MySQL attendance application for managing student assistants, schedules, daily time records, absences, and reports. It keeps the existing Shiftline interface and follows the assignment's four-layer architecture.

## Architecture map

| Layer | Files | Responsibility |
| --- | --- | --- |
| Presentation | `index.html`, `styles.css`, `app.js`, `api.php` | Render the interface, collect input, check session/role/CSRF at the controller, and return JSON. `api.php` does not contain SQL. |
| Business logic | `services/AuthService.php`, `services/RegistrationService.php`, `services/AttendanceService.php` | Validate data, enforce roles, authenticate accounts, compute attendance status, and prepare reports. Services do not run SQL or start transactions. |
| Data access | `data/*Repository.php` | Run prepared SQL queries. Repositories own database transactions. |
| Database | `database.sql` | Define the MySQL database, tables, constraints, and relationships. |

`config/bootstrap.php` sets the application timezone to `Asia/Manila` and configures the session cookie. `config/database.php` provides the shared PDO connection.

## Setup with WampServer or XAMPP

1. Copy the project into the server's web root. For example, use `C:\wamp64\www\ITPC9` for WampServer or `C:\xampp\htdocs\ITPC9` for XAMPP.
2. Start Apache and MySQL/MariaDB in the server control panel.
3. Open phpMyAdmin, choose **Import**, and import `database.sql`.
4. Open `http://localhost/ITPC9/`. On first use, create the administrator account. There is no default username or password.
5. Students can select **New here? Create an account** and register with their full name, username, and password. New accounts are student-assistant accounts and remain pending until an administrator completes their student details and activates them on the Assistants page.

The default connection is `127.0.0.1`, database `student_assistant_dtr`, user `root`, and a blank password. Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP environment if your local MySQL/MariaDB setup differs.

Public registration creates only `student_assistant` accounts and is enabled after first-run admin setup. It creates a pending (`Inactive`) assistant record with a generated temporary student number; an administrator completes the student number, course, and year level while reviewing the account. Only the initial setup flow creates the administrator account. Student accounts see their own My DTR page and cannot use timekeeping until activated.

## Attendance rules

- There is one attendance record per assistant per date.
- The earliest scheduled shift for that date is used when calculating lateness.
- An arrival at or before 10 minutes after the scheduled start is **Present**. An arrival after that grace period is **Late**; `minutes_late` counts from the scheduled start.
- An administrator opening the dashboard automatically marks missing records for eligible active assistants on each of the last 30 past dates. It uses that date's weekday schedule and does not overwrite an existing record.
- An administrator can also call the `markAbsences` API action for any past date. Future and current dates are rejected by this action.
- Student assistant sessions can view only their own schedule and attendance, and their time in/out actions always target their linked account.
- Five failed login attempts in the current session trigger a five-minute wait.

## Reports

The Reports page accepts a date range and assistant filter. The server returns Present, Late, and Absent totals, total minutes late, a per-assistant summary, and detail records. The page supports CSV export and print-friendly output.

## Database

`database.sql` retains the existing table and column names: `users`, `student_assistants`, `schedules`, and `attendance`. The unique attendance key enforces one record per assistant per day; the unique assistant `user_id` key supports the one-to-one account link. No table or column names were changed for this refactor.
