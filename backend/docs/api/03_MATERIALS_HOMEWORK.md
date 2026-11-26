# 03 — Lecture materials and homework

18 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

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

Assignment object:

```json
{"id": 17, "group_id": 3, "title": "تمارين الوحدة الأولى", "description": "...", "download_path": null,
 "due_at": "2026-12-01T20:59:00+00:00", "max_score": "10.00", "allow_late": false, "is_open": true,
 "submissions_count": 4, "created_at": "..."}
```

For a student, list and detail responses also carry `my_submission` (their submission or null) and `my_state`:
`pending` (open, not handed in), `submitted`, `graded`, or `missed` (closed without a submission).
`is_open` is false once `due_at` has passed, unless `allow_late`.

Submission object:

```json
{"id": 31, "assignment_id": 17, "student_id": 14, "student": {"id": 14, "student_number": "ST-2026-001", "full_name": "أحمد علي"},
 "body": "My answers", "download_path": "/api/submissions/31/download", "submitted_at": "...", "is_late": false,
 "score": "8.50", "feedback": "Good work", "graded_at": "...", "graded_by": {"id": 12, "name": "منى سالم"}}
```

### `GET /api/groups/{group}/homework`
`homework.view` and member. Latest due first. Teachers and the administrator get `submissions_count`; students get
`my_submission` and `my_state`.

### `POST /api/groups/{group}/homework`
`homework.manage` and runs the group. JSON, or multipart with an attachment: `title` (≤200), `description` (≤20000),
`due_at` (ISO date-time with offset), `max_score` (nullable, > 0, ≤ 9999.99), `allow_late` (boolean, default false),
`attachment` (nullable file ≤15 MB: pdf, docx, pptx, xlsx, zip, jpg, png, txt). 201. Notifies the group's active
students (`homework_assigned`).

### `GET /api/homework/{assignment}`
`homework.view` and member.

### `PATCH /api/homework/{assignment}`
`homework.manage` and runs the group. JSON: `title`, `description`, `due_at`, `max_score`, `allow_late`.
409 `max_score_below_grades` when the new maximum is below a score already given.

### `DELETE /api/homework/{assignment}`
`homework.manage` and runs the group. 204 only before anyone submitted; otherwise 409 `resource_in_use`.

### `GET /api/homework/{assignment}/attachment`
`homework.view` and member. Streams the teacher's attachment. 409 `attachment_missing`.

### `GET /api/homework/{assignment}/submissions`
`homework.manage` and runs the group. The roster: every student with an active or completed enrollment (plus anyone
who submitted and left since), each with their submission or null:
`{"data": [{"student": {...}, "submission": {...} | null}]}`, ordered by name.

### `GET /api/homework/{assignment}/submission`
A student (`homework.submit`) who may open the group. Their own submission, or `{"data": null}`.

### `PUT /api/homework/{assignment}/submission`
A student with an **active** enrollment (403 for a completed one, 404 outside the group). JSON `{"body": "..."}`, or
`POST` multipart with `_method=PUT`, `body` and/or `attachment` (same file rules as above). At least one of them.
Creates (201) or replaces (200) the submission: the text is replaced; a new file replaces the old one, without one the
old file is kept. `is_late` records whether it came after `due_at`.
409 `submission_closed` (past due and late submissions not allowed), `submission_graded` (locked once graded).

### `GET /api/submissions/{submission}/download`
The student who submitted it, or `homework.manage` and runs the group (another student gets 404). 409
`attachment_missing`.

### `POST /api/submissions/{submission}/grade`
`homework.manage` and runs the group. JSON: `score` (present; required and ≤ `max_score` when the assignment has
one, otherwise may be null), `feedback` (nullable, ≤5000). 200 with the submission. Grading again replaces the grade.
Notifies the student (`homework_graded`).

### `GET /api/me/homework`
`homework.submit`. Keyset list of the homework in every group where the student has an active or completed
enrollment, soonest due first, each with `group`, `my_submission` and `my_state`. Filter:
`state=pending|submitted|graded|missed`.

### `GET /api/teacher/homework/pending`
`homework.manage`. The grading queue: ungraded submissions in the groups the caller runs (all groups for the
administrator), oldest first, each with `student` and `assignment` (`id`, `title`, `due_at`, `max_score`,
`group {id, name}`). Keyset list. Filter: `group_id`.
