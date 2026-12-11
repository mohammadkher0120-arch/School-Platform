# Institute API — overview and conventions

The backend of a private institute management system: courses run as groups, each group has one teacher and enrolled
students, and everything else (lecture materials, homework, attendance, exams, chat, invoices) hangs off a group.
One deployment serves one institute. This contract covers all **120** `/api` routes and is checked against the router
by `tests/Feature/Docs/ApiDocumentationTest.php`.

| File | Routes |
|---|---|
| [01 Auth, account, dashboard, timetable, settings, users, notifications, announcements](01_AUTH_ACCOUNT_SETTINGS_NOTIFICATIONS.md) | 23 |
| [02 Courses, groups, teachers, students, enrollments, reports](02_COURSES_GROUPS_PEOPLE_ENROLLMENTS.md) | 26 |
| [03 Lecture materials, homework and files](03_MATERIALS_HOMEWORK.md) | 20 |
| [04 Sessions, attendance, exams, marks, online exams, question bank](04_ATTENDANCE_EXAMS.md) | 33 |
| [05 Chat and finance](05_CHAT_FINANCE.md) | 17 |

## 1. Authentication (session cookie + CSRF)

The SPA authenticates with Laravel's session cookie. There are no bearer tokens.

1. `GET /api/auth/csrf-cookie` → 204 and an `XSRF-TOKEN` cookie.
2. Send its value back in the `X-XSRF-TOKEN` header on every `POST`, `PUT`, `PATCH` and `DELETE` (axios does this
   automatically with `withCredentials: true`).
3. `POST /api/auth/login` → the session cookie is set and the response is the same payload as `GET /api/auth/me`.
4. Every other route needs the session. Without it: `401 unauthenticated`. A disabled account is logged out on its
   next request with the same 401.

Cross-origin frontends are listed in `CORS_ALLOWED_ORIGINS`; credentials are allowed.

## 2. Roles, permissions and scope

Three system roles. A permission says which *kind* of action a role may take; the **scope** says on which records.

| Permission | institute_admin | teacher | student |
|---|:-:|:-:|:-:|
| courses.view | ✓ | ✓ | ✓ |
| courses.manage | ✓ | | |
| groups.view | ✓ | ✓ | ✓ |
| groups.manage (all groups) | ✓ | | |
| teachers.manage | ✓ | | |
| students.view | ✓ | ✓ | |
| students.manage | ✓ | | |
| enrollments.manage | ✓ | | |
| materials.view | ✓ | ✓ | ✓ |
| materials.manage | ✓ | ✓ | |
| homework.view | ✓ | ✓ | ✓ |
| homework.manage (create, grade, publish) | ✓ | ✓ | |
| homework.submit | | | ✓ |
| attendance.view | ✓ | ✓ | ✓ |
| attendance.manage | ✓ | ✓ | |
| exams.view | ✓ | ✓ | ✓ |
| exams.manage (create, mark, grade, publish) | ✓ | ✓ | |
| exams.take (online exams) | | | ✓ |
| chat.use | ✓ | ✓ | ✓ |
| chat.moderate | ✓ | | |
| finance.manage | ✓ | | |
| finance.view_own | | | ✓ |
| settings.manage | ✓ | | |
| users.manage | ✓ | | |
| announcements.publish | ✓ | ✓ | |

Scope rules:

- **Administrator** (`groups.manage`): every group.
- **Teacher**: only groups whose `teacher_id` is their active teacher profile (`auth/me.teacher_id`). Inside them they
  manage materials, homework, sessions, attendance, exams, marks and the group chat, and read the enrolled students.
- **Student**: only groups where they hold an `active` or `completed` enrollment. Handing in homework needs `active`.
  They see only their own submissions, attendance records, marks, invoices and payments.

Denials: a missing permission answers **403 `forbidden`**; a record outside the caller's scope answers
**404 `not_found`**, so its existence is not revealed. The catalog is written by `php artisan institute:sync-permissions`
from `config/institute_rbac.php`.

## 3. Requests

- **JSON writes** are strict: `Content-Type: application/json` (otherwise 415), a JSON object containing only the
  documented fields (unknown fields, an empty object on an update, or any query string → 422 with `errors.payload`).
  String fields are trimmed; an empty string becomes `null` (so a required field rejects it and a nullable one is
  cleared).
- **Uploads** use `multipart/form-data`: materials, homework, submissions, exam papers and exam answer sheets (several
  files under `attachments[]`), and the institute logo. Booleans in multipart are `1`/`0`. PHP only parses multipart bodies on POST, so a `PUT` with a
  file is sent as `POST` with a `_method=PUT` field.
- **Path identifiers** are positive integers. Anything else is a 404 before the database is asked.

## 4. Responses

Success: `{"data": ...}`, plus `"meta"` on paginated lists. Every API response carries `Cache-Control: no-store,
private` and an `X-Request-Id` header (the client may send its own id of 8–64 `[A-Za-z0-9-]` characters; otherwise one
is generated). Quote the request id when reporting a problem: the server logs carry it together with the user id and
the ids of the records in the URL.

Formats:

| Kind | Format |
|---|---|
| ids | integers |
| money, scores | strings with two decimals, e.g. `"150.00"`; send money as such a string (`"150"` and `"150.5"` are accepted, numbers are not) |
| dates | `YYYY-MM-DD` |
| times of day | `HH:MM` (24h) |
| timestamps | ISO 8601 in UTC, e.g. `2026-11-27T14:05:00+00:00`; send them with an explicit offset |
| weekdays | `sun`, `mon`, `tue`, `wed`, `thu`, `fri`, `sat` |

### Pagination

Keyset pagination, 50 rows per page. The response has `meta.next_after_id`; pass it back as `?after_id=` for the next
page, until it is `null`. Each list documents its order and filters. Unknown or repeated query parameters are rejected
with 422 under `errors.after_id`. Chat messages page in both directions (see file 05). Lists that are bounded by one
group (materials, homework, sessions, exams, rosters) are returned whole.

## 5. Errors

Every error has the same envelope:

```json
{ "message": "Human-readable text.", "error_code": "machine_readable_code" }
```

Validation errors add `"errors": {"field": ["..."]}`. Clients branch on `error_code`, never on `message`.

| HTTP | error_code | Meaning |
|---|---|---|
| 401 | `unauthenticated` | No session, or the account was disabled |
| 401 | `invalid_credentials` | Login failed (same answer for unknown email and wrong password) |
| 403 | `forbidden` | The role lacks the permission |
| 403 | `direct_chat_not_allowed` | Direct chat outside the allowed pairs |
| 404 | `not_found` | Unknown route or record, or a record outside the caller's scope |
| 405 | `method_not_allowed` | |
| 415 | `unsupported_media_type` | JSON write without `Content-Type: application/json` |
| 419 | `csrf_token_mismatch` | Missing or stale `X-XSRF-TOKEN` |
| 422 | `validation_failed` | See `errors` |
| 429 | `too_many_attempts` | Login throttled; `Retry-After` header in seconds |
| 429 | `too_many_requests` | Rate limit (API 300/min per account, password reset 5/min, password change 6/min, chat 30 messages/min) |
| 409 | `concurrent_update` | A lock wait timed out or another request changed the same record; retry |
| 409 | `resource_in_use` | The record is still referenced and cannot be deleted |
| 409 | *domain codes* | Listed with each endpoint; full list below |
| 500 | `server_error` | Unexpected failure; details are only in the server log |

Domain conflict codes (all 409 unless noted): `email_taken`, `account_protected`, `account_link_invalid`,
`reset_token_invalid`, `course_code_taken`, `course_inactive`, `teacher_inactive`, `capacity_below_enrollments`,
`student_number_taken`, `student_has_active_enrollments`, `already_enrolled`, `group_full`, `group_not_open`,
`student_not_active`, `enrollment_transition_invalid`, `material_not_a_link`, `material_not_a_file`,
`submission_closed`, `submission_graded`, `max_score_below_grades`, `group_cancelled`,
`session_outside_group_dates`, `session_exists`, `exam_still_open`, `student_not_enrolled`, `correction_required`,
`correction_unchanged`, `correction_immutable`, `max_score_below_marks`, `mark_exceeds_maximum`, `exam_is_online`,
`exam_not_online`, `exam_window_invalid`, `exam_has_attempts`, `exam_not_open`, `exam_not_ready`,
`attempt_already_submitted`, `attempt_closed`, `attempt_not_submitted`, `grading_incomplete`, `enrollment_not_completed`,
`enrollment_already_invoiced`, `invoice_enrollment_mismatch`, `allocation_target_invalid`, `payment_over_allocation`,
`invoice_over_allocation`, `refund_exceeds_available`, `invoice_not_voidable`, `invoice_lines_mismatch`,
`finance_record_immutable`.

## 6. Route index

| Method | Path | Who |
|---|---|---|
| GET | /api/auth/csrf-cookie | public |
| POST | /api/auth/login | public |
| POST | /api/auth/forgot-password | public |
| POST | /api/auth/reset-password | public |
| POST | /api/auth/logout | signed in |
| GET | /api/auth/me | signed in |
| PATCH | /api/auth/password | signed in |
| GET | /api/dashboard | signed in |
| GET | /api/timetable | groups.view (scoped) |
| GET | /api/announcements | signed in (scoped) |
| POST | /api/announcements | announcements.publish |
| PATCH | /api/announcements/{announcement} | announcements.publish, author or administration |
| DELETE | /api/announcements/{announcement} | announcements.publish, author or administration |
| GET | /api/settings/profile | signed in |
| GET | /api/settings/profile/logo | signed in |
| PUT | /api/settings/profile | settings.manage |
| POST | /api/settings/profile/logo | settings.manage |
| GET | /api/admin/users | users.manage |
| POST | /api/admin/users | users.manage |
| PATCH | /api/admin/users/{user} | users.manage |
| GET | /api/admin/roles | users.manage |
| GET | /api/notifications | signed in (own) |
| POST | /api/notifications/read-all | signed in (own) |
| POST | /api/notifications/{notification}/read | owner |
| GET | /api/courses | courses.view |
| POST | /api/courses | courses.manage |
| GET | /api/courses/{course} | courses.view |
| PATCH | /api/courses/{course} | courses.manage |
| DELETE | /api/courses/{course} | courses.manage |
| GET | /api/groups | groups.view (scoped) |
| POST | /api/groups | groups.manage |
| GET | /api/groups/{group} | groups.view + member |
| PATCH | /api/groups/{group} | groups.manage |
| DELETE | /api/groups/{group} | groups.manage |
| GET | /api/teachers | teachers.manage |
| POST | /api/teachers | teachers.manage |
| GET | /api/teachers/{teacher} | teachers.manage |
| PATCH | /api/teachers/{teacher} | teachers.manage |
| GET | /api/students | students.view (scoped) |
| POST | /api/students | students.manage |
| GET | /api/students/{student} | students.view (scoped) or self |
| PATCH | /api/students/{student} | students.manage |
| POST | /api/students/{student}/archive | students.manage |
| GET | /api/groups/{group}/enrollments | students.view + runs group |
| POST | /api/groups/{group}/enrollments | enrollments.manage |
| PATCH | /api/enrollments/{enrollment} | enrollments.manage |
| GET | /api/students/{student}/transcript | students.view (scoped) or self |
| GET | /api/groups/{group}/reports/attendance | students.view + runs group |
| GET | /api/groups/{group}/reports/grades | students.view + runs group |
| GET | /api/enrollments/{enrollment}/certificate | owner student, or students.view + runs group |
| GET | /api/groups/{group}/materials | materials.view + member |
| POST | /api/groups/{group}/materials | materials.manage + runs group |
| PATCH | /api/materials/{material} | materials.manage + runs group |
| DELETE | /api/materials/{material} | materials.manage + runs group |
| GET | /api/materials/{material}/download | materials.view + member |
| GET | /api/groups/{group}/homework | homework.view + member |
| POST | /api/groups/{group}/homework | homework.manage + runs group |
| GET | /api/homework/{assignment} | homework.view + member |
| PATCH | /api/homework/{assignment} | homework.manage + runs group |
| DELETE | /api/homework/{assignment} | homework.manage + runs group |
| POST | /api/homework/{assignment}/attachments | homework.manage + runs group |
| POST | /api/homework/{assignment}/publish | homework.manage + runs group |
| GET | /api/homework/{assignment}/submissions | homework.manage + runs group |
| GET | /api/homework/{assignment}/submission | homework.submit + member |
| PUT | /api/homework/{assignment}/submission | homework.submit + active enrollment |
| POST | /api/submissions/{submission}/grade | homework.manage + runs group |
| GET | /api/me/homework | homework.submit |
| GET | /api/teacher/homework/pending | homework.manage (scoped) |
| GET | /api/attachments/{attachment}/download | follows the owning record |
| DELETE | /api/attachments/{attachment} | follows the owning record |
| GET | /api/groups/{group}/sessions | attendance.view + member |
| POST | /api/groups/{group}/sessions | attendance.manage + runs group |
| GET | /api/sessions/{session} | attendance.view + member |
| POST | /api/sessions/{session}/attendance | attendance.manage + runs group |
| PATCH | /api/attendance/{record} | attendance.manage + runs group |
| GET | /api/attendance/{record}/corrections | owner student, or attendance.view + runs group |
| GET | /api/groups/{group}/exams | exams.view + member |
| POST | /api/groups/{group}/exams | exams.manage + runs group |
| GET | /api/exams/{exam} | exams.view + member |
| PATCH | /api/exams/{exam} | exams.manage + runs group |
| DELETE | /api/exams/{exam} | exams.manage + runs group |
| GET | /api/exams/{exam}/marks | exams.view + member |
| POST | /api/exams/{exam}/marks | exams.manage + runs group |
| PATCH | /api/marks/{mark} | exams.manage + runs group |
| GET | /api/marks/{mark}/corrections | owner student, or exams.view + runs group |
| POST | /api/exams/{exam}/publish | exams.manage + runs group |
| POST | /api/exams/{exam}/attachments | exams.manage + runs group |
| GET | /api/me/exams | exams.take |
| GET | /api/exams/{exam}/questions | exams.manage + runs group |
| PUT | /api/exams/{exam}/questions | exams.manage + runs group |
| GET | /api/exams/{exam}/attempts | exams.manage + runs group |
| POST | /api/exams/{exam}/attempt | exams.take + active enrollment |
| GET | /api/exams/{exam}/attempt | exams.take + member |
| GET | /api/attempts/{attempt} | owner student, or exams.manage + runs group |
| PUT | /api/attempts/{attempt}/answers | owner student |
| POST | /api/attempts/{attempt}/files | owner student |
| POST | /api/attempts/{attempt}/submit | owner student |
| POST | /api/attempts/{attempt}/grade | exams.manage + runs group |
| GET | /api/teacher/exams/pending | exams.manage (scoped) |
| GET | /api/question-bank | exams.manage (scoped) |
| POST | /api/question-bank | exams.manage (scoped) |
| PUT | /api/question-bank/{question} | exams.manage, author or administration |
| DELETE | /api/question-bank/{question} | exams.manage, author or administration |
| GET | /api/conversations | chat.use |
| GET | /api/conversations/contacts | chat.use |
| POST | /api/conversations/direct | chat.use + pairing rule |
| GET | /api/conversations/{conversation}/messages | participant, or chat.moderate for group rooms |
| POST | /api/conversations/{conversation}/messages | participant, or chat.moderate for group rooms |
| POST | /api/conversations/{conversation}/read | participant, or chat.moderate for group rooms |
| DELETE | /api/messages/{message} | sender, group teacher or chat.moderate |
| GET | /api/invoices | finance.manage |
| POST | /api/invoices | finance.manage |
| GET | /api/invoices/{invoice} | finance.manage, or the owning student |
| POST | /api/invoices/{invoice}/void | finance.manage |
| GET | /api/payments | finance.manage |
| POST | /api/payments | finance.manage |
| POST | /api/payments/{payment}/allocate | finance.manage |
| POST | /api/payments/{payment}/refund | finance.manage |
| GET | /api/students/{student}/statement | finance.manage, or the student |
| GET | /api/me/finance | finance.view_own |

"member" = may open the group (administrator, its teacher, a student with an active or completed enrollment).
"runs group" = the administrator or the group's own teacher.

## 7. Known limits

- Notifications are written by a queued job (`DeliverNotifications`); in production run a queue worker
  (`php artisan queue:work`). Materials scheduled for later are not announced when they become visible.
- Chat is polled (`GET .../messages?after_id=`); no WebSocket yet. `messages.attachment_path` is reserved and unused.
- One currency per institute (`settings/profile.currency_code`); amounts carry no currency of their own.
