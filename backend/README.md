# Institute Platform — Backend

A Laravel 13 JSON API for running one private institute: courses that run as groups, each with one teacher and
enrolled students; lecture materials, homework (with several files per homework and submission), attendance, offline exams with marks
and online exams (timed attempts, automatic scoring of choice questions) per group, with results published by the
teacher; group and direct chat;
invoices, payments and an append-only ledger; in-app notifications. Three roles: `institute_admin`, `teacher`,
`student`.

The API contract for the frontend is in [`docs/api/`](docs/api/00_OVERVIEW_AND_CONVENTIONS.md) (120 routes, checked
against the router by the test suite).

Each institute is its own deployment. Several institutes can share one PostgreSQL server: give each its own database,
or its own schema with `DB_SEARCH_PATH` (no table or function is schema-qualified).

## Requirements

| Component  | Requirement |
|------------|-------------|
| PHP        | 8.3 or newer (developed on 8.4) with `pdo_pgsql`, `mbstring`, `fileinfo`, `bcmath` |
| PostgreSQL | 15 or newer (developed on 18): check constraints, partial unique indexes, PL/pgSQL triggers, deferred constraint triggers |
| Composer   | 2.x |
| Process    | a queue worker for notifications |

## Architecture in one page

- **Thin controllers.** A route declares its policy with `->can()`; a form request validates; a service in
  `app/Services` executes inside a transaction; an API resource in `app/Http/Resources` shapes the response.
- **Authorization** is two-layered. Permissions (`config/institute_rbac.php`) say which kind of action a role may take
  and answer 403. Scope (`App\Services\Access\AccessScope`, used by the policies) says on which records: a teacher
  reaches only their groups, a student only groups they attend; anything outside answers 404.
- **Errors.** Business rules throw subclasses of `App\Exceptions\ApiException`, which render as
  `{"message", "error_code"}` with their own status. Constraint violations that win a race are mapped to the same
  codes by `App\Support\ConstraintConflicts`. Everything else is a logged 500 with no internals in the response.
- **Observability.** `AssignRequestContext` gives each request an `X-Request-Id` and adds it, the user id, the route
  and the ids of the records in the URL to every log entry of that request.
- **Database as the last line of defence.** Check constraints and unique indexes back every rule; correction
  histories and all financial records are append-only through triggers; invoice payment status and the student ledger
  are written by the database itself.
- **Locks.** Writes lock the rows they count or change (`SELECT ... FOR UPDATE`): a group while seats are counted, a
  payment while its remainder is allocated. Every lock wait in a state-changing request is bounded by
  `INSTITUTE_LOCK_TIMEOUT` (default 5 s), after which the request answers `409 concurrent_update` and can be retried.

## Deployment runbook

Run from `backend/` on the machine that serves the institute. **Check the `DB_*` values first**: migrations change
schema and data.

### 1. Install and configure

```powershell
composer install --no-dev --optimize-autoloader   # on a development machine: composer install
Copy-Item .env.example .env                        # first install only
php artisan key:generate                           # first install only
```

| Key | Meaning |
|-----|---------|
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | `production` and `false` on a live institute; `APP_URL` is used in password reset links |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | the institute's database and application role |
| `DB_SEARCH_PATH` | the institute's schema when several institutes share one database (default `public`) |
| `DB_TIMEZONE` | the session time zone; keep the default `UTC`, the application's zone |
| `SESSION_DRIVER=database`, `SESSION_DOMAIN`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE` | the SPA session cookie |
| `CORS_ALLOWED_ORIGINS` | comma separated origins of a frontend served from another origin |
| `QUEUE_CONNECTION=database` | notifications are queued jobs |
| `MAIL_*` | password reset mail |
| `INSTITUTE_LOCK_TIMEOUT` | how long a write waits for another transaction's lock (default `5s`) |
| `INSTITUTE_TIMEZONE` | the institute's clock (default `Asia/Amman`): every screen shows and enters times in it, and notification texts use it |
| `INSTITUTE_CHAT_MESSAGES_PER_MINUTE` | chat rate limit per account (default 30) |
| `INSTITUTE_DEMO_PASSWORD` | local and testing only: the password of the demo accounts |

### 2. Migrate, install the roles, create the first administrator

```powershell
php artisan db:show                                  # confirm the database and host
php artisan migrate --force
php artisan institute:sync-permissions               # idempotent: run after every deployment
php artisan institute:provision-admin --expected-database=<database name>
php artisan storage:link                             # public URL for the institute logo
```

`institute:provision-admin` asks for the name, email and password interactively and refuses once an administrator
exists; later accounts are created from the application.

### 3. Background work and caches

```powershell
php artisan queue:work --tries=3 --max-time=3600   # supervise it; run queue:restart after each deployment
php artisan schedule:work                           # or a cron entry running `php artisan schedule:run` every minute
php artisan config:cache; php artisan route:cache  # production
```

For local development, `start-dev.ps1` at the repository root starts the API on 127.0.0.1:8000, the queue worker, the
scheduler and the Vite server on localhost:5173, each in its own window (`-Background` runs them hidden with logs in
`storage/logs/dev-*.log`; `-Stop` ends them). A port that is already taken is reported and skipped.

Uploaded materials and homework live under `storage/app/private`, which is never served directly; back it up with the
database.

### Hosted deployment (Render + Neon + an S3-compatible bucket)

The repository root holds the files for it: `Dockerfile` (API and built frontend in one image, Apache on `$PORT`),
`docker-entrypoint.sh` (cleans the environment, migrates, caches, starts the queue worker and the scheduler beside
Apache) and `render.yaml` (the Blueprint). The values to set are listed in `.private/render-env.txt` (git-ignored).

- **Database.** `DB_URL` is the Neon connection string with `sslmode=require`. Use the *direct* connection (the host
  without `-pooler`): migrations take locks that a transaction pooler does not keep.
- **Files.** `INSTITUTE_PRIVATE_DISK=s3` and `INSTITUTE_PUBLIC_DISK=s3` put every upload and the logo on the bucket named
  by `AWS_ENDPOINT`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` (with
  `AWS_USE_PATH_STYLE_ENDPOINT=true`). The bucket stays private: materials and homework stream through the authorized
  endpoints, and the logo through `GET /api/settings/profile/logo`. The container's own disk is erased on every
  deploy and restart, so nothing may be stored there.
- **Behind the load balancer.** `TRUSTED_PROXIES=*` makes the app see `https`; `SESSION_SECURE_COOKIE=true` keeps the
  session cookie on https only. `GET /up` answers 200 for the health check.
- **Frontend.** The image serves the built SPA from the same origin as the API (`public/spa.html`, answered for every
  page address that is not `/api`), so no CORS or cross-site cookie setting is needed.
- **First administrator.** With `INSTITUTE_ADMIN_NAME`, `INSTITUTE_ADMIN_EMAIL` and `INSTITUTE_ADMIN_PASSWORD` set,
  the start creates the administrator once (`institute:provision-admin-from-env`) and never touches it again. Remove
  `INSTITUTE_ADMIN_PASSWORD` from the environment afterwards. Hosts with a shell use `institute:provision-admin`.
- **Free tier.** The service sleeps after about 15 minutes without traffic and wakes in under a minute; the queue
  worker and scheduler stop with it and catch up on the next start (exams also finalize when they are next read).

### Local development data

```powershell
php artisan db:seed --class=DemoInstituteSeeder
```

It runs only in the `local` and `testing` environments and does nothing when the demo administrator exists. It creates
an administrator (`admin@demo-institute.test`), three teachers (`mona@`, `khaled@`, `sara@demo-institute.test`), twelve
students (eight with logins, `student1@` … `student8@demo-institute.test`), four courses and groups with materials,
homework, attendance, marks, invoices, payments and chat. All demo accounts share `INSTITUTE_DEMO_PASSWORD`, or a
password generated and printed once.

## Testing

The suite runs only against the isolated `school_platform_test` database and refuses any other
(`tests/Support/DatabaseSafetyGuard.php`). Build or rebuild its schema with the guarded command, never with
`migrate:fresh`:

```powershell
php artisan school:test-migrate --fresh --force --env=testing   # drop everything in the test schema, migrate, sync roles
php artisan test
./vendor/bin/pint
```

`school:test-migrate` checks the environment, the configuration and the live PostgreSQL session against the test
target, and the migration files against its approved list (`EXPECTED_MIGRATION_FILES`): add a new migration there.
It disables autovacuum on the test tables.

Each test runs in a transaction that is rolled back. `tests/Feature/Security/RoleBoundaryTest.php` probes every route
as a guest, the administrator, a teacher and a student inside and outside the group; a new route fails it until it is
added to the matrix. `tests/Feature/Docs/ApiDocumentationTest.php` fails when a route is missing from `docs/api`.
