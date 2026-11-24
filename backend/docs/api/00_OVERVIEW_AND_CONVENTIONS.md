# 00 — Overview & Conventions (Frontend Integration API Contract)

Ground-truth contract of the School Platform backend (Laravel 13 / PHP 8.4 / PostgreSQL 18), extracted from the code:
route files, `FormRequest` rules, controllers, middleware and `bootstrap/app.php`. It covers **all 233 `api/*` routes**
(verified against `php artisan route:list --path=api --json`; see "Route inventory" at the end).

Files: `00` (this) · `01` auth/users/RBAC/audit (19 routes) · `02` profile/settings/structure (39) · `03` students/admissions/enrollments/guardians (35) ·
`04` teachers/staff/subjects/timetables (44) · `05` attendance/assessments/grading/results/PDFs (48) · `06` finance (28) · `07` notifications/announcements/reports/dashboard (20).
19 + 39 + 35 + 44 + 48 + 28 + 20 = **233**.

Every path in files 01–07 is written without the host; the base is the API origin, e.g. `https://school.example/api/...`.

---

## 1. SPA authentication, session and CSRF flow

The API authenticates with a **session cookie** (Laravel `web` guard, database sessions, 120-minute idle lifetime). There are
no bearer tokens and no Sanctum. Two cookies matter:

| Cookie | Purpose | `HttpOnly` |
|---|---|---|
| session cookie (name from `SESSION_COOKIE`, default `<app-name>-session`) | identifies the session | **yes** |
| `XSRF-TOKEN` | CSRF token the frontend echoes in a header | **no** (the SPA must read it) |

### Required request setup (every request)
- Send cookies: `fetch(..., { credentials: "include" })`, Axios `withCredentials: true`.
- `Accept: application/json` (all `api/*` errors are JSON regardless, but send it).
- Writes (`POST`, `PUT`, `PATCH`, `DELETE`) send `Content-Type: application/json` (except the two `multipart/form-data` uploads: school logo, admission document) **and** the CSRF header `X-XSRF-TOKEN: <value of the XSRF-TOKEN cookie, URL-decoded>`.
  Axios and Angular's `HttpClient` do this automatically when the cookie is readable. Re-read the cookie after login (it rotates).
- Do **not** send a query string on write requests: almost every write endpoint rejects one with `422`.
- A write without the CSRF header (or with a stale one) is `419 {"message": "CSRF token mismatch."}`.

### Step by step
1. **Bootstrap:** `GET /api/auth/csrf-cookie` → `204`, sets the session cookie and `XSRF-TOKEN`. Call once on app start (and again after a `419`).
2. **Login:** `POST /api/auth/login` `{ "email", "password" }` → `200 {"data": {"id": 1, "name": "…", "email": "…"}}`. The session id and the CSRF token are replaced: **re-read `XSRF-TOKEN` now.**
   Failures: `401 "Invalid email or password."` (also for disabled accounts), `429 "Too many login attempts."` (5 failures per email+address per minute; `Retry-After` header), `422`, `419`.
3. **Restore on reload:** `GET /api/auth/me` → `200` user (see file 01) or `401`. (`me` and the login response carry `id`, `name`, `email`, `roles`, `permissions` and the linked `teacher_id`/`guardian_id`/`student_id`/`staff_id` — the exact schema is in file 01. Use `permissions` for navigation and button visibility; it matches the backend gates one to one.)
4. **Normal use:** every call carries the cookies; writes carry `X-XSRF-TOKEN`.
5. **Session end:** any `401 {"message": "Unauthenticated."}` means the session is gone (expired, logged out, account disabled, password changed elsewhere). Clear client state and go to login.
6. **Logout:** `POST /api/auth/logout` → `204`.
7. **Change password (signed in):** `POST /api/auth/password` → `204`; other sessions of the account end, this one stays.
8. **Forgot / reset password:** `POST /api/auth/forgot-password` `{email}` → always `202` with the same message. The mailed link is `<APP_URL>/reset-password?token=<token>&email=<email>` — that page must be served by the **frontend**, which then calls
   `POST /api/auth/reset-password` `{ email, token, password }` → `200 "The password has been reset."` or `422 "The reset token is invalid or has expired."`. Reset ends all sessions of the user.

### CORS
If the SPA is served from another origin than the API, the backend is configured with `CORS_ALLOWED_ORIGINS` (exact origins, comma separated). Preflights for `api/*` allow methods `GET, POST, PUT, PATCH, DELETE, OPTIONS`, request headers
`Accept, Content-Type, X-Requested-With, X-XSRF-TOKEN`, credentials **allowed**, max-age 600 s; response headers `Content-Disposition` and `Retry-After` are exposed (needed for downloads and throttling). A wildcard origin is never valid with credentials.
Cross-**site** frontends additionally need `SESSION_SAME_SITE=none` + `SESSION_SECURE_COOKIE=true` (HTTPS). Same-origin deployment needs no CORS setup.

### Rate limits
`throttle:api` — **300 requests/min** per signed-in user (per IP for guests) on every route except `auth/login`, `auth/logout`, `auth/me`, `auth/forgot-password`, `auth/reset-password` and `auth/password`, which have their own limiters (below). Extra limiters: login (5 failures/min per email+IP), `forgot-password`/`reset-password` (5/min per path+IP), `auth/password` (6/min per user).
The limiter answers `429 {"message": "Too Many Attempts."}` with `Retry-After`; login answers `429 {"message": "Too many login attempts."}`.

---

## 2. Global request & data conventions

### JSON-only writes and the two request families
All JSON writes require `Content-Type: application/json` (`415` otherwise; for the student/teacher/guardian/subject/curriculum/assignment/timetable/attendance/assessment families the body is
`{"message": "Content-Type must be application/json."}`). Bodies must be a JSON **object**.

- **Family S (`StrictJsonRequest`)** — most newer endpoints (users, roles, admissions, rooms, holidays, staff, grading, results, finance, announcements, copy, promotion, …):
  - only documented fields are accepted; **any unknown field, any query string, or an empty body on a non-optional payload is `422` on the key `payload`** (`"Supply a JSON object containing only the documented fields."`);
  - **an empty string `""` in a top-level field becomes `null`** (so a required field rejects it and a nullable field is cleared); fields listed as *trimmed* are whitespace-trimmed and a blank result becomes `null`; a NUL character is rejected;
  - an empty object `{}` is accepted **only** where the endpoint says so (suspend/reinstate enrollment, publish results, allocate payment);
  - **duplicate JSON keys are not detected** — the last value wins (json_decode behaviour).
- **Family L (legacy per-request validation)** — students, guardians, teachers, subjects, years/terms/stages/grades/sections, curriculum, teacher assignments, timetable periods/lessons, enrollment create/transfer, attendance, assessments, marks, login, school profile/settings:
  - only documented fields, non-empty body (updates need ≥ 1 field), no query string (`422` on `payload` with an endpoint-specific sentence);
  - **a blank string is rejected** (`422 "Supply a valid value or null."` and similar) — **send `null` to clear** a nullable field;
  - **duplicate JSON keys are rejected** (`422 payload`) on guardians and guardian links, subjects, teachers, enrollment creation and assessments; on the other family-L endpoints the last value wins;
  - the school profile accepts JSON or form data and Laravel's global middleware turns blank strings into `null`.
  - Each endpoint file states its family.

### Strictness of types
Booleans are **strict** (`true`/`false` only; `"true"`, `1` rejected). Integers marked *strict* reject numeric strings. Several domains (people, enrollments, admissions, promotion, timetable copy) require **decimal strings** for ids in bodies — each endpoint lists the exact type.

### Dates, times, timezone
- Application timezone is **UTC**. Calendar dates are `YYYY-MM-DD`. Times of day are `HH:MM` (24 h).
- Instants appear in two forms: ISO-8601 with offset (`2026-12-20T10:00:00+00:00`: publication times, ledger/statement entries, correction history in attendance, admission `decided_at`, dashboard `generated_at`) and **raw PostgreSQL timestamp strings** (`2026-11-24 14:31:30.184127+04`: audit log, notifications, announcements, mark corrections). Both carry an offset; **always parse the offset**, never assume UTC. The offset of the raw form is the database session's time zone.
- Announcement `publish_at` / `expires_at` **input** must be `YYYY-MM-DDTHH:MM:SS±HH:MM` (or `Z`).
- `paid_on` cannot be in the future; staff attendance cannot be recorded for a future date.

### Money
Stored as `NUMERIC(14,2)`. **Responses** carry money as strings with exactly 2 decimals (`"1150.50"`, may be negative on balances/ledger). **Requests** must send money as a JSON **string** (`"150.5"`, `"150.50"`), pattern `^(0|[1-9][0-9]{0,11})(\.[0-9]{1,2})?$`, never a JSON number. Marks use 4-decimal strings (`"17.5000"`); percentages 2-decimal strings (grading) or 4-decimal strings (result rows). Never parse money into floats for arithmetic.

### ID serialization (strings vs integers)
Ids are PostgreSQL `bigint`. **Newer endpoints serialize ids as strings; older ones as integers.** Request-body ids differ again. Handle both defensively (`String(id)` for keys/comparison).

| Area | Ids in **responses** | Ids in **request bodies** |
|---|---|---|
| `auth/me`, `auth/login` | **integer** (`id`, `teacher_id`, `guardian_id`, `student_id`, `staff_id`) | — |
| Users, roles, audit log (01) | string | role **names** (strings), no ids |
| Years, terms, stages, grades, sections (02) | **integer** | — (grade/room ids in section bodies: integer) |
| Rooms, holidays (02) | string | integer (`room_id`, `grade_level_id`) |
| Students, guardians, admissions, enrollments, transfers, promotion (03) | string | **decimal strings** |
| Teachers, staff, departments, positions, subjects (04) | string | integer (`department_id`, `position_id`); `user_id` decimal string |
| Curriculum, teacher assignments, periods, section lessons (04) | **integer** | integer (strict) |
| School timetable / teacher timetable overviews (04) | string | — |
| Timetable copy (04) | integer (`lesson_id`) | decimal strings |
| Lesson attendance sessions/records (05) | **integer** | integer |
| Lesson-attendance corrections (05), daily attendance, staff attendance, summaries | string | integer |
| Assessments, marks (05) | **integer** | integer |
| Mark corrections (05) | integer ids | — |
| Assessment types, grading scales/bands, weights, results/publications (05) | string | integer (`assessment_type_id`); decimal string (`grading_scale_id` in publish) |
| Finance (06) | string | **integer** |
| Notifications (07) | UUID string (`id`) + `cursor` string; ids inside `data` are integers | — |
| Announcements, dashboard, reports (07) | string | integer |

`meta.next_after_id` is **always a string** (or `null`).

### Route-parameter ids
Most paths use `whereNumber`: a non-numeric segment is a plain `404 {"message": "Not Found"}`. Ids above the bigint range are `404`.

### Caching
JSON responses carry `Cache-Control: no-store, private`. Do not cache API data client-side beyond application state.

---

## 3. Pagination & filtering

**Keyset (cursor) pagination — no `limit`, no `page`.**
- Page size is fixed at **50**.
- Request: `GET /api/...?after_id=<cursor>` plus the endpoint's documented filters. Each parameter may appear **once**; an unknown or repeated parameter is `422` with the error attached to `after_id` (some endpoints attach it to their own filter name, e.g. `grade_level_id` on sections, `query` on enrollment show).
- Response envelope:
  ```json
  { "data": [ … ], "meta": { "next_after_id": "103" } }
  ```
  `next_after_id` is the cursor for the next page (string) or `null` on the last page. Pass it back verbatim as `after_id` (leading zeros are ignored; it must be a positive bigint). The cursor works in the endpoint's own sort order (ascending by id, or newest-first for audit log, notifications, announcements, result publications).
- Filter values are validated: enums, `true|false` flags (`is_active`), `YYYY-MM-DD` dates (`from`, `to`), positive-bigint ids, and text (`q`, 1–100 chars, case-insensitive substring over documented columns).

**Responses that are NOT keyset-paginated** (single arrays, grouped objects, or single objects):
- Arrays without `meta`: `GET admin/roles`, `GET admin/permissions`, `GET academic/admissions/{id}/documents`, `GET …/attendance/{date}` (lesson attendance sessions with records), every `POST` that returns created records (lesson/daily/staff attendance, marks, assessment-weight `PUT`).
- Arrays inside the paginated envelope but **not actually paged** (`next_after_id: null` always): `GET …/attendance-summary` with `group=month` (section and student).
- Grouped object: `GET …/results`, `GET …/results/{publication}`, `GET …/final-results…` → `{ "data": { "publication": {…}, "students": […] }, "meta": { "next_after_id": … } }` (paged by student rows).
- Single objects: all `show`, `store`, `update`, `balance`, `dashboard`, `completeness` endpoints.
- Files (not JSON): PDFs and CSV/XLSX downloads.

**Success envelopes:** `{ "data": … }` (object or array) with `201` for creation; deletions return `204` (roles, announcements), or `200 {"message": "…was deleted."}` (holidays, admission documents, assessments, periods, lessons, fee/discount assignments).

---

## 4. Unified error envelopes

Every `api/*` failure is JSON with a `message`. Never parse the English text for logic — branch on the **status code**; show `message` to the user. Responses carry `Cache-Control: no-store, private`.

| Status | Meaning | Body |
|---|---|---|
| `401` | not signed in / session ended / account disabled | `{"message": "Unauthenticated."}` |
| `403` | permission missing, or section/object scope denied | `{"message": "This action is unauthorized."}` |
| `404` | route/segment invalid, record missing, **or hidden by visibility** (another user's notification, an announcement outside the audience, an unpublished result) | `{"message": "Not Found"}` or a specific text (`"The academic year was not found."`, family texts in files 03–05) |
| `409` | the request is valid but conflicts with the current state: a business rule, a database constraint (duplicate, overlap, in-use), a published/locked record, or a lock/serialization conflict | `{"message": "<specific text>"}`; contention: `{"message": "The request conflicts with another change."}` (or the family text). **Retry contention conflicts after a short delay.** The publish endpoint adds `"problems": [...]` |
| `415` | wrong `Content-Type` | `{"message": "Unsupported Media Type"}` or `"Content-Type must be application/json."` |
| `419` | CSRF token missing/stale | `{"message": "CSRF token mismatch."}` |
| `422` | validation | `{"message": "<first error> (and N more errors)", "errors": {"field": ["text", …], "records.0.status": ["…"]}}` — nested keys are dotted; request-shape problems use the key `payload` |
| `429` | throttled | `{"message": "Too Many Attempts."}` (login: `"Too many login attempts."`) + `Retry-After` seconds |
| `500`/`503` | server problem | `{"message": "The service is temporarily unavailable."}` or a family text (`"The student profiles are temporarily unavailable."`); details are never exposed |

Examples:
```json
{"message": "Unauthenticated."}
{"message": "This action is unauthorized."}
{"message": "The academic year is locked."}
{"message": "The invoice lines must add up to the invoice total."}
{"message": "The name ar field is required. (and 1 more error)", "errors": {"name_ar": ["The name ar field is required."], "student_number": ["The student number field is required."]}}
{"message": "The results are incomplete. Resolve the listed problems before publishing.", "problems": [{"code": "missing_marks", "message": "…", "assessment_id": "70", "count": 2, "student_ids": ["41", "42"]}]}
```
Frequent `409` themes: locked year/term (`"The academic year is locked."`, `"The academic term is locked."`, `"The academic year or term is locked."`), published results freeze (`"The results of this term are published. Revoke the publication before changing marks, assessments or weights."`), duplicates (`"… already exists."`), inactive parents (`"The grade level is inactive."`), capacity (`"The class section has reached capacity."`), over-allocation (`"The allocation exceeds …"`), append-only finance (`"Financial records cannot be changed or removed."`), and lock waits (`"…conflicts with another change."`, caused by `SCHOOL_LOCK_TIMEOUT`, default 5 s).

---

## 5. Authorization model

### Permissions
Authorization is by **permission names** (`group.resource.action`). Each route requires one permission via middleware `can:has-permission,'<name>'`; a user holds a permission through any of their **roles**. The `school_admin` role holds **every** permission (catalog v25, 83 names). Custom roles are created by administrators (`admin/roles`).
Permission checks run **before** CSRF validation on routes that gate by permission: a user without permission gets `403` even without a CSRF header.

### `*_own` permissions and `section.access`
Teaching data uses an extra object-level rule. For domains `timetables`, `attendance`, `daily_attendance`, `assessments`, `marks` there are two permissions: school-wide (`academic.marks.view`) and scoped (`academic.marks.view_own`). The `section.access:{domain},{action}` middleware:

1. School-wide permission held → allowed (unknown ids reach the controller → `404`).
2. Else the `_own` permission is required **and** the user's account must be linked to an **active teacher profile** that holds an **active class assignment** matching the object:
   - section-level reads (`attendance.view`, `daily_attendance.*`, `assessments.view`, `timetables.view`): an active assignment in that **section** (any subject) in that year;
   - `attendance.manage`: the **lesson** (timetable entry) belongs to the teacher through an active assignment;
   - `assessments.manage`, `marks.view`, `marks.manage`: an active assignment in the section for the **subject** of the assessment (for assessment creation: the body's `subject_id`).
3. Otherwise `403`.
Deactivating/ending an assignment immediately removes that access. The teacher's own timetable (`…/teachers/{teacher}/timetable`) is allowed for the teacher whose profile is linked to the signed-in user.

### Default roles (templates seeded per school; administrators may edit them)
| Role | Intent |
|---|---|
| `school_admin` | everything (system role; cannot be edited, assigned or removed through the API; sole-member protection) |
| `teacher` | `_own` teaching permissions + read-only `subjects.view`, `sections.view`, `holidays.view` |
| `registrar` | students, guardians, admissions, enrollments, promotion, read results/report cards/attendance, academic exports |
| `accountant` | all finance, finance exports, read-only students/enrollments/guardians/years/grades/sections |
| `guardian` | **no permissions** — receives notifications and announcements only |
| `student` | **no permissions** — receives announcements only |

### Complete permission catalog (v25) and role matrix
"admin" = `school_admin`. `yes` means the permission is in that role's default template. Columns `guardian`/`student` are empty by design (the guardian/student portals are not built).

| Permission | Group | Description | admin | teacher | registrar | accountant | guardian | student |
|---|---|---|:-:|:-:|:-:|:-:|:-:|:-:|
| `school.profile.view` | school | View school profile | yes | - | - | - | - | - |
| `school.profile.update` | school | Update school profile | yes | - | - | - | - | - |
| `school.settings.view` | school | View school settings | yes | - | - | - | - | - |
| `school.settings.update` | school | Update school settings | yes | - | - | - | - | - |
| `academic.years.view` | academic | View academic years | yes | - | yes | yes | - | - |
| `academic.years.manage` | academic | Manage academic years | yes | - | - | - | - | - |
| `academic.terms.view` | academic | View academic terms | yes | - | yes | - | - | - |
| `academic.terms.manage` | academic | Manage academic terms | yes | - | - | - | - | - |
| `academic.stages.view` | academic | View educational stages | yes | - | yes | - | - | - |
| `academic.stages.manage` | academic | Manage educational stages | yes | - | - | - | - | - |
| `academic.grades.view` | academic | View grade levels | yes | - | yes | yes | - | - |
| `academic.grades.manage` | academic | Manage grade levels | yes | - | - | - | - | - |
| `academic.sections.view` | academic | View class sections | yes | yes | yes | yes | - | - |
| `academic.sections.manage` | academic | Manage class sections | yes | - | - | - | - | - |
| `academic.students.view` | academic | View student profiles | yes | - | yes | yes | - | - |
| `academic.students.manage` | academic | Manage student profiles | yes | - | yes | - | - | - |
| `academic.enrollments.view` | academic | View student enrollments | yes | - | yes | yes | - | - |
| `academic.enrollments.manage` | academic | Manage student enrollments | yes | - | yes | - | - | - |
| `academic.guardians.view` | academic | View guardian profiles and relationships | yes | - | yes | yes | - | - |
| `academic.guardians.manage` | academic | Manage guardian profiles and relationships | yes | - | yes | - | - | - |
| `academic.teachers.view` | academic | View teacher profiles | yes | - | - | - | - | - |
| `academic.teachers.manage` | academic | Manage teacher profiles | yes | - | - | - | - | - |
| `academic.subjects.view` | academic | View subjects | yes | yes | - | - | - | - |
| `academic.subjects.manage` | academic | Manage subjects | yes | - | - | - | - | - |
| `academic.curriculum.view` | academic | View curriculum subjects | yes | - | - | - | - | - |
| `academic.curriculum.manage` | academic | Manage curriculum subjects | yes | - | - | - | - | - |
| `academic.teacher_assignments.view` | academic | View teacher class assignments | yes | - | - | - | - | - |
| `academic.teacher_assignments.manage` | academic | Manage teacher class assignments | yes | - | - | - | - | - |
| `academic.timetables.view` | academic | View school timetables | yes | - | - | - | - | - |
| `academic.timetables.manage` | academic | Manage school timetables | yes | - | - | - | - | - |
| `academic.attendance.view` | academic | View student attendance | yes | - | yes | - | - | - |
| `academic.attendance.manage` | academic | Manage student attendance | yes | - | - | - | - | - |
| `academic.assessments.view` | academic | View school assessments | yes | - | - | - | - | - |
| `academic.assessments.manage` | academic | Manage school assessments | yes | - | - | - | - | - |
| `academic.marks.view` | academic | View assessment marks | yes | - | - | - | - | - |
| `academic.marks.manage` | academic | Manage assessment marks | yes | - | - | - | - | - |
| `admin.users.view` | admin | View user accounts | yes | - | - | - | - | - |
| `admin.users.manage` | admin | Manage user accounts | yes | - | - | - | - | - |
| `admin.roles.view` | admin | View roles and permissions | yes | - | - | - | - | - |
| `admin.roles.manage` | admin | Manage roles and permissions | yes | - | - | - | - | - |
| `academic.calendar.lock` | academic | Lock and unlock academic years and terms | yes | - | - | - | - | - |
| `academic.timetables.view_own` | academic | View timetables of assigned sections | yes | yes | - | - | - | - |
| `academic.attendance.view_own` | academic | View attendance of assigned sections | yes | yes | - | - | - | - |
| `academic.attendance.manage_own` | academic | Record attendance for own lessons | yes | yes | - | - | - | - |
| `academic.assessments.view_own` | academic | View assessments of assigned sections and subjects | yes | yes | - | - | - | - |
| `academic.assessments.manage_own` | academic | Manage assessments of assigned sections and subjects | yes | yes | - | - | - | - |
| `academic.marks.view_own` | academic | View marks of assigned sections and subjects | yes | yes | - | - | - | - |
| `academic.marks.manage_own` | academic | Manage marks of assigned sections and subjects | yes | yes | - | - | - | - |
| `academic.enrollments.promote` | academic | Promote students at year end | yes | - | yes | - | - | - |
| `academic.admissions.view` | academic | View admission applications | yes | - | yes | - | - | - |
| `academic.admissions.manage` | academic | Manage admission applications and convert them to students | yes | - | yes | - | - | - |
| `academic.staff.view` | academic | View staff, departments and positions | yes | - | - | - | - | - |
| `academic.staff.manage` | academic | Manage staff, departments and positions | yes | - | - | - | - | - |
| `academic.rooms.view` | academic | View rooms | yes | - | yes | - | - | - |
| `academic.rooms.manage` | academic | Manage rooms | yes | - | - | - | - | - |
| `academic.holidays.view` | academic | View holidays | yes | yes | yes | - | - | - |
| `academic.holidays.manage` | academic | Manage holidays | yes | - | - | - | - | - |
| `academic.daily_attendance.view` | academic | View daily attendance | yes | - | - | - | - | - |
| `academic.daily_attendance.manage` | academic | Record daily attendance | yes | - | - | - | - | - |
| `academic.daily_attendance.view_own` | academic | View daily attendance of assigned sections | yes | yes | - | - | - | - |
| `academic.daily_attendance.manage_own` | academic | Record daily attendance of assigned sections | yes | yes | - | - | - | - |
| `academic.staff_attendance.view` | academic | View staff attendance | yes | - | - | - | - | - |
| `academic.staff_attendance.manage` | academic | Record staff attendance | yes | - | - | - | - | - |
| `academic.grading.view` | academic | View grading scales, assessment types and weights | yes | - | - | - | - | - |
| `academic.grading.manage` | academic | Manage grading scales, assessment types and weights | yes | - | - | - | - | - |
| `academic.results.view` | academic | View results | yes | - | yes | - | - | - |
| `academic.results.publish` | academic | Publish and revoke results | yes | - | - | - | - | - |
| `academic.report_cards.view` | academic | Download report cards and transcripts | yes | - | yes | - | - | - |
| `finance.fees.view` | finance | View fee categories, fee structures and fee assignments | yes | - | - | yes | - | - |
| `finance.fees.manage` | finance | Manage fee categories, fee structures and fee assignments | yes | - | - | yes | - | - |
| `finance.discounts.view` | finance | View discounts and scholarships | yes | - | - | yes | - | - |
| `finance.discounts.manage` | finance | Manage discounts and scholarships | yes | - | - | yes | - | - |
| `finance.invoices.view` | finance | View invoices | yes | - | - | yes | - | - |
| `finance.invoices.manage` | finance | Issue and void invoices | yes | - | - | yes | - | - |
| `finance.payments.view` | finance | View payments | yes | - | - | yes | - | - |
| `finance.payments.manage` | finance | Record and apply payments | yes | - | - | yes | - | - |
| `finance.refunds.manage` | finance | Process refunds | yes | - | - | yes | - | - |
| `finance.accounts.view` | finance | View student balances and statements | yes | - | - | yes | - | - |
| `admin.audit_logs.view` | admin | View the audit log | yes | - | - | - | - | - |
| `communications.announcements.view` | communications | View all announcements | yes | - | - | - | - | - |
| `communications.announcements.manage` | communications | Manage announcements | yes | - | - | - | - | - |
| `reports.academic.export` | reports | Export academic reports | yes | - | yes | - | - | - |
| `reports.finance.export` | reports | Export financial reports | yes | - | - | yes | - | - |

Reading the matrix: the guardian and student roles can only use the endpoints that need **no permission**: `auth/*`, `notifications/*`, `announcements*` (feed), `dashboard` (only the `me` block).

---

## 6. Known gaps and notes for frontend design

1. **Permission-aware UI:** `GET /api/auth/me` (and the login response) returns `roles`, the effective `permissions` and the linked profile ids, so navigation can be built from `permissions.includes('<name>')`. Teacher-scoped (`*_own`) access additionally depends on active section/subject assignments, which the frontend learns from the assignment and timetable endpoints (file 04); the server remains the authority and answers `403`.
2. **No guardian/student portal endpoints.** Guardians and students authenticate, but only notifications, announcements and the dashboard `me` block are available to them. There are no endpoints for them to see their children's attendance, marks, invoices or report cards.
3. **IDs are mixed integer/string** (section 2). A normalising layer in the API client is recommended.
4. **Raw timestamp strings carry the database session's UTC offset** (section 2).
5. **Absent-alert/notification jobs are asynchronous**: notifications appear only after the queue worker runs; do not expect them in the same response.
6. Some request validators reject empty bodies where only optional fields exist (`PUT assessment-weights` needs `{"weights": []}` to clear; `enrollment suspend/reinstate` accept `{}`; the two `current` endpoints for years/terms and the notification `POST`s accept **no body at all**).

---

## 7. Route inventory

The inventory was produced with `php artisan route:list --path=api --json` and by reflecting every route's controller method:
**233 routes** (all `GET|HEAD` routes counted once; no route accepts more than one non-`HEAD` method).

| File | Routes |
|---|---|
| `01_AUTH_USERS_RBAC_AUDIT.md` | 19 |
| `02_SCHOOL_PROFILE_SETTINGS_ACADEMIC_STRUCTURE.md` | 39 |
| `03_STUDENTS_ADMISSIONS_ENROLLMENTS_GUARDIANS.md` | 35 |
| `04_TEACHERS_STAFF_SUBJECTS_TIMETABLES.md` | 44 |
| `05_ATTENDANCE_ASSESSMENTS_GRADING_RESULTS.md` | 48 |
| `06_FINANCE_FEES_INVOICING_PAYMENTS_LEDGER.md` | 28 |
| `07_NOTIFICATIONS_ANNOUNCEMENTS_REPORTS_DASHBOARD.md` | 20 |
| **Total** | **233** |

Non-API routes (`GET /`, `GET /up`) are out of scope.
