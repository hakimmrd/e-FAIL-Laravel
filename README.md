# e-FAIL 2.0 — Laravel File Management System

This repository contains the e-FAIL 2.0 frontend and Laravel API backend. The frontend uses the existing HTML, CSS and JavaScript interface; Laravel is the authoritative source for file, jilid, application, user and audit data.

## Technology

- Frontend: HTML5, CSS3, JavaScript, Bootstrap and Bootstrap Icons
- Backend: PHP 8.3+, Laravel 13, Laravel Sanctum
- Database: MySQL / MariaDB
- Authentication: local development login by staff number; Government SSO is not yet connected

## Project layout

- `index.html`, `css/`, `js/`: existing frontend interface and API integration
- `app/Http/Controllers/`: API controllers
- `app/Models/`: Eloquent models
- `routes/api.php`: authenticated API routes
- `database/migrations/`: schema and safe incremental updates
- `app/Console/Commands/DeactivateInactiveVolumes.php`: five-year inactivity processing

The root folder is the canonical project root. Do not run Artisan commands from a nested duplicate directory.

## Local setup

1. Install PHP 8.3+, Composer, MySQL/MariaDB and Node.js (Node is only needed if you use the Vite asset pipeline).
2. Create a MySQL database named `efail_db` (or update the database values in `.env`).
3. From this project root, create the environment file and install PHP dependencies:

   ```bash
   cp .env.example .env
   composer install
   php artisan key:generate
   ```

4. Confirm `.env` uses the correct MySQL host, database, username and password. Never commit or share `.env`.
5. Apply only pending migrations. Do not use `migrate:fresh`, `db:wipe` or any destructive reset against an existing database:

   ```bash
   php artisan optimize:clear
   php artisan migrate
   ```

6. Start the Laravel API:

   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```

7. In a second terminal, serve the existing frontend from this project root:

   ```bash
   php -S 127.0.0.1:5500
   ```

8. Open `http://127.0.0.1:5500`. The API defaults to `http://localhost:8000/api`. If your setup uses another API URL, set `window.EFAIL_API_BASE` before `js/api.js` loads.

The local CORS configuration allows the existing Live Server ports 5500/5501 and local Apache origins. Replace these with the exact trusted origins for any shared or production deployment.

## Authentication limitation

`POST /api/login` is intentionally development-only and returns 404 unless `APP_ENV=local`. It identifies an existing active account by staff number and does not provide production-grade identity verification. Do not deploy this login flow as Government SSO. Connect the approved SSO provider before production use.

## Main API routes

```bash
php artisan route:list --path=api
```

All file, application and user routes except the local development login require Sanctum authentication and an active user account. Application approval and user administration are restricted to Pentadbir in the backend.

## Retention scheduler

The inactivity command marks a file inactive after five years without qualifying activity and marks its latest jilid inactive. Run the scheduler continuously during local testing:

```bash
php artisan schedule:work
```

For deployment, configure the server scheduler to run `php artisan schedule:run` every minute.

## Tests and validation

```bash
php artisan test
```

Nine feature tests cover server-side clearance filtering, Penyelaras submission versus approval restrictions, borrower-only return requests, latest-jilid borrowing, automatic jilid creation, inactive-file reactivation, terminal-file protection, rejected-application state preservation and audit logging. Ensure the PHP installation has the required extensions for PHPUnit and the configured PDO database driver before running them.

## Data safety

- Back up the existing MySQL/MariaDB database before applying migrations.
- Do not reset or drop existing tables.
- Historical jilid rows remain in `files` and are linked by `parent_file_id`.
- The old `volumes` table is retained for legacy references.
- `peminjam_id` is backfilled only when a legacy borrower name matches exactly one user. Ambiguous legacy names require manual reconciliation.

## Known limitation

The current Pelupusan page is a retention-monitoring view. There is no completed Laravel disposal request/approval endpoint or confirmed disposal workflow in the supplied source. The application must not mark records as disposed until the department confirms the required approval stages, disposal authority, evidence and final record fields.
