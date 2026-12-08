# e-FAIL 2.0 — Code Organisation

## Canonical project

The project root contains the Laravel application, the existing standalone frontend and the API integration. `index.html` remains the frontend entry point. `js/api.js` must load after all legacy module scripts because it replaces their storage read/write functions with API-backed implementations.

## Frontend responsibilities

- `js/api.js`: Sanctum token handling, HTTP client, API loading, mapping, submissions, approvals, search cache and profile mapping
- `js/permissions.js`: frontend navigation visibility only; not a security boundary
- `js/storage.js`, `js/storage-umum.js`, `js/storage-peribadi.js`, `js/storage-pengguna.js`: legacy compatibility helpers retained for the existing interface; their demo record keys are cleared by the API layer and must not be treated as the system of record
- Remaining module scripts: dashboard, registration, jilid, borrowing, return, transfer, closure, approval, history, reports, notifications and retention monitoring

## Backend responsibilities

- `FileRecordController`: clearance-filtered file listing, details, search filters and clearance-filtered audit history
- `ApplicationController`: request submission, clearance validation, approval/rejection and transactional file state changes
- `UserController`: Pentadbir-only user administration
- `AuthController`: local-only development login until approved Government SSO integration is delivered
- `DeactivateInactiveVolumes`: scheduled five-year inactivity processing

## Data model

- `files`: one row per file jilid; Jilid 1 is the root (`parent_file_id = NULL`), later jilid rows reference the root
- `applications`: shared request and approval history for all categories and operations
- `audit_logs`: recorded administrative approval/rejection events
- `users`: staff identity, role, clearance and active state
- `volumes`: retained as a legacy table after migration to individual `files` rows

## Security rule

Frontend role and clearance checks only improve the interface. Every sensitive operation must be checked again by Laravel using the authenticated user, clearance level and application/file state.
