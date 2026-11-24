# 04 — Teachers, Staff, Subjects, Curriculum, Teacher Assignments & Timetables

Prefix `/api`. Shared conventions: [`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **44** (teachers 7, staff members 6, departments 4, staff positions 4, subjects 4, curriculum 4,
teacher assignments 4, periods 4, section lessons 4, school timetable 1, teacher timetable 1, timetable copy 1).

**Type reminders for this file.** Teachers, staff, departments, positions, subjects and the two overview timetables return
**string ids**. Curriculum, teacher assignments, periods and section lessons return **integer ids** (and their
`academic_year_id`, `teacher_id`, `subject_id`, … are integers too). In request bodies, curriculum / assignment / timetable
foreign keys are **JSON integers** (`"subject_id": 7`, strict — a numeric string is rejected), while `user_id` on the link
endpoints is a decimal string. Teachers and subjects are legacy-family writes (`L`: `415` without JSON, only documented
fields, blank strings rejected, send `null`); curriculum, assignments and timetables are `L` too; departments, positions,
staff members are family S (`""` → `null`, unknown/empty/query-string → `422 payload`).

Family texts: under `academic/teachers*` a missing/contended resource reads `The teacher profile was not found.` /
`The teacher profile conflicts with another change.` / `The teacher profiles are temporarily unavailable.`; under
`academic/subjects*`: `The subject was not found.` / `The subject conflicts with another change.` /
`The subjects are temporarily unavailable.`; curriculum: `The curriculum resource was not found.` /
`The curriculum assignment conflicts with another change.` / `The curriculum subjects are temporarily unavailable.`;
assignments: `The teacher class assignment resource was not found.` / `The teacher class assignment conflicts with another change.` /
`The teacher class assignments are temporarily unavailable.`; timetable (periods and lessons): `The timetable resource was not found.` /
`The timetable conflicts with another change.` / `The timetable is temporarily unavailable.`

---

## Teachers

Teacher summary: `{ "id": "5", "employee_number": "T-005", "name_ar": "منى", "name_en": "Mona", "is_active": true }`.
Detail adds `national_id`, `user_id` (string|null), `specialization`, `qualification`, `hire_date`, `gender`, `birth_date`.
A teacher with a linked, active user account gets `_own` permission scoping (see file 00).

#### `GET /api/academic/teachers`
- **Summary:** Lists teachers by id.
- **Auth & Authorization:** `academic.teachers.view`.
- **Path & Query Parameters:** `after_id`; `q` (text; employee number, names, national id); `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <summary>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/teachers`
- **Summary:** Creates a teacher profile.
- **Auth & Authorization:** `academic.teachers.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family L; each key once, only these):** `employee_number` (`string`, required, max 50, unique), `name_ar` (`string`, required, max 255), `name_en` (`string|null`), `national_id` (`string|null`, max 50, unique), `specialization`, `qualification` (`string|null`, max 150), `hire_date`, `birth_date` (`YYYY-MM-DD|null`), `gender` (`male|female|null`).
  ```json
  { "employee_number": "T-005", "name_ar": "منى سالم", "specialization": "Mathematics", "gender": "female" }
  ```
- **Success Response `201`:** `{ "data": <summary> }`.
- **Domain-Specific Errors:** `409 "A teacher with one of those identifiers already exists."`; `422`; `415`; `403`.

#### `GET /api/academic/teachers/{teacher}`
- **Summary:** One teacher (detail).
- **Auth & Authorization:** `academic.teachers.view`.
- **Path & Query Parameters:** `teacher` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `404 "The teacher profile was not found."`; `403`.

#### `PATCH /api/academic/teachers/{teacher}`
- **Summary:** Edits a teacher (`employee_number` is immutable).
- **Auth & Authorization:** `academic.teachers.manage`.
- **Path & Query Parameters:** `teacher`.
- **Request Body (family L, non-empty):** `national_id`, `name_ar`, `name_en`, `specialization`, `qualification`, `hire_date`, `gender`, `birth_date`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <summary> }`.
- **Domain-Specific Errors:** `409 "The teacher has active class assignments. End them before deactivating the teacher."`; `409 "A teacher with one of those identifiers already exists."`; `404`; `422`; `403`.

#### `GET /api/academic/teachers/{teacher}/assignments`
- **Summary:** Class assignments of one teacher across sections.
- **Auth & Authorization:** `academic.teacher_assignments.view`.
- **Path & Query Parameters:** `teacher`; `after_id`; `academic_year_id` (positive bigint); `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <assignment>, … ], "meta": { "next_after_id": null } }` (assignment object below).
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `PUT /api/academic/teachers/{teacher}/user`
- **Summary:** Links a user account to the teacher (turns on teacher-scoped access for that user).
- **Auth & Authorization:** `academic.teachers.manage`.
- **Path & Query Parameters:** `teacher`.
- **Request Body (family S):** `user_id` (`decimal string`, required).
  ```json
  { "user_id": "61" }
  ```
- **Success Response `200`:** `{ "data": <detail> }`.
- **Domain-Specific Errors:** `409 "The user account is disabled."`; `409 "That user account is already linked to a teacher."`; `404` (teacher or user); `422`; `403`.

#### `DELETE /api/academic/teachers/{teacher}/user`
- **Summary:** Unlinks the user account.
- **Auth & Authorization:** `academic.teachers.manage`.
- **Path & Query Parameters:** `teacher`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <detail> }` with `user_id: null`.
- **Domain-Specific Errors:** `404`; `403`.

---

## Staff members, departments, positions

These three use the shared *catalog* behaviour: id-ordered keyset lists with `q` search and `is_active`, codes immutable
after creation, partial `PATCH`. Their `404` for a missing record is the plain `{"message": "Not Found"}`.

### Staff members

Staff object (string ids): `{ "id": "3", "employee_number": "E-003", "name_ar": "…", "name_en": null, "national_id": null, "gender": null, "birth_date": null, "phone": null, "email": null, "hire_date": null, "department_id": "1", "position_id": "2", "user_id": null, "is_active": true }`.

#### `GET /api/academic/staff`
- **Summary:** Lists staff members.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `after_id`; `q` (employee number, names, national id, phone, email); `is_active`; `department_id`, `position_id` (positive bigint).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <staff>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/staff`
- **Summary:** Creates a staff member.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `employee_number` (`string`, required, max 50, unique), `name_ar` (`string`, required, max 255), `name_en`, `national_id` (max 50, unique), `phone` (max 50), `email` (RFC, max 255), `gender` (`male|female`), `birth_date`, `hire_date` (`YYYY-MM-DD`) — optional/nullable; `department_id`, `position_id` (`integer|null`, strict, ≥ 1).
  ```json
  { "employee_number": "E-003", "name_ar": "رائد حسن", "department_id": 1, "position_id": 2 }
  ```
- **Success Response `201`:** `{ "data": <staff> }`.
- **Domain-Specific Errors:** `409 "A staff member with that employee number already exists."`; `409 "A staff member with that identification already exists."`; `409 "The department is inactive or does not exist."`; `409 "The position is inactive or does not exist."`; `409 "The position belongs to a different department."`; `422`; `403`.

#### `GET /api/academic/staff/{staff}`
- **Summary:** One staff member.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `staff` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <staff> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/staff/{staff}`
- **Summary:** Edits a staff member.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** `staff`.
- **Request Body (family S, non-empty):** any create field except `employee_number`, plus `is_active` (`boolean`, strict).
  ```json
  { "position_id": 4 }
  ```
- **Success Response `200`:** `{ "data": <staff> }`.
- **Domain-Specific Errors:** same placement `409`s as creation (when department/position change); `409` uniqueness; `404`; `422`; `403`.

#### `PUT /api/academic/staff/{staff}/user`
- **Summary:** Links a user account.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** `staff`.
- **Request Body (family S):** `user_id` (`decimal string`, required).
  ```json
  { "user_id": "62" }
  ```
- **Success Response `200`:** `{ "data": <staff> }`.
- **Domain-Specific Errors:** `409 "The user account is disabled."`; `409 "That user account is already linked to a staff member."`; `404`; `422`; `403`.

#### `DELETE /api/academic/staff/{staff}/user`
- **Summary:** Unlinks the user account.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** `staff`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <staff> }` with `user_id: null`.
- **Domain-Specific Errors:** `404`; `403`.

### Departments

Object: `{ "id": "1", "code": "SCI", "name_ar": "العلوم", "name_en": null, "is_active": true }`.

#### `GET /api/academic/departments`
- **Summary:** Lists departments.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `after_id`; `q` (code, names); `is_active`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <department>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/departments`
- **Summary:** Creates a department.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `code` (`string`, required, max 50, immutable), `name_ar` (`string`, required, max 150), `name_en` (`string|null`, max 150).
  ```json
  { "code": "SCI", "name_ar": "العلوم" }
  ```
- **Success Response `201`:** `{ "data": <department> }`.
- **Domain-Specific Errors:** `409 "A department with that code already exists."`; `422`; `403`.

#### `GET /api/academic/departments/{department}`
- **Summary:** One department.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `department`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <department> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/departments/{department}`
- **Summary:** Edits or deactivates a department.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** `department`.
- **Request Body (family S, non-empty):** `name_ar`, `name_en`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <department> }`.
- **Domain-Specific Errors:** `409 "The department still has active positions or staff members."`; `404`; `422`; `403`.

### Staff positions

Object: `{ "id": "2", "code": "REG", "name_ar": "مسجل", "name_en": null, "department_id": "1"|null, "is_active": true }`.

#### `GET /api/academic/staff-positions`
- **Summary:** Lists positions.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `after_id`; `q`; `is_active`; `department_id` (positive bigint).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <position>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/staff-positions`
- **Summary:** Creates a position.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 150), `name_en` (`string|null`, max 150), `department_id` (`integer|null`, strict, ≥ 1).
  ```json
  { "code": "REG", "name_ar": "مسجل", "department_id": 1 }
  ```
- **Success Response `201`:** `{ "data": <position> }`.
- **Domain-Specific Errors:** `409 "A staff position with that code already exists."`; `409 "The department is inactive or does not exist."`; `422`; `403`.

#### `GET /api/academic/staff-positions/{position}`
- **Summary:** One position.
- **Auth & Authorization:** `academic.staff.view`.
- **Path & Query Parameters:** `position`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <position> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/staff-positions/{position}`
- **Summary:** Edits or deactivates a position.
- **Auth & Authorization:** `academic.staff.manage`.
- **Path & Query Parameters:** `position`.
- **Request Body (family S, non-empty):** `name_ar`, `name_en`, `department_id`, `is_active`.
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <position> }`.
- **Domain-Specific Errors:** `409 "The position is held by active staff members."`; `409 "The department is inactive or does not exist."`; `404`; `422`; `403`.

---

## Subjects

Subject (string id): `{ "id": "7", "code": "MATH", "name_ar": "الرياضيات", "name_en": "Mathematics", "is_active": true }`.

#### `GET /api/academic/subjects`
- **Summary:** Lists subjects by id (teachers hold this permission).
- **Auth & Authorization:** `academic.subjects.view`.
- **Path & Query Parameters:** `after_id` only (anything else → `422 errors.after_id`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <subject>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/subjects`
- **Summary:** Creates a subject.
- **Auth & Authorization:** `academic.subjects.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family L; duplicate keys rejected):** `code` (`string`, required, max 50, immutable, unique), `name_ar` (`string`, required, max 150), `name_en` (`string|null`, max 150), `is_active` (`boolean`, strict, optional).
  ```json
  { "code": "MATH", "name_ar": "الرياضيات", "name_en": "Mathematics" }
  ```
- **Success Response `201`:** `{ "data": <subject> }`.
- **Domain-Specific Errors:** `409 "A subject with that code already exists."`; `422`; `415`; `403`.

#### `GET /api/academic/subjects/{subject}`
- **Summary:** One subject.
- **Auth & Authorization:** `academic.subjects.view`.
- **Path & Query Parameters:** `subject`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <subject> }`.
- **Domain-Specific Errors:** `404 "The subject was not found."`; `403`.

#### `PATCH /api/academic/subjects/{subject}`
- **Summary:** Edits a subject.
- **Auth & Authorization:** `academic.subjects.manage`.
- **Path & Query Parameters:** `subject`.
- **Request Body (family L, non-empty):** `name_ar`, `name_en`, `is_active`.
  ```json
  { "name_en": "Maths" }
  ```
- **Success Response `200`:** `{ "data": <subject> }`.
- **Domain-Specific Errors:** `404`; `422`; `409 "The subject conflicts with another change."`; `403`.

---

## Curriculum subjects (subjects of a grade in a year)

Assignment (**integer ids**): `{ "id": 11, "academic_year_id": 3, "grade_level_id": 4, "subject_id": 7, "weekly_periods": 5, "is_elective": false }`.
`weekly_periods` caps how many lessons per week the timetable may schedule for the subject (`null` = no cap).

#### `GET /api/academic/years/{year}/grades/{grade}/curriculum-subjects`
- **Summary:** Curriculum of a grade in a year, by id.
- **Auth & Authorization:** `academic.curriculum.view`.
- **Path & Query Parameters:** `year`, `grade` (integers); `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <assignment>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/grades/{grade}/curriculum-subjects`
- **Summary:** Adds an active subject to the grade's curriculum for an unlocked year.
- **Auth & Authorization:** `academic.curriculum.manage`.
- **Path & Query Parameters:** `year`, `grade`.
- **Request Body (family L):** `subject_id` (`integer`, strict, required), `weekly_periods` (`integer|null`, 1–32767, optional), `is_elective` (`boolean`, strict, optional, default `false`).
  ```json
  { "subject_id": 7, "weekly_periods": 5, "is_elective": false }
  ```
- **Success Response `201`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `409 "The subject is already assigned to this grade and academic year."`; `409 "The academic year is locked."`; `409 "The subject is inactive."`; `409 "The grade level is inactive."`; `409 "The educational stage is not eligible for curriculum changes."`; `404`; `422`; `403`.

#### `GET /api/academic/years/{year}/grades/{grade}/curriculum-subjects/{assignment}`
- **Summary:** One curriculum entry.
- **Auth & Authorization:** `academic.curriculum.view`.
- **Path & Query Parameters:** `year`, `grade`, `assignment`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `404 "The curriculum resource was not found."`; `403`.

#### `PATCH /api/academic/years/{year}/grades/{grade}/curriculum-subjects/{assignment}`
- **Summary:** Changes the weekly-period cap or elective flag.
- **Auth & Authorization:** `academic.curriculum.manage`.
- **Path & Query Parameters:** `year`, `grade`, `assignment`.
- **Request Body (family L, non-empty):** `weekly_periods` (`integer|null`), `is_elective` (`boolean`).
  ```json
  { "weekly_periods": 6 }
  ```
- **Success Response `200`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `409 "A subject with assessments cannot be changed to elective."`; `409 "The academic year is locked."`; `409 "The subject is inactive."`; `409 "The curriculum assignment changed. Retry the request."`; `404`; `422`; `403`.

---

## Teacher class assignments

Assignment (**integer ids**): `{ "id": 21, "academic_year_id": 3, "grade_level_id": 4, "class_section_id": 12, "subject_id": 7, "teacher_id": 5, "academic_term_id": null, "role_in_class": "lead", "start_date": "2026-09-01", "end_date": null, "is_active": true }`.
`academic_term_id: null` means the assignment spans the year. `role_in_class`: `lead`, `co_teacher`, `assistant`, `substitute`.
Active assignments are what the teacher-scoped (`*_own`) permissions check.

#### `GET /api/academic/years/{year}/sections/{section}/teacher-assignments`
- **Summary:** Assignments of a section, by id.
- **Auth & Authorization:** `academic.teacher_assignments.view`.
- **Path & Query Parameters:** `year`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <assignment>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/academic/years/{year}/sections/{section}/teacher-assignments`
- **Summary:** Assigns a teacher to teach a subject in the section.
- **Auth & Authorization:** `academic.teacher_assignments.manage`.
- **Path & Query Parameters:** `year`, `section`.
- **Request Body (family L):** `teacher_id` (`integer`, required), `subject_id` (`integer`, required), `academic_term_id` (`integer|null`), `role_in_class` (enum, optional, default `lead`), `start_date` (`YYYY-MM-DD`, required), `end_date` (`YYYY-MM-DD|null`).
  ```json
  { "teacher_id": 5, "subject_id": 7, "role_in_class": "lead", "start_date": "2026-09-01" }
  ```
- **Success Response `201`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The academic term is locked."`; `409 "The teacher is inactive."`; `409 "The subject is inactive."`; `409 "The subject is not in the curriculum for this grade and academic year."`; `409 "The class section is inactive."` / `"The grade level is inactive."` / `"The educational stage is not eligible for teacher assignments."`; `409 "This teacher class assignment already exists."`; `409 "The section already has an active lead teacher for this subject in those dates."`; `409 "The assignment dates must fall within the academic year or term."`; `422 errors.end_date "The end date must be on or after the start date."` / `errors.start_date`/`end_date "…must fall within the academic year|term."`; `404`; `403`.

#### `GET /api/academic/years/{year}/sections/{section}/teacher-assignments/{assignment}`
- **Summary:** One assignment.
- **Auth & Authorization:** `academic.teacher_assignments.view`.
- **Path & Query Parameters:** `year`, `section`, `assignment`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `404 "The teacher class assignment resource was not found."`; `403`.

#### `PATCH /api/academic/years/{year}/sections/{section}/teacher-assignments/{assignment}`
- **Summary:** Ends or deactivates an assignment (only `end_date` and `is_active` can change).
- **Auth & Authorization:** `academic.teacher_assignments.manage`.
- **Path & Query Parameters:** `year`, `section`, `assignment`.
- **Request Body (family L, non-empty):** `end_date` (`YYYY-MM-DD|null`), `is_active` (`boolean`, strict).
  ```json
  { "end_date": "2026-12-31" }
  ```
- **Success Response `200`:** `{ "data": <assignment> }`.
- **Domain-Specific Errors:** `409 "Inactive teacher assignments are historical records."`; `409 "The change would leave scheduled lessons without a covering assignment."`; `409 "The academic year is locked."` / `"The academic term is locked."`; `422 end_date`; `404`; `403`.

---

## Timetables

Time values are `HH:MM` (24h). `weekday` is ISO: **1 = Monday … 7 = Sunday**. Teachers hold `academic.timetables.view_own` and may
read the **periods** list and the timetable of **sections they actively teach**, and their **own** teacher timetable.

Period (integer ids): `{ "id": 8, "academic_year_id": 3, "academic_term_id": 5, "period_number": 1, "start_time": "08:00", "end_time": "08:45" }`.
Lesson (integer ids): `{ "id": 90, "academic_year_id": 3, "academic_term_id": 5, "class_section_id": 12, "weekday": 2, "school_period_id": 8, "teacher_class_assignment_id": 21, "teacher_id": 5, "subject_id": 7, "start_time": "08:00", "end_time": "08:45", "room_id": 2 }`.

#### `GET /api/academic/years/{year}/terms/{term}/periods`
- **Summary:** School periods of a term by `period_number`.
- **Auth & Authorization:** `section.access:timetables,view` — `academic.timetables.view` (school-wide) **or** `academic.timetables.view_own` (teachers; no section in the path, so the scoped permission alone suffices).
- **Path & Query Parameters:** `year`, `term`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <period>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404 "The timetable resource was not found."`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/periods`
- **Summary:** Adds a period to an unlocked term.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`.
- **Request Body (family L):** `period_number` (`integer`, strict, 1–32767, required), `start_time`, `end_time` (`HH:MM`, required, end later than start).
  ```json
  { "period_number": 1, "start_time": "08:00", "end_time": "08:45" }
  ```
- **Success Response `201`:** `{ "data": <period> }`.
- **Domain-Specific Errors:** `409 "That period number is already used in this term."`; `409 "School periods cannot overlap."`; `409 "The academic year is locked."` / `"The academic term is locked."` / `"The academic term dates must be within the academic year."`; `422 errors.end_time "The end time must be later than the start time."`; `404`; `403`.

#### `PATCH /api/academic/years/{year}/terms/{term}/periods/{period}`
- **Summary:** Edits a period that has no scheduled lessons.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`, `period`.
- **Request Body (family L, non-empty):** `period_number`, `start_time`, `end_time` (as above, optional).
  ```json
  { "end_time": "08:50" }
  ```
- **Success Response `200`:** `{ "data": <period> }` (an identical update is a no-op `200`).
- **Domain-Specific Errors:** `409 "A scheduled school period cannot be changed."`; `409` number/overlap/lock messages as above; `422`; `404`; `403`.

#### `DELETE /api/academic/years/{year}/terms/{term}/periods/{period}`
- **Summary:** Deletes an unused period.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`, `period`. **Request Body:** none.
- **Success Response `200`:** `{ "message": "The school period was deleted." }`
- **Domain-Specific Errors:** `409 "A scheduled school period cannot be deleted."`; `409 "The academic year is locked."` / `"The academic term is locked."`; `404`; `403`.

#### `GET /api/academic/years/{year}/terms/{term}/sections/{section}/timetable`
- **Summary:** The weekly lessons of one section, ordered by weekday then start time.
- **Auth & Authorization:** `section.access:timetables,view` — `academic.timetables.view`, or `academic.timetables.view_own` **and** an active assignment in that section.
- **Path & Query Parameters:** `year`, `term`, `section`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <lesson>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403` (teacher not assigned to the section); `404`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/sections/{section}/timetable`
- **Summary:** Schedules a weekly lesson from an active teacher assignment.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`, `section`.
- **Request Body (family L):** `weekday` (`integer`, strict, 1–7), `school_period_id` (`integer`, strict), `teacher_class_assignment_id` (`integer`, strict), `room_id` (`integer|null`, strict, optional — omitted means the section's home room; `null` means no room).
  ```json
  { "weekday": 2, "school_period_id": 8, "teacher_class_assignment_id": 21, "room_id": 2 }
  ```
- **Success Response `201`:** `{ "data": <lesson> }`.
- **Domain-Specific Errors:** `409 "The lesson overlaps another lesson for this section or teacher."`; `409 "The room is already booked for another lesson at that time."`; `409 "The room is inactive or does not exist."`; `409 "The subject already has all of its weekly periods scheduled."`; `409 "The teacher assignment must cover every occurrence of this weekly lesson."`; `409 "The teacher assignment is not eligible for this timetable."`; `409 "The class section is not eligible for timetable changes."`; `409 "The academic year is locked."` / `"The academic term is locked."`; `422 errors.weekday "This weekday does not occur in the academic term."`; `404`; `403`.

#### `PATCH /api/academic/years/{year}/terms/{term}/sections/{section}/timetable/{entry}`
- **Summary:** Moves/changes a lesson.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`, `section`, `entry`.
- **Request Body (family L, non-empty):** `weekday`, `school_period_id`, `teacher_class_assignment_id`, `room_id` (as above, all optional).
  ```json
  { "weekday": 3 }
  ```
- **Success Response `200`:** `{ "data": <lesson> }` (an unchanged update is a no-op `200`).
- **Domain-Specific Errors:** same as creation; `404`.

#### `DELETE /api/academic/years/{year}/terms/{term}/sections/{section}/timetable/{entry}`
- **Summary:** Deletes a lesson that has no recorded attendance.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term`, `section`, `entry`. **Request Body:** none.
- **Success Response `200`:** `{ "message": "The lesson was deleted." }`
- **Domain-Specific Errors:** `409 "The lesson has recorded attendance and cannot be deleted."`; `409 "The academic year is locked."` / `"The academic term is locked."`; `404`; `403`.

#### `GET /api/academic/years/{year}/terms/{term}/timetable`
- **Summary:** The whole school's lessons for a term, ordered by lesson id.
- **Auth & Authorization:** `academic.timetables.view` (school-wide only).
- **Path & Query Parameters:** `year`, `term`; `after_id`; `weekday` (`1`–`7`); `class_section_id`, `teacher_id`, `subject_id`, `room_id` (positive bigint). Each once.
- **Request Body:** none.
- **Success Response `200`:** **string ids** here, plus `period_number`.
  ```json
  { "data": [ { "id": "90", "class_section_id": "12", "teacher_id": "5", "subject_id": "7", "room_id": "2", "weekday": 2,
                "school_period_id": "8", "period_number": 1, "start_time": "08:00", "end_time": "08:45" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `GET /api/academic/years/{year}/terms/{term}/teachers/{teacher}/timetable`
- **Summary:** One teacher's lessons for a term (same row shape as the school timetable).
- **Auth & Authorization:** route has only `throttle:api`; the controller authorizes: `academic.timetables.view` **or** (`academic.timetables.view_own` **and** the path teacher is the signed-in user's own active teacher profile). Otherwise `403`.
- **Path & Query Parameters:** `year`, `term`, `teacher`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <overview lesson>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `404`; `422`.

#### `POST /api/academic/years/{year}/terms/{term}/timetable/copy`
- **Summary:** Copies periods and weekly lessons from another term of the same year into this (target) term. Lessons that cannot be placed are reported, not fatal.
- **Auth & Authorization:** `academic.timetables.manage`.
- **Path & Query Parameters:** `year`, `term` (the **target** term).
- **Request Body (family S):** `source_term_id` (`decimal string`, required), `class_section_ids` (`array<decimal string>|null`, 1–200, distinct; omit/`null` = all sections), `keep_rooms` (`boolean`, strict, default `true`).
  ```json
  { "source_term_id": "5", "class_section_ids": ["12", "13"], "keep_rooms": true }
  ```
- **Success Response `201`:**
  ```json
  { "data": { "copied_periods": 6, "copied_lessons": 48,
              "skipped": [ { "lesson_id": 91, "reason": "no_covering_assignment" }, { "lesson_id": 92, "reason": "slot_conflict" } ] } }
  ```
- **Domain-Specific Errors:** `409 "Choose a different term to copy the timetable from."`; `409 "The target term already has lessons for the selected sections."`; `409 "Period <n> has different times in the target term."`; `409 "The academic year is locked."`; `409 "The target academic term is locked."`; `404`; `422`; `403`.
