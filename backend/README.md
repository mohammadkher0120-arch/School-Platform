# School Platform — Backend

A Laravel 13 JSON API for running one school: academic calendar and structure, people and admissions, enrollment,
timetables, attendance, assessments and published results with PDF report cards, finance with an append-only ledger,
notifications, announcements, exports, and an administrative audit log.

Each school is its own deployment with its own PostgreSQL database. There is no shared tenant database and no
cross-school administrator (see `AGENTS.md`). Everything below is done once per school.

## Requirements

| Component  | Requirement |
|------------|-------------|
| PHP        | 8.3 or newer (developed on 8.4) with `pdo_pgsql`, `mbstring`, `fileinfo`, `gd`, `zip`, `xml`, `xmlreader`, `xmlwriter`, `bcmath` |
| PostgreSQL | 18 (the schema uses generated columns, GiST exclusion constraints, `NULLS NOT DISTINCT` uniques and PL/pgSQL triggers) |
| Composer   | 2.x |
| Process    | a queue worker and a scheduler (see "Background work") |

PDF report cards need no external binary: they are drawn by `mpdf/mpdf` with its bundled Arabic fonts. Exports use
`openspout/openspout`.

## Deployment and development database sync runbook

Run these from `backend/` on the machine that serves the school. Every command that changes the database names the
database it expects. **Check the `DB_*` values first**: the same steps are used for the development database and for a
school's production database, and the migrations in step 4 change schema and data.

### 1. Install

```powershell
composer install --no-dev --optimize-autoloader   # on a development machine: composer install
Copy-Item .env.example .env                        # first install only
php artisan key:generate                           # first install only
```

### 2. Configure `.env`

| Key | Meaning |
|-----|---------|
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | `production` and `false` on a live school |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | the school's own database and application role |
| `SESSION_DRIVER=database`, `SESSION_DOMAIN`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE` | the SPA's session cookie (see "Frontend authentication flow") |
| `CORS_ALLOWED_ORIGINS` | comma separated origins of a frontend served from another origin. Empty when the frontend shares the API's origin |
| `QUEUE_CONNECTION=database` | notifications and alerts are queued jobs |
| `MAIL_*` | outgoing mail for notifications |
| `SCHOOL_NOTIFY_MAIL`, `SCHOOL_NOTIFY_SMS`, `SMS_DRIVER` | extra channels. SMS is off until a gateway is bound (`App\Notifications\Sms\SmsGateway`); `log` only records a masked line |
| `OVERDUE_REMINDER_DAYS` | a guardian is reminded about an overdue invoice at most once in this many days |
| `SCHOOL_LOCK_TIMEOUT` | how long a write waits for another transaction's lock before answering 409 (default `5s`) |
| `DEMO_SEED_PASSWORD` | local and testing only: the password of the demo accounts |

Set the database time zone to the application's (UTC) so a timestamp written by PHP and one written by SQL mean the
same moment. PHP sends dates without an offset and PostgreSQL reads them in the session's zone, which defaults to the
server's:

```sql
ALTER DATABASE <school database> SET timezone TO 'UTC';
```

### 3. Verify the target

```powershell
php artisan db:show        # confirm the database name and host are the intended ones
php artisan migrate:status # lists applied and pending migrations
```

### 4. Migrate

`php artisan migrate` applies every pending file in filename order. A school database that already has the first
migrations needs these, in this order (the numbers are the file prefixes under `database/migrations/`):

| Group | Files |
|-------|-------|
| Integrity and guardians | `2026_11_23_000001` case-insensitive user email, `000002` users.is_active, `000003` overlapping calendars, `000004` attendance integrity, `000005` foreign-key indexes, `2026_11_24_000001` guardian relationship types |
| People and rooms | `2026_11_24_000002` admissions, `000003` staff, `000004` rooms and room exclusion, `000005` school holidays, `000006` teacher assignment hardening |
| Attendance | `2026_11_25_000001` daily and staff attendance |
| Grading and results | `2026_11_26_000001` grading scales, types and weights, `000002` result publications |
| Finance | `2026_11_27_000001` fees, invoices, payments, refunds and the ledger |
| Phase 4 | `2026_11_28_000001` audit log, `000002` notifications, `000003` announcements |

```powershell
php artisan migrate --force
```

### 5. Install the permission catalog

The permission catalog is versioned. `school:upgrade-permissions` installs one version at a time into the existing
administrator's role, asks for confirmation, and refuses to skip a version or to restore a grant an administrator
removed. The current target is **version 25**. Run it for every version the database has not applied yet, in order
(`--to=2` first on a database that has none):

```powershell
php artisan school:upgrade-permissions --connection=pgsql --expected-database=<school database> --to=25
```

A brand-new school first provisions and activates its administrator, then seeds the default roles
(`teacher`, `registrar`, `accountant`, `guardian`, `student`; they carry only permissions that are installed):

```powershell
php artisan school:provision-admin --connection=pgsql --expected-database=<school database>
php artisan school:activate-admin  --connection=pgsql --expected-database=<school database>
php artisan db:seed --class=DatabaseSeeder
```

### 6. Warm the caches (production)

```powershell
php artisan config:cache; php artisan route:cache
```

### Background work

Notifications (absence alerts, published results, invoices, overdue reminders) are queued jobs, and overdue reminders
are queued every day at 08:00 by the scheduler. Run both on the server:

```powershell
php artisan queue:work --tries=3 --max-time=3600   # supervise it; restart after each deployment
php artisan schedule:work                           # or a cron entry: * * * * * php artisan schedule:run
```

After a deployment run `php artisan queue:restart` so workers load the new code.

### Syncing a development database

The development database is brought up to date with the same steps 3 to 5. Only the person who owns that database runs
them; the automated tests never touch it.

```powershell
php artisan db:show
php artisan migrate
php artisan school:upgrade-permissions --connection=pgsql --expected-database=school_platform_dev --to=25
```

Sample data for a local database: `php artisan db:seed --class=DemoSchoolSeeder`. It refuses to run outside the `local`
and `testing` environments, is safe to run twice, and creates demo accounts (`demo.teacher1@school.test`,
`demo.guardian1@school.test`, ...) whose password is `DEMO_SEED_PASSWORD`, or a random one nobody knows.

## Testing

The suite runs only against the isolated `school_platform_test` database and refuses any other
(`tests/Support/DatabaseSafetyGuard.php`). The test database is built with the guarded commands, never with
`migrate:fresh`:

```powershell
php artisan school:test-migrate                       # core schema
php artisan school:test-migrate-incremental <bundle>  # each later bundle, in declaration order
php artisan test                                      # the whole suite
./vendor/bin/pint --dirty                             # code style
```

New tables get their own bundle in `SchoolTestMigrateIncrementalCommand::BUNDLES`, and autovacuum is disabled on them
in the test database.

## Frontend authentication flow

The API uses Laravel's session guard. There are no tokens. A single-page frontend does this:

1. `GET /api/auth/csrf-cookie` (204). The response sets two cookies: the `HttpOnly` session cookie and a readable
   `XSRF-TOKEN` cookie.
2. `POST /api/auth/login` with `{ "email", "password" }`, the header `X-XSRF-TOKEN: <value of the XSRF-TOKEN cookie,
   URL-decoded>`, `Content-Type: application/json`, and `credentials: "include"`. A success returns `{ "data": { id,
   name, email } }` and rotates the session and the token. Login is limited to 5 failures per email and address.
3. Every `POST`, `PUT`, `PATCH` and `DELETE` carries `X-XSRF-TOKEN` (re-read the cookie after login). Axios and Angular
   do this automatically. A missing or stale token answers 419.
4. `GET /api/auth/me` restores the signed-in user after a reload; `POST /api/auth/logout` ends the session.

A frontend on another origin also needs `CORS_ALLOWED_ORIGINS` set to its exact origin, and, if it is on another
site, `SESSION_SAME_SITE=none` with `SESSION_SECURE_COOKIE=true` over HTTPS. Credentials are always allowed, so a
wildcard origin is never valid.

## API conventions

- JSON only: request bodies are JSON objects with exactly the documented fields (`Content-Type: application/json`),
  and an unknown field is a 422.
- Every failure has `{ "message": "..." }`. Validation adds `errors`. Statuses: 401 not signed in, 403 not permitted,
  404 missing or not visible to the caller, 409 conflict with the current state or with another request (retry),
  419 CSRF, 422 invalid input, 429 throttled (with `Retry-After`).
- Lists are keyset paginated: `GET ...?after_id=<meta.next_after_id>` with documented filters, each at most once.
- Identifiers are strings; money is a string with two decimals (`"1150.50"`); results and ledgers are exact decimals.
- Downloads (PDF report cards, CSV and XLSX exports) send `Content-Disposition` and `Cache-Control: no-store`.

## Concurrency policy

Writes that must not interleave lock the rows they read (`SELECT ... FOR UPDATE`) inside a transaction. Row locks on the
structural tables use `NOWAIT` and a table-level `LOCK TABLE ... NOWAIT` in the lightest mode that protects the
statement, so a conflicting request fails at once with 409 rather than queueing. The one runtime table lock that
conflicts with autovacuum, `academic_years` in `EXCLUSIVE` mode, waits up to 2 seconds (`SET LOCAL lock_timeout`).
Every other blocking wait in a state-changing request is bounded by `SCHOOL_LOCK_TIMEOUT` (default 5 seconds), after
which SQLSTATE `55P03` is answered as 409 and the client retries. The `LOCK TABLE ... NOWAIT` calls in the console
commands and in the test migration commands are deliberate guards and stay.

## Audit log

Changes to administrative, academic-structure, grading and financial tables are written by database triggers to the
append-only `audit_logs` table (actor, address, user agent, request, old and new values; passwords are never copied).
Events that change no row, such as exports, are recorded through `App\Services\Audit\AuditLogger`. Read it at
`GET /api/admin/audit-logs` (permission `admin.audit_logs.view`).

## Operations scripts

One-off verification scripts live in `scripts/verification/`. They are read-only and are run by hand by the database
owner.
