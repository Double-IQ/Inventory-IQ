# cPanel deployment

## Requirements

- PHP 8.1 or newer (target PHP 8.4).
- PDO and PDO_SQLite enabled.
- HTTPS enabled for secure session cookies.
- Apache with PHP support; .htaccess must be honoured.
- Writable application storage directory.

## Initial deployment

1. Upload or deploy the repository contents to the intended web root.
2. Select PHP 8.4 in cPanel MultiPHP Manager.
3. Confirm PDO_SQLite is enabled in PHP extensions.
4. Ensure the storage directory is writable by the PHP process (typically 0750/0770 depending on host ownership).
5. Prefer setting INVENTORY_IQ_DATA_DIR to a directory outside the public web root. If unavailable, the included storage/.htaccess denies direct web access.
6. Visit /setup.php over HTTPS and create the owner account using a unique password of at least 12 characters.
7. After setup, use /login.php to sign in on subsequent visits.

## Verification

- Visit /api/health.php to confirm PHP and PDO_SQLite availability.
- Sign in and create a test item.
- Confirm the item appears after a page refresh.
- Confirm category and location creation works.
- Confirm sign-out returns to the login page.

## Important

This is an initial single-owner personal deployment. Do not expose the SQLite database, uploaded files, environment files or backups publicly. Keep off-server backups. The health endpoint reports runtime capabilities and is not a full security audit.

The current repository includes item photo upload/removal and QR label generation/printing in code. These workflows still require end-to-end verification on the target cPanel host and mobile devices. Receipt/document uploads, household sharing and full offline write synchronisation are not yet complete.


## Photo upload limits

Item photographs are limited to 8 MB each. In cPanel MultiPHP INI Editor, set `upload_max_filesize` to at least `8M` and `post_max_size` to at least `10M` for the Inventory-IQ domain. The application accepts JPEG, PNG, WebP and GIF images and stores them under the configured private data directory.


## Full backup export

The signed-in Reports & exports workspace provides **Download full backup**. The endpoint creates a TAR archive containing:
- A consistent SQLite database snapshot generated with SQLite `VACUUM INTO` (so committed WAL data is included).
- Private item photographs under `uploads/photos/`.
- Private item documents under `uploads/documents/`.
- A small `backup-manifest.json` describing the archive format.

The backup endpoint requires PHP's `PharData` support and a writable temporary directory. The application data directory and its upload folders must be readable by PHP. For larger inventories, ensure PHP's execution-time and memory limits are suitable for archive creation. Download the archive and store a copy somewhere separate from the hosting account.

**Restore is not implemented yet.** Do not treat the export feature as a complete disaster-recovery system until restore validation and rollback have been implemented and tested. The backup endpoint has been added in code but still needs verification on the target cPanel host.
