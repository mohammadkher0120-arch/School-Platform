# 05 — Attendance, Assessments & Marks, Grading, Results, Report Cards

Prefix `/api`. Shared conventions: [`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **48** (lesson attendance 4, daily attendance 4, staff attendance 3, attendance summaries 2,
assessments 5, marks 4, assessment types 4, grading scales 5, assessment weights 2, term results 7, final results 5,
report cards / transcript 3).

## Type reminders for this file

| Area | `id` and foreign keys in **responses** |
|---|---|
| Lesson attendance (sessions, records) | **integers** |
| Lesson-attendance *corrections* | strings (`id`, `corrected_by_user_id`) |
| Daily attendance, staff attendance, corrections, summaries | **strings** |
| Assessments and marks (list/show/create/update) | **integers** (`score`/`maximum_score` are 4-decimal **strings**, e.g. `"7.0000"`) |
| Mark corrections | raw rows: integers for ids, strings for scores, `created_at` as a PostgreSQL timestamp string |
| Assessment types, grading scales, bands, assessment weights, results, publications | **strings** |

Request-body foreign keys are **JSON integers** (strict) everywhere in this file, except `grading_scale_id` in publish
requests which is a decimal string. Dates are `YYYY-MM-DD`. Attendance, assessments and marks use their own legacy
request classes (`L`: JSON only, documented fields only, duplicate keys rejected on assessments); assessment types,
grading scales, weights, publish/revoke and staff attendance are family S (`""` → `null`, unknown/empty/query-string → `422 payload`).

## Section-scoped authorization (`section.access:{domain},{action}`)

The routes below marked **section.access** pass when the user holds the school-wide permission
`academic.{domain}.{action}` (e.g. `academic.attendance.view`), **or** the matching `academic.{domain}.{action}_own`
permission **and** an *active* teacher assignment (see file 04) that fits:

| Domain.action | `_own` rule (teacher with an active, linked, active-teacher profile) |
|---|---|
| `attendance.view`, `daily_attendance.view/manage`, `assessments.view` | active assignment in the section (any subject) |
| `attendance.manage` | the **lesson** in the path/record belongs to the teacher through an active assignment |
| `assessments.manage` | active assignment in the section **for the assessment's subject** (`subject_id` in the body when creating) |
| `marks.view`, `marks.manage` | active assignment in the section for the **subject of the assessment** in the path |
| `timetables.view` | (file 04) |

A denied scope is `403 {"message": "This action is unauthorized."}` — never `404` — except that a path whose section/assessment does not exist in that year/term answers `404`.
Unknown ids reach the controller only for holders of the school-wide permission.

Messages specific to these families (applied when a failure has no text of its own): attendance — `The attendance resource was not found.` / `The attendance request conflicts with another change.` / `Attendance is temporarily unavailable.`; assessments and marks — `The assessment resource was not found.` / `The assessment conflicts with another change.` / `Assessments are temporarily unavailable.`

---

## Lesson attendance (per timetable lesson)

Session: `{ "id": 40, "weekly_timetable_entry_id": 90, "attendance_date": "2026-09-08", "school_period_id": 8, "teacher_class_assignment_id": 21, "teacher_id": 5, "subject_id": 7, "start_time": "08:00", "end_time": "08:45", "records": [ { "id": 301, "student_id": 41, "status": "present" } ] }`.
`status`: `present`, `absent`, `late`, `excused`. Absences queue an alert to the student's guardians (see file 07).

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/attendance/{date}`
- **Summary:** All attendance sessions of the section on a date, with their records. **Unpaginated.**
- **Auth & Authorization:** `section.access:attendance,view`.
- **Path & Query Parameters:** `year`, `term`, `section` (integers); `date` (`YYYY-MM-DD`, valid calendar date inside the year and term).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <session with records>, … ] }` (sessions by start time; records by student id; empty array when none).
- **Domain-Specific Errors:** `403`; `404 "The attendance resource was not found."`; `422 errors.date "Supply a valid date in YYYY-MM-DD format."` / `"The attendance date must be within the academic year and term."`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/attendance/{date}/lessons/{lesson}`
- **Summary:** Takes attendance for one scheduled lesson on a date (creates the session). Records are inserted once; use `PATCH` to correct.
- **Auth & Authorization:** `section.access:attendance,manage` (school-wide, or `_own` for that lesson).
- **Path & Query Parameters:** `year`, `term`, `section`, `date`, `lesson` (the timetable entry id).
- **Request Body (family L):** `records` (`array`, required, 1–500). Each: `student_id` (`integer`, strict, ≥ 1, distinct), `status` (`present|absent|late|excused`). Exactly these keys.
  ```json
  { "records": [ { "student_id": 41, "status": "present" }, { "student_id": 42, "status": "absent" } ] }
  ```
- **Success Response `201`:** `{ "data": <session with records> }` (records of the submitted students).
- **Domain-Specific Errors:** `409 "The academic year or term is locked."`; `409 "No lesson is scheduled on this date."` (weekday mismatch); `409 "The teacher assignment is not active on this date."`; `409 "The date is a school holiday."`; `409 "Enrollment history does not establish attendance eligibility on this date."`; `409 "Attendance is already recorded for this student or lesson slot."`; `409 "The attendance request conflicts with another change."` (retry); `403`; `404`; `422` (records shape, `date`).

#### `PATCH /api/academic/years/{year}/terms/{term}/sections/{section}/attendance/{date}/records/{record}`
- **Summary:** Corrects one record's status; every change is kept in the correction history.
- **Auth & Authorization:** `section.access:attendance,manage` (`_own`: the record's lesson must be the teacher's).
- **Path & Query Parameters:** `year`, `term`, `section`, `date`, `record` (record id).
- **Request Body (family L):** `status` (`present|absent|late|excused`, required).
  ```json
  { "status": "late" }
  ```
- **Success Response `200`:** `{ "data": { "id": 301, "student_id": 41, "status": "late" } }` (same status → `200`, no history row).
- **Domain-Specific Errors:** `409 "The academic year or term is locked."`; `403`; `404`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/attendance/{date}/records/{record}/corrections`
- **Summary:** Correction history of one lesson-attendance record, oldest first.
- **Auth & Authorization:** `section.access:attendance,view` (`_own`: the section must be one the teacher teaches).
- **Path & Query Parameters:** path as above; `after_id` (only parameter).
- **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": [ { "id": "12", "previous_status": "present", "new_status": "late", "corrected_by_user_id": "9", "created_at": "2026-09-08T09:10:00+00:00" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404` (record not on that date/section); `403`; `422`.

---

## Daily (homeroom) attendance

Record: `{ "id": "55", "student_id": "41", "attendance_date": "2026-09-08", "status": "absent" }` (strings). One record per student per date.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/daily-attendance/{date}`
- **Summary:** Daily records of the section on a date, by id.
- **Auth & Authorization:** `section.access:daily_attendance,view`.
- **Path & Query Parameters:** `year`, `term`, `section`, `date`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <record>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404`; `422 errors.date`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/daily-attendance/{date}`
- **Summary:** Records daily attendance for students of the section.
- **Auth & Authorization:** `section.access:daily_attendance,manage` (`_own`: an active assignment in the section).
- **Path & Query Parameters:** `year`, `term`, `section`, `date`.
- **Request Body (family L):** `records` (1–500 × `{ "student_id": integer, "status": present|absent|late|excused }`, student ids distinct).
  ```json
  { "records": [ { "student_id": 41, "status": "present" }, { "student_id": 42, "status": "absent" } ] }
  ```
- **Success Response `201`:** `{ "data": [ <record>, … ] }` (unpaginated, the submitted students).
- **Domain-Specific Errors:** `409 "Daily attendance is already recorded for one of these students on this date."`; `409 "The date is a school holiday."`; `409 "Enrollment history does not establish attendance eligibility on this date."`; `409 "The academic year or term is locked."`; `403`; `404`; `422`.

#### `PATCH /api/academic/years/{year}/terms/{term}/sections/{section}/daily-attendance/{date}/records/{record}`
- **Summary:** Corrects a daily record (history kept).
- **Auth & Authorization:** `section.access:daily_attendance,manage`.
- **Path & Query Parameters:** path as above; `record`.
- **Request Body (family L):** `status` (required).
  ```json
  { "status": "excused" }
  ```
- **Success Response `200`:** `{ "data": <record> }`.
- **Domain-Specific Errors:** `409 "The academic year or term is locked."`; `403`; `404`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/daily-attendance/{date}/records/{record}/corrections`
- **Summary:** Correction history of a daily record, oldest first.
- **Auth & Authorization:** `section.access:daily_attendance,view`.
- **Path & Query Parameters:** path as above; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** same item shape as the lesson corrections (`id`, `previous_status`, `new_status`, `corrected_by_user_id`, `created_at` ISO-8601) in the keyset envelope.
- **Domain-Specific Errors:** `404`; `403`; `422`.

---

## Staff attendance (teachers and other staff)

Record (strings): `{ "id": "7", "teacher_id": "5", "staff_member_id": null, "attendance_date": "2026-09-08", "status": "late", "check_in": "08:20", "check_out": null, "notes": null }`.
`status`: `present, absent, late, excused, on_leave`. Exactly one of `teacher_id` / `staff_member_id` per record.

#### `GET /api/academic/staff-attendance/{date}`
- **Summary:** Staff attendance of a date (future dates may be read).
- **Auth & Authorization:** `academic.staff_attendance.view`.
- **Path & Query Parameters:** `date`; `after_id`; `kind` (`teacher|staff`); `status` (enum above).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <record>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422 errors.date`.

#### `POST /api/academic/staff-attendance/{date}`
- **Summary:** Records attendance for teachers/staff on a date (not a future date).
- **Auth & Authorization:** `academic.staff_attendance.manage`.
- **Path & Query Parameters:** `date`.
- **Request Body (family S):** `records` (1–500). Each: `teacher_id` **xor** `staff_member_id` (`integer`, strict), `status` (required), `check_in`, `check_out` (`HH:MM|null`), `notes` (`string|null`, max 500). A person may appear once per request.
  ```json
  { "records": [ { "teacher_id": 5, "status": "late", "check_in": "08:20" }, { "staff_member_id": 3, "status": "present" } ] }
  ```
- **Success Response `201`:** `{ "data": [ <record>, … ] }` (unpaginated).
- **Domain-Specific Errors:** `409 "Attendance is already recorded for one of these people on this date."`; `409 "The check-out time must not be earlier than the check-in time."`; `422 errors."records.N" "Name exactly one of teacher_id and staff_member_id."` / `"Each person may appear once per request."`; `422 errors.teacher_id|staff_member_id "Every person must exist and be active."`; `422 errors.date "Attendance cannot be recorded for a future date."`; `403`.

#### `PATCH /api/academic/staff-attendance/{date}/records/{record}`
- **Summary:** Edits a record of that date.
- **Auth & Authorization:** `academic.staff_attendance.manage`.
- **Path & Query Parameters:** `date`, `record`.
- **Request Body (family S, non-empty):** `status`, `check_in`, `check_out`, `notes`.
  ```json
  { "status": "present", "check_in": "07:55" }
  ```
- **Success Response `200`:** `{ "data": <record> }`.
- **Domain-Specific Errors:** `409 "The check-out time must not be earlier than the check-in time."`; `404`; `422`; `403`.

---

## Attendance summaries

#### `GET /api/academic/years/{year}/sections/{section}/attendance-summary`
- **Summary:** Attendance totals of a section between two dates, per student or per month.
- **Auth & Authorization:** `section.access:attendance,view`.
- **Path & Query Parameters:** `year`, `section`; **`from`, `to`** (`YYYY-MM-DD`, required; `to ≥ from`, range < 366 days); `source` (`daily` default | `lesson`); `group` (`student` default | `month`); `after_id` (a student id, `group=student` only).
- **Request Body:** none.
- **Success Response `200`:** counts are integers; `attendance_rate` = (present + late) ÷ total × 100 with 2 decimals, as a string (`null` when total is 0).
  - `group=student`: `{ "data": [ { "student_id": "41", "present": 18, "absent": 1, "late": 1, "excused": 0, "total": 20, "attendance_rate": "95.00" } ], "meta": { "next_after_id": null } }`
  - `group=month`: `{ "data": [ { "month": "2026-09", "present": …, "absent": …, "late": …, "excused": …, "total": …, "attendance_rate": "…" } ], "meta": { "next_after_id": null } }`
- **Domain-Specific Errors:** `403`; `404` (section not in year); `422 errors.from|to "Supply this date."`; `422 errors.to "The range must end on or after the start and span at most one year."`.

#### `GET /api/academic/students/{student}/attendance-summary`
- **Summary:** One student's totals between two dates (a single object, or per month).
- **Auth & Authorization:** `academic.attendance.view` (school-wide only; no `_own`).
- **Path & Query Parameters:** `student`; `from`, `to`, `source`, `group` as above.
- **Request Body:** none.
- **Success Response `200`:** `group=student` → `{ "data": { "student_id": "41", "present": 18, …, "attendance_rate": "95.00" } }`; `group=month` → `{ "data": [ {month rows} ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404 "The student profile was not found."`; `422` as above.

---

## Assessments

Assessment (**integer ids**): `{ "id": 70, "academic_year_id": 3, "academic_term_id": 5, "class_section_id": 12, "subject_id": 7, "title": "Quiz 1", "scheduled_date": "2026-10-04", "maximum_score": "20.0000", "category": "اختبار قصير", "assessment_type_id": 2 }`.
`category` is free text kept for compatibility; when `assessment_type_id` is given and `category` is omitted it defaults to the type's Arabic name.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/assessments`
- **Summary:** Assessments of a section in a term, by `scheduled_date`.
- **Auth & Authorization:** `section.access:assessments,view`.
- **Path & Query Parameters:** `year`, `term`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <assessment>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404 "The assessment resource was not found."`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/assessments`
- **Summary:** Creates an assessment for a mandatory curriculum subject.
- **Auth & Authorization:** `section.access:assessments,manage` (`_own`: assigned to the section **and** the body's `subject_id`).
- **Path & Query Parameters:** `year`, `term`, `section`.
- **Request Body (family L; duplicate keys rejected):** `subject_id` (`integer`, strict, required), `title` (`string`, required, max 150), `scheduled_date` (`YYYY-MM-DD`, required, inside the term, not on a holiday), `maximum_score` (`numeric` up to 8 integer + 4 decimal digits, > 0, required), `category` (`string|null`, max 100), `assessment_type_id` (`integer|null`, an **active** type).
  ```json
  { "subject_id": 7, "title": "Quiz 1", "scheduled_date": "2026-10-04", "maximum_score": 20, "assessment_type_id": 2 }
  ```
- **Success Response `201`:** `{ "data": <assessment> }`.
- **Domain-Specific Errors:** `409 "The academic year or term is locked."`; `409 "The results of this term are published. Revoke the publication before changing marks, assessments or weights."`; `422 errors.subject_id "Select a mandatory subject from the curriculum for this year and grade."`; `422 errors.scheduled_date "The scheduled date must be within the academic term."` / `"The scheduled date falls on a school holiday."`; `422 errors.assessment_type_id "Select an active assessment type."`; `403`; `404`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}`
- **Summary:** One assessment.
- **Auth & Authorization:** `section.access:assessments,view` (`_own`: the section is theirs).
- **Path & Query Parameters:** `year`, `term`, `section`, `assessment`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <assessment> }`.
- **Domain-Specific Errors:** `403`; `404`.

#### `PATCH /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}`
- **Summary:** Edits an assessment. `subject_id` cannot change.
- **Auth & Authorization:** `section.access:assessments,manage` (`_own`: the assessment's subject is theirs in that section).
- **Path & Query Parameters:** path as above.
- **Request Body (family L, non-empty):** `title`, `scheduled_date`, `maximum_score`, `category`, `assessment_type_id` (as in creation, all optional).
  ```json
  { "title": "Quiz 1 (revised)" }
  ```
- **Success Response `200`:** `{ "data": <assessment> }`.
- **Domain-Specific Errors:** `409 "The assessment date and maximum score cannot change after marks are recorded."`; `409 "The results of this term are published. …"`; `409 "The academic year or term is locked."`; `422` date/type messages; `403`; `404`.

#### `DELETE /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}`
- **Summary:** Deletes an assessment that has no marks.
- **Auth & Authorization:** `section.access:assessments,manage`.
- **Path & Query Parameters:** path as above. **Request Body:** none.
- **Success Response `200`:** `{ "message": "The assessment was deleted." }`
- **Domain-Specific Errors:** `409 "An assessment with recorded marks cannot be deleted."`; `409 "The results of this term are published. …"`; `409 "The academic year or term is locked."`; `403`; `404`.

---

## Marks

Mark (**integer ids**): `{ "id": 501, "student_id": 41, "student_enrollment_id": 77, "status": "graded", "score": "17.5000" }`.
`status`: `graded` (needs a score) or `absent` (score must be `null`). `score` is a decimal **string** `0 … maximum_score`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}/marks`
- **Summary:** Marks of an assessment, by student id.
- **Auth & Authorization:** `section.access:marks,view` (`_own`: the assessment's subject is theirs in that section).
- **Path & Query Parameters:** path; `after_id` (a mark/student cursor per keyset order).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <mark>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}/marks`
- **Summary:** Records first-time marks for students (one mark per student per assessment).
- **Auth & Authorization:** `section.access:marks,manage`.
- **Path & Query Parameters:** path.
- **Request Body (family L):** `records` (1–500). Each: `student_id` (`integer`, strict, distinct), `status` (`graded|absent`), `score` (**key must be present**; decimal string `^[0-9]{1,8}(\.[0-9]{1,4})?$` or `null`).
  ```json
  { "records": [ { "student_id": 41, "status": "graded", "score": "17.5" }, { "student_id": 42, "status": "absent", "score": null } ] }
  ```
- **Success Response `201`:** `{ "data": [ <mark>, … ] }` (unpaginated).
- **Domain-Specific Errors:** `409 "A mark is already recorded for this assessment and student."`; `409 "Enrollment history does not establish mark eligibility on the assessment date."`; `409 "The results of this term are published. …"`; `409 "The academic year or term is locked."`; `422 errors."records.N.score" "An absent mark requires a null score and a graded mark requires a decimal score."` / `"The score must not exceed the assessment maximum."`; `403`; `404`.

#### `PATCH /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}/marks/{mark}`
- **Summary:** Corrects a mark with a mandatory reason; the previous value is kept as a correction.
- **Auth & Authorization:** `section.access:marks,manage`.
- **Path & Query Parameters:** path; `mark`.
- **Request Body (family L):** `status` (`graded|absent`, required), `score` (as above, key required), `reason` (`string`, required, 5–500 chars, must contain a letter or digit).
  ```json
  { "status": "graded", "score": "18", "reason": "Re-marked after review" }
  ```
- **Success Response `200`:** `{ "data": <mark> }`.
- **Domain-Specific Errors:** `422 errors.score "A correction must change the recorded status or score."`; `422` score messages; `409` published/locked messages as above; `403`; `404`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}/marks/{mark}/corrections`
- **Summary:** Correction history of a mark, oldest first.
- **Auth & Authorization:** `section.access:marks,view`.
- **Path & Query Parameters:** path; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** raw rows (integer ids, string scores, timestamp string).
  ```json
  { "data": [ { "id": 3, "previous_status": "graded", "previous_score": "17.5000", "new_status": "graded", "new_score": "18.0000",
                "reason": "Re-marked after review", "corrected_by_user_id": 9, "created_at": "2026-10-05 09:00:00+00" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `403`; `404`; `422`.

---

## Assessment types

Object (string id): `{ "id": "2", "code": "QUIZ", "name_ar": "اختبار قصير", "name_en": "Quiz", "is_active": true }`. `code` immutable.

#### `GET /api/academic/assessment-types`
- **Summary:** Lists types.
- **Auth & Authorization:** `academic.grading.view`.
- **Path & Query Parameters:** `after_id`; `q` (code/names); `is_active`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <type>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/assessment-types`
- **Summary:** Creates a type.
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100).
  ```json
  { "code": "QUIZ", "name_ar": "اختبار قصير", "name_en": "Quiz" }
  ```
- **Success Response `201`:** `{ "data": <type> }`.
- **Domain-Specific Errors:** `409 "An assessment type with that code already exists."`; `422`; `403`.

#### `GET /api/academic/assessment-types/{type}`
- **Summary:** One type.
- **Auth & Authorization:** `academic.grading.view`.
- **Path & Query Parameters:** `type`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <type> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/assessment-types/{type}`
- **Summary:** Edits or deactivates a type.
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** `type`.
- **Request Body (family S, non-empty):** `name_ar`, `name_en`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <type> }`.
- **Domain-Specific Errors:** `404`; `422`; `403`.

---

## Grading scales

Scale (string id): `{ "id": "1", "code": "STD", "name_ar": "السلم المعتمد", "name_en": null, "pass_percentage": "50.00", "is_default": true, "is_active": true }`.
Detail endpoints (`show`, `store`, `update`, `bands`) add `"bands": [ { "id": "9", "label": "A", "name_ar": null, "name_en": null, "min_percentage": "80.00", "max_percentage": "100.00", "grade_point": "4.00" }, … ]` ordered by `min_percentage`.
Percentages are 2-decimal strings 0–100. Bands must not overlap; the **default** scale's bands must cover 0 to 100 in 0.01 steps with no gap.

#### `GET /api/academic/grading-scales`
- **Summary:** Lists scales (no bands).
- **Auth & Authorization:** `academic.grading.view`.
- **Path & Query Parameters:** `after_id`; `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <scale>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/grading-scales`
- **Summary:** Creates a scale, optionally with bands and as default.
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en`, `pass_percentage` (`string`, `0`–`100`, ≤ 2 decimals; default 50), `is_default` (`boolean`, strict), `bands` (`array`, ≤ 30). Band: `label` (`string`, required, 1–30), `name_ar`, `name_en` (`string|null`), `min_percentage`, `max_percentage` (`string`, required), `grade_point` (`string|null`, ≤ 2 digits + 2 decimals).
  ```json
  { "code": "STD", "name_ar": "السلم المعتمد", "pass_percentage": "50", "is_default": true,
    "bands": [ { "label": "F", "min_percentage": "0", "max_percentage": "49.99" }, { "label": "A", "min_percentage": "50", "max_percentage": "100", "grade_point": "4" } ] }
  ```
- **Success Response `201`:** `{ "data": <scale with bands> }`.
- **Domain-Specific Errors:** `409 "A grading scale with that code already exists."`; `409 "The grading bands overlap."`; `409 "Two grading bands share the same label."`; `409 "The grading scale bands must cover 0 to 100 without gaps."` (becoming default); `409 "An inactive grading scale cannot be the default."`; `422 errors.bands "The minimum percentage of a band cannot exceed its maximum."`; `422`; `403`.

#### `GET /api/academic/grading-scales/{scale}`
- **Summary:** One scale with bands.
- **Auth & Authorization:** `academic.grading.view`.
- **Path & Query Parameters:** `scale`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <scale with bands> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/grading-scales/{scale}`
- **Summary:** Edits a scale; `is_default: true` makes it the (only) default.
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** `scale`.
- **Request Body (family S, non-empty):** `name_ar`, `name_en`, `pass_percentage`, `is_default`, `is_active`.
  ```json
  { "pass_percentage": "55" }
  ```
- **Success Response `200`:** `{ "data": <scale with bands> }`.
- **Domain-Specific Errors:** `409 "The default grading scale cannot be deactivated. Choose another default first."`; `409 "An inactive grading scale cannot be the default."`; `409 "The grading scale bands must cover 0 to 100 without gaps."`; `404`; `422`; `403`.

#### `PUT /api/academic/grading-scales/{scale}/bands`
- **Summary:** Replaces all bands of a scale.
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** `scale`.
- **Request Body (family S):** `bands` (`array`, required, 1–30, band objects as above).
  ```json
  { "bands": [ { "label": "F", "min_percentage": "0", "max_percentage": "49.99" }, { "label": "P", "min_percentage": "50", "max_percentage": "100" } ] }
  ```
- **Success Response `200`:** `{ "data": <scale with bands> }`.
- **Domain-Specific Errors:** `409 "The grading bands overlap."`; `409 "Two grading bands share the same label."`; `409 "The grading scale bands must cover 0 to 100 without gaps."` (when the scale is the default); `422 errors.bands`; `404`; `403`.

---

## Assessment weights

Weights say how much each assessment type contributes to a subject's percentage, per term and grade. A subject with **no** weights is graded by total points; with weights they must total exactly 100.
Weight row (strings): `{ "id": "4", "subject_id": "7", "assessment_type_id": "2", "weight": "30.00" }`.

#### `GET /api/academic/years/{year}/terms/{term}/grades/{grade}/assessment-weights`
- **Summary:** Weights of a grade for a term, optionally one subject.
- **Auth & Authorization:** `academic.grading.view`.
- **Path & Query Parameters:** `year`, `term`, `grade`; `after_id`; `subject_id` (positive bigint).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <weight>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `PUT /api/academic/years/{year}/terms/{term}/grades/{grade}/subjects/{subject}/assessment-weights`
- **Summary:** Replaces the weights of one subject. An empty list removes them (graded by points again).
- **Auth & Authorization:** `academic.grading.manage`.
- **Path & Query Parameters:** `year`, `term`, `grade`, `subject` (the subject must be in the grade's curriculum for the year, else `404`).
- **Request Body (family S):** `weights` (`array`, **required, may be empty**, ≤ 20). Each: `assessment_type_id` (`integer`, strict, distinct), `weight` (`string`, > 0 and ≤ 100, ≤ 2 decimals). (The request body must still be present: send `{"weights": []}`.)
  ```json
  { "weights": [ { "assessment_type_id": 1, "weight": "70" }, { "assessment_type_id": 2, "weight": "30" } ] }
  ```
- **Success Response `200`:** `{ "data": [ <weight>, … ] }` (unpaginated).
- **Domain-Specific Errors:** `409 "Every assessment type must exist and be active."`; `409 "The academic year or term is locked."`; `409 "The results of this term are published. Revoke the publication before changing marks, assessments or weights."`; `404`; `422`; `403`.

---

## Term results

Result flow: check completeness → preview → **publish** (immutable snapshot) → revoke with a reason → publish a new version.
Publication: `{ "id": "12", "kind": "term", "version": 1, "status": "published", "academic_year_id": "3", "academic_term_id": "5", "class_section_id": "12", "grading_scale_id": "1", "pass_percentage": "50.00", "scale": { … snapshot of the scale and bands … }, "students_count": 28, "published_at": "2026-12-20T10:00:00+00:00", "revoked_at": null, "revoke_reason": null }`.
Student result row: `{ "student_id": "41", "enrollment_id": "77", "average_percentage": "86.2500", "letter": "A", "passed": true, "rank": 3, "subjects_count": 6, "subjects": [ { "subject_id": "7", "percentage": "90.0000", "letter": "A", "passed": true, "breakdown": { … } } ] }` — `rank` is a competitive rank (ties share a rank); `passed` needs every subject passed and the average ≥ the pass percentage.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/results`
- **Summary:** The **currently published** result of the term for the section: publication plus a page of student rows.
- **Auth & Authorization:** `academic.results.view` (school-wide only).
- **Path & Query Parameters:** `year`, `term`, `section`; `after_id` (result-row cursor).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": { "publication": <publication>, "students": [ <student row>, … ] }, "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404` when nothing is published; `403`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/results/completeness`
- **Summary:** Whether the term can be published, with every blocking problem.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `term`, `section`; no query parameters.
- **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": { "complete": false, "problems": [
      { "code": "missing_marks", "message": "Some students have no mark for this assessment.", "assessment_id": "70", "count": 2, "student_ids": ["41", "42"] },
      { "code": "weights_not_total_100", "message": "The assessment weights of this subject must total 100.", "subject_id": "7", "total": "90.00" },
      { "code": "assessment_without_weight", "message": "The assessment type has no weight for this subject.", "assessment_id": "71", "subject_id": "7" } ] } }
  ```
  Codes: `no_assessments`, `no_students`, `missing_marks` (`student_ids` lists up to 20), `weights_not_total_100`, `assessment_without_weight`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/results/preview`
- **Summary:** Computes the results live from current marks, without saving.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `term`, `section`; `after_id` (student id); `grading_scale_id` (positive bigint; default = the default scale).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <student row>, … ], "meta": { "next_after_id": null } }` ordered by student id (subjects rows carry `percentage`, `letter`, `passed`, `breakdown`).
- **Domain-Specific Errors:** `409 "No default grading scale is configured."` / `"The grading scale does not exist."` / `"The grading scale is inactive."` / `"The grading scale bands must cover 0 to 100 without gaps."`; `404`; `403`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/results/publications`
- **Summary:** All publications (versions) of the term for the section, newest first.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `term`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <publication>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/results/publish`
- **Summary:** Publishes the term results as an immutable snapshot. Marks, assessments and weights of the term are then frozen until revocation. Guardians are notified (queued).
- **Auth & Authorization:** `academic.results.publish`.
- **Path & Query Parameters:** `year`, `term`, `section`.
- **Request Body (family S, may be `{}`):** `grading_scale_id` (`decimal string|null`; default scale when omitted).
  ```json
  { "grading_scale_id": "1" }
  ```
- **Success Response `201`:** `{ "data": <publication> }`.
- **Domain-Specific Errors:** `409` with a **body that also has `problems`**: `{ "message": "The results are incomplete. Resolve the listed problems before publishing.", "problems": [ … ] }`; `409 "Results are already published for this scope. Revoke them before publishing again."`; `409` scale messages (see preview); `404`; `422`; `403`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/results/{publication}`
- **Summary:** A specific publication (any version, published or revoked) with student rows.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `term`, `section`, `publication`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** same shape as the current-results endpoint.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/results/{publication}/revoke`
- **Summary:** Revokes a published version with a reason (unfreezes the term).
- **Auth & Authorization:** `academic.results.publish`.
- **Path & Query Parameters:** `year`, `term`, `section`, `publication`.
- **Request Body (family S):** `reason` (`string`, required, 3–500).
  ```json
  { "reason": "A mark was entered against the wrong student." }
  ```
- **Success Response `200`:** `{ "data": <publication> }` with `status: "revoked"`.
- **Domain-Specific Errors:** `409 "The results are already revoked."`; `409 "Revoke the final results of the year first."` (a final publication still uses this term); `404`; `422`; `403`.

---

## Final (year) results

Same shapes as term results; `kind: "final"`, `academic_term_id: null`. Final results are computed from the published term results of the year.

#### `GET /api/academic/years/{year}/sections/{section}/final-results`
- **Summary:** The currently published final result.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": { "publication": <publication>, "students": [ … ] }, "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `GET /api/academic/years/{year}/sections/{section}/final-results/publications`
- **Summary:** All final publications of the section, newest first.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <publication>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/sections/{section}/final-results/publish`
- **Summary:** Publishes the final results from the published term results.
- **Auth & Authorization:** `academic.results.publish`.
- **Path & Query Parameters:** `year`, `section`.
- **Request Body (family S, may be `{}`):** `grading_scale_id` (`decimal string|null`).
  ```json
  {}
  ```
- **Success Response `201`:** `{ "data": <publication> }`.
- **Domain-Specific Errors:** `409 "Publish the results of every term before the final results."`; `409 "Results are already published for this scope. Revoke them before publishing again."`; `409` scale messages; `404`; `422`; `403`.

#### `GET /api/academic/years/{year}/sections/{section}/final-results/{publication}`
- **Summary:** One final publication with student rows.
- **Auth & Authorization:** `academic.results.view`.
- **Path & Query Parameters:** `year`, `section`, `publication`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": { "publication": …, "students": […] }, "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/sections/{section}/final-results/{publication}/revoke`
- **Summary:** Revokes a final publication.
- **Auth & Authorization:** `academic.results.publish`.
- **Path & Query Parameters:** `year`, `section`, `publication`.
- **Request Body (family S):** `reason` (`string`, required, 3–500).
  ```json
  { "reason": "Recalculation required." }
  ```
- **Success Response `200`:** `{ "data": <publication> }` (`status: "revoked"`).
- **Domain-Specific Errors:** `409 "The results are already revoked."`; `404`; `422`; `403`.

---

## Report cards & transcript (Arabic, right-to-left PDF)

PDFs are drawn from **published** result snapshots only (a revoked publication gives `404`). Responses are binary:

| Header | Value |
|---|---|
| `Content-Type` | `application/pdf` |
| `Content-Disposition` | `attachment; filename="<prefix>-<student-number-slug>.pdf"` where prefix is `report-card-term`, `report-card-final` or `transcript` |
| `Cache-Control` | `no-store, private` |
| `X-Content-Type-Options` | `nosniff` |

Fetch with `Accept: application/pdf` (or any) and read the body as a `Blob`; errors are JSON.

#### `GET /api/academic/years/{year}/terms/{term}/students/{student}/report-card`
- **Summary:** Term report card of one student.
- **Auth & Authorization:** `academic.report_cards.view`.
- **Path & Query Parameters:** `year`, `term`, `student` (ids). No query parameters.
- **Request Body:** none.
- **Success Response `200`:** the PDF bytes with the headers above (`filename="report-card-term-<student number>.pdf"`).
- **Domain-Specific Errors:** `404` — no published term result containing the student, or unknown ids; `403`; `422` (query string given).

#### `GET /api/academic/years/{year}/students/{student}/report-card`
- **Summary:** Final (year) report card of one student.
- **Auth & Authorization:** `academic.report_cards.view`.
- **Path & Query Parameters:** `year`, `student`. No query parameters.
- **Request Body:** none.
- **Success Response `200`:** the PDF (`filename="report-card-final-<student number>.pdf"`).
- **Domain-Specific Errors:** `404` (no published final result for the student); `403`; `422`.

#### `GET /api/academic/students/{student}/transcript`
- **Summary:** Academic transcript: the student's published final results across years.
- **Auth & Authorization:** `academic.report_cards.view`.
- **Path & Query Parameters:** `student`. No query parameters.
- **Request Body:** none.
- **Success Response `200`:** the PDF (`filename="transcript-<student number>.pdf"`).
- **Domain-Specific Errors:** `404` (unknown student, or no published results); `403`; `422`.
