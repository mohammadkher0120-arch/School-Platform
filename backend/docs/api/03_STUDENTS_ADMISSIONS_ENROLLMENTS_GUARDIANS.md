# 03 — Students, Admissions, Enrollments & Guardians

Prefix `/api`. Shared conventions: [`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **35** (students 7, admissions 10, enrollments incl. promotion/transfer/roster 9, guardians 9).
Student attendance summary and the transcript PDF are in file 05.

**Type reminders for this file.** Every `id` in responses is a **string**. In **request bodies** of this domain the
identifiers `student_id`, `class_section_id`, `to_class_section_id`, `user_id`, `academic_year_id`, `grade_level_id`,
`target_year_id`, `enrollment_id` are **decimal strings** (`"12"`), not numbers. Request families: students, guardians,
enrollment create, transfer are legacy-family (`L`: `415` without JSON, only documented fields, blank strings → `422`,
send `null` to clear); admissions, enrollment lifecycle, promotion are family S (`""` → `null`, unknown field or any
query string → `422` on `payload`).

**Family-specific 404/409/500 texts.** For routes under `academic/students*`, `academic/years/*/enrollments*` and
`academic/guardians*` a failure that has no message of its own is rendered with the family's text:

| Family | `404` | generic contention `409` | `5xx` |
|---|---|---|---|
| students | `The student profile was not found.` | `The student profile conflicts with another change.` | `The student profiles are temporarily unavailable.` |
| enrollments / transfers | `The enrollment resource was not found.` | `The enrollment conflicts with another change.` | `The student enrollments are temporarily unavailable.` |
| guardians | `The guardian resource was not found.` | `The guardian request conflicts with another change.` | `The guardian records are temporarily unavailable.` |

Admissions use the plain texts (`Not Found`, `The request conflicts with another change.`).

---

## Students

Student summary: `{ "id": "41", "student_number": "S-0041", "name_ar": "أحمد", "name_en": "Ahmad", "status": "active" }`.
Student detail adds `national_id`, `gender` (`male|female|null`), `birth_date`, `birth_place`, `nationality`, `admission_date`
(dates `YYYY-MM-DD` or `null`) and `archived` (boolean). `status`: `active`, `graduated`, `transferred_out`, `withdrawn`, `suspended`.
Students are never hard-deleted: `DELETE` archives (soft-deletes).

#### `GET /api/academic/students`
- **Summary:** Lists students by id.
- **Auth & Authorization:** `academic.students.view`.
- **Path & Query Parameters:** `after_id`; `q` (text 1–100, searches number, both names, national id, case-insensitive substring); `status` (enum above); `archived` (`only` = archived students only, `with` = archived included; default excludes them). Each at most once; unknown → `422 errors.after_id`.
- **Request Body:** none.
- **Success Response `200`:** summaries.
  ```json
  { "data": [ { "id": "41", "student_number": "S-0041", "name_ar": "أحمد", "name_en": "Ahmad", "status": "active" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/students`
- **Summary:** Creates a student profile (status `active`; no enrollment yet).
- **Auth & Authorization:** `academic.students.manage`.
- **Path & Query Parameters:** none (a query string → `422 payload`).
- **Request Body (family L):**
  - `student_number` (`string`, required, max 50, unique, trimmed). `name_ar` (`string`, required, max 255). `name_en` (`string|null`, max 255).
  - `national_id` (`string|null`, max 50, unique), `birth_place` (`string|null`, max 150), `nationality` (`string|null`, max 100).
  - `gender` (`male|female|null`). `birth_date`, `admission_date` (`YYYY-MM-DD|null`).
  - Must be a non-empty object; no other fields (`422 errors.payload "Supply an object containing only student profile fields."`). NUL byte → `422` on that field. A blank string for a nullable field → `422 "Supply a valid value or null."`.
  ```json
  { "student_number": "S-0041", "name_ar": "أحمد علي", "gender": "male", "birth_date": "2018-04-12" }
  ```
- **Success Response `201`:** `{ "data": <student detail> }`.
- **Domain-Specific Errors:** `409 "A student with that number already exists."`; `409 "A student with that identification already exists."`; `415`; `422`; `403`.

#### `GET /api/academic/students/{student}`
- **Summary:** One student (archived students included).
- **Auth & Authorization:** `academic.students.view`.
- **Path & Query Parameters:** `student` (id).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <student detail> }`.
- **Domain-Specific Errors:** `404 "The student profile was not found."`; `403`.

#### `PATCH /api/academic/students/{student}`
- **Summary:** Edits a profile or status. `student_number` cannot change.
- **Auth & Authorization:** `academic.students.manage`.
- **Path & Query Parameters:** `student`.
- **Request Body (family L, at least one field):** `name_ar`, `name_en`, `national_id`, `birth_place`, `nationality`, `gender`, `birth_date`, `admission_date` (as above) and `status` (`active|graduated|transferred_out|withdrawn|suspended`).
  ```json
  { "nationality": "Jordanian", "status": "active" }
  ```
- **Success Response `200`:** `{ "data": <student detail> }`.
- **Domain-Specific Errors:** `409 "Withdraw or suspend the student enrollment before changing the student status."` (moving to a non-`active` status while an `active`/`suspended` enrollment exists); `409 "A student with that identification already exists."`; `404`; `422`; `403`.

#### `DELETE /api/academic/students/{student}`
- **Summary:** Archives (soft-deletes) a student.
- **Auth & Authorization:** `academic.students.manage`.
- **Path & Query Parameters:** `student`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <student detail> }` with `archived: true` (not `204`).
- **Domain-Specific Errors:** `409 "The student is already archived."`; `409 "The student has an open enrollment. Withdraw it before archiving the student."`; `404`; `403`.

#### `POST /api/academic/students/{student}/restore`
- **Summary:** Restores an archived student.
- **Auth & Authorization:** `academic.students.manage`.
- **Path & Query Parameters:** `student`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <student detail> }` with `archived: false`.
- **Domain-Specific Errors:** `409 "The student is not archived."`; `404`; `403`.

#### `GET /api/academic/students/{student}/guardians`
- **Summary:** The guardians linked to a student (active and inactive links, soft-deleted guardians excluded).
- **Auth & Authorization:** `academic.guardians.view`.
- **Path & Query Parameters:** `student`; `after_id` (only parameter allowed).
- **Request Body:** none.
- **Success Response `200`:** link objects plus a nested `guardian`.
  ```json
  { "data": [ { "id": "5", "guardian_id": "8", "student_id": "41", "relationship_type": "father",
                "is_primary_contact": true, "is_emergency_contact": true, "has_custody": false, "can_pickup": false,
                "is_active": true,
                "guardian": { "name_ar": "علي", "name_en": "Ali", "primary_phone": "0790000001" } } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404 "The student profile was not found."`; `403`; `422`.

---

## Admissions

Application summary: `{ "id", "application_number", "academic_year_id", "grade_level_id", "student_name_ar", "student_name_en", "guardian_name_ar", "status" }`
(all ids strings). Detail adds `gender`, `birth_date`, `birth_place`, `nationality`, `student_national_id`, `guardian_name_en`,
`guardian_national_id`, `guardian_phone`, `guardian_email`, `relationship_type`, `decision_notes`, `decided_at` (ISO-8601 or `null`),
`student_id`, `enrollment_id` (strings or `null`, set after conversion).
Status machine: `submitted → under_review | rejected | withdrawn`; `under_review → accepted | rejected | withdrawn`; `accepted → withdrawn`; `accepted → enrolled` only by `convert`.
`relationship_type`: `father, mother, legal_guardian, brother, sister, uncle, aunt, grandfather, grandmother, other` (default `father`).

#### `GET /api/academic/admissions`
- **Summary:** Lists applications by id.
- **Auth & Authorization:** `academic.admissions.view`.
- **Path & Query Parameters:** `after_id`; `q` (text; application number, student names, guardian name, guardian phone); `status` (enum above); `academic_year_id`, `grade_level_id` (positive bigint). Each once.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <summary>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/admissions`
- **Summary:** Records a new application (status `submitted`).
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):**
  - `academic_year_id` (`decimal string`, required), `grade_level_id` (`decimal string`, required).
  - `student_name_ar` (`string`, required, max 255), `student_name_en` (`string|null`, max 255), `gender` (`male|female|null`), `birth_date` (`YYYY-MM-DD|null`), `birth_place` (`string|null`, max 150), `nationality` (`string|null`, max 100), `student_national_id` (`string|null`, max 50).
  - `guardian_name_ar` (`string`, required, max 255), `guardian_name_en`, `guardian_national_id` (max 50), `guardian_phone` (max 50), `guardian_email` (RFC email, max 255) — all `string|null`.
  - `relationship_type` (enum, optional).
  ```json
  { "academic_year_id": "3", "grade_level_id": "4", "student_name_ar": "سارة خالد", "gender": "female",
    "guardian_name_ar": "خالد محمد", "guardian_phone": "0790000002", "relationship_type": "father" }
  ```
- **Success Response `201`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The grade level is inactive."`; `404` (year or grade does not exist); `422`; `403`.

#### `GET /api/academic/admissions/{application}`
- **Summary:** One application.
- **Auth & Authorization:** `academic.admissions.view`.
- **Path & Query Parameters:** `application` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/admissions/{application}`
- **Summary:** Edits an application that has not been decided (`submitted` or `under_review`).
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** `application`.
- **Request Body (family S, at least one field):** any create field, all optional (`student_name_ar`/`guardian_name_ar` cannot be `null`).
  ```json
  { "guardian_phone": "0790000003" }
  ```
- **Success Response `200`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `409 "Only an application that has not been decided can be changed."`; `409 "The academic year is locked."` / `"The grade level is inactive."` (when year/grade change); `404`; `422`; `403`.

#### `POST /api/academic/admissions/{application}/status`
- **Summary:** Records a decision/transition.
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** `application`.
- **Request Body (family S):** `status` (`under_review|accepted|rejected|withdrawn`, required), `notes` (`string|null`, max 2000; stored as `decision_notes`).
  ```json
  { "status": "accepted", "notes": "Seat confirmed." }
  ```
- **Success Response `200`:** `{ "data": <detail> }` (`decided_at` set for every status but `under_review`).
- **Domain-Specific Errors:** `409 "An application that is <current> cannot become <next>."`; `404`; `422`; `403`.

#### `POST /api/academic/admissions/{application}/convert`
- **Summary:** Turns an **accepted** application into a student, a primary-contact guardian link and the first enrollment, atomically. A guardian with the same `guardian_national_id` is reused.
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** `application`.
- **Request Body (family S):** `student_number` (`string`, required, max 50), `class_section_id` (`decimal string`, required), `enrollment_date` (`YYYY-MM-DD`, required).
  ```json
  { "student_number": "S-0099", "class_section_id": "12", "enrollment_date": "2026-09-01" }
  ```
- **Success Response `200`:** `{ "data": <detail> }` with `status: "enrolled"`, `student_id`, `enrollment_id`.
- **Domain-Specific Errors:** `409 "Only an accepted application can be converted into a student."`; `409 "The academic year is locked."`; `409 "The class section belongs to a different grade than the application."`; `409 "The class section is inactive."`; `409 "The applicant is not eligible for this class section."`; `409 "The class section has reached capacity."`; `409 "A student with that number already exists."`; `422 errors.enrollment_date "The enrollment date must be within the academic year."`; `404`; `403`.

#### `GET /api/academic/admissions/{application}/documents`
- **Summary:** Lists uploaded documents of an application (unpaginated).
- **Auth & Authorization:** `academic.admissions.view`.
- **Path & Query Parameters:** `application`. **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": [ { "id": "3", "document_type": "birth_certificate", "original_name": "birth.pdf", "mime_type": "application/pdf", "size_bytes": 20480 } ] }
  ```
- **Domain-Specific Errors:** `404`; `403`.

#### `POST /api/academic/admissions/{application}/documents`
- **Summary:** Uploads a supporting document.
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** `application`.
- **Request Body (`multipart/form-data`):** `document_type` (`birth_certificate|national_id|previous_report|photo|medical|other`, required), `file` (`file`, required, `pdf|jpg|jpeg|png`, max 5120 KB).
- **Success Response `201`:** `{ "data": { "id": "3", "document_type": "…", "original_name": "…", "mime_type": "…", "size_bytes": 20480 } }`
- **Domain-Specific Errors:** `409 "Documents cannot be added to a closed application."` (rejected/withdrawn); `409 "The application already has the maximum number of documents."` (20); `404`; `422 errors.file`; `403`.

#### `GET /api/academic/admissions/{application}/documents/{document}`
- **Summary:** Downloads a document.
- **Auth & Authorization:** `academic.admissions.view`.
- **Path & Query Parameters:** `application`, `document` (ids). **Request Body:** none.
- **Success Response `200`:** the file bytes. Headers: `Content-Type: <stored mime>`, `Content-Disposition: attachment; filename="<original_name>"`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store, private`.
- **Domain-Specific Errors:** `404` (unknown id or file missing from storage); `403`.

#### `DELETE /api/academic/admissions/{application}/documents/{document}`
- **Summary:** Deletes a document.
- **Auth & Authorization:** `academic.admissions.manage`.
- **Path & Query Parameters:** `application`, `document`. **Request Body:** none.
- **Success Response `200`:** `{ "message": "The document was deleted." }`
- **Domain-Specific Errors:** `409 "Documents of an enrolled application cannot be removed."`; `404`; `403`.

---

## Enrollments

Enrollment object (all ids strings): `{ "id": "77", "student_id": "41", "academic_year_id": "3", "grade_level_id": "4", "class_section_id": "12", "enrollment_date": "2026-09-01", "end_date": null, "enrollment_type": "regular", "status": "active" }`.
Lifecycle responses add `"notes": "…"|null`.
`status`: `active, transferred, withdrawn, promoted, retained, graduated, suspended`.
`enrollment_type`: `regular, new_admission, transfer_internal, transfer_external, re_enrollment, repeater` (creation accepts all but `transfer_internal`).
A student has at most one enrollment per academic year.

#### `GET /api/academic/years/{year}/enrollments`
- **Summary:** Enrollments of a year by id.
- **Auth & Authorization:** `academic.enrollments.view`.
- **Path & Query Parameters:** `year` (id); `after_id`; `status`, `enrollment_type` (enums); `class_section_id`, `grade_level_id`, `student_id` (positive bigint). Each once; unknown → `422`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <enrollment>, … ], "meta": { "next_after_id": "78" | null } }`.
- **Domain-Specific Errors:** `404 "The enrollment resource was not found."` (bad year); `403`; `422`.

#### `POST /api/academic/years/{year}/enrollments`
- **Summary:** Enrolls an active student in a section of the year.
- **Auth & Authorization:** `academic.enrollments.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body (family L, exactly four keys, each once):** `student_id` (`decimal string`), `class_section_id` (`decimal string`), `enrollment_date` (`YYYY-MM-DD`, inside the year), `enrollment_type` (`regular|new_admission|transfer_external|re_enrollment|repeater`).
  ```json
  { "student_id": "41", "class_section_id": "12", "enrollment_date": "2026-09-01", "enrollment_type": "regular" }
  ```
- **Success Response `201`:** `{ "data": <enrollment> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The student already has an enrollment in this academic year."`; `409 "The student is not eligible for enrollment."` (student not `active`); `409 "The student is not eligible for this class section."` (section gender); `409 "The class section has reached capacity."`; `409 "The educational stage is inactive."` / `"The grade level is inactive."` / `"The class section is inactive."`; `409 "The academic structure changed. Retry the enrollment."`; `409 "The enrollment conflicts with another change."` (retry); `422 errors.enrollment_date "The enrollment date must be within the academic year."`; `422 errors.payload "Supply each enrollment field exactly once."`; `404`; `415`; `403`.

#### `GET /api/academic/years/{year}/enrollments/{enrollment}`
- **Summary:** One enrollment.
- **Auth & Authorization:** `academic.enrollments.view`.
- **Path & Query Parameters:** `year`, `enrollment`. Any query string → `422 errors.query`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <enrollment> }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/enrollments/{enrollment}/withdraw`
- **Summary:** Withdraws an `active` or `suspended` enrollment; the student becomes `withdrawn`.
- **Auth & Authorization:** `academic.enrollments.manage`.
- **Path & Query Parameters:** `year`, `enrollment`.
- **Request Body (family S):** `end_date` (`YYYY-MM-DD`, required), `notes` (`string|null`, max 1000).
  ```json
  { "end_date": "2026-11-20", "notes": "Moved abroad." }
  ```
- **Success Response `200`:** `{ "data": <enrollment with notes> }` (`status: "withdrawn"`).
- **Domain-Specific Errors:** `409 "The enrollment has attendance or marks after the withdrawal date."`; `409 "An enrollment with status <s> cannot be changed with this action."`; `409 "The academic year is locked."`; `422 errors.end_date "The end date must fall between the enrollment date and the end of the academic year."`; `404`; `403`.

#### `POST /api/academic/years/{year}/enrollments/{enrollment}/suspend`
- **Summary:** Suspends an `active` enrollment (student → `suspended`).
- **Auth & Authorization:** `academic.enrollments.manage`.
- **Path & Query Parameters:** `year`, `enrollment`.
- **Request Body (family S):** `notes` (`string|null`, max 1000). Send `{}` or `{"notes": null}` — an empty object is accepted here.
- **Success Response `200`:** `{ "data": <enrollment with notes> }`.
- **Domain-Specific Errors:** `409 "An enrollment with status <s> cannot be changed with this action."`; `409 "The academic year is locked."`; `404`; `403`.

#### `POST /api/academic/years/{year}/enrollments/{enrollment}/reinstate`
- **Summary:** Reinstates a `suspended` or `withdrawn` enrollment (student → `active`, `end_date` cleared).
- **Auth & Authorization:** `academic.enrollments.manage`.
- **Path & Query Parameters:** `year`, `enrollment`.
- **Request Body (family S):** `notes` (`string|null`, max 1000); `{}` accepted.
- **Success Response `200`:** `{ "data": <enrollment with notes> }`.
- **Domain-Specific Errors:** `409 "The student status does not allow the enrollment to be reinstated."`; `409 "The class section is inactive."`; `409 "The class section has reached capacity."`; `409 "An enrollment with status <s> cannot be changed with this action."`; `409 "The academic year is locked."`; `404`; `403`.

#### `POST /api/academic/years/{year}/enrollments/{enrollment}/transfer`
- **Summary:** Moves an active enrollment to another section of the same year and grade: the source becomes `transferred`, a new `transfer_internal` enrollment is created, an audit row is written.
- **Auth & Authorization:** `academic.enrollments.manage`.
- **Path & Query Parameters:** `year`, `enrollment`.
- **Request Body (family L):** `to_class_section_id` (`decimal string`, required), `transfer_date` (`YYYY-MM-DD`, required, within the year and not before the source enrollment date).
  ```json
  { "to_class_section_id": "13", "transfer_date": "2026-10-05" }
  ```
- **Success Response `201`:**
  ```json
  { "data": { "id": "9", "student_id": "41", "academic_year_id": "3", "from_enrollment_id": "77", "to_enrollment_id": "90",
              "from_class_section_id": "12", "to_class_section_id": "13", "transfer_date": "2026-10-05" } }
  ```
- **Domain-Specific Errors:** `409 "Choose a different class section."`; `409 "Only active enrollments can be transferred."`; `409 "The student is not eligible for transfer."`; `409 "The destination section must belong to the same academic year and grade level."`; `409 "The destination class section is inactive."`; `409 "The student is not eligible for the destination class section."`; `409 "The destination class section has reached capacity."`; `409 "The transfer conflicts with an existing enrollment or transfer."`; `409 "The transfer conflicts with existing attendance."` (attendance after the date); `409 "The transfer conflicts with existing assessment marks."`; `409 "The academic year is locked."`; `409 "The academic structure changed. Retry the transfer."`; `422 errors.transfer_date`; `404`; `403`.

#### `POST /api/academic/years/{year}/enrollments/promotions`
- **Summary:** Year-end promotion: closes enrollments of the source year and opens enrollments in the target year, all-or-nothing (up to 500 decisions).
- **Auth & Authorization:** `academic.enrollments.promote`.
- **Path & Query Parameters:** `year` (the **source** year).
- **Request Body (family S):**
  - `target_year_id` (`decimal string`, required).
  - `decisions` (`array`, required, 1–500). Each: `enrollment_id` (`decimal string`, required, distinct), `outcome` (`promoted|retained|graduated`, required), `class_section_id` (`decimal string|null`; required for `promoted`/`retained`, a section of the **target** year; omit for `graduated`).
  ```json
  { "target_year_id": "4", "decisions": [
      { "enrollment_id": "77", "outcome": "promoted", "class_section_id": "21" },
      { "enrollment_id": "78", "outcome": "retained", "class_section_id": "13" },
      { "enrollment_id": "79", "outcome": "graduated" } ] }
  ```
- **Success Response `201`:**
  ```json
  { "data": { "promoted": 1, "retained": 1, "graduated": 1, "created_enrollment_ids": ["201", "202"] } }
  ```
- **Domain-Specific Errors:** `422 errors.target_year_id "Choose a different academic year as the target."`; `422 errors."decisions.N.enrollment_id" "The enrollment does not exist in the source academic year."`; `422 errors."decisions.N.class_section_id" "The class section does not exist in the target academic year."`; `409 "The target academic year is locked."`; `409 "The target academic year must start after the source academic year."`; `409 "Enrollment <id> is not active and cannot be promoted."`; `409 "Enrollment <id> belongs to a student who is not active."`; `409 "Enrollment <id>: the student already has an enrollment in the target academic year."`; `409 "Enrollment <id>: the target class section or grade is inactive."`; `409 "Enrollment <id>: a promoted student must move to a different grade."` / `"…a retained student must stay in the same grade."`; `409 "Enrollment <id>: the student is not eligible for the target class section."`; `409 "Enrollment <id>: the target class section has reached capacity."`; `404`; `403`.

#### `GET /api/academic/years/{year}/sections/{section}/roster`
- **Summary:** Students of a section in the year with their enrollment status (one status at a time).
- **Auth & Authorization:** `academic.enrollments.view`.
- **Path & Query Parameters:** `year`, `section`; `after_id`; `status` (`active` default, `suspended|withdrawn|transferred|promoted|retained|graduated`).
- **Request Body:** none.
- **Success Response `200`:** ordered by enrollment id.
  ```json
  { "data": [ { "enrollment_id": "77", "student_id": "41", "student_number": "S-0041", "name_ar": "أحمد", "name_en": "Ahmad",
                "gender": "male", "status": "active", "enrollment_date": "2026-09-01", "end_date": null } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404` (the section is not in that year); `403`; `422`.

---

## Guardians

Guardian summary: `{ "id": "8", "name_ar": "علي", "name_en": "Ali", "is_active": true }`. Detail adds `primary_phone`, `secondary_phone`,
`email`, `occupation`, `address`, `national_id`, `user_id` (string or `null`). Link object:
`{ "id", "guardian_id", "student_id", "relationship_type", "is_primary_contact", "is_emergency_contact", "has_custody", "can_pickup", "is_active" }`
(ids strings, flags booleans). A student has at most one **active primary** contact.

#### `GET /api/academic/guardians`
- **Summary:** Lists guardians by id.
- **Auth & Authorization:** `academic.guardians.view`.
- **Path & Query Parameters:** `after_id`; `q` (text; names, national id, phone, email); `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <summary>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/guardians`
- **Summary:** Creates a guardian profile (no account, no students yet).
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family L, non-empty, each field once):** `name_ar` (`string`, required, max 255), `name_en`, `national_id` (max 50, unique), `primary_phone`, `secondary_phone` (max 50), `email` (RFC, max 255), `occupation` (max 150), `address` (text) — all optional `string|null`. Any blank string → `422`.
  ```json
  { "name_ar": "علي محمد", "primary_phone": "0790000001", "email": "ali@example.test" }
  ```
- **Success Response `201`:** `{ "data": <summary> }` (summary only).
- **Domain-Specific Errors:** `409 "A guardian with that identification already exists."`; `422`; `415`; `403`.

#### `GET /api/academic/guardians/{guardian}`
- **Summary:** One guardian (detail).
- **Auth & Authorization:** `academic.guardians.view`.
- **Path & Query Parameters:** `guardian`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `404 "The guardian resource was not found."`; `403`.

#### `PATCH /api/academic/guardians/{guardian}`
- **Summary:** Edits a guardian or deactivates them.
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** `guardian`.
- **Request Body (family L):** any create field plus `is_active` (`boolean`, strict).
  ```json
  { "primary_phone": "0790000009" }
  ```
- **Success Response `200`:** `{ "data": <summary> }`.
- **Domain-Specific Errors:** `409 "A guardian with that identification already exists."`; `409 "The guardian request conflicts with another change."`; `404`; `422`; `403`.

#### `GET /api/academic/guardians/{guardian}/students`
- **Summary:** The student links of a guardian.
- **Auth & Authorization:** `academic.guardians.view`.
- **Path & Query Parameters:** `guardian`; `after_id` (only parameter).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <link>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/guardians/{guardian}/students`
- **Summary:** Links a student to the guardian.
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** `guardian`.
- **Request Body (family L):** `student_id` (`decimal string`, required), `relationship_type` (enum, required), `is_primary_contact`, `is_emergency_contact`, `has_custody`, `can_pickup` (`boolean`, strict, optional, default `false`).
  ```json
  { "student_id": "41", "relationship_type": "mother", "is_primary_contact": true }
  ```
- **Success Response `201`:** `{ "data": <link> }`.
- **Domain-Specific Errors:** `409 "The guardian and student must both be active."`; `409 "This guardian and student already have a relationship record."`; `409 "The student already has an active primary contact."`; `404`; `422`; `403`.

#### `PATCH /api/academic/guardians/{guardian}/students/{student}`
- **Summary:** Edits the link between a guardian and a student.
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** `guardian`, `student` (ids).
- **Request Body (family L, non-empty):** `relationship_type`, `is_primary_contact`, `is_emergency_contact`, `has_custody`, `can_pickup`, `is_active` (all optional).
  ```json
  { "can_pickup": true, "is_active": true }
  ```
- **Success Response `200`:** `{ "data": <link> }`.
- **Domain-Specific Errors:** `409 "The student already has an active primary contact."`; `404`; `422`; `403`.

#### `PUT /api/academic/guardians/{guardian}/user`
- **Summary:** Links a portal account (user) to the guardian. The guardian then receives in-app notifications and announcements through that user.
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** `guardian`.
- **Request Body (family L):** `user_id` (`decimal string`, required).
  ```json
  { "user_id": "55" }
  ```
- **Success Response `200`:** `{ "data": <detail> }` with `user_id` set.
- **Domain-Specific Errors:** `409 "The user account is disabled."`; `409 "That user account is already linked to a guardian."`; `404` (guardian or user); `422`; `403`.

#### `DELETE /api/academic/guardians/{guardian}/user`
- **Summary:** Unlinks the portal account.
- **Auth & Authorization:** `academic.guardians.manage`.
- **Path & Query Parameters:** `guardian`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <detail> }` with `user_id: null`.
- **Domain-Specific Errors:** `404`; `403`.
