# Inventory-IQ — Project Tracker

**Product:** Personal possessions and household inventory  
**Repository:** https://github.com/Double-IQ/Inventory-IQ  
**Primary branch:** `main`  
**Deployment URL:** https://inventory.bichet.co.za  
**Current target:** PHP 8.4 + SQLite + mobile-first PWA on cPanel

Inventory-IQ is being built as a private inventory platform for individuals and households. The first release is the **Personal Edition**. Business stock control, staff workflows and commercial reporting are explicitly deferred to a separate future Business module; they must not complicate the Personal Edition.

This file is the project source of truth for product scope, implementation status, known gaps and the next development steps. Update it whenever a feature is materially implemented, changed, tested or deferred.

---

## 1. Product goals

Help a person keep a useful, searchable record of what they own, where it is stored, what it is worth and which records belong with it.

Core use cases:
- Catalogue household possessions, electronics, tools, equipment, valuables and collections.
- Organise possessions by category and physical location (for example: Home → Garage → Shelving).
- Attach photographs, receipts, manuals, certificates and other records.
- Keep purchase details, warranty dates and estimated values.
- Identify an item quickly using a QR label.
- Produce useful household and insurance records.
- Keep private data secure and make backups/exports possible.

## 2. Product principles

- Personal inventory first; no business inventory features in this release.
- Mobile-first PWA with a polished responsive desktop layout.
- Dark navy visual foundation with restrained blue/green accents.
- Private-by-default data and authenticated access to records and uploads.
- No fake inventory totals or demo data presented as real user data.
- Modular PHP APIs and clear separation between UI, application logic and storage.
- cPanel-friendly deployment; do not assume shell/terminal access.
- Prefer individual repository files and clear deployment instructions.

## 3. Technology and architecture

| Area | Current direction |
|---|---|
| Frontend | HTML, CSS, JavaScript PWA |
| Backend | PHP (target PHP 8.4) |
| Database | SQLite through PDO |
| Hosting | Apache/cPanel |
| Authentication | PHP sessions, password hashing, CSRF protection |
| File storage | Private server-side storage; auto-detects `/home/bicheveb/inventory-iq-data` on this cPanel host |
| Future account model | Household-aware ownership and permissions, designed before multi-user rollout |

The current database and API are an initial single-owner implementation. Do not describe the application as multi-user or household-sharing capable until ownership scoping and permissions have been implemented and tested.

---

## 4. Current implementation status

Status key: **Done in code** = repository implementation exists; **Partial** = foundation exists but user-facing workflow is incomplete; **Not started** = no complete implementation yet; **Needs testing** = must be verified in a real PHP/SQLite deployment.

### Application foundation
- [x] Responsive dashboard and navigation shell.
- [x] PWA manifest and service worker foundation.
- [x] PHP/SQLite health endpoint.
- [x] First-run owner setup and sign-in/sign-out.
- [x] Session cookie protections, password hashing and CSRF checks for authenticated writes, including first-run setup and sign-in.
- [x] Strict PHP session mode, cookie-only sessions and disabled transparent session IDs.
- [x] Logout expires the session cookie while preserving its configured path, domain, Secure, HttpOnly and SameSite attributes.
- [x] Atomic first-run owner creation: SQLite write lock and a second setup-complete check prevent concurrent owner-account creation.
- [x] SQLite schema/bootstrap and default personal categories.
- [x] cPanel deployment notes and private storage protection.
- [x] Shared private-data directory resolver used by SQLite, photo/document uploads, backup and restore; automatically selects `/home/bicheveb/inventory-iq-data` when present.
- [ ] **Needs testing:** deploy on the target cPanel/PHP 8.4 environment and verify all setup/login/database flows.
- [x] Failed sign-in throttling: maximum 10 failures per 15 minutes per client IP and normalized email, with hashed identifiers and a 15-minute retry response.
- [x] Photo/document upload metadata and item-event writes are transactional; failed database writes roll back and remove the staged upload.
- [x] Photo/document delivery rejects symbolic-link targets and symbolic-link upload directories; deletion updates the database and event history atomically before removing the private file.
- [x] Restore validation now requires the current schema tables, including service history and login-throttle records.
- [ ] **Needs review:** complete security review, including proxy-aware rate limiting, orphan-file cleanup and operational monitoring.
- [ ] **Needs testing:** verify setup/login CSRF rejection, session rotation, concurrent first-run requests, throttling boundaries and logout cookie invalidation on PHP 8.4.

### Inventory records
- [x] Create, list, edit and archive personal items.
- [x] Item fields for category, location, brand, model, serial number, barcode, condition, quantity, purchase date, warranty date, purchase price, estimated value and description.
- [x] Dashboard item count and estimated-value summary, grouped by currency so different currencies are never added together; item values display their recorded currency.
- [x] Item event history foundation.
- [x] API validation rejects malformed calendar dates, invalid category/folder/location references, non-finite or out-of-range quantities and invalid monetary amounts.
- [x] Inventory search escapes SQL LIKE wildcard characters so `%` and `_` are searched literally rather than broadening results.
- [x] Valuation history rejects malformed item filters instead of silently returning the unfiltered history.
- [x] Item creation/edit/archive, linked valuation history and item-event writes commit or roll back together.
- [ ] **Needs testing:** validate all CRUD paths, input validation, error handling and persistence on cPanel.
- [ ] **Planned:** richer item detail view, filters, sorting and pagination beyond the current loaded list.

### Organisation
- [x] Personal categories and category hierarchy in the database.
- [x] Physical locations with parent/child hierarchy and tree-list API.
- [x] Dedicated organisation workspace to create nested categories, folders and physical locations.
- [x] Nested tree views and parent selectors for all three organisation types.
- [x] Startup loader fetches all three organisation trees and populates item-editor category, folder and location selectors.
- [x] Hierarchical category, folder and location options are available in the item editor.
- [x] Inline rename and move controls for categories, folders and physical locations.
- [x] Duplicate-name protection when creating, renaming or moving entries.
- [x] Hierarchy validation prevents self-parenting and moving a node into its own descendants.
- [x] Safe deletion blocks entries with child nodes or assigned inventory items; no dependent possessions are cascade-deleted.
- [x] Recursive hierarchy reads and move-validation queries stop safely if damaged/restored data contains a parent cycle.
- [ ] **Needs testing:** exercise create, rename, move and blocked/successful deletion on PHP/SQLite, including mobile layout.

### Item photographs and QR labels
- [x] Multiple item photographs per item.
- [x] JPEG, PNG, WebP and GIF validation; 8 MB per-photo limit and image dimension checks.
- [x] Private image storage and authenticated image serving.
- [x] Remove photographs and record photo events.
- [x] QR code generation in the item editor, encoding the item's UUID-based link.
- [x] Print-label workflow is present in the interface.
- [ ] **Needs testing:** upload, display, delete, permissions, storage paths and QR scanning/printing on iOS and desktop.
- [ ] **Planned:** improve photo captions/order and provide a polished printable label sheet.

### Documents, warranties, valuations, maintenance and reports
- [x] Attach receipts, manuals, invoices, certificates, insurance records and other documents to an item.
- [x] Private authenticated document delivery with MIME verification and download disposition.
- [x] Document type labels, file sizes, item-level attachment list and central Documents library.
- [x] Delete attached documents and record item event history.
- [ ] **Needs testing:** upload/download/delete, MIME validation, storage permissions and mobile usability on PHP 8.4/cPanel.
- [ ] **Planned:** document previews and multi-file upload.
- [x] Warranty centre overview for all dated active inventory warranties, with active / expiring-within-30-days / expired counts and filters.
- [x] Maintenance and service history with repair/service/inspection/cleaning/upgrade records, provider, cost, notes and next-due date.
- [x] Upcoming (within 30 days) and overdue maintenance indicators.
- [x] Warranty status, end date and days remaining/overdue shown per item; edit action opens the linked item record.
- [ ] **Needs testing:** verify date-boundary behaviour, timezone expectations and warranty list/edit flows on PHP/SQLite and iOS.
- [ ] **Planned:** configurable reminder windows and push/email notifications (not implemented yet).
- [x] Valuation history storage linked to inventory items, including dated values, currency and optional notes.
- [x] Automatically record the initial estimate when an item is created and subsequent estimate/currency changes from the item editor.
- [x] Manual dated valuation entries update the item's current estimated value and appear in its history.
- [x] Valuation timeline shows value differences and percentage changes against the previous recorded valuation in the same currency.
- [ ] **Needs testing:** verify valuation history migrations, create/edit/manual entry flows, date handling and currency display on PHP/SQLite and iOS.
- [x] Household inventory report with item, quantity, category, location, condition, warranty, photo and document summaries.
- [x] Category report ordering uses the actual item-count aggregate.
- [x] Insurance schedule with item-level estimated values, serial numbers and supporting-record counts.
- [x] CSV export of active inventory with spreadsheet-formula injection protection.
- [x] Print-friendly insurance schedule; use the browser's Print → Save as PDF workflow.
- [x] Authenticated full-backup download in TAR format, including a consistent SQLite snapshot and private photo/document files; backup rejects symbolic-link upload directories and file targets.
- [x] Authenticated restore workflow with TAR path validation, archive size/entry limits, SQLite integrity and foreign-key checks, upload-reference validation, and rollback protection.
- [x] Automated PHP 8.4 syntax lint runs on pushes and pull requests (GitHub Actions).
- [ ] **Needs testing:** complete backup-download/restore round-trip and failed-restore rollback on the target cPanel host; older backups missing current required tables will be rejected.
- [ ] **Needs testing:** confirm report totals, CSV compatibility and printed/PDF layout on desktop and iOS.

### Search, offline and household access
- [x] Basic inventory search interface/foundation.
- [ ] Server-side search, filters and pagination for larger inventories.
- [ ] Offline read support with clear stale-data behaviour.
- [ ] Safe offline write queue and conflict handling.
- [x] Downloadable full backup package (database snapshot + private uploads) and validated restore workflow; cPanel round-trip and rollback tests remain.
- [ ] Household members, invitations, roles and per-record ownership permissions.
- [ ] Cross-device synchronisation.

### Future enhancements
- [ ] AI-assisted item identification from photographs (optional, user-confirmed suggestions).
- [ ] Barcode scanning and lookup.
- [ ] Maintenance/service history and reminders.
- [ ] Depreciation and insurance valuation tools.
- [ ] Multi-currency support where useful.

---

## 5. Next development sequence

Work through these in order; update the checkboxes only when code exists and mark testing separately.

1. **Complete organisation management:** code for create, rename, move and guarded deletion is implemented; verify all paths on the target PHP/SQLite deployment.
2. **Finish photo/QR workflows:** verify uploads and private delivery; test QR links and printable labels on mobile and desktop; polish label layout.
3. **Security and data integrity pass:** setup/login CSRF enforcement, strict session configuration, atomic first-run setup, database-backed failed-login throttling, stricter item API validation and cycle-safe organisation tree reads are implemented. Remaining review: proxy-aware throttling, cross-field reference consistency, restore/update failure paths, orphan-file handling, error handling and session behaviour. Photo/document storage now also rejects symbolic-link upload directories. Inventory LIKE escaping and valuation filter validation have been tightened in the latest review. PHP 8.4 syntax lint is automated; behavioural/security tests remain.
4. **Documents module:** core private upload/download/delete and library UI implemented; verify on target deployment, then add previews and multi-file upload.
5. **Warranties, valuations and maintenance:** tracking workflows are implemented in code; verify migrations, recording, date handling and mobile display on the target deployment.
6. **Reports and exports:** household/insurance report, CSV and print-to-PDF implemented in code; authenticated full backup export and validated restore workflow are implemented in code; end-to-end cPanel testing remains outstanding.
7. **Offline and sync:** cache only safe app-shell assets; add offline reads and a deliberate conflict-aware write queue.
8. **Household support:** introduce account/household ownership scoping and roles only after the single-owner model is stable.
9. **Release hardening:** accessibility, performance, responsive testing, security review, deployment checklist and recovery testing.

## 6. Known limitations and risks

- The repository has not yet been confirmed as deployed and runtime-tested on the target cPanel host. Photo/document database writes now use transactions, but filesystem cleanup failures can still leave harmless unreferenced files for later maintenance cleanup.
- Current installation is single-owner. Existing item/category/location/document records are not yet fully scoped to household ownership.
- Some navigation destinations are placeholders, not completed modules.
- Folder management is not yet a complete user-facing feature.
- The item editor's quick category/location creation is a basic workflow and needs UX refinement.
- Photo and QR features exist in code but still require end-to-end runtime/device testing.
- Offline support is not a complete synchronised editing system.
- Backup/restore round-trip and rollback must be tested on the target host before relying on the application as the only copy of important household records.

## 7. Definition of done

A feature is not considered complete merely because a file or endpoint has been added. Before marking it fully done:
1. Confirm the code path exists and is connected to the interface.
2. Validate permissions and input handling.
3. Test success, failure and edge cases on the target PHP/SQLite environment.
4. Test the mobile layout and relevant iOS PWA behaviour.
5. Update this tracker and deployment/test notes.
6. Never claim deployment or runtime verification unless it actually happened.

## 8. Deployment notes

See [docs/CPANEL-DEPLOYMENT.md](docs/CPANEL-DEPLOYMENT.md). Target PHP 8.4 with PDO SQLite and HTTPS. Store the database and uploads outside the public web root where the host permits. Keep independent off-server backups. Never commit production data, credentials or uploaded files.

---

**Last tracker review:** 7 December 2026  
**Current stage:** Core Personal Edition workflows, backup/restore and automatic releases/in-app updates are implemented in code. Security review is tightening session invalidation, search/filter validation, currency-safe summaries and private upload storage. Next dependency is cPanel deployment and real-host behavioural testing; no production runtime verification has been claimed.


## Automatic releases and updates

- [x] Current installed application version is displayed in the signed-in workspace after the release check.
- [x] GitHub Actions publishes a versioned release automatically after PHP 8.4 syntax checks pass on pushes to `main`.
- [x] Signed-in app checks GitHub for a newer release and displays an update notice with release notes link.
- [x] Protected in-app installer stages approved application files and preserves private storage, SQLite data and uploaded media.
- [x] Installer keeps rollback copies during file replacement, rejects symbolic-link destination files/directories and records the installed release version privately.
- [ ] **Needs testing:** verify release creation, update detection, install, rollback, PHP cURL/ZIP availability and data preservation on the target cPanel host.


## Storage boxes and QR identity

- [x] Physical storage boxes are represented as a specialised location type, preserving the existing location hierarchy and item-location assignments.
- [x] Existing locations receive stable UUIDs through a non-destructive SQLite migration; box QR identities remain stable when names or parent locations change.
- [x] Create named boxes under existing physical locations, view assigned contents, and generate a dedicated QR code for each box.
- [x] Printable box label opens the signed-in Inventory-IQ workspace directly to that box's contents.
- [ ] **Needs testing:** verify migration on an existing cPanel database, assign items to a box, scan QR from iPhone/PWA, and print at the intended label size.
