# Inventory-IQ

A personal possessions and home-inventory platform. The first edition is designed for private individuals; business inventory will be a separate future module built on shared platform services.

## Product principles

- Personal inventory first: possessions, collections, household goods, tools and valuables.
- Organise items by both category and physical location, with flexible nested folders.
- Mobile-first PWA with an accessible desktop layout.
- Reliable ownership records, documents, valuations and QR identification.
- Privacy-first data handling, clear export paths and auditable changes.
- Modular architecture so a future Business Edition does not complicate the Personal Edition.

## Initial technology

- PHP 8.4 backend, compatible with conventional cPanel hosting.
- SQLite database for the initial single-instance deployment.
- Progressive Web App frontend (HTML, CSS and JavaScript).
- Server-side document and image storage with strict upload validation.
- API boundaries kept separate from presentation so services can evolve independently.

## Initial delivery plan

1. Application shell, navigation, responsive dashboard and health endpoint.
2. Inventory items, categories, nested folders and physical locations.
3. Item photos, purchase details, valuations and documents.
4. QR labels, search, filters and item history.
5. Export, backups, offline-safe behaviour and synchronisation hardening.

## Development status

The repository now includes the responsive dashboard, first-run owner setup, sign-in/sign-out, SQLite persistence, personal item create/read/update/archive APIs, category creation, nested physical locations, private item photo upload/view/delete, printable QR labels that reopen the matching item after sign-in, and live dashboard totals. Receipt/document uploads, detailed reporting, and offline write synchronisation remain future work. The current code has not yet been deployed or runtime-tested on cPanel. No demo dashboard figures should be mistaken for real user inventory.

## Deployment

The first deployment target is PHP 8.4 with PDO SQLite enabled. Configure writable storage outside the public web root where hosting permits. Never commit production credentials, user data, database files or uploaded documents.
