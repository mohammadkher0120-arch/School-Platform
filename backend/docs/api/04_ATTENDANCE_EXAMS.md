# 04 — Sessions, attendance, exams and marks

15 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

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

Exam object: `{id, group_id, title, exam_date, max_score, marks_count, created_at}`; for a student caller in lists,
`my_mark` replaces the count. Mark: `{id, exam_id, student_id, score, is_absent, note, updated_at}`. An absent student
has `score: null`; a present one always has a score.

### `GET /api/groups/{group}/exams`
`exams.view` and member. Latest exam date first.

### `POST /api/groups/{group}/exams`
`exams.manage` and runs the group. JSON: `title` (≤200), `exam_date`, `max_score` (> 0, ≤ 9999.99, two decimals).
201.

### `GET /api/exams/{exam}`
`exams.view` and member. Includes `marks_count`.

### `PATCH /api/exams/{exam}`
`exams.manage` and runs the group. Any create field. 409 `max_score_below_marks`.

### `DELETE /api/exams/{exam}`
`exams.manage` and runs the group. 204 only without marks; otherwise 409 `resource_in_use`.

### `GET /api/exams/{exam}/marks`
`exams.view` and member. Roster with `mark`.

### `POST /api/exams/{exam}/marks`
`exams.manage` and runs the group. JSON:

```json
{"marks": [{"student_id": 14, "score": 17.5}, {"student_id": 15, "is_absent": true, "note": "Sick"}]}
```

`score` is a number or numeric string with up to two decimals, ≤ the exam maximum (422 otherwise); `is_absent`
defaults to false. All or nothing: 409 `student_not_enrolled`, `correction_required`, `mark_exceeds_maximum` (if the
maximum changed meanwhile). 200 with the full roster. Students who received a mark are notified (`exam_graded`).

### `PATCH /api/marks/{mark}`
`exams.manage` and runs the group. JSON: `score` (present, null when absent), `is_absent` (required), `reason`
(3–1000). 200 with the mark. 409 `correction_unchanged`, `mark_exceeds_maximum`.

### `GET /api/marks/{mark}/corrections`
The student the mark belongs to, or `exams.view` and runs the group. Same shape as attendance corrections, with scores
as `old_value` and `new_value` (null meaning absent).
