# 07 — Notifications, Announcements, Reports & Exports, Dashboard

Prefix `/api`. Shared conventions: [`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **20** (notifications 4, announcements feed 3, announcements management 5, dashboard 1,
academic exports 4, finance exports 3).

All ids in responses are **strings** in this file. Request-body foreign keys are **JSON integers** (`grade_level_id`, `class_section_id`).
Timestamps here are PostgreSQL timestamp strings (`"2026-11-24 14:31:30.184127+04"`), **not** ISO-8601, except where an
example shows an ISO value. Parse them with a tolerant parser, or treat them as opaque and display with the user's locale.

---

## Notifications (the signed-in user's own)

No permission is needed: every query is scoped to the signed-in user — notifications addressed to the account itself and to
the guardian profile(s) linked to it. Nothing of another user is reachable; a foreign id is `404`.
These routes run `throttle:api` and `web`; the two `POST`s need the CSRF header and **no body** (`{}` or none; any input → `422`).

Notification object:
```json
{ "id": "9b1f7c8e-3d4a-4a8e-8a51-1f2d6c0a7e11", "cursor": "154", "kind": "attendance.absence",
  "title": "تنبيه غياب", "body": "تغيب الطالب أحمد علي بتاريخ 2026-09-08.",
  "data": { "student_id": 41, "date": "2026-09-08" }, "read_at": null, "created_at": "2026-09-08 09:15:00+00" }
```
`id` is a UUID string. `cursor` is the sort key (use `meta.next_after_id`). `data` varies by `kind`; its numeric ids are JSON integers:

| `kind` | When | `data` keys |
|---|---|---|
| `attendance.absence` | a student is marked absent (once per student per day) | `student_id`, `date` |
| `results.published` | term/final results published | `student_id`, `result_publication_id` |
| `finance.invoice_issued` | an invoice with a positive total is issued | `student_id`, `invoice_id`, `invoice_number` |
| `finance.invoice_overdue` | daily reminder for an unpaid, past-due invoice (at most once per `OVERDUE_REMINDER_DAYS`) | `student_id`, `invoice_id`, `invoice_number` |

Title/body text is Arabic. Notifications are created by queued jobs: they appear after the queue worker has processed them.

#### `GET /api/notifications`
- **Summary:** The user's notifications, newest first.
- **Auth & Authorization:** signed-in user only (`auth:web`, active).
- **Path & Query Parameters:** `after_id` (the previous page's `meta.next_after_id`); `status` (`all` default | `unread`). Anything else → `422 errors.after_id`.
- **Request Body:** none.
- **Success Response `200`:** 50 per page.
  ```json
  { "data": [ <notification>, … ], "meta": { "next_after_id": "103" } }
  ```
- **Domain-Specific Errors:** `401`; `422`.

#### `GET /api/notifications/unread-count`
- **Summary:** Number of unread notifications (for a badge).
- **Auth & Authorization:** signed-in user only.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** `{ "data": { "unread": 3 } }`
- **Domain-Specific Errors:** `401`.

#### `POST /api/notifications/{notification}/read`
- **Summary:** Marks one notification read (idempotent; returns the notification).
- **Auth & Authorization:** signed-in user; CSRF header.
- **Path & Query Parameters:** `notification` (UUID).
- **Request Body:** none (any input → `422 errors.payload "This request takes no input."`).
- **Success Response `200`:** `{ "data": <notification with read_at set> }`
- **Domain-Specific Errors:** `404` (not a UUID, not found, or not yours); `422`; `401`; `419`.

#### `POST /api/notifications/read-all`
- **Summary:** Marks every unread notification of the user read.
- **Auth & Authorization:** signed-in user; CSRF header.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** `{ "data": { "marked": 2 } }`
- **Domain-Specific Errors:** `422` if input is sent; `401`; `419`.

---

## Announcements — feed (every signed-in user)

An announcement reaches a user when it is **published** (`publish_at` ≤ now), **not expired** (`expires_at` null or in the future), and
the user is in its audience:

| `audience` | Reaches |
|---|---|
| `school` | every signed-in user |
| `guardians` | users linked to an active guardian profile |
| `grade_level` | guardians of students actively enrolled in the grade, those students' own accounts, and teachers with an active assignment in the grade |
| `class_section` | the same, for the section |

Anything outside the audience, or scheduled/expired, is `404` (the existence is not revealed).

Feed item (**string ids**):
```json
{ "id": "12", "title": "عطلة رسمية", "body": "تعطل المدرسة يوم الخميس.", "audience": "class_section",
  "grade_level_id": null, "class_section_id": "12", "publish_at": "2026-11-20 08:00:00+00", "expires_at": null,
  "status": "active", "is_read": false }
```
`status` is `scheduled`, `active` or `expired` (feed items are always `active`).

#### `GET /api/announcements`
- **Summary:** Announcements that currently reach the signed-in user, newest `publish_at` first.
- **Auth & Authorization:** signed-in user only.
- **Path & Query Parameters:** `after_id` (announcement id cursor from `meta.next_after_id`); `status` (`all` default | `unread`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <feed item>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `401`; `422`.

#### `GET /api/announcements/{announcement}`
- **Summary:** One announcement, if it reaches the user.
- **Auth & Authorization:** signed-in user only (object-level audience check).
- **Path & Query Parameters:** `announcement` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <feed item> }`.
- **Domain-Specific Errors:** `404` (not in the audience, not yet published, expired, or missing); `401`.

#### `POST /api/announcements/{announcement}/read`
- **Summary:** Marks an announcement read by the user (idempotent).
- **Auth & Authorization:** signed-in user; CSRF header; the announcement must reach the user.
- **Path & Query Parameters:** `announcement`.
- **Request Body:** none (any input → `422 errors.payload "This request takes no input."`).
- **Success Response `200`:** `{ "data": <feed item with is_read: true> }`.
- **Domain-Specific Errors:** `404`; `422`; `401`; `419`.

---

## Announcements — management

Management object (**string ids**): the feed fields without `is_read`, plus `created_by_user_id`, `reads_count` (integer), `created_at`, `updated_at`.
```json
{ "id": "12", "title": "عطلة رسمية", "body": "…", "audience": "school", "grade_level_id": null, "class_section_id": null,
  "publish_at": "2026-11-20 08:00:00+00", "expires_at": null, "status": "active",
  "created_by_user_id": "1", "reads_count": 0, "created_at": "2026-11-19 10:00:00+00", "updated_at": "2026-11-19 10:00:00+00" }
```
Audience rules: `grade_level` needs `grade_level_id` and no section; `class_section` needs `class_section_id` and no grade; `school` and `guardians` take neither.

#### `GET /api/communications/announcements`
- **Summary:** Every announcement, including scheduled and expired ones.
- **Auth & Authorization:** `communications.announcements.view`.
- **Path & Query Parameters:** `after_id`; `audience` (`school|grade_level|class_section|guardians`); `status` (`scheduled|active|expired`). Ordered by `publish_at` descending.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <management object>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/communications/announcements`
- **Summary:** Creates an announcement.
- **Auth & Authorization:** `communications.announcements.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `title` (`string`, required, max 200), `body` (`string`, required, max 10000), `audience` (enum, required), `grade_level_id` / `class_section_id` (`integer|null`, strict — per audience rules), `publish_at` (`string|null`, **`YYYY-MM-DDTHH:MM:SS±HH:MM`** with offset or `Z`; default now), `expires_at` (same format or `null`; must be after `publish_at`).
  ```json
  { "title": "عطلة رسمية", "body": "تعطل المدرسة يوم الخميس.", "audience": "class_section", "class_section_id": 12,
    "publish_at": "2026-11-20T08:00:00+00:00", "expires_at": "2026-11-27T00:00:00+00:00" }
  ```
- **Success Response `201`:** `{ "data": <management object> }`.
- **Domain-Specific Errors:** `422 errors.grade_level_id "A grade-level announcement names a grade level and no class section."`; `422 errors.class_section_id "A class-section announcement names a class section and no grade level."`; `422 errors.audience "This audience takes no grade level or class section."`; `422 errors.expires_at "The expiry must be after the publish time."`; `422 errors.grade_level_id|class_section_id "The grade level does not exist." / "The class section does not exist."`; `422` unknown field / bad date format; `403`.

#### `GET /api/communications/announcements/{announcement}`
- **Summary:** One announcement (any state) with its read count.
- **Auth & Authorization:** `communications.announcements.view`.
- **Path & Query Parameters:** `announcement` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <management object> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/communications/announcements/{announcement}`
- **Summary:** Edits an announcement. Changing the audience replaces its target unless the request names a new one.
- **Auth & Authorization:** `communications.announcements.manage`.
- **Path & Query Parameters:** `announcement`.
- **Request Body (family S, non-empty):** any create field, all optional.
  ```json
  { "audience": "grade_level", "grade_level_id": 4 }
  ```
- **Success Response `200`:** `{ "data": <management object> }`.
- **Domain-Specific Errors:** the same `422` audience/target/expiry errors as creation (evaluated on the merged record); `404`; `403`.

#### `DELETE /api/communications/announcements/{announcement}`
- **Summary:** Deletes an announcement and its read marks.
- **Auth & Authorization:** `communications.announcements.manage`.
- **Path & Query Parameters:** `announcement`. **Request Body:** none.
- **Success Response `204 No Content`.**
- **Domain-Specific Errors:** `404`; `403`.

---

## Dashboard

#### `GET /api/dashboard`
- **Summary:** An operational summary. **A section appears only if the user holds the permission that opens its data**; the `me` section is always present.
- **Auth & Authorization:** signed-in user. Section rules:

  | Section | Requires |
  |---|---|
  | `me` | none |
  | `people` | per key: `students_active` ← `academic.students.view`; `teachers_active` ← `academic.teachers.view`; `staff_active` ← `academic.staff.view` (only held keys appear) |
  | `enrollment` | `academic.enrollments.view` **and** a current academic year |
  | `attendance` | `academic.daily_attendance.view` or `academic.attendance.view` |
  | `results` | `academic.results.view` **and** a current academic year |
  | `finance` | `finance.accounts.view` |
- **Path & Query Parameters:** none (any query parameter → `422`).
- **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": {
      "generated_at": "2026-11-24T10:00:00+00:00",
      "academic_year": { "id": "3", "name": "2026/2027" },
      "sections": {
        "me": { "unread_notifications": 2, "unread_announcements": 1 },
        "people": { "students_active": 640, "teachers_active": 42, "staff_active": 18 },
        "enrollment": { "active_enrollments": 628, "active_sections": 24 },
        "attendance": { "date": "2026-11-24", "source": "daily", "present": 590, "absent": 20, "late": 12, "excused": 6, "total": 628, "attendance_rate": "96.02" },
        "results": { "active_sections": 24, "sections_with_term_results": 10, "sections_with_final_results": 0, "term_publications": 10, "final_publications": 0 },
        "finance": { "currency_code": "JOD", "invoiced": "412000.00", "collected": "250000.00", "receivable": "162000.00", "overdue": "40500.00", "unapplied_credit": "1200.00" } } } }
  ```
  `academic_year` is `null` when no year is current. `attendance_rate` is `null` when there are no records today. `finance` figures: `invoiced`/`collected`/`receivable` cover **issued invoices of the current year** (`collected` is net of refunds); `overdue` is the amount due on issued invoices past their due date (all years); `unapplied_credit` is money received and not applied (all years). Amounts are 2-decimal strings.
- **Domain-Specific Errors:** `401`; `422`.

---

## Reports & exports (CSV / XLSX)

All export endpoints are `GET`, stream a download, and share these rules:

- **`format`** query parameter: `csv` (default) or `xlsx`. Any other value → `422`.
- **Headers:** `Content-Type: text/csv; charset=UTF-8` (the CSV starts with a UTF-8 BOM so Excel reads Arabic) or
  `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`; `Content-Disposition: attachment; filename="<name>-<YYYY-MM-DD>.<format>"`;
  `Cache-Control: no-store, private`; `X-Content-Type-Options: nosniff`. Read the body as a `Blob`; errors are JSON.
- The first row is a header row of **English column titles** (listed below). Money/decimals are text with their database precision.
- **Formula safety:** a text cell beginning with `=`, `+`, `-`, `@`, TAB or CR (and not a plain number) is prefixed with `'` so spreadsheets never run it.
- Each export is recorded in the audit log (`report.exported`).
- Query parameters may appear once each; unknown ones → `422 errors.after_id`. Id filters are positive bigint strings (`?class_section_id=12`); dates `YYYY-MM-DD`.
- Validation errors are rejected **before** streaming, so they arrive as normal JSON `422`/`404`.

### Academic exports (`reports.academic.export`)

#### `GET /api/reports/enrollments`
- **Summary:** Enrollments of a year across grades and sections.
- **Auth & Authorization:** `reports.academic.export`.
- **Path & Query Parameters:** `academic_year_id` (default: the current year); `grade_level_id`; `class_section_id`; `status` (`active|transferred|withdrawn|promoted|retained|graduated|suspended`); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `enrollments-<date>.<format>`; columns: `Academic year, Grade, Section, Student number, Name (ar), Name (en), Gender, Status, Enrollment type, Enrolled on, Ended on` — ordered by grade level, section code, Arabic name.
- **Domain-Specific Errors:** `422 errors.academic_year_id "Name an academic year or set a current one."`; `422` bad `format`/filters; `403`.

#### `GET /api/reports/sections/{section}/roster`
- **Summary:** Roster of one section: active, non-archived students with the primary guardian's contact.
- **Auth & Authorization:** `reports.academic.export`.
- **Path & Query Parameters:** `section` (id); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `roster-section-<id>-<date>.<format>`; columns: `Student number, Name (ar), Name (en), Gender, Birth date, Guardian, Guardian phone` — ordered by Arabic name.
- **Domain-Specific Errors:** `404` (unknown section); `422`; `403`.

#### `GET /api/reports/attendance`
- **Summary:** Attendance totals per student between two dates.
- **Auth & Authorization:** `reports.academic.export`.
- **Path & Query Parameters:** **`from`, `to`** (required; `to ≥ from`, span < 366 days); `source` (`daily` default | `lesson`); `class_section_id`; `format`.
- **Request Body:** none.
- **Success Response `200`:** file `attendance-<date>.<format>`; columns: `Student number, Name (ar), Present, Absent, Late, Excused, Total, Attendance rate %` (rate = (present+late)/total×100, 2 decimals).
- **Domain-Specific Errors:** `422 errors.from|to "Supply from and to dates."`; `422 errors.to "The range must end on or after its start and span at most 366 days."`; `422`; `403`.

#### `GET /api/reports/results`
- **Summary:** One published result as a table: rank, average, grade, pass/fail and a column per subject.
- **Auth & Authorization:** `reports.academic.export`.
- **Path & Query Parameters:** **`result_publication_id`** (required, id of a **published** publication); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `results-<publication id>-<date>.<format>`; columns: `Rank, Student number, Name (ar), Average %, Grade, Passed` (`yes`/`no`) followed by one column per subject (Arabic subject name, percentage to 4 decimals). Ordered by rank.
- **Domain-Specific Errors:** `422 errors.result_publication_id "Name the result publication."`; `404` (unknown or **revoked** publication); `422`; `403`.

### Finance exports (`reports.finance.export`)

#### `GET /api/reports/invoices`
- **Summary:** Invoices with paid and due amounts.
- **Auth & Authorization:** `reports.finance.export`.
- **Path & Query Parameters:** `academic_year_id`, `student_id`; `status` (`issued|void`); `payment_status` (`unpaid|partial|paid`); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `invoices-<date>.<format>`; columns: `Invoice, Student number, Name (ar), Academic year, Period, Status, Currency, Subtotal, Discount, Total, Paid, Due, Issued on, Due on` (amounts as 2-decimal text; `Due` is `0.00` for void invoices).
- **Domain-Specific Errors:** `422`; `403`.

#### `GET /api/reports/payments`
- **Summary:** Payments with how much was applied and refunded.
- **Auth & Authorization:** `reports.finance.export`.
- **Path & Query Parameters:** `from`, `to` (on `paid_on`); `student_id`; `method` (`cash|card|bank_transfer|cheque|other`); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `payments-<date>.<format>`; columns: `Receipt, Student number, Name (ar), Method, Amount, Currency, Paid on, Reference, Payer, Applied, Refunded`.
- **Domain-Specific Errors:** `422`; `403`.

#### `GET /api/reports/balances`
- **Summary:** The financial position of every student that has ledger entries.
- **Auth & Authorization:** `reports.finance.export`.
- **Path & Query Parameters:** `position` (`owing` = balance > 0 | `credit` = balance < 0); `format`.
- **Request Body:** none.
- **Success Response `200`:** file `balances-<date>.<format>`; columns: `Student number, Name (ar), Currency, Balance, Outstanding on invoices, Unapplied credit` (same definitions as `GET /api/finance/students/{student}/balance`), ordered by Arabic name.
- **Domain-Specific Errors:** `422`; `403`.
