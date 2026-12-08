# e-FAIL 2.0 — Individual Jilid Records

Each jilid is an independent row in `files`.

- Jilid 1 is the root row (`parent_file_id = NULL`, `jilid_no = 1`).
- Later jilid rows reference the root using `parent_file_id`.
- Unique database constraints protect `(parent_file_id, jilid_no)` and `(kategori, no_fail)` after duplicate preflight checks.
- Approval calculates the next jilid number inside a transaction and retains all previous rows.
- `status_jilid` represents an individual jilid's active state. `status_fail` represents the parent file lifecycle (`Aktif`, `Tidak Aktif`, `Ditutup`, `Dipindahkan`, or `Dilupuskan`).
- `applications.file_id` points to the specific jilid involved. `volume_id` remains for legacy references.

## Safe migration procedure

1. Back up the MySQL/MariaDB database.
2. Keep the existing `.env` file locally; it is not part of the distributed package.
3. Do not run `php artisan migrate:fresh` or `php artisan db:wipe`.
4. Run:

   ```bash
   php artisan optimize:clear
   php artisan migrate
   ```

The lifecycle migration backfills missing `last_activity_at` values and sets a borrower user ID only when the existing borrower name maps to exactly one user. Ambiguous legacy borrower names are left unresolved rather than assigned to the wrong person.

The unique jilid migration checks for duplicate child jilid numbers before adding the constraint. If duplicates exist, it stops and identifies the parent/jilid pair; reconcile those rows before retrying. It does not delete records.

## Borrowing and reactivation

New borrowing requests must refer to the latest jilid. A file in `Tidak Aktif` status may be reactivated when an eligible borrowing request is approved. Closed or transferred files cannot be reactivated through borrowing. The recorded borrower is stored by `peminjam_id`; the borrower name remains for display and legacy compatibility.
