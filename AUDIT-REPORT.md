# e-FAIL 2.0 — Project Audit & Repair Report

**Audit scope:** supplied ZIP, canonical project root `efail-laravel/` (the outer project directory)

## Executive result

The supplied source is a Laravel-connected migration in progress, not yet a production-ready or fully validated system. The repair addresses several concrete integration, authorization, jilid, borrowing, return, lifecycle and retention defects. The backend routes register successfully and all PHP/JavaScript source files pass syntax checks.

**End-to-end workflows have NOT been certified.** This environment does not have the PHP extensions required by PHPUnit or the PDO MySQL driver required to connect to the configured database. The supplied SQLite file contains only Laravel's three base migration records and no e-FAIL business tables or business data. No live MySQL/MariaDB database or browser session was available for workflow execution.

## Requirement checklist

| Area | Audit result | Notes |
|---|---|---|
| Project structure | Repaired / documented | The outer project is canonical. The archive also contained a divergent nested Laravel copy; it is excluded from the repaired package to avoid two competing project roots. |
| API routes | Registered | `php artisan route:list --path=api` lists 24 API routes. This verifies route registration, not endpoint behaviour. |
| Frontend API integration | Repaired | `js/api.js` is now loaded after all legacy modules as its own header requires. Legacy category loaders no longer make unauthenticated direct fetch calls. API failures do not silently become a localStorage data fallback. |
| Authentication | Partial | Sanctum bearer-token authentication and active-account middleware are present. The staff-number-only login is development-only and is not Government SSO. |
| Roles | Repaired in frontend/backend boundary | Penyelaras is no longer treated as view-only in the frontend. Submission routes remain authenticated; approval and user administration remain Pentadbir-only in Laravel. |
| Clearance | Partially repaired / backend checks present | File list/detail, application review and approval check clearance. Audit history and the user's own application file relation now filter restricted records. Runtime authorization tests remain blocked by missing database/PHP extensions. |
| File registration | Implemented in backend | New file rows are created only after approval. Applicant identity is taken from the authenticated application owner; personal-file subject `no_ic` remains a separate field. |
| File number / jilid numbering | Repaired in code; migration gated | Jilid 1 and subsequent jilid use the `/1`, `/2`, ... convention already documented by the migration. New jilid numbering is calculated by the backend. Safe uniqueness migrations stop if existing duplicate values need reconciliation. |
| Jilid history | Repaired in code | Approval locks the file group, calculates the next number, deactivates the previous active jilid, creates the next row and retains prior rows. A unique `(parent_file_id, jilid_no)` constraint is added by migration. Database concurrency testing is still required. |
| Borrowing | Repaired in code | Requests are restricted to the latest jilid, pending duplicates are checked under row lock, and approval rechecks the state. Borrower identity is stored by user ID. |
| Return | Repaired in code | Only the recorded borrower can request return. The file becomes available only after approval. Legacy name-only borrower data is accepted only when the name uniquely identifies one user. |
| Closure / transfer | Partially repaired | Approved closure and transfer set explicit terminal file lifecycle states and deactivate the jilid group. Historical application data remains. Department-specific transfer/closure rules still need operational confirmation. |
| Retention / inactivity | Repaired in code; scheduler not runtime-tested | Existing activity timestamps are backfilled. The five-year command now evaluates root files and updates the latest jilid and lifecycle state. Eligible inactive files can reactivate through approved borrowing; closed/transferred/disposed states cannot. |
| Disposal | Missing backend workflow | The supplied Pelupusan module is a retention-monitoring view. There is no Laravel disposal submission route, approval handler or final disposal recordkeeping flow. No disposal workflow was invented. |
| Search / filters | Partially implemented | Backend clearance filtering remains authoritative; category, status, department, location and text filters are supported. Frontend presentation still applies client-side filters/pagination to the authorized result set. |
| Audit trail | Improved but incomplete | Approval/rejection audit records are now written and exposed to the audit modal. User-profile administration and a complete event taxonomy are not yet comprehensively audited. |
| Database integrity | Partially repaired | Duplicate application-number uniqueness is defined once in a fresh migration chain. New migrations add lifecycle/borrower fields and jilid/file-number uniqueness checks without resetting tables. Existing database duplicate checks must be run locally. |
| Notifications | Partial | Existing UI notification logic is retained; there is no separate persistent notification delivery subsystem in the supplied backend. |

## Important repairs made

### Frontend and API

- Moved `js/api.js` to the end of the script list in `index.html`, after the modules whose legacy functions it replaces.
- Removed the legacy `127.0.0.1:8000` unauthenticated category fetch blocks from `storage-umum.js` and `storage-peribadi.js`.
- Kept localStorage only for frontend profile/settings compatibility; it is not a source of file/application records after API initialization.
- Added common local Apache origins to CORS while retaining the existing Live Server origins.
- Changed the frontend's no-profile role default from Pentadbir to Pengguna.
- Kept profile fields (including identification details) in memory rather than localStorage; only the role label is persisted for navigation.
- Hid the demo role selector and reset control when the API layer starts.
- Removed the Penyelaras view-only control disabling.

### Backend security and workflow

- Filtered audit-trail file IDs by the authenticated user's clearance before loading related applications/logs.
- Constrained the file relation returned in a user's own application history to the user's current clearance.
- Added server-side file status, category, department and location filters.
- Added latest-jilid validation to jilid, borrowing, closure, update and transfer operations.
- Added a file-group lock and pending-request check for new-jilid submissions.
- Added a stable `peminjam_id` field and changed return authorization to use user identity rather than display-name equality.
- Added explicit file lifecycle states: `Aktif`, `Tidak Aktif`, `Ditutup`, `Dipindahkan`, `Dilupuskan`.
- Approved borrowing can reactivate `Tidak Aktif` records. Closed, transferred and disposed records are rejected by the reusable-file check.
- Added approval/rejection audit log entries and exposed file audit logs to the existing audit modal.
- Normalized new jilid file-number suffixes to the documented jilid numbering convention.

### Database changes

Two additive migrations were added:

1. `2026_12_07_100000_add_file_lifecycle_and_borrower_tracking.php`
   - Adds `status_fail` and nullable `peminjam_id`.
   - Backfills missing `last_activity_at` from existing timestamps.
   - Backfills borrower IDs only when exactly one user matches the old borrower name.
2. `2026_12_07_100100_add_unique_parent_jilid_constraint.php`
   - Checks for duplicate child jilid numbers and duplicate file numbers within a category.
   - Adds unique constraints only after those checks pass.
   - Stops with an explanatory error rather than deleting or silently rewriting duplicate records.

The original applications table migration was adjusted so the later unique-constraint migration creates the `no_permohonan` unique index once on a fresh database.

**Do not run `migrate:fresh`, `db:wipe` or destructive reset commands.** Back up the live database before applying migrations.

## Files changed

- `index.html`
- `js/api.js`
- `js/permissions.js`
- `js/pelupusan.js`
- `js/storage-umum.js`
- `js/storage-peribadi.js`
- `config/cors.php`
- `app/Models/FileRecord.php`
- `app/Http/Controllers/ApplicationController.php`
- `app/Http/Controllers/FileRecordController.php`
- `app/Console/Commands/DeactivateInactiveVolumes.php`
- `database/migrations/2026_11_27_074402_create_applications_table.php`
- `database/migrations/2026_12_07_100000_add_file_lifecycle_and_borrower_tracking.php` (new)
- `database/migrations/2026_12_07_100100_add_unique_parent_jilid_constraint.php` (new)
- `tests/Feature/FileSecurityWorkflowTest.php` (new)
- `README.md`
- `CODE-ORGANISATION.md`
- `README-INDIVIDUAL-JILID.md`

## Validation performed

| Check | Result |
|---|---|
| PHP syntax (`php -l`) across 57 PHP files in app, bootstrap, config, migrations, routes and tests | Passed |
| JavaScript syntax (`node --check`) across 25 files in `js/*.js` | Passed |
| Laravel API route registration | Passed; 24 routes listed |
| PHPUnit feature/unit suite | Not run: this PHP runtime lacks `dom`, `mbstring` and `xmlwriter` extensions required by PHPUnit |
| Migration status / MySQL connection | Not run: this PHP runtime has no PDO MySQL driver (`could not find driver`) |
| SQLite business-data validation | Not applicable: supplied SQLite file has only base Laravel tables/migrations and zero `files`, `applications`, `volumes`, `audit_logs` tables |
| Browser interaction / multi-user concurrency | Not run in this environment |

Feature tests were added for clearance filtering, Penyelaras submission versus approval, latest-jilid borrowing, automatic jilid creation, borrower-only return, inactive-file reactivation and terminal-file protection. They must be executed on a local PHP installation with the required extensions and a disposable test database.

## Remaining issues requiring local validation or a confirmed business rule

1. **Pelupusan:** confirm the legal/departmental approval stages, who may submit, required evidence, disposal authority/reference, final status and whether the action is per jilid or whole file. The current source does not define these sufficiently to implement safely.
2. **Existing database duplicates:** the new unique-index migration will stop if duplicate `(parent_file_id, jilid_no)` or `(kategori, no_fail)` records exist. Review the reported duplicates and reconcile them without deleting history.
3. **Legacy borrower names:** rows whose borrower name matches zero or multiple users remain without `peminjam_id`; reconcile these with authoritative loan records before allowing return requests for those rows.
4. **SSO:** replace local staff-number demo login with the approved Government SSO integration before deployment.
5. **Deployment CORS/API URL:** set `window.EFAIL_API_BASE` to the real Laravel API URL and restrict CORS to the exact trusted frontend origins.
6. **Production hardening:** configure HTTPS, secure secret storage, backups, least-privilege DB credentials, logging/monitoring and scheduled-task execution.

## Sensitive file handling

The supplied ZIP included a real `.env` file even though `.env` is ignored by Git. The repaired distribution excludes `.env` and runtime logs. If the original ZIP was shared outside a trusted environment and its values were real, rotate the database credentials and application key as appropriate. Do not publish `.env` or Laravel logs.
