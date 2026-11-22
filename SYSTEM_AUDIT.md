# SchoolPlatform Backend — Ground-Truth Technical Audit

Scope: `D:\School_Platform\backend` (git HEAD `526ad54` + uncommitted working tree). Every finding below is taken from the source code. Tests were **not** executed: `AGENTS.md` rule 6 forbids using the dev database, and no isolated test database was confirmed. `.phpunit.result.cache` (dated 2026-11-12) is stale and predates the timetable, attendance, assessments and marks modules, so it is not used as evidence.

Working-tree state at audit time (uncommitted): `StudentMarkController.php`, `StudentMarkRequest.php`, `app/Services/HistoricalSectionEnrollment.php`, `2026_11_13_000005_create_student_marks_tables.php`, `tests/Feature/StudentMarkTest.php` are **untracked**. `StudentAttendanceController.php`, `bootstrap/app.php`, `routes/school.php`, `config/school_rbac_upgrades.php`, `UpgradeSchoolPermissionsCommand.php`, `SchoolTestMigrateIncrementalCommand.php`, `UpgradeSchoolPermissionsTest.php` are **modified**.

---

## 1. Tech Stack, Architecture & Environment Audit

### 1.1 Core Versions & Packages
| Item | Value | Source |
|---|---|---|
| PHP | `^8.3` | `composer.json` |
| Laravel | `laravel/framework ^13.0` | `composer.json` |
| Runtime packages | `laravel/tinker ^3.0` **only** | `composer.json` |
| Dev packages | faker, pail, pint, mockery, collision, `phpunit/phpunit ^12.5.12` | `composer.json` |
| Frontend | vite 7, tailwindcss 4, laravel-vite-plugin 2, axios. No framework (no Vue/React/Inertia/Livewire). | `package.json` |
| Database | `DB_CONNECTION=pgsql`, `search_path=public`; comments say PostgreSQL 18; `NULLS NOT DISTINCT` needs PG 15 or later | `.env.example`, `config/database.php` |
| Session / queue / cache | `database` drivers | `.env.example` |

**Absent:** Spatie Permission (custom RBAC instead), Sanctum/Passport, any PDF generator (dompdf/snappy), any Excel library (maatwebsite), Livewire, Inertia, Filament, Horizon, Telescope, a notification channel package, an activity-log package.

### 1.2 Architectural Pattern
- **The code is a pure JSON API served through the `web` session guard.** `routes/school.php` is loaded in `bootstrap/app.php` inside `Route::middleware('auth:web')`. Every route adds `'web'` (session + CSRF) per route, *after* `can:has-permission,...`. No token API exists, and `routes/api.php` is absent.
- **Fat controllers.** All business logic, locking, validation of cross-entity rules and response shaping sit in the 20 controllers in `app/Http/Controllers/`. There is exactly **one** service, `app/Services/HistoricalSectionEnrollment.php`, used by `StudentAttendanceController` and `StudentMarkController`. There are no Actions, Repositories, API Resources, Policies, Events, Jobs, Notifications or Observers.
- **The UI is missing entirely.** `resources/views/welcome.blade.php` is the stock Laravel page, `resources/js/app.js` only imports axios, and no SPA exists.
- **The AGENTS.md "Modular Monolith with optional modules" (rule 4) is not implemented.** There is no module registry, no feature toggles and no per-module service providers. `bootstrap/providers.php` registers only `AppServiceProvider`.

**Inconsistencies across modules:**
1. **Data access style is mixed.** Eloquent is used for years, terms, stages, grades, sections, subjects, curriculum, teachers, students, enrollments and assessments. Raw `DB::table()` is used for `school_settings` (`SchoolSettingsController`), `guardian_student` (`GuardianController::links()`), `school_periods` and `weekly_timetable_entries` (`SchoolTimetableController::termRows()`), all attendance tables (`StudentAttendanceController`) and `student_marks`/`student_mark_corrections` (`StudentMarkController`).
2. **ID handling is inconsistent.** `filter_var(FILTER_VALIDATE_INT)` is used in AcademicYear, AcademicTerm, ClassSection, Curriculum, TCA, Timetable, Attendance, Assessment and StudentMark. A bigint-string regex (`validId()` / `isValidIdentifier()`) is used in Student, Teacher, Subject, Guardian and StudentEnrollment.
3. **ID serialization is inconsistent.** IDs are JSON **strings** in Student, Teacher, Subject, Guardian, StudentEnrollment and StudentSectionTransfer, and JSON **ints** in Year, Term, Stage, Grade, Section, Curriculum, TCA, Timetable, Attendance, Assessment and StudentMark.
4. **Pagination is inconsistent.** Keyset pagination (`after_id`, 50 rows) exists only in Student, Teacher, Subject, Guardian and StudentEnrollment `index`. Every other `index` is unbounded.
5. **Authorization is inconsistent.** `AssessmentRequest::authorize()` and `StudentMarkRequest::authorize()` hard-code `roles.name = 'school_admin' AND is_system = true` on top of the permission middleware. No other FormRequest has `authorize()`.
6. **Error mapping is centralized but fragile.** About 300 lines in `bootstrap/app.php` `withExceptions()` match SQLSTATE codes and constraint-name substrings (e.g. `"uq_student_marks_assessment_student"`) per URL regex. A second, separate `render(\PDOException ...)` closure handles years, terms, sections, stages and grades. This creates two parallel error-mapping systems.
7. **Duplicated helper code.** `afterId()`, `validId()`, `recordId()`, `rejectConflictIf()`/`conflictIf()` and the `*Response()` envelopes are copy-pasted in 8 to 15 controllers.

### 1.3 PostgreSQL Utilization (**strong**)
**Well used:**
- CHECK constraints are everywhere. Examples: `chk_school_profile_singleton`, `chk_academic_years_dates`, `chk_se_status`, `chk_student_marks_score`, `chk_assessments_maximum_score`.
- Partial unique indexes: `idx_academic_years_single_current`, `idx_academic_terms_single_current_per_year`, `idx_guardian_student_single_active_primary`, `idx_student_enrollments_single_active`.
- Composite FKs enforce cross-entity consistency: `fk_tca_section_year_grade`, `fk_tca_curriculum`, `fk_se_section_year_grade`, `fk_sst_from_enrollment`, `fk_timetable_assignment`, `fk_student_marks_assessment` (8 columns).
- GiST `EXCLUDE` constraints use the range trick: `ex_school_period_times`, `ex_timetable_section_slot`, `ex_timetable_teacher_slot`.
- `GENERATED ALWAYS ... STORED` daterange: `weekly_timetable_entries.lesson_dates`.
- `UNIQUE NULLS NOT DISTINCT`: `uq_tca_prevent_exact_duplicate`.
- PL/pgSQL triggers:
  - `trg_prevent_sst_mutation` (append-only transfers)
  - `check_weekly_timetable_assignment`
  - `protect_attendance_on_transfer`
  - `protect_marks_on_transfer`
  - `prevent_student_mark_history_mutation`
- Column types: `jsonb` (`school_settings.value`), `numeric(12,4)` for scores, `timestamptz` on all domain tables, `restrictOnDelete` on nearly every domain FK.
- Concurrency: explicit `LOCK TABLE ... NOWAIT`, `FOR SHARE/UPDATE/NO KEY UPDATE NOWAIT`, and READ COMMITTED isolation assertions (`StudentEnrollmentController::lockEnrollmentTables()`, etc.). Every multi-table write is in `DB::transaction()`.

**Neglected or weak:**
- **Framework tables.** `users`, `sessions`, `cache`, `jobs` (`0001_01_01_00000*`) use `timestamp` without time zone, and `sessions.user_id` has no FK.
- **Case-sensitive email.** `users.email` is a case-sensitive `varchar` unique (no `citext`/`lower()` index). `AuthenticationController::login()` lowercases only the rate-limit key, so `A@x.com` and `a@x.com` can coexist and the lookup is case-sensitive.
- **No range exclusion on calendars.** `academic_years` and `academic_terms` have no EXCLUDE constraint, so years can overlap and terms within one year can overlap.
- **Hard-coded schema.** Raw-SQL migrations (`2026_11_13_*`) hard-code the `public.` schema, and Models set `$table = 'public.xxx'`. This blocks schema-based isolation.
- **Status columns are CHECK-constrained `varchar`.** This is acceptable, but there are no domain/enum types.

---

## 2. Module-by-Module Completion Matrix

"API complete" means the route, FormRequest, controller logic, permission middleware, migration and a feature test file exist. **No module has a UI**, so by the strict definition nothing is fully [COMPLETED] end to end. Items marked [COMPLETED] below are complete **at the API layer**.

### 2.1 Authentication, Roles & Permissions (RBAC)
- **[COMPLETED – API] Session login, logout and me.** `routes/web.php` `api/auth/{login,logout,me}` → `AuthenticationController::login|logout|me`, with `LoginRequest` validation. Rate limit is 5 attempts per 60 s per email+IP (`RateLimiter`). Logout invalidates the session and regenerates the CSRF token. Test: `tests/Feature/AuthenticationTest.php`.
- **[COMPLETED – API] Permission gate.** `AppServiceProvider::boot()` defines `Gate::define('has-permission')` → `User::hasPermission()`, which runs a `whereHas` on roles→permissions with `useWritePdo()`. It is applied as `can:has-permission,'x.y'` on every route in `routes/school.php`.
- **[COMPLETED – CLI] Permission catalog.** `config/school_rbac.php` (v1: 4 `school.*` permissions) plus `config/school_rbac_upgrades.php` (v2–v17: 32 `academic.*` permissions) are applied by `UpgradeSchoolPermissionsCommand` (`school:upgrade-permissions --to=N`).
- **[COMPLETED – CLI] Admin bootstrap.** `school:provision-admin` (`ProvisionSchoolAdministratorCommand`) and `school:activate-admin` (`ActivateSchoolAdministratorCommand`).
- **[PARTIAL] RBAC model.**
  - Exactly one role exists: `school_admin` (`UpgradeSchoolPermissionsCommand::ROLE`). The command requires the v1 admin to be the **sole member** of the role (line ~335), so multi-admin is blocked.
  - `Role` and `Permission` models have no `$fillable` and no `$casts`.
  - No API exists to manage users, roles, role assignment or permission assignment.
  - `AssessmentRequest::authorize()` and `StudentMarkRequest::authorize()` hard-code `school_admin`, so granting `academic.assessments.*` or `academic.marks.*` to any other role has no effect.
- **[MISSING]**
  - Password reset: the `password_reset_tokens` table exists, but there are no routes, controller or notification.
  - Email verification and password change.
  - User CRUD and user deactivation: there is no `users.is_active`, so a user cannot be disabled.
  - Teacher, guardian and student portal roles and logins: `teachers.user_id`, `guardians.user_id` and `students.user_id` are never written.
  - Token/mobile auth (Sanctum), 2FA, and a login/audit log.

### 2.2 Academic Years, Terms & School Settings
- **[COMPLETED – API] Academic years.** List, show, create, PATCH and set-current via `AcademicYearController`, with `StoreAcademicYearRequest`/`UpdateAcademicYearRequest`. Dates are frozen once terms, sections or curriculum exist (`update()`). Test: `AcademicYearTest.php`.
- **[COMPLETED – API] Academic terms.** Nested under the year, with list, show, create, PATCH and set-current via `AcademicTermController`. Test: `AcademicTermTest.php`.
- **[COMPLETED – API] School profile.** Singleton GET and PUT via `SchoolProfileController` and `UpdateSchoolProfileRequest`, with locking and upsert. Test: `SchoolProfileTest.php`.
- **[PARTIAL] School settings.**
  - `SchoolSettingsController` supports exactly **one** setting, `academic.terms_count` (`config/school_settings.php`).
  - There is no `SchoolSetting` model, and no generic key/value API despite the generic `school_settings` schema (`group`, `is_public`, `is_system`, `description`).
  - **`terms_count` is never enforced.** `AcademicTermController::store()` does not read it, so any number of terms can be created.
- **[PARTIAL] Year/term locking.** `is_locked` is checked in about 10 controllers (`abort_if($year->is_locked ...)`), but **no code path sets it**: no endpoint, no command, and it is not fillable. The lock guards are effectively dead.
- **[PARTIAL] School profile fields.** `SchoolProfile` `#[Fillable]` omits `code`, `establishment_year`, `logo_path`, `timezone`, `currency_code`, `locale`, `tax_number`, `license_number` and `is_active`. These columns can never be written or read via the API. Logo upload is missing.
- **[PARTIAL] Calendar integrity.**
  - Terms within a year may overlap: there is no check in `AcademicTermController::validateDates()` and no EXCLUDE constraint.
  - Academic years may overlap each other.
- **[MISSING]** Holidays, calendar events and non-school days; year closing/rollover; delete endpoints for years and terms.

### 2.3 Educational Stages, Grade Levels, Sections & Classrooms
- **[COMPLETED – API] Educational stages.** `EducationalStageController` (index/show/store/update). Codes are restricted to `EducationalStage::CODES = ['primary','middle','secondary']` (`StoreEducationalStageRequest`). Deactivation is blocked while active enrollments exist. Test: `EducationalStageTest.php`.
- **[COMPLETED – API] Grade levels.** Nested under the stage via `GradeLevelController`. Test: `GradeLevelTest.php`.
- **[COMPLETED – API] Class sections.** Nested under the year via `ClassSectionController`, with a `?grade_level_id=` filter. Capacity, gender and deactivation are checked against enrollments and TCAs in `checkDependencies()`. Test: `ClassSectionTest.php`.
- **[PARTIAL] Stage taxonomy.** It is hard-coded to 3 codes. Kindergarten and other systems are impossible without a code change, and "legacy code" branches (`ensureWritableStage()`) reference data that cannot be created through the API.
- **[MISSING]**
  - Classrooms/rooms as an entity: only the free-text `class_sections.room_number` exists, with no room table and no room-conflict checks in the timetable.
  - Homeroom/class-teacher assignment for a section.
  - Delete endpoints.

### 2.4 Students, Admissions, Enrollment & Guardians
- **[COMPLETED – API] Student profile create, update, list and show.** `StudentController`, `StoreStudentRequest`/`UpdateStudentRequest`, keyset pagination. Test: `StudentTest.php`.
- **[PARTIAL] Student lifecycle.**
  - `Student` `#[Fillable]` = `name_ar, name_en, gender, birth_date, admission_date`, so `status` (CHECK: active/graduated/transferred_out/withdrawn/suspended) can **never change** via the API.
  - `national_id`, `birth_place`, `nationality` and `user_id` are never written.
  - There is no search or filter by name or number, no soft-delete/archive endpoint, no photo, and no medical/contact data.
- **[MISSING] Admissions/applications.** There is no applications table, workflow or document upload.
- **[COMPLETED – API] Enrollment create, list and show.** `StudentEnrollmentController::store()` performs gender/capacity/active-structure checks and rejects any second enrollment in the same year. Test: `StudentEnrollmentTest.php`.
- **[PARTIAL] Enrollment lifecycle.**
  - There is no update, withdraw, suspend, promote, retain or graduate endpoint, although `chk_se_status` defines those states. The status leaves `active` only through a transfer.
  - `StoreStudentEnrollmentRequest` limits `enrollment_type` to `regular` and `new_admission`. The values `transfer_external`, `re_enrollment` and `repeater` are unreachable.
  - `notes` is never written.
  - `index()` has no section filter, and there is no section-roster endpoint.
- **[COMPLETED – API] Internal section transfer.** `POST .../enrollments/{id}/transfer` → `StudentSectionTransferController::store()` closes the source, creates the target and writes an immutable audit row. DB triggers block transfers that conflict with recorded attendance or marks. Tests: `StudentSectionTransferTest.php`, `Schema/StudentSectionTransferConstraintTest.php`.
- **[MISSING] Year-end promotion.** No bulk promotion into the next year's grade or section exists.
- **[COMPLETED – API] Guardian create, update, list and show, plus link to student.** `GuardianController`. Test: `GuardianTest.php`.
- **[PARTIAL] Guardian linking.**
  - There is no unlink, deactivate-link or update-link endpoint.
  - `has_custody` and `can_pickup` are never set (`linkStudent()` inserts only `relationship_type`, `is_primary_contact` and `is_emergency_contact`).
  - `guardians.is_active` is not fillable and cannot be changed.
  - `detail()` omits `national_id`.
  - There is no student → guardians endpoint (only guardian → students).
  - `relationship_type` is free text with no CHECK or `Rule::in`.
  - `guardians.user_id` is never linked, so there is no parent portal.

### 2.5 Teachers, Staff & Subject Assignments
- **[COMPLETED – API] Teacher profile create, update, list and show.** `TeacherController`. Test: `TeacherTest.php`.
- **[PARTIAL] Teacher lifecycle.**
  - `Teacher` `#[Fillable]` excludes `is_active`, so a teacher **cannot be deactivated**. Every "teacher is inactive" guard (`TeacherClassAssignmentController::requireActiveContext()`, `SchoolTimetableController::lockEligibleAssignment()`) is therefore unreachable.
  - `national_id` is immutable after creation (`UpdateTeacherRequest` unsets it).
  - `user_id` is never linked, and `show()` omits `national_id`.
- **[MISSING] Non-teaching staff.** There is no staff table, HR data, contracts, payroll or departments.
- **[COMPLETED – API] Subjects catalog.** `SubjectController`. Test: `SubjectTest.php`.
- **[COMPLETED – API] Curriculum.** Year+grade → subject mapping via `CurriculumSubjectController`. Test: `CurriculumSubjectTest.php`.
- **[PARTIAL] Teacher class assignments.** Nested under the section via `TeacherClassAssignmentController`.
  - `start_date`/`end_date` are not validated against academic-year or term bounds (`validateDates()` only checks end ≥ start).
  - `update()` can shorten `end_date` or set `is_active=false` **without checking `weekly_timetable_entries`**. The `check_weekly_timetable_assignment` trigger fires only on timetable-entry writes, so existing lessons silently lose coverage.
  - Multiple simultaneous `lead` teachers per section+subject are allowed; only exact duplicates are blocked by `uq_tca_prevent_exact_duplicate`.
  - There is no teacher-centric listing ("my classes") and no workload check against `curriculum_subjects.weekly_periods`.

### 2.6 Timetables / Class Scheduling
- **[COMPLETED – API] School periods per term.** List, create and PATCH via `SchoolTimetableController::periods|storePeriod|updatePeriod`. Overlap is enforced by `ex_school_period_times`.
- **[COMPLETED – API] Weekly lessons per section+term.** List, create and PATCH via `timetable|storeLesson|updateLesson`. Section and teacher double-booking are blocked by GiST EXCLUDE. Assignment coverage is checked by the trigger and by `validateRecurrence()`. Test: `SchoolTimetableTest.php`.
- **[PARTIAL]**
  - There are no delete endpoints for lessons or periods.
  - There is no teacher timetable view and no whole-school grid.
  - `curriculum_subjects.weekly_periods` is not enforced.
  - There are no rooms, so no room conflicts are checked.
  - There is no copy-to-next-term.
  - The integrity gap from 2.5 (TCA edits invalidate existing lessons) applies here.
- **[MISSING]** Substitutions/cover lessons, and an automatic timetable generator.

### 2.7 Attendance
- **[COMPLETED – API] Per-lesson student attendance.**
  - `GET .../sections/{s}/attendance/{date}` lists sessions with their records.
  - `POST .../lessons/{lesson}` creates the session and records in bulk (max 500).
  - `PATCH .../records/{record}` changes a status and writes `student_attendance_corrections`.
  - Enrollment eligibility on the date is resolved by `HistoricalSectionEnrollment::eligible()`.
  - Test: `StudentAttendanceTest.php`.
- **[PARTIAL]**
  - `student_attendance_corrections` is written but **never readable**: there is no endpoint.
  - Unlike `student_mark_corrections`, it has **no immutability trigger**.
  - `student_attendance_records` has no `updated_at`.
  - There is no teacher-ownership check: any holder of `academic.attendance.manage` can record attendance for any section.
  - The code does not check that the lesson's TCA is still active or covers the date (`store()` reads `weekly_timetable_entries` only).
  - There is no holiday check, because no holiday table exists.
  - There are no summaries (per student, section or month), no absence thresholds and no excuse documents.
- **[MISSING]** Daily (homeroom) attendance mode, staff/teacher attendance, and guardian absence notifications.

### 2.8 Exams, Grading, Mark Entry & Report Cards
- **[COMPLETED – API] Assessment definitions.** `AssessmentController` index/store/update, with `AssessmentRequest`. Only mandatory curriculum subjects are allowed (`chk_assessments_mandatory_subject`). The date and maximum score are frozen once marks exist (FK `ON UPDATE RESTRICT` mapped to 409 in `bootstrap/app.php`). Test: `AssessmentTest.php`.
- **[PARTIAL – UNCOMMITTED] Mark entry.**
  - `StudentMarkController` supports index, bulk store, PATCH correction (with a required reason) and a corrections history.
  - `student_marks` and `student_mark_corrections` have delete/truncate protection triggers.
  - Scores use `Brick\Math\BigDecimal`.
  - All files are untracked in git.
- **[PARTIAL] Assessments.**
  - There is no `show` and no `delete`.
  - `category` is free text, with no weights and no assessment types table.
  - Elective subjects can never be assessed, by design (`chk_assessments_mandatory_subject`).
  - The marks `store()` does not accept students missing from the payload: there is no "all students" completeness check.
- **[MISSING]**
  - Grading scales (letter/percent bands) and assessment weighting.
  - Term and final result computation, GPA and ranking.
  - Report cards, transcripts and PDF generation (no PDF package).
  - Result publishing and approval workflow.
  - Exam schedules/halls, and promotion rules based on results.

### 2.9 Tuition Fees, Invoicing, Payments, Discounts & Ledger
- **[MISSING] — the entire domain.** There are no tables, models, routes or permissions. The only related artefacts are `school_profile.currency_code` (not fillable) and `school_profile.tax_number` (not fillable).

### 2.10 Notifications, Announcements & Reporting/Exports
- **[MISSING]**
  - No `notifications` table and no `Notification` classes. The `Notifiable` trait sits on `User` but is unused.
  - No mail templates (`MAIL_MAILER=log`) and no SMS.
  - No announcements or messaging.
  - No reports or dashboards.
  - No CSV/Excel/PDF exports (no packages).
  - Queues are configured (`QUEUE_CONNECTION=database`) but no Job classes exist.

---

## 3. Database Schema & Eloquent Integrity Audit

### 3.1 Schema Inventory
| Table | Migration | Model | Factory | Seeder |
|---|---|---|---|---|
| users | `0001_01_01_000000` | `User` | `UserFactory` | `DatabaseSeeder` (test user only) |
| password_reset_tokens, sessions | `0001_01_01_000000` | — | — | — |
| cache, cache_locks | `0001_01_01_000001` | — | — | — |
| jobs, job_batches, failed_jobs | `0001_01_01_000002` | — | — | — |
| school_profile | `2026_11_09_000001` | `SchoolProfile` | ✗ | ✗ |
| school_settings | `2026_11_09_000002` | **✗** (`DB::table`) | ✗ | ✗ |
| roles, permissions, role_user, permission_role | `2026_11_09_000003` | `Role`, `Permission` (no pivot models) | ✗ | ✗ (CLI commands seed) |
| academic_years, academic_terms | `2026_11_09_000004` | `AcademicYear`, `AcademicTerm` | ✗ | ✗ |
| educational_stages, grade_levels, class_sections | `2026_11_09_000005` | `EducationalStage`, `GradeLevel`, `ClassSection` | ✗ | ✗ |
| subjects, curriculum_subjects | `2026_11_09_000006` | `Subject`, `CurriculumSubject` | ✗ | ✗ |
| teachers | `2026_11_09_000007` | `Teacher` | ✗ | ✗ |
| teacher_class_assignments | `2026_11_09_000008` | `TeacherClassAssignment` | ✗ | ✗ |
| guardians | `2026_11_09_000009` | `Guardian` | ✗ | ✗ |
| students | `2026_11_09_000010` | `Student` | ✗ | ✗ |
| guardian_student | `2026_11_09_000011` | **✗** (`DB::table`) | ✗ | ✗ |
| student_enrollments | `2026_11_09_000012` | `StudentEnrollment` | ✗ | ✗ |
| student_section_transfers | `2026_11_09_000013` | `StudentSectionTransfer` | ✗ | ✗ |
| school_periods | `2026_11_13_000001` | **✗** | ✗ | ✗ |
| weekly_timetable_entries | `2026_11_13_000002` | **✗** | ✗ | ✗ |
| attendance_sessions, student_attendance_records, student_attendance_corrections | `2026_11_13_000003` | **✗** | ✗ | ✗ |
| assessments | `2026_11_13_000004` | `Assessment` | ✗ | ✗ |
| student_marks, student_mark_corrections | `2026_11_13_000005` (untracked) | **✗** | ✗ | ✗ |

**Factory/seeder coverage:** 1 factory (`UserFactory`) and 1 seeder. `DatabaseSeeder::run()` creates `test@example.com` with password `password` via `UserFactory`. This must never run against a school database, and it conflicts with the `school:provision-admin` sole-member invariant. There is no demo or reference data seeder for stages, permissions or settings.

### 3.2 Relationship & Model Mismatches
- **No Eloquent domain relationships exist.** The only relations in `app/Models` are `User::roles()`, `Role::users()`, `Role::permissions()` and `Permission::roles()`. Missing:
  - `AcademicYear` hasMany terms/sections
  - `GradeLevel` belongsTo `EducationalStage`
  - `ClassSection` belongsTo year/grade
  - `Student` hasMany enrollments and belongsToMany guardians
  - `Teacher` hasMany assignments
  - `StudentEnrollment` belongsTo student/section
  - `Assessment` belongsTo subject/section
  - every `user_id` belongsTo `User`

  All joins are manual queries.
- **Missing `$fillable`:** `Role` and `Permission`.
- **Missing or incomplete `$casts`:**
  - `SchoolProfile`: none (`is_active`, `establishment_year`).
  - `StudentEnrollment`: no int casts for FK columns, so controllers cast with `(string)`.
  - `CurriculumSubject`, `Assessment`, `TeacherClassAssignment`, `Teacher`, `Student`: no FK int casts, while `AcademicTerm`, `ClassSection` and `GradeLevel` do cast FKs. This is inconsistent and forces `(int)`/`(string)` juggling in controllers.
- **Columns never referenced (written) by the application layer:**
  - `school_profile`: `code`, `establishment_year`, `logo_path`, `timezone`, `currency_code`, `locale`, `tax_number`, `license_number`, `is_active`
  - `school_settings`: `description` (the other metadata is constant from config)
  - `academic_years.is_locked`, `academic_terms.is_locked` (read, never written)
  - `students`: `user_id`, `national_id`, `birth_place`, `nationality`, `status` (read only)
  - `teachers`: `user_id`, `is_active` (read only)
  - `guardians`: `user_id`, `is_active` (read only)
  - `guardian_student`: `has_custody`, `can_pickup`, `is_active` (read only)
  - `student_enrollments.notes`
  - `student_section_transfers.reason` (not fillable, not in the request)
  - `class_sections.room_number` (written, never used for scheduling)

### 3.3 Data Integrity Risks
1. **Overlapping academic years and terms** — there is no `EXCLUDE USING gist (daterange(...))` on `academic_years` or on `academic_terms` per `academic_year_id`.
2. **TCA ↔ timetable drift** — `teacher_class_assignments` updates are not constrained against `weekly_timetable_entries`. The trigger `trg_weekly_timetable_assignment` sits only on the entries table, and `TeacherClassAssignmentController::update()` performs no check.
3. **TCA dates are not bound to year/term dates** — there is no CHECK, FK or app check.
4. **`attendance_sessions` denormalized columns are not tied to the source lesson.** `weekly_timetable_entry_id`, `school_period_id` and `teacher_class_assignment_id` are single-column FKs. `class_section_id`, `academic_term_id`, `teacher_id`, `subject_id`, `start_time` and `end_time` are **not** verified against the referenced `weekly_timetable_entries` row by a composite FK. Only app code guarantees consistency.
5. **`student_attendance_corrections` is mutable and deletable** — it has no trigger, unlike `trg_protect_student_mark_corrections`.
6. **Multiple simultaneous `lead` teachers** per section/subject/term are allowed.
7. **`guardian_student.relationship_type`** has no CHECK or enum.
8. **Case-duplicate user emails** are possible (`users.email` unique is case-sensitive).
9. **Missing indexes on frequently queried or FK columns:**
   - `student_enrollments.academic_year_id`: `StudentEnrollmentController::index()` filters by year and orders by id; only the partial `(student_id, academic_year_id) WHERE status='active'` and `(class_section_id, status)` indexes exist.
   - `teacher_class_assignments`: `(academic_year_id, grade_level_id, subject_id)` for `fk_tca_curriculum`, and `academic_term_id`.
   - `curriculum_subjects.subject_id`, and `curriculum_subjects.grade_level_id` (leading only within the year-first unique).
   - `class_sections.grade_level_id` (only year-first composites exist; `hasActiveEnrollments()` joins on it).
   - `student_enrollments.grade_level_id` (`GradeLevelController::update()` filters by it).
   - `attendance_sessions.teacher_class_assignment_id`, `school_period_id`, `recorded_by_user_id`.
   - `student_attendance_records.recorded_by_user_id`, `student_marks.recorded_by_user_id`, `student_mark_corrections.corrected_by_user_id`, `student_section_transfers.transferred_by_user_id` (all FK to `users`, all RESTRICT).
   - `guardian_student.guardian_id` is covered by `uq_guardian_student_pair` (leading), so it is OK.
10. **Soft-deleted rows keep global uniques** (`students.student_number`, `teachers.employee_number`, `national_id`). This is intentional per the comments, but no soft-delete endpoint exists anyway.

---

## 4. Security Vulnerabilities, Stubs & Technical Debt

### 4.1 Stubs & Dead Code
- `TODO`/`FIXME`/`HACK`/`XXX`: **none found** in `app/`, `routes/`, `config/`, `database/`, `resources/` or `tests/`.
- `app/Providers/AppServiceProvider.php::register()`: empty (`//`).
- `app/Http/Controllers/Controller.php`: empty abstract base.
- `routes/console.php`: only the stock `inspire` command.
- `resources/views/welcome.blade.php`: the stock Laravel page served at `GET /` (`routes/web.php`).
- `tests/Feature/ExampleTest.php` and `tests/Unit/ExampleTest.php`: stock examples.
- `bootstrap/app.php` `redirectGuestsTo(... : route('login'))`: **no route named `login` exists**. This is dead today because every school route matches the JSON whitelist, but any new non-whitelisted guarded route would throw `RouteNotFoundException`, i.e. a 500.
- Dead guards (unreachable conditions): every `is_locked` check, every `teacher->is_active` check, the guardian `is_active` check in `linkStudent()`, and the student `status !== 'active'` checks (status can never be non-active through the API).
- `EducationalStageController`/`GradeLevelController`/`ClassSectionController` "legacy code" branches: unreachable through the API.
- Repo-root ad-hoc scripts tracked in git: `preflight_phase_a.sql`, `verify_task03_3.sql`, `run_task03_3_verification.ps1`.
- `.env.testing` contains a real `APP_KEY` (git-ignored, but present on disk).

### 4.2 Authorization & Validation Gaps
- **No object-level authorization anywhere.** There is no `app/Policies` directory and no ownership scoping. Every permission is global, so any user holding `academic.attendance.manage` or `academic.marks.manage` can write to every section and every student. This is harmless now (single admin), but it is an **IDOR/privilege-escalation risk the moment teacher roles are added**.
- **Hard-coded role check** in `AssessmentRequest::authorize()` and `StudentMarkRequest::authorize()` contradicts the permission model.
- **No user deactivation.** `AuthenticationController::login()` cannot reject disabled accounts.
- **Rate limiting** exists only on login. No `throttle` middleware sits on any `api/*` route, including bulk endpoints (500-row attendance/marks).
- **Endpoints without a FormRequest** (manual validation only):
  - all `index`/`show` methods (path IDs validated manually)
  - `AcademicYearController::setCurrent()` and `AcademicTermController::setCurrent()` (manual empty-payload check)
  - `ClassSectionController::index()` (manual `QUERY_STRING` parser, `gradeFilter()`)
  - `afterId()` in 5 controllers (manual parsing of the raw query string)
- **PII exposure:** `StudentMarkController::corrections()` returns `corrected_by_user_id`. Guardian and teacher details are readable by any `*.view` holder, with no field-level restriction.
- **CSRF:** all state-changing routes rely on the `web` session plus a CSRF token. There is no documented token bootstrap for an SPA, and no CORS/`statefulApi` configuration.
- **No audit trail** of admin actions apart from the transfer, attendance-correction and mark-correction tables.

### 4.3 Performance & Bug Risks
- **N+1:** none currently, because no relationships are lazily loaded; every listing uses one or two queries. `StudentAttendanceController::index()` uses two queries plus `groupBy`, which is correct.
- **Unbounded list endpoints (no pagination):**
  - `AcademicYearController::index`, `AcademicTermController::index`
  - `EducationalStageController::index`, `GradeLevelController::index`, `ClassSectionController::index`
  - `CurriculumSubjectController::index`, `TeacherClassAssignmentController::index`
  - `SchoolTimetableController::periods|timetable`
  - `AssessmentController::index`, `StudentMarkController::index|corrections`, `StudentAttendanceController::index`
- **Aggressive `LOCK TABLE ... NOWAIT`** on nearly every write (e.g. `StudentEnrollmentController::lockEnrollmentTables()` locks 6 tables, `TeacherClassAssignmentController::lockSectionContext()` locks 10). Benign concurrent writes return **409** instead of waiting. Clients need retry logic, and bulk or parallel admin work will see frequent spurious conflicts.
- **Fragile error mapping.** Constraint-name string matching in `bootstrap/app.php` means renaming a constraint silently converts a 409 into a 500.
- **Bug: TCA edits can invalidate existing timetable lessons** (§3.3 #2), and as a result attendance can be recorded for lessons whose assignment no longer covers the date.
- **Bug: `terms_count` setting is not enforced** (§2.2).
- **Bug: case-sensitive login email** (§1.3).
- **Financial calculations:** N/A (no finance module). Score math is safe: `BigDecimal` plus DB CHECK.
- **Transactions:** every multi-table write is in a `DB::transaction()` (verified in transfer, attendance store/update, marks store/update, profile, settings). No gaps found.

---

## 5. Prioritized Technical Backlog (Dependency-Ordered)

### Phase 1: Database Fixes, Auth, RBAC & Core Master Data
1. Commit or decide on the uncommitted marks work (`StudentMarkController`, `StudentMarkRequest`, `HistoricalSectionEnrollment`, migration `2026_11_13_000005`, `StudentMarkTest`). Run the full suite on the isolated test DB via `school:test-migrate`.
2. Add a migration: case-insensitive unique on `users.email` (`citext` or a unique index on `lower(email)`), and normalize email in `LoginRequest`.
3. Add a migration: `users.is_active` (or `disabled_at`), and enforce it in `AuthenticationController::login()`.
4. Add a migration: EXCLUDE constraints preventing overlapping `academic_years` and overlapping `academic_terms` per year. Mirror them in `AcademicTermController::validateDates()`.
5. Add a migration: immutability trigger on `student_attendance_corrections` (match `prevent_student_mark_history_mutation`).
6. Add a migration: composite FK from `attendance_sessions` to `weekly_timetable_entries (id, academic_year_id, academic_term_id, class_section_id, teacher_class_assignment_id, teacher_id, subject_id, school_period_id, start_time, end_time)`, with a matching UNIQUE on the entries table.
7. Add a migration: the missing indexes listed in §3.3 #9.
8. Remove `DatabaseSeeder`'s factory test user. Add idempotent reference seeders (stages, permission catalog via the existing command, default settings) that are safe for school databases.
9. Replace `route('login')` in `bootstrap/app.php` with a JSON-only guest response.
10. RBAC redesign:
    - add roles `teacher`, `registrar`, `accountant`, `guardian`, `student`
    - remove the "sole member" invariant in `UpgradeSchoolPermissionsCommand`/`ProvisionSchoolAdministratorCommand`
    - give `Role`/`Permission` `$fillable`
    - add a user/role management API with FormRequests
11. Remove the hard-coded `school_admin` checks in `AssessmentRequest::authorize()` and `StudentMarkRequest::authorize()`.
12. Introduce Policies with object-level scoping: a teacher may act only on sections and subjects covered by an active TCA.
13. Add password reset, password change and session management endpoints.
14. Add `throttle` middleware to all `api/*` groups.
15. Make lock state writable: add `PUT .../years/{id}/lock` and `.../terms/{id}/lock` (and unlock) with dedicated permissions.
16. School profile: expose `code`, `establishment_year`, `timezone`, `currency_code`, `locale`, `tax_number`, `license_number`, plus a logo upload (filesystem disk and validation).
17. Settings: create a `SchoolSetting` model and a generic typed settings registry. Enforce `academic.terms_count` in `AcademicTermController::store()`.
18. Cross-cutting refactor: extract shared ID/pagination/response helpers (trait or base controller), unify ID serialization (strings everywhere), and move the constraint→HTTP mapping into a single registry class.

### Phase 2: Academic Structure, Students, Teachers & Scheduling
19. Add Eloquent relationships to all domain models (§3.2) and consistent FK int casts.
20. Students:
    - make `status`, `national_id`, `birth_place` and `nationality` writable (with FormRequest rules)
    - add search/filter (name, number, status)
    - add an archive (soft delete) endpoint
21. Admissions: add an applications table, state machine and document upload, with conversion to student plus enrollment.
22. Enrollment lifecycle endpoints: withdraw, suspend and reinstate, with end_date and notes. Enable the `transfer_external`, `re_enrollment` and `repeater` types. Add a section roster endpoint and an enrollment filter by section/grade.
23. Year-end promotion: a bulk service creating next-year enrollments (promoted, retained or graduated) inside one transaction (depends on #22 and Phase 3 #33).
24. Guardians: update and deactivate a link; set `has_custody`/`can_pickup`; make guardian `is_active` writable; add a student → guardians endpoint; constrain `relationship_type` with CHECK + `Rule::in`; link `user_id` for the portal (depends on #10).
25. Teachers: make `is_active` writable (deactivation must check active TCAs and timetable entries); allow `national_id` correction; link `user_id` (depends on #10).
26. Staff: add a non-teaching staff entity, departments and positions.
27. Classrooms: add a `rooms` table, an FK from `class_sections` and from timetable entries, and a room EXCLUDE constraint in the timetable.
28. Teacher class assignments:
    - validate dates within the year and term
    - block an `end_date`/`is_active` change that would uncover existing `weekly_timetable_entries` (app check plus a trigger on `teacher_class_assignments`)
    - add a single-active-lead constraint
    - add a teacher-centric listing
29. Timetable: delete endpoints for lessons and periods (blocked when attendance exists); teacher and whole-school views; `weekly_periods` quota enforcement; copy-to-next-term.
30. Calendar: holidays and non-instructional days table, enforced by attendance and assessments.
31. Paginate every unbounded `index` endpoint listed in §4.3.

### Phase 3: Attendance, Exams/Grading & Financial/Fee Management
32. Attendance:
    - corrections-history endpoint
    - verify that TCA coverage is active on the attendance date in `StudentAttendanceController::store()`
    - teacher-scoped authorization (#12)
    - daily attendance mode
    - per-student, section and month summaries
    - staff attendance
33. Grading:
    - grading scales table (bands, pass marks)
    - assessment types/weights (replace free-text `category`)
    - an assessment `show`/`delete` (delete blocked when marks exist)
    - a marks completeness check
34. Results: term/final aggregation service (weighted, `numeric` math), ranking and pass/fail, and a results publish/approval workflow with a locked snapshot.
35. Report cards and transcripts: add a PDF package and templates (Arabic RTL support), with a download endpoint per student, term and year.
36. Finance, schema-first:
    - `fee_categories`, `fee_structures` (year × grade), `student_fee_assignments`
    - `discounts`/`scholarships`, `invoices`, `invoice_lines`, `payments`, `payment_allocations`, `refunds`
    - an append-only `ledger_entries` table with an immutability trigger
    - `numeric(14,2)` money columns with `CHECK >= 0`, using `school_profile.currency_code`
37. Finance logic: invoice generation service, payment allocation, and discount application, all in `DB::transaction()` with row locks. Add receipt numbering via a sequence, plus balance and statement endpoints.
38. Finance permissions (`finance.*`) and an `accountant` role (depends on #10).

### Phase 4: Security Hardening, Seeders, Reports & Testing
39. Notifications: `notifications` table, mail/SMS channels, and queued Jobs for absence alerts, results publication and fee reminders.
40. Announcements/messaging module (school-wide, per section, per guardian).
41. Reports and exports: add an Excel/CSV package; enrollment, attendance, grades and finance reports; a dashboard aggregates endpoint.
42. Audit log of all admin writes (actor, entity, before/after) via a model-event observer or DB triggers.
43. Frontend: choose and build the UI stack (the repo currently has none). SPA authentication must use the existing session/CSRF flow with a documented `XSRF-TOKEN` bootstrap, or Sanctum.
44. Factories for every domain model, plus a demo-data seeder restricted to `APP_ENV=local`/`testing`.
45. Tests:
    - policy and IDOR tests per role
    - tests for the new constraints (overlap, TCA/timetable drift, attendance-correction immutability)
    - finance invariants
    - concurrency tests for NOWAIT → 409 paths
    - delete the `ExampleTest` stubs
46. Operations: remove or relocate the root ad-hoc SQL/PS scripts, decide the NOWAIT-vs-`lock_timeout` policy for user-facing writes, and document deployment per school database (per `AGENTS.md` rule 2).
