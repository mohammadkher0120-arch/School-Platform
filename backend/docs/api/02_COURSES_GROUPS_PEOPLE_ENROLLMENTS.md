# 02 — Courses, groups, teachers, students, enrollments

26 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

A **course** is what the institute sells. A **group** is one run of a course: one teacher, a capacity, dates and a
weekly meeting time. A **student** joins a group through an **enrollment** at an agreed price.

## Courses

Course object:

```json
{"id": 1, "code": "PY-101", "name": "أساسيات بايثون", "description": "...", "default_price": "250.00",
 "duration_hours": 40, "is_active": true, "groups_count": 2, "created_at": "...", "updated_at": "..."}
```

### `GET /api/courses`
`courses.view` (every role). Keyset list ordered by name. Filters: `is_active=true|false`, `search` (name or code).

### `POST /api/courses`
`courses.manage`. Body: `code` (required, ≤30, letters, digits, `_` and `-`, unique), `name` (≤200), `description`
(nullable, ≤5000), `default_price` (money string, ≥ 0), `duration_hours` (nullable, 1–10000), `is_active` (optional).
201. 409 `course_code_taken`.

### `GET /api/courses/{course}`
`courses.view`. Includes `groups_count`.

### `PATCH /api/courses/{course}`
`courses.manage`. Any of the create fields.

### `DELETE /api/courses/{course}`
`courses.manage`. 204. 409 `resource_in_use` when the course has groups: deactivate it instead.

## Groups

Group object:

```json
{"id": 3, "name": "بايثون — صباحي", "course_id": 1, "course": {"id": 1, "code": "PY-101", "name": "أساسيات بايثون"},
 "teacher_id": 2, "teacher": {"id": 2, "full_name": "خالد يوسف"}, "capacity": 8, "active_enrollments_count": 5,
 "start_date": "2026-11-06", "end_date": "2027-02-06", "schedule_days": ["mon", "wed"], "start_time": "10:00",
 "end_time": "12:00", "room_name": "مختبر 2", "status": "active", "created_at": "...", "updated_at": "..."}
```

`status`: `planned`, `active`, `completed`, `cancelled`. Students can enroll only while it is `planned` or `active`.
Creating a group also creates its chat room with the teacher in it (file 05).

### `GET /api/groups`
`groups.view`, scoped: the administrator sees every group, a teacher their own, a student those with an active or
completed enrollment. Keyset list, latest start date first. Filters: `course_id`, `teacher_id`,
`status`, `search` (name).

### `POST /api/groups`
`groups.manage`. Body: `course_id`, `teacher_id`, `name` (≤150), `capacity` (1–1000), `start_date`, `end_date`
(≥ start), `schedule_days` (1–7 distinct weekdays), `start_time`, `end_time` (> start, `HH:MM`), `room_name`
(nullable, ≤100), `status` (optional, default `active`). 201.
409 `course_inactive`, `teacher_inactive`.

### `GET /api/groups/{group}`
`groups.view` and member of the group (404 otherwise). Includes `active_enrollments_count` and `conversation_id`, the
group's chat room (file 05), which members and the administrator open from the group page.

### `PATCH /api/groups/{group}`
`groups.manage`. Any create field. A date or time sent alone is checked against the stored other end (422).
Changing `teacher_id` moves the chat room to the new teacher. 409 `capacity_below_enrollments`, `course_inactive`,
`teacher_inactive`.

### `DELETE /api/groups/{group}`
`groups.manage`. 204, only for a group nobody ever enrolled in (its chat room goes with it). Otherwise 409
`resource_in_use`: set the status to `cancelled` or `completed`.

## Teachers

Teacher object: `{id, full_name, phone, specialization, is_active, user_id, email, groups_count, created_at}`
(`email` is the linked account's, when loaded).

### `GET /api/teachers`
`teachers.manage`. Keyset list by name. Filters: `is_active`, `search` (name). Used to pick a group's teacher.

### `POST /api/teachers`
`teachers.manage`. Body: `full_name` (≤200), `phone` (nullable), `specialization` (nullable, ≤150), and optionally
`account: {email, password}` to create the teacher's login (role `teacher`) in the same step. 201.
409 `email_taken` (nothing is created).

### `GET /api/teachers/{teacher}`
`teachers.manage`. Includes `groups_count`.

### `PATCH /api/teachers/{teacher}`
`teachers.manage`. Any of `full_name`, `phone`, `specialization`, `is_active`. An inactive teacher cannot take a new
group and loses teacher scope (no group access) until reactivated.

## Students

Student object: `{id, student_number, full_name, phone, guardian_name, guardian_phone, status, user_id, email,
created_at}`; `status` is `active`, `inactive` or `archived`.

### `GET /api/students`
`students.view`, scoped: the administrator reads every student, a teacher only students with an active or completed
enrollment in one of their groups. Keyset list by name. Filters: `status`, `group_id`, `search` (name or number).

### `POST /api/students`
`students.manage`. Body: `student_number` (≤30, letters, digits, `_`, `-`, unique), `full_name`, `phone`,
`guardian_name`, `guardian_phone` (nullable), and optionally `account: {email, password}` for the student's login
(role `student`). 201. 409 `student_number_taken`, `email_taken`.

### `GET /api/students/{student}`
`students.view` in scope (404 outside it), or the student themselves.

### `PATCH /api/students/{student}`
`students.manage`. Any create field except `account`, plus `status` (`active` or `inactive`).

### `POST /api/students/{student}/archive`
`students.manage`. Sets `status` to `archived`. 409 `student_has_active_enrollments`: withdraw or complete them first.

## Enrollments

Enrollment object:

```json
{"id": 9, "group_id": 3, "student_id": 14, "student": {"id": 14, "student_number": "ST-2026-001", "full_name": "أحمد علي"},
 "agreed_price": "250.00", "status": "active", "enrolled_at": "2026-11-06", "withdrawn_at": null, "notes": null,
 "created_at": "..."}
```

`status`: `active`, `withdrawn`, `completed`. A student has at most one active enrollment per group; after a
withdrawal they may enroll again.

### `GET /api/groups/{group}/enrollments`
`students.view` and runs the group (administrator or its teacher; 404 for another teacher, 403 for students).
Keyset list by id. Filter: `status`.

### `POST /api/groups/{group}/enrollments`
`enrollments.manage`. Body: `student_id`, `agreed_price` (nullable money; defaults to the course's `default_price`),
`enrolled_at` (nullable date, default today), `notes`. The group row is locked while seats are counted. 201. The
student joins the group chat room if they have a login and is notified (`enrollment_created`).
409 `group_full`, `group_not_open`, `student_not_active`, `already_enrolled`.

### `PATCH /api/enrollments/{enrollment}`
`enrollments.manage`. Body: `status` (`withdrawn` or `completed`), `withdrawn_at` (only with `withdrawn`, default
today, never before `enrolled_at`), `notes`. Only an active enrollment changes status (409
`enrollment_transition_invalid`). A withdrawn student leaves the group chat room and loses access to the group; a
completed one keeps read access and is notified that the certificate is ready (`course_completed`).

## Reports and certificates

A transcript is an official record: it counts only results the teacher **published** (homework and exam results stay
out until then). The group spreadsheets are for the people who run the group and show every recorded result.
Percentages are the total score over the total maximum of the scored items, one decimal; an absent mark counts as 0.

### `GET /api/students/{student}/transcript`
Same access as `GET /api/students/{student}`: the administrator, a teacher of one of the student's groups, or the
student themselves (another student gets 403, a teacher outside the student's groups 404). A teacher sees only the
groups they teach.

```json
{"data": {"student": {"id": 14, "student_number": "ST-2026-001", "full_name": "أحمد علي", "status": "active"},
  "generated_at": "...", "overall_percentage": 85.5,
  "groups": [{"enrollment_id": 9, "enrollment_status": "active", "enrolled_at": "2026-11-06",
    "group": {"id": 3, "name": "...", "start_date": "...", "end_date": "..."}, "course": {"name": "...", "code": "..."},
    "teacher_name": "منى سالم", "percentage": 80.0,
    "homework": [{"id": 17, "title": "...", "max_score": "10.00", "score": "8.00", "state": "graded"}],
    "exams": [{"id": 9, "title": "...", "mode": "offline", "date": "2026-11-19", "max_score": "20.00", "score": "16.00", "is_absent": false}],
    "attendance": {"present": 5, "late": 1, "absent": 1, "excused": 0, "sessions": 7, "rate": 85.7}}]}}
```

Homework `state`: `graded` (published), `submitted`, `not_submitted`. Attendance `rate` counts present and late, null
without sessions.

### `GET /api/groups/{group}/reports/attendance`
`students.view` and runs the group (administrator or its teacher). A CSV file (UTF-8 with a byte order mark, so Excel
reads the Arabic): student number, name, one column per session date with the status in Arabic, then the totals per
status.

### `GET /api/groups/{group}/reports/grades`
`students.view` and runs the group. A CSV file: student number, name, one column per homework and per exam (with its
maximum; «غائب» for an absent mark), and the percentage. Includes results not yet published.

### `GET /api/enrollments/{enrollment}/certificate`
The enrollment's student, or `students.view` and runs the group (another student gets 404). Only a `completed`
enrollment (409 `enrollment_not_completed`):

```json
{"data": {"certificate_number": "CERT-2026-000009", "student": {...}, "course": {"name": "...", "code": "...", "duration_hours": 30},
  "group": {"id": 3, "name": "..."}, "teacher_name": "منى سالم", "started_on": "2026-11-06", "completed_on": "2027-02-06",
  "percentage": 88.5, "attendance": {...}}}
```
