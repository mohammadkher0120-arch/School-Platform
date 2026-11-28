# 04 — Sessions, attendance, exams and marks

33 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

Recorded attendance and marks never change silently. The bulk endpoints only **add** records; re-sending an identical
value is accepted (and may update the note), while a different value is refused with `409 correction_required`. A
change goes through the correction endpoint, which requires a reason and writes the old and new value to an
append-only history that the database itself protects (`correction_immutable` on any attempt to alter it).

Roster responses list every student with an active or completed enrollment (plus anyone with a record who left
since), ordered by name: `[{"student": {"id", "student_number", "full_name"}, "<record|mark>": {...} | null}]`.
A student caller sees only their own line.

## Sessions and attendance

Session object: `{id, group_id, session_date, topic, records_count, created_at}`; for a student caller in lists,
`my_record` replaces the count. Attendance record: `{id, session_id, student_id, status, note, updated_at}` with
`status` one of `present`, `absent`, `late`, `excused`.

### `GET /api/groups/{group}/sessions`
`attendance.view` and member. Newest first. Students get `my_record` on each session.

### `POST /api/groups/{group}/sessions`
`attendance.manage` and runs the group. JSON: `session_date` (`YYYY-MM-DD`, within the group's dates), `topic`
(nullable, ≤200). 201. 409 `session_exists` (one per group and day), `session_outside_group_dates`,
`group_cancelled`.

### `GET /api/sessions/{session}`
`attendance.view` and member. `{"data": {"session": {...}, "roster": [{"student": {...}, "record": {...} | null}]}}`.

### `POST /api/sessions/{session}/attendance`
`attendance.manage` and runs the group. JSON:

```json
{"records": [{"student_id": 14, "status": "present"}, {"student_id": 15, "status": "absent", "note": "No notice"}]}
```

1–500 entries, distinct students. The whole batch is applied or nothing: 409 `student_not_enrolled` (only actively
enrolled students), `correction_required`. 200 with the same body as `GET /api/sessions/{session}`. Newly absent
students are notified (`attendance_absent`).

### `PATCH /api/attendance/{record}`
`attendance.manage` and runs the group. JSON: `status`, `reason` (3–1000). 200 with the record.
409 `correction_unchanged` when the status is the same.

### `GET /api/attendance/{record}/corrections`
The student the record belongs to, or `attendance.view` and runs the group. Newest first:
`[{id, old_value, new_value, reason, corrected_by: {id, name}, created_at}]`.

## Exams and marks

An exam is **offline** (held in class; the teacher records a mark per student) or **online** (taken in the application
inside an open window, once per student, within a duration). An online exam has questions, an exam paper (files the
students read, e.g. a PDF), or both.

Results are **published** per exam: until then a student's mark (`my_mark`, the marks roster) and attempt score read
`null`. Publishing notifies every student with a mark or a graded attempt (`exam_graded`); results recorded afterwards
are visible and notified at once.

Exam object:

```json
{"id": 9, "group_id": 3, "group": {"id": 3, "name": "..."}, "title": "امتحان الوحدة الأولى", "mode": "online",
 "exam_date": "2026-12-01", "max_score": "10.00", "instructions": "...",
 "opens_at": "2026-12-01T15:00:00+00:00", "closes_at": "2026-12-01T18:00:00+00:00", "duration_minutes": 60,
 "shuffle_questions": true, "shuffle_options": false,
 "is_open": true, "results_published": false, "results_published_at": null, "attachments": [{...}],
 "questions_count": 3, "marks_count": 0, "attempts_count": 12, "graded_attempts_count": 4, "created_at": "..."}
```

`group` appears in `GET /api/me/exams`. An offline exam has `opens_at`, `closes_at`, `duration_minutes` and
`instructions` null; an online exam's `exam_date` is the day it opens (institute time zone). `is_open` is true while
an online exam's window is open. Whoever runs the group gets the counts; a student instead gets `my_mark` (offline,
once published) and `my_attempt` (online; the short attempt form below, or null) and sees `attachments` only once the
exam opened.

Mark: `{id, exam_id, student_id, score, is_absent, note, updated_at}`. An absent student has `score: null`; a present
one always has a score.

### `GET /api/groups/{group}/exams`
`exams.view` and member. Latest exam date first.

### `POST /api/groups/{group}/exams`
`exams.manage` and runs the group. JSON: `mode` (`offline` default, or `online`), `title` (≤200), `max_score` (> 0,
≤ 9999.99, two decimals), and for an offline exam `exam_date`, for an online exam `opens_at`, `closes_at` (after
`opens_at`), `duration_minutes` (1–600), `instructions` (nullable, ≤20000) and `shuffle_questions`,
`shuffle_options` (booleans, default false). Fields of the other mode are refused
(422). 201. An online exam notifies the group's active students (`exam_scheduled`).

### `GET /api/exams/{exam}`
`exams.view` and member.

### `PATCH /api/exams/{exam}`
`exams.manage` and runs the group. Any create field of the exam's own mode (the mode never changes; 422 for the other
mode's fields). 409 `max_score_below_marks`; for an online exam, `exam_has_attempts` when `opens_at` or
`duration_minutes` change after a student started, `exam_window_invalid` when it would close before it opens. With
questions, an online exam's maximum is the sum of their points and `max_score` is ignored.

### `DELETE /api/exams/{exam}`
`exams.manage` and runs the group. 204 only without marks or attempts (questions and files go with it); otherwise 409
`resource_in_use`.

### `POST /api/exams/{exam}/publish`
`exams.manage` and runs the group. Publishes the results (see above). 200 with the exam; publishing again changes
nothing. An online exam publishes only once it has closed (`closes_at` in the past): 409 `exam_still_open` before, so
a student who handed in early never sees the answers while classmates can still sit the exam.

### `POST /api/exams/{exam}/attachments`
`exams.manage` and runs the group. Multipart `attachments[]` (1–10 files, same types and size as homework): the exam
paper. 200 with the exam. Removing a file (`DELETE /api/attachments/{id}`) is refused once a student started.

### `GET /api/me/exams`
`exams.take` (students). Keyset list of the exams of every group where the student has an active or completed
enrollment, latest first, each with `group`, `my_mark` and `my_attempt`.

### `GET /api/exams/{exam}/marks`
`exams.view` and member. Roster with `mark` (an offline exam).

### `POST /api/exams/{exam}/marks`
`exams.manage` and runs the group. An offline exam only (409 `exam_is_online`). JSON:

```json
{"marks": [{"student_id": 14, "score": 17.5}, {"student_id": 15, "is_absent": true, "note": "Sick"}]}
```

`score` is a number or numeric string with up to two decimals, ≤ the exam maximum (422 otherwise); `is_absent`
defaults to false. All or nothing: 409 `student_not_enrolled`, `correction_required`, `mark_exceeds_maximum` (if the
maximum changed meanwhile). 200 with the full roster. Once results are published, students who received a mark are
notified (`exam_graded`).

### `PATCH /api/marks/{mark}`
`exams.manage` and runs the group. JSON: `score` (present, null when absent), `is_absent` (required), `reason`
(3–1000). 200 with the mark. 409 `correction_unchanged`, `mark_exceeds_maximum`.

### `GET /api/marks/{mark}/corrections`
The student the mark belongs to, or `exams.view` and runs the group. Same shape as attendance corrections, with scores
as `old_value` and `new_value` (null meaning absent).

## Online exams

Question kinds: `single` (2–10 options, exactly one correct), `multiple` (2–10 options, at least one correct; right
only when exactly the correct options are chosen) and `text` (a written answer the teacher grades). Choice questions
are scored when the attempt closes.

With `shuffle_questions` / `shuffle_options`, each student sees the questions / the options of every choice question
in an order of their own, drawn when they start and the same on every load; whoever runs the group always sees the
exam's order. Each student gets **one attempt**. Its `deadline_at` is the start plus the duration, but never after `closes_at`. An
attempt closes when the student hands it in or, at the latest, at its deadline: reading attempts closes expired ones,
and the scheduler runs `php artisan exams:finalize-expired` every minute. Closing scores the choice questions and
notifies the group's teacher (`exam_submitted`). An attempt with nothing left to read (only choice questions, or
unanswered written ones, and no uploaded sheets) is graded on the spot, without a grader.

Attempt, short form (lists, rosters, `my_attempt`):

```json
{"id": 40, "status": "submitted", "started_at": "...", "deadline_at": "...", "submitted_at": "...", "score": null, "graded_at": null}
```

`status`: `in_progress`, `submitted` (waiting for the teacher) or `graded`. For a student, `score` and `graded_at`
are null until the results are published.

Attempt, full form:

```json
{"id": 40, "status": "in_progress", "started_at": "...", "deadline_at": "...", "submitted_at": null, "score": null,
 "graded_at": null, "exam_id": 9, "student": {...}, "server_time": "...", "remaining_seconds": 1712,
 "auto_score": null, "feedback": null, "graded_by": null,
 "exam": {"id": 9, "title": "...", "instructions": "...", "max_score": "10.00", "duration_minutes": 60,
          "closes_at": "...", "results_published": false, "attachments": [{...}]},
 "questions": [{"id": 71, "position": 1, "kind": "single", "body": "2 + 3 =", "points": "2.00",
   "options": [{"id": 301, "body": "4", "is_correct": null}, {"id": 302, "body": "5", "is_correct": null}],
   "answer": {"option_ids": [302], "text": null, "points": null, "feedback": null, "is_correct": null}}],
 "attachments": [{...}]}
```

The student sees `is_correct`, per-question `points` and `feedback`, `auto_score`, `score` and `feedback` only once the
attempt is graded and the results are published; whoever runs the group always sees them. `remaining_seconds` is
computed by the server; count down from it rather than from the device clock.

### `GET /api/exams/{exam}/questions`
`exams.manage` and runs the group. The questions in order, with every option's `is_correct`:
`{"data": [{"id", "position", "kind", "body", "points", "options": [{"id", "body", "is_correct"}]}]}`.

### `PUT /api/exams/{exam}/questions`
`exams.manage` and runs the group. Replaces the whole set (an empty list removes it):

```json
{"questions": [{"kind": "single", "body": "2 + 3 =", "points": 2, "options": [{"body": "4"}, {"body": "5", "is_correct": true}]},
               {"kind": "text", "body": "Explain", "points": 5}]}
```

At most 200 questions; `body` ≤5000, option `body` ≤1000, `points` > 0. 422 on `questions.N.options` when the
options break the rules of the kind. 200 with the questions. The exam maximum becomes the sum of the points. 409
`exam_not_online`, `exam_has_attempts` (once a student started).

### `GET /api/exams/{exam}/attempts`
`exams.manage` and runs the group. Every student of the group with their attempt (short form) or null:
`{"data": [{"student": {...}, "attempt": {...} | null}]}`, ordered by name.

### `POST /api/exams/{exam}/attempt`
`exams.take`, an active enrollment (403 for a completed one, 404 outside the group). Starts the student's attempt
(201) or returns the running one (200), in the full form. 409 `exam_not_online`, `exam_not_open` (before `opens_at`
or after `closes_at`), `exam_not_ready` (no questions and no exam paper), `attempt_already_submitted`.

### `GET /api/exams/{exam}/attempt`
`exams.take` and member. The student's own attempt in the full form, or `{"data": null}` before they start.

### `GET /api/attempts/{attempt}`
The student who sits it, or `exams.manage` and runs the group (another student gets 404). Full form.

### `PUT /api/attempts/{attempt}/answers`
The student who sits it (whoever runs the group gets 403). JSON, 1–200 answers, each replacing the earlier answer to
its question:

```json
{"answers": [{"question_id": 71, "option_ids": [302]}, {"question_id": 73, "text": "..."}]}
```

422 on `answers.N.question_id` (not in the exam) or `answers.N.option_ids` (options of another question, or more
than one for a `single` question). 200 with the full form. 409 `attempt_closed` once handed in or past the deadline.

### `POST /api/attempts/{attempt}/files`
The student who sits it. Multipart `attachments[]`: answer sheets (photos or files of a written answer), at most 10
per attempt. 200 with the full form. 409 `attempt_closed`. A sheet is removed with `DELETE /api/attachments/{id}`
while the attempt runs.

### `POST /api/attempts/{attempt}/submit`
The student who sits it. Hands the attempt in now (see closing above). 200 with the full form. 409
`attempt_already_submitted`.

### `POST /api/attempts/{attempt}/grade`
`exams.manage` and runs the group. JSON:

```json
{"answers": [{"question_id": 73, "points": 4, "feedback": "Good"}], "feedback": "Well done"}
```

With questions, `answers` gives points per question (≤ the question's points, 422 otherwise; it may override an
automatic score) and every question must end up with points (409 `grading_incomplete`); the score is their sum.
Without questions (an exam paper), send `score` instead (≤ the exam maximum: 409 `mark_exceeds_maximum`). Grading
again replaces the grade. 200 with the full form. 409 `attempt_not_submitted`. Once results are published, the student
is notified (`exam_graded`).

### `GET /api/teacher/exams/pending`
`exams.manage`. Handed-in, ungraded attempts in the groups the caller runs (all groups for the administrator), oldest
first: the short form plus `student` and `exam` (`id`, `title`, `max_score`, `group {id, name}`). Keyset list.
Filter: `group_id`.

## Question bank

Each course has a question bank shared by the teachers who teach a group of that course; the administration uses every
bank. A bank question is **copied** into an exam's question set (the editor loads it into `PUT .../questions`), so
changing the bank never changes an exam. Question object:

```json
{"id": 5, "course": {"id": 2, "code": "PY-101", "name": "..."}, "kind": "single", "body": "2 + 2 =", "points": "2.00",
 "options": [{"body": "4", "is_correct": true}, {"body": "5", "is_correct": false}],
 "created_by": {"id": 12, "name": "منى سالم"}, "can_edit": true, "created_at": "..."}
```

### `GET /api/question-bank`
`exams.manage`. The questions of the banks the caller may use, newest first, keyset list. Filters: `course_id`,
`kind` (`single|multiple|text`), `search` (in the text).

### `POST /api/question-bank`
`exams.manage`. JSON: `course_id` (a course the caller teaches; 422 otherwise), `kind`, `body` (≤5000), `points`
(> 0) and `options` following the rules of the kind (as in `PUT /api/exams/{exam}/questions`; 422 on `options`). 201.

### `PUT /api/question-bank/{question}`
`exams.manage`, a bank the caller may use (404 otherwise), and the question's author or the administration (403
otherwise). The whole question, as on create. 200.

### `DELETE /api/question-bank/{question}`
Same access as the update. 204.
