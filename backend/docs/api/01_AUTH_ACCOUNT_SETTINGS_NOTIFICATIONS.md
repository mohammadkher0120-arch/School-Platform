# 01 — Auth, account, dashboard, settings, users, notifications

18 routes. Conventions, error envelope and scope rules: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

## Authentication

### `GET /api/auth/csrf-cookie`
Public. 204 with the `XSRF-TOKEN` cookie. Call once before the first write.

### `POST /api/auth/login`
Public. Body: `email` (required, RFC email, ≤254), `password` (required, ≤4096). The email is matched without regard to
case; only active accounts can log in. The session id and CSRF token are rotated.

- 200: the same payload as `GET /api/auth/me`.
- 401 `invalid_credentials` (identical for an unknown email and a wrong password).
- 429 `too_many_attempts` after 5 failures for one email from one address within a minute, with `Retry-After`.
- 422 `validation_failed`.

### `POST /api/auth/forgot-password`
Public, 5/min per address. Body: `email`. Always 202 `{"message": ...}`, whether or not the address has an active
account. The mailed link points to `{APP_URL}/reset-password?token=...&email=...`.

### `POST /api/auth/reset-password`
Public, 5/min per address. Body: `email`, `token`, `password` (12–4096 characters). 200 `{"message": ...}`; every
session of the account ends. 409 `reset_token_invalid` for a wrong or expired token.

### `POST /api/auth/logout`
Signed in. 204; the session is invalidated.

### `GET /api/auth/me`
Signed in.

```json
{"data": {
  "id": 12, "name": "منى سالم", "email": "mona@institute.test",
  "roles": ["teacher"],
  "permissions": ["attendance.manage", "attendance.view", "chat.use", "..."],
  "teacher_id": 3,
  "student_id": null
}}
```

`permissions` is the sorted list of everything the account's roles grant; show or hide UI with it. `teacher_id` and
`student_id` are the linked profiles (null when none).

### `PATCH /api/auth/password`
Signed in, 6/min. Body: `current_password`, `password` (12–4096, different from the current one). 204; every other
session of the account ends. A wrong current password is 422 under `errors.current_password`.

## Dashboard

### `GET /api/dashboard`
Signed in. The metrics depend on who asks; `perspective` tells which set is returned.

| perspective | metrics |
|---|---|
| `institute_admin` | `active_students`, `active_teachers`, `active_courses`, `running_groups` (planned + active), `active_enrollments`, `groups_meeting_today`, `finance` {`invoiced`, `collected`, `outstanding`, `overdue_invoices`} |
| `teacher` | `running_groups`, `active_students`, `groups_meeting_today` (list), `submissions_to_grade`, `attempts_to_grade` (handed-in online exams) |
| `student` | `active_groups`, `groups_meeting_today` (list), `homework_due`, `exams_open` (online exams open now and not handed in), `balance` |
| `none` | (account without a profile or role) |

Every perspective adds `unread_notifications`. A `groups_meeting_today` list item: `{id, name, course_name, start_time,
end_time, room_name}` for active groups whose dates include today and whose `schedule_days` contain today.
`collected` = payments minus refunds; `outstanding` = what open invoices still owe; `balance` > 0 means the student owes.

## Institute profile

### `GET /api/settings/profile`
Signed in (every role; the app shell shows the name and logo).

```json
{"data": {"name": "معهد الأفق للتدريب", "phone": "+962 6 555 0100", "email": "info@institute.test",
  "address": "عمّان", "currency_code": "JOD", "logo_url": "https://.../storage/institute/abc.png", "is_configured": true,
  "time_zone": "Asia/Amman"}}
```

Before the administrator saves it, `is_configured` is false and `name` is the application name. `time_zone` is the
institute's clock (`INSTITUTE_TIMEZONE`, read-only here): show and enter times in it, so every user sees the same time
as the notification texts.

### `PUT /api/settings/profile`
`settings.manage`. Full replacement: `name` (required, ≤200), `phone` (present, nullable, ≤30, digits `+ ( ) -` and
spaces), `email` (present, nullable, email), `address` (present, nullable, ≤500), `currency_code` (required, three
capital letters). 200 with the profile.

### `POST /api/settings/profile/logo`
`settings.manage`. Multipart: `logo` (image: jpg, png or webp, ≤2 MB). The previous file is removed after the change is
saved. 200 with the profile.

## Users and roles

### `GET /api/admin/users`
`users.manage`. Keyset list ordered by name. Filters: `role` (`institute_admin|teacher|student`),
`is_active` (`true|false`), `search` (name or email, case-insensitive).
Item: `{id, name, email, is_active, roles: [names], created_at}`.

### `POST /api/admin/users`
`users.manage`. Body: `name` (≤255, no control characters), `email`, `password` (12–72), `roles` (1–3 of
`institute_admin`, `teacher`, `student`), `is_active` (optional, default true). 201 with the user.
409 `email_taken` (case-insensitive). Teacher and student accounts are normally created together with their profile
(see `POST /api/teachers` and `POST /api/students`).

### `PATCH /api/admin/users/{user}`
`users.manage`. Any of `name`, `email`, `password`, `is_active`, `roles`. A new password or `is_active: false` ends
every session of that user. 409 `account_protected` when an administrator tries to disable themselves or remove their
own `institute_admin` role; 409 `email_taken`.

### `GET /api/admin/roles`
`users.manage`. The three system roles with their permissions:
`[{id, name, display_name_ar, display_name_en, permissions: [...]}]`. Roles are fixed; they change only through
`config/institute_rbac.php` and `institute:sync-permissions`.

## Notifications

Written by a queued job for nine events: `material_published`, `homework_assigned`, `exam_scheduled` (an online exam;
to every active student of the group), `homework_graded`, `exam_graded` (when results are published, or graded after
publishing), `attendance_absent`, `invoice_issued` (to the student concerned), and `homework_submitted`,
`exam_submitted` (to the group's teacher, on a first hand-in). Students without a login receive none. `data` carries
the ids to open: `group_id`, `material_id`, `assignment_id`, `submission_id`, `session_id`, `exam_id`, `attempt_id`,
`invoice_id`.

### `GET /api/notifications`
Signed in; own notifications only. Keyset list, newest first. Filter: `unread=true|false`.

```json
{"data": [{"id": 40, "type": "homework_assigned", "title": "وظيفة جديدة", "body": "تمارين الوحدة الأولى — موعد التسليم 2026-12-01",
  "data": {"group_id": 3, "assignment_id": 17}, "read_at": null, "created_at": "2026-11-27T10:00:00+00:00"}],
 "meta": {"next_after_id": null, "unread_count": 4}}
```

`data` holds the ids to deep-link to (`group_id`, `material_id`, `assignment_id`, `submission_id`, `session_id`,
`exam_id`, `invoice_id`, depending on the type).

### `POST /api/notifications/read-all`
Signed in. 200 `{"data": {"marked": 4}}`.

### `POST /api/notifications/{notification}/read`
The owner only (anyone else gets 404). 200 with the notification; marking twice keeps the first `read_at`.
