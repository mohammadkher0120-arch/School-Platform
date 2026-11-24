# 01 — Authentication, Users, Roles & Permissions, Audit Log

Conventions (envelopes, ID types, pagination, error bodies, the `S`/`L` request families) are defined in
[`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md). Every endpoint below is under the prefix `/api`.

Routes in this file: **19** (`auth/*` 7, `admin/users` 5, `admin/roles` 5, `admin/permissions` 1, `admin/audit-logs` 1).

---

## Authentication

Session cookie guard (`web`). The auth routes live outside the signed-in route group, so they do not run the
`throttle:api` limiter; they have their own limiters, noted per endpoint. `auth/login`, `auth/logout`, `auth/forgot-password`,
`auth/reset-password` and `auth/password` are state-changing and therefore require the CSRF header (`X-XSRF-TOKEN`),
answering **419** `{"message": "CSRF token mismatch."}` without it.

#### `GET /api/auth/csrf-cookie`
- **Summary:** Starts the session and sets the readable `XSRF-TOKEN` cookie. Call it once before the first write.
- **Auth & Authorization:** None. Middleware: `web`, `throttle:api` (300/min per address while signed out).
- **Path & Query Parameters:** none.
- **Request Body:** none.
- **Success Response:** `204 No Content`, empty body. Sets two cookies: the `HttpOnly` session cookie and `XSRF-TOKEN` (not `HttpOnly`).
- **Domain-Specific Errors:** `429` when throttled.

#### `POST /api/auth/login`
- **Summary:** Signs a user in with email and password.
- **Auth & Authorization:** None (guest). CSRF header required. Throttle: after **5 failed attempts** for the same lower-cased email + client address within 60 s the endpoint answers `429` until the window ends; a success clears the counter.
- **Path & Query Parameters:** none.
- **Request Body (`application/json`, family L — a plain Laravel form request):**
  - `email` (`string`, required, max 254, RFC email). Matching against stored emails is case-insensitive.
  - `password` (`string`, required, max 4096, no NUL byte).
  ```json
  { "email": "admin@school.test", "password": "a-long-password" }
  ```
- **Success Response `200`:** the session id and CSRF token are rotated. The body is **identical to `GET /api/auth/me`** (below): `id` is an integer, followed by `roles`, `permissions` and the linked profile ids.
  ```json
  { "data": {
      "id": 7, "name": "Sara Ali", "email": "sara@school.test",
      "roles": ["registrar"],
      "permissions": ["academic.students.manage", "academic.students.view", "reports.academic.export"],
      "teacher_id": null, "guardian_id": null, "student_id": null, "staff_id": 3 } }
  ```
  - `roles`: names of the assigned roles, sorted. `permissions`: the **effective** permission names (union of the grants of all the user's roles), sorted, no duplicates. This is exactly what the backend gates check (`User::hasPermission`): a route requiring `X` passes the `can:has-permission` gate if and only if `X` is in this list. `school_admin` has no implicit bypass — it simply holds every permission, so its list is the full catalog (83 names at v25). `*_own` entries mean the section-scoped teaching rules of file 00 apply on top.
  - `teacher_id`, `guardian_id`, `student_id`, `staff_id`: **integer** id of the profile (`teachers`, `guardians`, `students`, `staff_members`) linked to this account, or `null`. Archived (soft-deleted) teacher, guardian and student profiles are reported as `null`; staff members cannot be archived; the `is_active` flag of the profile is not considered (use the profile endpoints for that).
  - Roles and permissions change only when an administrator edits them; refetch `me` after a role change or on a `403`.
  Header `Cache-Control: no-store, private`.
- **Domain-Specific Errors:**
  - `401` `{"message": "Invalid email or password."}` — wrong credentials **or** a disabled account (`is_active = false`); the two are indistinguishable.
  - `422` validation (`errors.email`, `errors.password`).
  - `429` `{"message": "Too many login attempts."}` with header `Retry-After: <seconds>`.
  - `419` missing/invalid CSRF token.

#### `POST /api/auth/logout`
- **Summary:** Ends the session and rotates the CSRF token.
- **Auth & Authorization:** `auth:web` (signed in). CSRF header required. Does not run the active-user check.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response:** `204 No Content`.
- **Domain-Specific Errors:** `401 {"message": "Unauthenticated."}` when not signed in; `419`.

#### `GET /api/auth/me`
- **Summary:** Returns the signed-in user with their roles, effective permissions and linked profile ids. Use it after login and after a page reload to restore the session and build permission-based navigation.
- **Auth & Authorization:** `auth:web` + active-user check (a user disabled since login gets `401` and the session is destroyed).
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** `id` is an **integer** here (unlike the string ids of `admin/users`).
  ```json
  { "data": {
      "id": 7, "name": "Sara Ali", "email": "sara@school.test",
      "roles": ["registrar"],
      "permissions": ["academic.students.manage", "academic.students.view", "reports.academic.export"],
      "teacher_id": null, "guardian_id": null, "student_id": null, "staff_id": 3 } }
  ```
  - `roles`: names of the assigned roles, sorted. `permissions`: the **effective** permission names (union of the grants of all the user's roles), sorted, no duplicates. This is exactly what the backend gates check (`User::hasPermission`): a route requiring `X` passes the `can:has-permission` gate if and only if `X` is in this list. `school_admin` has no implicit bypass — it simply holds every permission, so its list is the full catalog (83 names at v25). `*_own` entries mean the section-scoped teaching rules of file 00 apply on top.
  - `teacher_id`, `guardian_id`, `student_id`, `staff_id`: **integer** id of the profile (`teachers`, `guardians`, `students`, `staff_members`) linked to this account, or `null`. Archived (soft-deleted) teacher, guardian and student profiles are reported as `null`; staff members cannot be archived; the `is_active` flag of the profile is not considered (use the profile endpoints for that).
  - Roles and permissions change only when an administrator edits them; refetch `me` after a role change or on a `403`.
  Header `Cache-Control: no-store, private`.
- **Domain-Specific Errors:** `401 {"message": "Unauthenticated."}`.

#### `POST /api/auth/password`
- **Summary:** Changes the signed-in user's own password; every other session of the account is ended, this one is kept.
- **Auth & Authorization:** `auth:web` + active-user check; limiter `password-change`: **6 requests/min per user**. CSRF header required.
- **Path & Query Parameters:** none.
- **Request Body (`application/json`, family S):**
  - `current_password` (`string`, required, max 4096).
  - `password` (`string`, required, min 12, max 4096, no NUL, must differ from `current_password`).
  ```json
  { "current_password": "old-password-123", "password": "new-password-4567" }
  ```
- **Success Response:** `204 No Content`.
- **Domain-Specific Errors:** `422 {"message": "The current password is incorrect."}` (no `errors` object); `422` validation; `429`; `401`; `419`.

#### `POST /api/auth/forgot-password`
- **Summary:** Mails a password-reset link (token link targets the frontend: `<APP_URL>/reset-password?token=…&email=…`).
- **Auth & Authorization:** none (guest). Limiter `password-reset`: **5 requests/min per path + address**. CSRF header required.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `email` (`string`, required, max 254, RFC email).
  ```json
  { "email": "teacher@school.test" }
  ```
- **Success Response `202`:** always the same body, whether or not the address has an active account.
  ```json
  { "message": "If the address belongs to an active account, a reset link has been sent." }
  ```
- **Domain-Specific Errors:** `422` validation of `email`; `429`; `419`.

#### `POST /api/auth/reset-password`
- **Summary:** Sets a new password from a reset token; all sessions of the user are ended.
- **Auth & Authorization:** none (guest). Limiter `password-reset` (5/min). CSRF header required.
- **Path & Query Parameters:** none.
- **Request Body (family S):**
  - `email` (`string`, required, max 254, RFC email).
  - `token` (`string`, required, max 255) — from the mailed link.
  - `password` (`string`, required, min 12, max 4096, no NUL).
  ```json
  { "email": "teacher@school.test", "token": "e1b2…", "password": "new-password-4567" }
  ```
- **Success Response `200`:** `{ "message": "The password has been reset." }`
- **Domain-Specific Errors:** `422 {"message": "The reset token is invalid or has expired."}` (also returned for an unknown/disabled address); `422` field validation; `429`; `419`.

---

## Users (administration)

User administration routes sit under `auth:web` + active-user + `throttle:api` (300/min per user) and a permission gate. The
**school administrator** account (member of the system role `school_admin`) is protected: it cannot be disabled, cannot have its
roles changed, and another user cannot change its password.

User object (all user endpoints; **`id` is a string** here):
```json
{ "id": "7", "name": "Sara Ali", "email": "sara@school.test", "is_active": true, "roles": ["registrar"] }
```

#### `GET /api/admin/users`
- **Summary:** Lists users, ordered by id ascending.
- **Auth & Authorization:** `admin.users.view`.
- **Path & Query Parameters:** `after_id` (positive bigint, optional) — cursor. Any other query parameter → `422` on `after_id` (`"Supply one positive identifier within the bigint range."`). Page size is fixed at 50.
- **Request Body:** none.
- **Success Response `200`:** paginated envelope.
  ```json
  { "data": [ { "id": "1", "name": "School Admin", "email": "admin@school.test", "is_active": true, "roles": ["school_admin"] } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `403`; `422` bad cursor.

#### `POST /api/admin/users`
- **Summary:** Creates a user and optionally assigns non-system roles.
- **Auth & Authorization:** `admin.users.manage`.
- **Path & Query Parameters:** none (a query string → `422`).
- **Request Body (family S):**
  - `name` (`string`, required, max 255, must contain a non-space character).
  - `email` (`string`, required, max 254, RFC email, unique case-insensitively — duplicates answer `409`).
  - `password` (`string`, required, min 12, max 4096).
  - `roles` (`array<string>`, optional, list of unique existing role **names**; unknown name → `422`; `school_admin`/system role → `409`).
  ```json
  { "name": "Sara Ali", "email": "sara@school.test", "password": "a-long-password-1", "roles": ["registrar"] }
  ```
- **Success Response `201`:** the user object (above).
- **Domain-Specific Errors:** `409 {"message": "A user with that email already exists."}`; `409 {"message": "System roles cannot be assigned through the API."}`; `422 {"message": "Unknown role."}`; `422` validation; `403`.

#### `GET /api/admin/users/{user}`
- **Summary:** One user.
- **Auth & Authorization:** `admin.users.view`.
- **Path & Query Parameters:** `user` (positive integer id; non-numeric → `404` from the route constraint).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <user object> }`.
- **Domain-Specific Errors:** `404 {"message": "The user was not found."}`; `403`.

#### `PATCH /api/admin/users/{user}`
- **Summary:** Edits name, email, password or active flag. Disabling a user or changing their password ends all that user's sessions.
- **Auth & Authorization:** `admin.users.manage`.
- **Path & Query Parameters:** `user` (id).
- **Request Body (family S, at least one field):** `name`, `email`, `password`, `is_active` (`boolean`, strict — `true`/`false` only) with the same rules as creation.
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <user object> }`.
- **Domain-Specific Errors:**
  - `409 "The school administrator account cannot be disabled through the API."`
  - `409 "You cannot disable your own account."`
  - `409 "The school administrator password cannot be changed through the API."` (when changing another user's password and the target is the administrator)
  - `409 "A user with that email already exists."`
  - `404`, `403`, `422`.

#### `PUT /api/admin/users/{user}/roles`
- **Summary:** Replaces the user's role set.
- **Auth & Authorization:** `admin.users.manage`.
- **Path & Query Parameters:** `user` (id).
- **Request Body (family S):** `roles` (`array<string>`, **required, may be empty**, unique existing role names).
  ```json
  { "roles": ["teacher", "custom_reviewer"] }
  ```
- **Success Response `200`:** `{ "data": <user object> }`.
- **Domain-Specific Errors:** `409 "The roles of the school administrator cannot be changed through the API."`; `409 "System roles cannot be assigned through the API."`; `422 "Unknown role."`; `404`; `403`.

---

## Roles & permission catalog

Role object (**`id` is a string**):
```json
{ "id": "3", "name": "registrar", "display_name_ar": "مسجل", "display_name_en": "Registrar",
  "description": null, "is_system": false, "permissions": ["academic.students.view", "academic.students.manage"] }
```
`permissions` is the sorted list of permission **names**.

#### `GET /api/admin/permissions`
- **Summary:** The whole permission catalog (83 entries at catalog v25), for role editors.
- **Auth & Authorization:** `admin.roles.view`.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** unpaginated array ordered by `group`, then `name`.
  ```json
  { "data": [ { "name": "academic.admissions.manage", "group": "academic",
                "display_name_ar": "إدارة طلبات القبول", "display_name_en": "Manage admission applications" } ] }
  ```
- **Domain-Specific Errors:** `403`.

#### `GET /api/admin/roles`
- **Summary:** All roles with their permissions, ordered by name. **Unpaginated** (no `meta`).
- **Auth & Authorization:** `admin.roles.view`.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <role object>, … ] }`.
- **Domain-Specific Errors:** `403`.

#### `POST /api/admin/roles`
- **Summary:** Creates a custom (non-system) role.
- **Auth & Authorization:** `admin.roles.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):**
  - `name` (`string`, required, `^[a-z][a-z0-9_]{1,49}$`, not `school_admin`, unique).
  - `display_name_ar` (`string`, required, max 100, non-blank).
  - `display_name_en` (`string`, optional/nullable, max 100).
  - `description` (`string`, optional/nullable, max 1000).
  - `permissions` (`array<string>`, **required (may be empty)**, unique names that exist in the catalog).
  ```json
  { "name": "exam_officer", "display_name_ar": "مسؤول الامتحانات", "permissions": ["academic.grading.view", "academic.results.view"] }
  ```
- **Success Response `201`:** `{ "data": <role object> }` (`is_system` is always `false`).
- **Domain-Specific Errors:** `409 {"message": "A role with that name already exists."}`; `422` validation (unknown permission name, bad `name`); `403`.

#### `GET /api/admin/roles/{role}`
- **Summary:** One role.
- **Auth & Authorization:** `admin.roles.view`.
- **Path & Query Parameters:** `role` (id).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <role object> }`.
- **Domain-Specific Errors:** `404 {"message": "The role was not found."}`; `403`.

#### `PATCH /api/admin/roles/{role}`
- **Summary:** Edits labels, description, or replaces the permission set of a non-system role. `name` cannot change.
- **Auth & Authorization:** `admin.roles.manage`.
- **Path & Query Parameters:** `role` (id).
- **Request Body (family S, at least one field):** `display_name_ar`, `display_name_en`, `description`, `permissions` (same rules as creation; omitted `permissions` leaves the set unchanged).
  ```json
  { "permissions": ["academic.grading.view"] }
  ```
- **Success Response `200`:** `{ "data": <role object> }`.
- **Domain-Specific Errors:** `409 {"message": "System roles cannot be changed through the API."}` (`school_admin`); `404`; `422`; `403`.

#### `DELETE /api/admin/roles/{role}`
- **Summary:** Deletes a role that has no members.
- **Auth & Authorization:** `admin.roles.manage`.
- **Path & Query Parameters:** `role` (id). **Request Body:** none.
- **Success Response:** `204 No Content`.
- **Domain-Specific Errors:** `409 "System roles cannot be deleted through the API."`; `409 "A role with members cannot be deleted."`; `404`; `403`.

---

## Audit log

#### `GET /api/admin/audit-logs`
- **Summary:** The append-only administrative audit trail, newest first. Written by database triggers for changes to administrative, structural, grading and financial tables, and by `report.exported` events.
- **Auth & Authorization:** `admin.audit_logs.view`.
- **Path & Query Parameters** (each at most once; an unknown or repeated parameter → `422` on `after_id`):
  | Param | Type | Notes |
  |---|---|---|
  | `after_id` | bigint | cursor: pass `meta.next_after_id` of the previous page (descending order) |
  | `actor_user_id` | positive bigint | exact |
  | `auditable_type` | text 1–100 | table name, e.g. `invoices`, `report` |
  | `auditable_id` | text 1–100 | exact (string compare) |
  | `action` | text 1–100 | e.g. `academic_years.updated`, `report.exported` |
  | `from` | `YYYY-MM-DD` | `created_at >= from` |
  | `to` | `YYYY-MM-DD` | inclusive: `created_at < to + 1 day` |
  Invalid values → `422` on the filter name (`"Supply a valid value for this filter."`).
- **Request Body:** none.
- **Success Response `200`:** paginated envelope, 50 per page. `id`/`actor_user_id` are strings; `old_values`/`new_values` are JSON objects or `null`; for updates they hold only the **changed columns**; passwords never appear. `created_at` is a PostgreSQL timestamp string.
  ```json
  { "data": [ {
      "id": "812", "actor_user_id": "1", "action": "academic_years.updated",
      "auditable_type": "academic_years", "auditable_id": "3",
      "old_values": { "is_locked": false }, "new_values": { "is_locked": true },
      "request": "PUT api/academic/years/{id}/lock", "ip_address": "127.0.0.1",
      "user_agent": "Mozilla/5.0 …", "created_at": "2026-11-24 14:31:30.184127+04" } ],
    "meta": { "next_after_id": "763" } }
  ```
  `actor_user_id`, `request`, `ip_address`, `user_agent` are `null` for changes made outside an HTTP request (console, queue).
- **Domain-Specific Errors:** `403`; `422` filter errors.
