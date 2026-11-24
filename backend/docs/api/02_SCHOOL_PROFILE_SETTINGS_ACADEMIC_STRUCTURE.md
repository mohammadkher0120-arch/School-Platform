# 02 — School Profile, Settings & Academic Structure

Covers: school profile and logo, school settings, academic years, terms, educational stages, grade levels, class sections,
rooms and holidays. Prefix `/api`. Shared conventions are in
[`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **39** (profile 4, settings 2, years 6, terms 6, stages 4, grades 4, sections 4, rooms 4, holidays 5).

**Type reminders for this file.** Years, terms, stages, grades and sections return **integer ids** (`"id": 3`) and accept
integer or digit-string ids in the URL. Rooms and holidays return **string ids** (`"id": "3"`). Lists of years, terms,
stages, grades and sections use `meta.next_after_id` as a string. Their write requests are *legacy-family* requests
(`L`): `Content-Type: application/json` is required (`415`), the body must be a JSON object with only the documented
fields, and blank strings are rejected — send `null` to clear a nullable field. Rooms, holidays are *family S*
(`""` → `null`, trimmed text, unknown field or any query string → `422` on `payload`).

---

## School profile

The profile is a singleton (id 1). It does not exist until first saved.

#### `GET /api/school/profile`
- **Summary:** Reads the school profile.
- **Auth & Authorization:** `school.profile.view`.
- **Path & Query Parameters:** none.
- **Request Body:** none.
- **Success Response `200`** (`Cache-Control: no-store, private`). `data` is `null` while the profile has never been saved.
  ```json
  { "data": { "name": "Al-Noor School", "code": "NOOR", "legal_name": null, "establishment_year": 1998,
              "email": "info@school.test", "phone": null, "website": "https://school.test", "address": null,
              "city": "Amman", "state_province": null, "country_code": "JO", "postal_code": null,
              "timezone": "Asia/Amman", "currency_code": "JOD", "locale": "ar", "tax_number": null,
              "license_number": null, "is_active": true, "logo_url": "http://host/storage/school/abc.png" } }
  ```
  `logo_url` is `null` without a logo. The response carries no `id`.
- **Domain-Specific Errors:** `403`.

#### `PUT /api/school/profile`
- **Summary:** Creates (first time, `201`) or partially updates (`200`) the profile. Sent fields are applied; omitted fields are kept.
- **Auth & Authorization:** `school.profile.update`. CSRF header required.
- **Path & Query Parameters:** none (any query parameter → `422` on `payload`).
- **Request Body (`application/json`; family L, blank strings become `null` by Laravel's global middleware):**
  - `name` (`string`, required **when creating**, `sometimes|required` when updating, max 200).
  - `legal_name` (`string|null`, max 255), `phone` (`string|null`, max 50), `address` (`string|null`, max 2000), `city` (`string|null`, max 100), `state_province` (`string|null`, max 100), `postal_code` (`string|null`, max 20), `tax_number` (`string|null`, max 50), `license_number` (`string|null`, max 100).
  - `email` (`string|null`, max 255, RFC email). `website` (`string|null`, max 255, `http`/`https` URL).
  - `country_code` (`string|null`, `^[A-Z]{2}$`). `currency_code` (`string|null`, `^[A-Z]{3}$`) — **required by finance before the first invoice or payment**.
  - `code` (`string|null`, max 50, `^[A-Za-z0-9][A-Za-z0-9._-]*$`).
  - `establishment_year` (`integer|null`, strict, 1800 … current year + 1).
  - `timezone` (`string`, sometimes/required, max 50, valid IANA zone). `locale` (`string`, sometimes/required, `^[a-z]{2}(-[A-Z]{2})?$`).
  - `is_active` (`boolean`, strict).
  - NUL bytes are rejected. Unknown fields → `422` on `payload` (`"The request contains unsupported profile fields or query parameters."`).
  ```json
  { "name": "Al-Noor School", "currency_code": "JOD", "timezone": "Asia/Amman", "locale": "ar" }
  ```
- **Success Response `200`/`201`:** same shape as `GET`.
- **Domain-Specific Errors:** `422 {errors:{name:["The name field is required to initialize the school profile."]}}` when creating without `name`; `422` validation; `503 {"message": "The school profile is temporarily unavailable."}`; `500` same text on database failure; `415`; `403`.

#### `POST /api/school/profile/logo`
- **Summary:** Uploads (replaces) the school logo.
- **Auth & Authorization:** `school.profile.update`. CSRF header required.
- **Path & Query Parameters:** none.
- **Request Body (`multipart/form-data`):** `logo` (`file`, required, `jpg|jpeg|png|webp`, MIME `image/jpeg|png|webp`, max 2048 KB, 64–4000 px each side).
- **Success Response `200`:** `{ "data": { "logo_url": "http://host/storage/school/abc.png" } }`
- **Domain-Specific Errors:** `409 {"message": "Initialize the school profile before uploading a logo."}`; `422` file validation (`errors.logo`); `503 "The school logo is temporarily unavailable."`; `403`.

#### `DELETE /api/school/profile/logo`
- **Summary:** Removes the logo (idempotent).
- **Auth & Authorization:** `school.profile.update`.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** `{ "data": { "logo_url": null } }`
- **Domain-Specific Errors:** `409 "Initialize the school profile before uploading a logo."` when no profile exists; `403`.

---

## School settings

Exactly one setting exists: the number of terms per academic year.

#### `GET /api/school/settings`
- **Summary:** Reads the settings.
- **Auth & Authorization:** `school.settings.view`.
- **Path & Query Parameters:** none. **Request Body:** none.
- **Success Response `200`:** the key is a literal dotted string; the value is `null` until first saved.
  ```json
  { "data": { "academic.terms_count": 3 } }
  ```
- **Domain-Specific Errors:** `500 {"message": "The school settings are temporarily unavailable."}`; `403`.

#### `PUT /api/school/settings`
- **Summary:** Sets the maximum number of terms an academic year may hold.
- **Auth & Authorization:** `school.settings.update`. CSRF header required.
- **Path & Query Parameters:** none (a query string → `422`).
- **Request Body (`application/json`):** exactly this envelope, nothing else, each key once:
  `{"data": {"academic.terms_count": <integer 1–4>}}`. The value must be a JSON integer (strict).
  ```json
  { "data": { "academic.terms_count": 3 } }
  ```
- **Success Response `200`:** same shape as `GET`.
- **Domain-Specific Errors:** `422` with `errors.data` (`"The request must contain only supported school settings."`) for a wrong envelope or duplicate keys; `422` with `errors.terms_count` for out-of-range or non-integer values; `415`; `500` unavailable; `403`.

---

## Academic years

Year object: `{ "id": 3, "name": "2026/2027", "start_date": "2026-09-01", "end_date": "2027-06-30", "is_current": true, "is_locked": false }`.
Only one year can be current. A **locked** year is frozen: its holidays, terms, sections and most dependent writes answer `409 "The academic year is locked."`.

#### `GET /api/academic/years`
- **Summary:** Lists years, latest `start_date` first.
- **Auth & Authorization:** `academic.years.view`.
- **Path & Query Parameters:** `after_id` (positive integer, optional). Other parameters → `422`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <year>, … ], "meta": { "next_after_id": null } }` (50 per page).
- **Domain-Specific Errors:** `403`; `422` bad cursor.

#### `POST /api/academic/years`
- **Summary:** Creates an academic year.
- **Auth & Authorization:** `academic.years.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family L):** `name` (`string`, required, max 100), `start_date` (`YYYY-MM-DD`, required), `end_date` (`YYYY-MM-DD`, required, later than `start_date`).
  ```json
  { "name": "2026/2027", "start_date": "2026-09-01", "end_date": "2027-06-30" }
  ```
- **Success Response `201`:** `{ "data": <year> }` (`is_current` and `is_locked` start `false`).
- **Domain-Specific Errors:** `409 "An academic year with that name already exists."`; `409 "The academic year dates overlap another academic year."`; `422 errors.end_date "The end date must be later than the start date."`; `403`.

#### `GET /api/academic/years/{id}`
- **Summary:** One year.
- **Auth & Authorization:** `academic.years.view`.
- **Path & Query Parameters:** `id` (integer ≥ 1).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <year> }`.
- **Domain-Specific Errors:** `404 "The academic year was not found."`; `403`.

#### `PATCH /api/academic/years/{id}`
- **Summary:** Renames or re-dates a year.
- **Auth & Authorization:** `academic.years.manage`.
- **Path & Query Parameters:** `id`.
- **Request Body (family L, at least one field):** `name`, `start_date`, `end_date` — same rules as creation (all optional).
  ```json
  { "name": "2026-2027 (revised)" }
  ```
- **Success Response `200`:** `{ "data": <year> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The academic year dates cannot change while related records exist."` (terms, sections or curriculum exist — dates are frozen, renaming is still allowed); `409` name/overlap messages as above; `422 end_date`; `404`; `403`.

#### `PUT /api/academic/years/{id}/current`
- **Summary:** Makes this year the current one (clears the previous current year).
- **Auth & Authorization:** `academic.years.manage`.
- **Path & Query Parameters:** `id`.
- **Request Body:** **must be empty** (any body or input → `422 errors.payload "Current-year selection takes only the year ID in the path."`). Send no body (or no JSON).
- **Success Response `200`:** `{ "data": <year> }` (already-current is a no-op `200`).
- **Domain-Specific Errors:** `409 "A locked academic year cannot be selected as current."`; `409 "The academic year conflicts with another change."` (the table lock waited 2 s — retry); `404`; `403`.

#### `PUT /api/academic/years/{id}/lock`
- **Summary:** Locks or unlocks a year.
- **Auth & Authorization:** `academic.calendar.lock`.
- **Path & Query Parameters:** `id`.
- **Request Body (family S):** `is_locked` (`boolean`, strict, required).
  ```json
  { "is_locked": true }
  ```
- **Success Response `200`:** `{ "data": <year> }`.
- **Domain-Specific Errors:** `404`; `422`; `409` contention (`"The academic year conflicts with another change."`); `403`.

---

## Academic terms

Term object: `{ "id": 5, "academic_year_id": 3, "name_ar": "الفصل الأول", "name_en": "First term", "term_order": 1, "start_date": "2026-09-01", "end_date": "2026-12-31", "is_current": true, "is_locked": false }`.
The number of terms per year is capped by the school setting `academic.terms_count`.

#### `GET /api/academic/years/{year}/terms`
- **Summary:** Terms of a year, by `term_order`.
- **Auth & Authorization:** `academic.terms.view`.
- **Path & Query Parameters:** `year` (integer); `after_id`. Others → `422`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <term>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404 "The academic year was not found."`; `403`.

#### `POST /api/academic/years/{year}/terms`
- **Summary:** Adds a term to an unlocked year.
- **Auth & Authorization:** `academic.terms.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body (family L):** `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100), `term_order` (`integer`, strict, required, 1–32767), `start_date`, `end_date` (`YYYY-MM-DD`, required).
  ```json
  { "name_ar": "الفصل الأول", "name_en": "First term", "term_order": 1, "start_date": "2026-09-01", "end_date": "2026-12-31" }
  ```
- **Success Response `201`:** `{ "data": <term> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The academic year already has the configured number of terms."`; `409 "An academic term with that order already exists in this year."`; `409 "The academic term dates overlap another term in this year."`; `422 errors.end_date "The end date must be later than the start date."` / `"The end date cannot follow the academic year."`; `422 errors.start_date "The start date cannot precede the academic year."`; `404`; `403`.

#### `GET /api/academic/years/{year}/terms/{term}`
- **Summary:** One term.
- **Auth & Authorization:** `academic.terms.view`.
- **Path & Query Parameters:** `year`, `term` (integers).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": <term> }`.
- **Domain-Specific Errors:** `404 "The academic term was not found in this year."`; `404 "The academic year was not found."`; `403`.

#### `PATCH /api/academic/years/{year}/terms/{term}`
- **Summary:** Edits a term.
- **Auth & Authorization:** `academic.terms.manage`.
- **Path & Query Parameters:** `year`, `term`.
- **Request Body (family L, at least one field):** `name_ar`, `name_en`, `term_order`, `start_date`, `end_date` (same rules, all optional).
  ```json
  { "end_date": "2027-01-10" }
  ```
- **Success Response `200`:** `{ "data": <term> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The academic term is locked."`; `409 "The academic term dates cannot change while teacher assignments exist."`; `409 "The academic term dates cannot change while scheduled lessons exist."`; `409 "The academic term dates would exclude an existing assessment."`; `409` order/overlap messages as in creation; `409 "The academic term conflicts with another change."` (row lock held, retry); `422` date messages; `404`; `403`.

#### `PUT /api/academic/years/{year}/terms/{term}/current`
- **Summary:** Makes the term current within its year.
- **Auth & Authorization:** `academic.terms.manage`.
- **Path & Query Parameters:** `year`, `term`.
- **Request Body:** **must be empty** (`422 errors.payload "Current-term selection takes only the year and term IDs in the path."`).
- **Success Response `200`:** `{ "data": <term> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "A locked academic term cannot be selected as current."`; `409 "The academic term conflicts with another change."` (retry); `404 "The academic term was not found in this year."`; `403`.

#### `PUT /api/academic/years/{year}/terms/{term}/lock`
- **Summary:** Locks/unlocks a term. A locked term is frozen for edits.
- **Auth & Authorization:** `academic.calendar.lock`.
- **Path & Query Parameters:** `year`, `term`.
- **Request Body (family S):** `is_locked` (`boolean`, strict, required).
  ```json
  { "is_locked": true }
  ```
- **Success Response `200`:** `{ "data": <term> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."` (a term cannot be unlocked while its year is locked); `404`; `422`; `403`.

---

## Educational stages

Stage object: `{ "id": 1, "code": "primary", "name_ar": "المرحلة الأساسية", "name_en": null, "display_order": 1, "is_active": true }`.
`code` is one of `primary`, `middle`, `secondary` and cannot change after creation.

#### `GET /api/academic/stages`
- **Summary:** Stages ordered by `display_order`.
- **Auth & Authorization:** `academic.stages.view`.
- **Path & Query Parameters:** `after_id`. Others → `422`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <stage>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/stages`
- **Summary:** Creates a stage.
- **Auth & Authorization:** `academic.stages.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family L):** `code` (`string`, required, one of `primary|middle|secondary`), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100), `display_order` (`integer`, strict, required, 1–32767).
  ```json
  { "code": "primary", "name_ar": "المرحلة الأساسية", "display_order": 1 }
  ```
- **Success Response `201`:** `{ "data": <stage> }` (`is_active: true`).
- **Domain-Specific Errors:** `409 "An educational stage with that code already exists."`; `409 "Existing legacy stage codes must be resolved before creating a stage."`; `422`; `403`.

#### `GET /api/academic/stages/{id}`
- **Summary:** One stage.
- **Auth & Authorization:** `academic.stages.view`.
- **Path & Query Parameters:** `id`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <stage> }`.
- **Domain-Specific Errors:** `404 "The educational stage was not found."`; `403`.

#### `PATCH /api/academic/stages/{id}`
- **Summary:** Edits names/order or deactivates a stage.
- **Auth & Authorization:** `academic.stages.manage`.
- **Path & Query Parameters:** `id`.
- **Request Body (family L, at least one field):** `name_ar`, `name_en`, `display_order`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <stage> }`.
- **Domain-Specific Errors:** `409 "The educational stage has active student enrollments."`; `409 "An educational stage with an unmapped legacy code cannot be changed."`; `409 "The educational stage conflicts with another change."` (retry); `404`; `422`; `403`.

---

## Grade levels

Grade object: `{ "id": 4, "educational_stage_id": 1, "code": "G1", "name_ar": "الصف الأول", "name_en": null, "level_order": 1, "is_active": true }`.

#### `GET /api/academic/stages/{stage}/grades`
- **Summary:** Grades of a stage by `level_order`.
- **Auth & Authorization:** `academic.grades.view`.
- **Path & Query Parameters:** `stage` (integer); `after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <grade>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404 "The educational stage was not found."`; `403`.

#### `POST /api/academic/stages/{stage}/grades`
- **Summary:** Creates a grade in an active stage.
- **Auth & Authorization:** `academic.grades.manage`.
- **Path & Query Parameters:** `stage`.
- **Request Body (family L):** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100), `level_order` (`integer`, strict, required, 1–32767).
  ```json
  { "code": "G1", "name_ar": "الصف الأول", "level_order": 1 }
  ```
- **Success Response `201`:** `{ "data": <grade> }`.
- **Domain-Specific Errors:** `409 "The educational stage is inactive."`; `409 "A grade level with that code already exists in this educational stage."`; `409 "A grade level with that order already exists in this educational stage."`; `409 "Grade levels cannot be written under an educational stage with an unmapped legacy code."`; `404`; `422`; `403`.

#### `GET /api/academic/stages/{stage}/grades/{grade}`
- **Summary:** One grade.
- **Auth & Authorization:** `academic.grades.view`.
- **Path & Query Parameters:** `stage`, `grade`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <grade> }`.
- **Domain-Specific Errors:** `404 "The grade level was not found in this educational stage."`; `403`.

#### `PATCH /api/academic/stages/{stage}/grades/{grade}`
- **Summary:** Edits a grade; deactivation is blocked while students are enrolled in it.
- **Auth & Authorization:** `academic.grades.manage`.
- **Path & Query Parameters:** `stage`, `grade`.
- **Request Body (family L, at least one field):** `name_ar`, `name_en`, `level_order`, `is_active`. (`code` cannot change.)
  ```json
  { "name_en": "Grade 1" }
  ```
- **Success Response `200`:** `{ "data": <grade> }`.
- **Domain-Specific Errors:** `409 "The grade level has active student enrollments."`; `409 "The educational stage is inactive."` (reactivating under an inactive stage); `409` unique-order message; `404`; `422`; `403`.

---

## Class sections

Section object: `{ "id": 12, "academic_year_id": 3, "grade_level_id": 4, "section_code": "A", "name_ar": "الشعبة أ", "name_en": null, "capacity": 30, "room_number": null, "room_id": null, "gender": "mixed", "is_active": true }`.
`gender` is one of `boys`, `girls`, `mixed`.

#### `GET /api/academic/years/{year}/sections`
- **Summary:** Sections of a year ordered by `grade_level_id`, then `section_code`.
- **Auth & Authorization:** `academic.sections.view` (teachers hold it school-wide).
- **Path & Query Parameters:** `year`; `grade_level_id` (positive integer, optional filter); `after_id`. Others → `422 errors.grade_level_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <section>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404 "The academic year was not found."`; `403`; `422`.

#### `POST /api/academic/years/{year}/sections`
- **Summary:** Creates a section of a grade in an unlocked year.
- **Auth & Authorization:** `academic.sections.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body (family L):** `grade_level_id` (`integer`, strict, required), `section_code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100), `capacity` (`integer|null`, 1–32767), `room_number` (`string|null`, max 50), `room_id` (`integer|null`, ≥ 1, an **active** room), `gender` (`string|null`, `boys|girls|mixed`).
  ```json
  { "grade_level_id": 4, "section_code": "A", "name_ar": "الشعبة أ", "capacity": 30, "room_id": 2, "gender": "mixed" }
  ```
- **Success Response `201`:** `{ "data": <section> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "A class section with that code already exists for this year and grade."`; `409 "The room is inactive or does not exist."`; `409 "The educational stage is inactive."` / `"The grade level is inactive."`; `404 "The grade level was not found."` / `"The academic year was not found."`; `409 "The class section conflicts with another change."` (retry); `422`; `403`.

#### `GET /api/academic/years/{year}/sections/{section}`
- **Summary:** One section.
- **Auth & Authorization:** `academic.sections.view`.
- **Path & Query Parameters:** `year`, `section`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <section> }`.
- **Domain-Specific Errors:** `404 "The class section was not found in this academic year."`; `403`.

#### `PATCH /api/academic/years/{year}/sections/{section}`
- **Summary:** Edits a section (`grade_level_id` and `section_code` are immutable).
- **Auth & Authorization:** `academic.sections.manage`.
- **Path & Query Parameters:** `year`, `section`.
- **Request Body (family L, at least one field):** `name_ar`, `name_en`, `capacity`, `room_number`, `room_id`, `gender`, `is_active` (`boolean`, strict).
  ```json
  { "capacity": 28, "room_id": 3 }
  ```
- **Success Response `200`:** `{ "data": <section> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The class section has active student enrollments."` / `"The class section has active teacher assignments."` (deactivation); `409 "The capacity is below the active enrollment count."`; `409 "The class section gender cannot change after an enrollment exists."`; `409 "The room is inactive or does not exist."`; `409 "The class section conflicts with another change."` (retry); `404`; `422`; `403`.

---

## Rooms

Room object (**string id**): `{ "id": "2", "code": "R101", "name_ar": "القاعة 101", "name_en": null, "room_type": "classroom", "capacity": 30, "is_active": true }`.
`room_type`: `classroom`, `laboratory`, `library`, `gym`, `hall`, `other`. `code` is immutable.

#### `GET /api/academic/rooms`
- **Summary:** Rooms ordered by id.
- **Auth & Authorization:** `academic.rooms.view`.
- **Path & Query Parameters:** `after_id`; `q` (text 1–100, matches `code`, `name_ar`, `name_en`, case-insensitive substring); `is_active` (`true|false`); `room_type` (enum above). Each at most once; unknown → `422 errors.after_id`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <room>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/academic/rooms`
- **Summary:** Creates a room.
- **Auth & Authorization:** `academic.rooms.manage`.
- **Path & Query Parameters:** none.
- **Request Body (family S):** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100), `room_type` (`string`, optional, enum), `capacity` (`integer|null`, strict, 1–32767).
  ```json
  { "code": "R101", "name_ar": "القاعة 101", "room_type": "classroom", "capacity": 30 }
  ```
- **Success Response `201`:** `{ "data": <room> }`.
- **Domain-Specific Errors:** `409 "A room with that code already exists."`; `422`; `403`.

#### `GET /api/academic/rooms/{room}`
- **Summary:** One room.
- **Auth & Authorization:** `academic.rooms.view`.
- **Path & Query Parameters:** `room` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <room> }`.
- **Domain-Specific Errors:** `404` (`{"message": "Not Found"}`); `403`.

#### `PATCH /api/academic/rooms/{room}`
- **Summary:** Edits a room or deactivates it.
- **Auth & Authorization:** `academic.rooms.manage`.
- **Path & Query Parameters:** `room`.
- **Request Body (family S, at least one field):** `name_ar`, `name_en`, `room_type`, `capacity`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <room> }`.
- **Domain-Specific Errors:** `409 "The room is assigned to active class sections."`; `404`; `422`; `403`.

---

## Holidays

Holiday object (**string ids**): `{ "id": "9", "academic_year_id": "3", "name_ar": "عيد الفطر", "name_en": "Eid al-Fitr", "holiday_type": "holiday", "start_date": "2027-03-09", "end_date": "2027-03-12" }`.
`holiday_type`: `holiday`, `break`, `non_instructional`. Attendance cannot be taken on a holiday date.

#### `GET /api/academic/years/{year}/holidays`
- **Summary:** Holidays of a year by id.
- **Auth & Authorization:** `academic.holidays.view` (teachers hold it).
- **Path & Query Parameters:** `year`; `after_id`; `holiday_type` (enum); `from`, `to` (`YYYY-MM-DD`; holidays **overlapping** the window). Each at most once; unknown → `422`.
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <holiday>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404` (year); `403`; `422`.

#### `POST /api/academic/years/{year}/holidays`
- **Summary:** Adds a holiday to an unlocked year.
- **Auth & Authorization:** `academic.holidays.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body (family S):** `name_ar` (`string`, required, max 150), `name_en` (`string|null`, max 150), `holiday_type` (`string`, optional, enum), `start_date`, `end_date` (`YYYY-MM-DD`, required).
  ```json
  { "name_ar": "عيد الفطر", "holiday_type": "holiday", "start_date": "2027-03-09", "end_date": "2027-03-12" }
  ```
- **Success Response `201`:** `{ "data": <holiday> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The holiday overlaps another holiday of this academic year."`; `422 errors.start_date "The holiday must fall within the academic year."`; `404`; `422`; `403`.

#### `GET /api/academic/years/{year}/holidays/{holiday}`
- **Summary:** One holiday.
- **Auth & Authorization:** `academic.holidays.view`.
- **Path & Query Parameters:** `year`, `holiday`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <holiday> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/academic/years/{year}/holidays/{holiday}`
- **Summary:** Edits a holiday.
- **Auth & Authorization:** `academic.holidays.manage`.
- **Path & Query Parameters:** `year`, `holiday`.
- **Request Body (family S, at least one field):** `name_ar`, `name_en`, `holiday_type`, `start_date`, `end_date`.
  ```json
  { "end_date": "2027-03-13" }
  ```
- **Success Response `200`:** `{ "data": <holiday> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `409 "The holiday overlaps another holiday of this academic year."`; `422 errors.end_date "The end date must be on or after the start date."`; `422 errors.start_date "The holiday must fall within the academic year."`; `404`; `403`.

#### `DELETE /api/academic/years/{year}/holidays/{holiday}`
- **Summary:** Deletes a holiday.
- **Auth & Authorization:** `academic.holidays.manage`.
- **Path & Query Parameters:** `year`, `holiday`. **Request Body:** none.
- **Success Response `200`:** `{ "message": "The holiday was deleted." }` (note: a message body, not `204`).
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `404`; `403`.
