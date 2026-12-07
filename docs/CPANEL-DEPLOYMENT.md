# cPanel deployment

**Target production URL:** https://inventory.bichet.co.za

## Requirements

- PHP 8.1 or newer (target PHP 8.4).
- PDO and PDO_SQLite enabled.
- HTTPS enabled for secure session cookies.
- Apache with PHP support; .htaccess must be honoured.
- Writable application storage directory.

## Initial deployment

1. In cPanel, create the subdomain `inventory.bichet.co.za` and set its document root to a dedicated Inventory-IQ folder. Confirm the DNS record points to this hosting account and issue/enable an SSL certificate before signing in.
2. In GitHub, open the repository, choose **Code → Download ZIP**, then upload that ZIP using cPanel File Manager and extract its contents into the subdomain document root. Ensure the actual `index.php`, `setup.php`, `api/` and `assets/` entries sit directly in the document root, not inside an extra nested repository folder.
3. Select PHP 8.4 in cPanel MultiPHP Manager.
4. Confirm PDO_SQLite is enabled in PHP extensions.
5. Create `/home/bicheveb/inventory-iq-data` in cPanel File Manager, one level above the subdomain document root. Set permissions to 0750 initially and ensure the PHP process can write to it. This deployment automatically prefers that exact directory when it exists; an explicit `INVENTORY_IQ_DATA_DIR` environment variable still takes precedence. The database, photos, documents, backups and restore staging all use the same resolved directory. If the private directory is absent, the app falls back to its protected `storage/` directory.
7. Visit https://inventory.bichet.co.za/setup.php and create the owner account using a unique password of at least 12 characters.
8. After setup, use https://inventory.bichet.co.za/login.php to sign in on subsequent visits.

## Verification

- Visit /api/health.php to confirm PHP and PDO_SQLite availability.
- Sign in and create a test item.
- Confirm the item appears after a page refresh.
- Confirm category and location creation works.
- Confirm sign-out returns to the login page.

## Important

This is an initial single-owner personal deployment. Do not expose the SQLite database, uploaded files, environment files or backups publicly. Keep off-server backups. The health endpoint reports runtime capabilities and is not a full security audit.

The current repository includes item photo upload/removal, QR label generation/printing, private receipt/document upload/download/delete, warranties, valuation history, reports and full backup/restore workflows in code. These workflows still require end-to-end verification on the target cPanel host and mobile devices. Household sharing and full offline write synchronisation are not yet implemented.


## Photo upload limits

Item photographs are limited to 8 MB each. In cPanel MultiPHP INI Editor, set `upload_max_filesize` to at least `8M` and `post_max_size` to at least `10M` for the Inventory-IQ domain. The application accepts JPEG, PNG, WebP and GIF images and stores them under the configured private data directory.


## Full backup export

The signed-in Reports & exports workspace provides **Download full backup**. The endpoint creates a TAR archive containing:
- A consistent SQLite database snapshot generated with SQLite `VACUUM INTO` (so committed WAL data is included).
- Private item photographs under `uploads/photos/`.
- Private item documents under `uploads/documents/`.
- A small `backup-manifest.json` describing the archive format.

The backup endpoint requires PHP's `PharData` support and a writable temporary directory. The application data directory and its upload folders must be readable by PHP. For larger inventories, ensure PHP's execution-time and memory limits are suitable for archive creation. Download the archive and store a copy somewhere separate from the hosting account.

The Reports & exports workspace also provides **Restore from backup**. Restore accepts only the Inventory-IQ TAR format, stages the uploaded archive, rejects unexpected paths and links, limits archive entry count and expanded size, validates SQLite integrity and foreign-key relationships, and checks that every database-referenced photo/document exists in the staged upload folders. The current database and upload folder are moved aside before installation; if installation or final integrity verification fails, the previous data is moved back. Old data is retained in the temporary restore workspace until final validation succeeds.

Restore replaces the current database and uploaded files, including the user account/password contained in the backup. The UI requires explicit confirmation. After a successful restore, the existing session is invalidated and the user must sign in again against the restored account. The restore endpoint requires a signed-in session and CSRF token. Upload size is capped at 1 GB by application validation (PHP `upload_max_filesize` and `post_max_size` must also permit the upload). For the maximum supported archive size, configure `upload_max_filesize` to at least `1024M`, `post_max_size` slightly above `1024M`, and a suitable `max_execution_time` (for example, 300 seconds, subject to host limits). The expanded archive limit is 2 GB and 20,000 files. PHP `PharData` and writable staging space in the data directory are required.

**Still required:** test a complete download → restore round-trip on the target cPanel host, then test a deliberately invalid archive to confirm rollback. Until those tests pass, keep an independent copy of important backups and do not rely on this as the only disaster-recovery copy.


## Automatic releases and in-app updates

Every push to the `main` branch first runs the PHP 8.4 syntax check. If it passes, GitHub Actions publishes a versioned release automatically (`v0.1.<run-number>`). Pull requests run the syntax check but do not publish releases.

When a signed-in user opens Inventory-IQ, the application checks the latest public GitHub release and displays the installed version in the top bar. If a newer version exists, an update panel appears with the release version, a link to release notes and **Install Update**.

The updater requires PHP cURL and ZIP extensions, outbound HTTPS access to GitHub, and writable private storage. It downloads the latest release archive, stages only approved application paths, preserves the private storage directory (including the SQLite database and uploaded photos/documents), and keeps rollback copies of replaced application files until installation succeeds. It serializes installations with a private lock file and deliberately does not replace the root `.htaccess`, so hosting-specific rules are preserved. It records the installed version in the private data directory. The updater endpoint requires an authenticated session and CSRF token.

Configure/confirm `curl` and `zip` in cPanel MultiPHP INI Editor / Select PHP Version before relying on in-app updates. Keep a separate full backup before updates. The first release will be offered as an update to installations that do not yet have an installed-version marker. This updater and its rollback behavior still require end-to-end testing on the target cPanel host before production use.


## Maintenance and service history

The Maintenance workspace records repairs, routine servicing, inspections, cleaning, upgrades and other work against active inventory items. Each entry can include a service date, provider/technician, optional cost and currency, notes, and an optional next-due date. The overview counts records, upcoming dates within 30 days, and overdue dates. Entries are also added to the item's event history. The service-record table is created automatically by the normal SQLite schema bootstrap; no manual SQL migration is required for existing installations.
