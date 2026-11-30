# SaadRent backend release audit — 30 November 2026

Repository: https://github.com/saadshr/carrental-backend — branch `main`.

## Focused corrections

The API URLs, JWT guard, authorization middleware, models/relationships, migrations and MySQL configuration remain compatible with the redesigned frontend. The audit reproduced and corrected these defects:

- Empty catalog price parameters caused a 500. Optional empty filters are ignored; malformed/negative filter values return 422 validation responses.
- Vehicle updates accepted invalid prices, capacity/status values and duplicate plates. Create/update now share validation, enforce the existing column limits, validate image URLs and persist only validated fields.
- A reservation could survive a failed vehicle-status write. Creation and cancellation now update the booking and vehicle in transactions; vehicle rows are locked consistently before reservation rows.
- Confirmation could resurrect a cancelled booking. Only pending reservations can be confirmed; invalid transitions return the existing error envelope with HTTP 400.
- Demo seeding contained a fixed administrator password and reset existing credentials. Administrator creation now requires an explicitly supplied password of at least 12 characters, is restricted to local/testing, and preserves existing accounts. Existing databases were not reseeded or altered during this audit.

## Verification

- `php vendor/bin/phpunit --testdox --no-progress`: **16 tests, 129 assertions passed**, forced SQLite in memory. The test bootstrap also clears inherited connection URLs so migrations cannot target a configured development/MySQL database.
- Tests cover public response structures, filters, invalid/missing records, registration role escalation, hidden passwords, login/me/logout and JWT revocation, guest/customer/admin permissions, CRUD and duplicate plates, server-owned pricing and ownership, date/availability validation, cancellation, invalid transitions, transaction rollback on a simulated persistence failure, scoped dashboards, CORS and demo-credential safeguards.
- PHP syntax checks passed for all **25** PHP files under `app`, `config`, `routes`, `database` and `tests`.
- The frontend's 4-group isolated Playwright suite passed against this API with real JWT requests and a disposable seeded SQLite database. Browser flows include booking, cancellation, admin edits/deletion and confirmation; CORS allows the actual local frontend origin.
- The route audit confirms the same **16 API routes**. No schema/migration changes were required.

## MySQL status

The existing MySQL service was reachable. The XAMPP client reported a missing `caching_sha2_password` plugin; PHP's MySQL driver connected to the service but authentication was rejected with SQLSTATE 1045 using the checkout's available defaults. No MySQL schema query or reservation mutation was claimed to pass. Existing data was never reset, deleted or overwritten. Authenticated MySQL schema, transaction and concurrent-lock verification remains pending.

## Git/security review

Runtime package/service caches, compiled Blade views and `storage/logs/laravel.log` were already tracked. They are removed from the Git index while local copies are retained, and `.gitignore` plus directory sentinels prevent recurrence. Real `.env` values, SQLite databases, dependencies, PHPUnit output and private keys remain excluded. `.env.example` contains blank secret fields only. Test-only keys are explicitly synthetic; browser credentials are generated at runtime. This is a source/secret review, not a claim of a comprehensive penetration test or dependency audit.

Changed source: `CarController.php`, `ReservationController.php` and `CarSeeder.php`. Added verification: `phpunit.xml`, `tests/TestCase.php`, `tests/Feature/ApiIntegrationTest.php`, guarded `tests/prepare-browser.php`, safe `.env.example`, README instructions and this report. The independent hygiene commit removes 18 generated tracked files and adds ignore sentinels; it does not remove local runtime data or rewrite remote history.

## Deployment notes

Use the deployment's MySQL credentials, generate application/JWT keys locally, keep `APP_DEBUG=false` publicly, and configure CORS for the deployed frontend origin. Status-based availability, single-image vehicle records and existing JWT authentication are retained. MySQL verification is the remaining environment-dependent release limitation.
