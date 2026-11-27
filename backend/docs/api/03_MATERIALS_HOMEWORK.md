# 03 — Lecture materials and homework

20 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

Files are stored on a private disk that is never served directly. They leave only through the download endpoints
below, after the same authorization as the record they belong to. Downloads answer with the file and
`Content-Disposition: attachment`; the frontend fetches them with the session cookie.

## Lecture materials

Material object:

```json
{"id": 5, "group_id": 3, "title": "Lecture 1", "description": null, "type": "pdf", "external_url": null,
 "download_path": "/api/materials/5/download", "mime_type": "application/pdf", "file_size": 204800,
 "sort_order": 1, "published_at": "2026-11-27T09:00:00+00:00", "is_published": true, "created_at": "..."}
```

`type`: `pdf`, `video`, `file` (stored file) or `link` (`external_url`, no file).

### `GET /api/groups/{group}/materials`
`materials.view` and member. Ordered by `sort_order`, then id. Students see only published ones
(`published_at` in the past); the group's teacher and the administrator also see scheduled ones.

### `POST /api/groups/{group}/materials`
`materials.manage` and runs the group. Multipart (or JSON for a link):

| Field | Rules |
|---|---|
| `title` | required, ≤200 |
| `description` | nullable, ≤5000 |
| `type` | `pdf`, `video`, `file`, `link` |
| `file` | required unless `link`; ≤50 MB; pdf, mp4, webm, pptx, docx, xlsx, zip, jpg, png; `pdf` must be a .pdf and `video` an .mp4/.webm |
| `external_url` | required for `link`, http(s), ≤2000 |
| `sort_order` | nullable integer 0–100000 |
| `published_at` | nullable ISO date-time; in the future = scheduled |

201. Publishing now notifies the group's active students (`material_published`).

### `PATCH /api/materials/{material}`
`materials.manage` and runs the group. JSON: `title`, `description`, `sort_order`, `published_at`, and
`external_url` for links only (409 `material_not_a_link` otherwise). A file is replaced by uploading a new material.

### `DELETE /api/materials/{material}`
`materials.manage` and runs the group. 204; the file is removed.

### `GET /api/materials/{material}/download`
`materials.view` and member; students only for published materials (404 before). Streams the file.
409 `material_not_a_file` for a link.

## Homework

Homework and submissions carry **files**: up to 10 per homework and per submission, each ≤15 MB, of type pdf, doc,
docx, ppt, pptx, xls, xlsx, zip, jpg, jpeg, png, webp, txt, mp3 or m4a. Attachment object:

```json
{"id": 51, "name": "ورقة العمل.pdf", "mime_type": "application/pdf", "size": 48213,
 "download_path": "/api/attachments/51/download", "created_at": "..."}
```

Results are **published** per homework: a grade stays hidden from the student (score, feedback and grading time read
`null`, `my_state` stays `submitted`, `is_locked` already tells it can no longer change) until the teacher publishes
the results; publishing notifies every graded
student. Grades given after publishing are visible and notified at once.

Assignment object:

```json
{"id": 17, "group_id": 3, "title": "تمارين الوحدة الأولى", "description": "...", "attachments": [{...}],
 "due_at": "2026-12-01T20:59:00+00:00", "max_score": "10.00", "allow_late": false, "is_open": true,
 "results_published": false, "results_published_at": null, "submissions_count": 4, "graded_count": 2, "created_at": "..."}
```

For a student, list and detail responses also carry `my_submission` (their submission or null) and `my_state`:
`pending` (open, not handed in), `submitted`, `graded` (graded and published), or `missed` (closed without a
submission). `is_open` is false once `due_at` has passed, unless `allow_late`. Teachers and the administrator get
`submissions_count` and `graded_count`.

Submission object:

```json
{"id": 31, "assignment_id": 17, "student_id": 14, "student": {"id": 14, "student_number": "ST-2026-001", "full_name": "أحمد علي"},
 "body": "My answers", "attachments": [{...}], "submitted_at": "...", "is_late": false, "is_locked": true,
 "score": "8.50", "feedback": "Good work", "graded_at": "...", "graded_by": {"id": 12, "name": "منى سالم"}}
```

### `GET /api/groups/{group}/homework`
`homework.view` and member. Latest due first, each with its `attachments`.

### `POST /api/groups/{group}/homework`
`homework.manage` and runs the group. JSON, or multipart with files under `attachments[]`: `title` (≤200),
`description` (≤20000), `due_at` (ISO date-time with offset), `max_score` (nullable, > 0, ≤ 9999.99), `allow_late`
(boolean, default false). 201. Notifies the group's active students (`homework_assigned`).

### `GET /api/homework/{assignment}`
`homework.view` and member.

### `PATCH /api/homework/{assignment}`
`homework.manage` and runs the group. JSON: `title`, `description`, `due_at`, `max_score`, `allow_late`.
409 `max_score_below_grades` when the new maximum is below a score already given.

### `DELETE /api/homework/{assignment}`
`homework.manage` and runs the group. 204 only before anyone submitted (its files are removed too); otherwise 409
`resource_in_use`.

### `POST /api/homework/{assignment}/attachments`
`homework.manage` and runs the group. Multipart `attachments[]` (1–10 files). 200 with the assignment. 422 on
`attachments` when the homework would carry more than 10 files.

### `POST /api/homework/{assignment}/publish`
`homework.manage` and runs the group. Makes the grades visible to the students and notifies every graded student
(`homework_graded`). 200 with the assignment; publishing again changes nothing.

### `GET /api/homework/{assignment}/submissions`
`homework.manage` and runs the group. The roster: every student with an active or completed enrollment (plus anyone
who submitted and left since), each with their submission (and its files) or null:
`{"data": [{"student": {...}, "submission": {...} | null}]}`, ordered by name.

### `GET /api/homework/{assignment}/submission`
A student (`homework.submit`) who may open the group. Their own submission, or `{"data": null}`.

### `PUT /api/homework/{assignment}/submission`
A student with an **active** enrollment (403 for a completed one, 404 outside the group). JSON
`{"body": "...", "remove_attachment_ids": [61]}`, or `POST` multipart with `_method=PUT`, `body`, `attachments[]`
(new files) and `remove_attachment_ids[]`. Creates (201) or revises (200) the submission: the text is replaced, the
listed files are removed and the new ones added. The result must keep some text or at least one file (422 on `body`),
and at most 10 files (422 on `attachments`). `is_late` records whether it came after `due_at`. The first hand-in
notifies the group's teacher (`homework_submitted`).
409 `submission_closed` (past due and late submissions not allowed), `submission_graded` (locked once graded).

### `POST /api/submissions/{submission}/grade`
`homework.manage` and runs the group. JSON: `score` (present; required and ≤ `max_score` when the assignment has
one, otherwise may be null), `feedback` (nullable, ≤5000). 200 with the submission. Grading again replaces the grade.
The student is notified (`homework_graded`) when the results are already published.

### `GET /api/me/homework`
`homework.submit`. Keyset list of the homework in every group where the student has an active or completed
enrollment, soonest due first, each with `group`, `attachments`, `my_submission` and `my_state`. Filter:
`state=pending|submitted|graded|missed` (`graded` means graded and published).

### `GET /api/teacher/homework/pending`
`homework.manage`. The grading queue: ungraded submissions in the groups the caller runs (all groups for the
administrator), oldest first, each with `student`, `attachments` and `assignment` (`id`, `title`, `due_at`,
`max_score`, `results_published`, `group {id, name}`). Keyset list. Filter: `group_id`.

## Files

One pair of endpoints serves the files of homework, submissions, exam papers and exam attempts (see 04).

### `GET /api/attachments/{attachment}/download`
Streams the file under its original name. Who may read it follows its owner: a homework file, any member of the
group; a submission's or an attempt's file, that student or whoever runs the group (another student gets 404); an
exam paper, whoever runs the group, and the group's students once the exam opened (403 before).

### `DELETE /api/attachments/{attachment}`
204. A homework file or an exam paper: whoever runs the group (an exam paper only until the first student starts:
409 `exam_has_attempts`). A submission's file: only that student, while the submission can still change (409
`submission_closed`, `submission_graded`; 422 when it would leave the submission empty). An attempt's file: only that
student, while the attempt runs (409 `attempt_closed`). Whoever runs the group gets 403 on a student's file.
