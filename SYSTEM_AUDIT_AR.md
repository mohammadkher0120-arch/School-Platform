# تدقيق تقني فعلي — الواجهة الخلفية لـ SchoolPlatform

**النطاق:** `D:\School_Platform\backend` (نسخة git ‏HEAD `526ad54` مع شجرة العمل غير المحفوظة في commit).

كل نتيجة في هذا التقرير مأخوذة من الكود المصدري مباشرة.

**لم تُشغَّل الاختبارات.** القاعدة 6 في `AGENTS.md` تمنع استخدام قاعدة بيانات التطوير، ولم يتأكد وجود قاعدة بيانات اختبار معزولة. الملف `.phpunit.result.cache` (بتاريخ 2026-11-12) قديم، وسابق لوحدات الجدول الدراسي والحضور والتقييمات والدرجات، لذلك لا يُعتمد عليه كدليل.

**حالة شجرة العمل وقت التدقيق (غير محفوظة في commit):**
- **ملفات غير متتبَّعة في git:**
  - `StudentMarkController.php`
  - `StudentMarkRequest.php`
  - `app/Services/HistoricalSectionEnrollment.php`
  - `2026_11_13_000005_create_student_marks_tables.php`
  - `tests/Feature/StudentMarkTest.php`
- **ملفات معدَّلة:**
  - `StudentAttendanceController.php`
  - `bootstrap/app.php`
  - `routes/school.php`
  - `config/school_rbac_upgrades.php`
  - `UpgradeSchoolPermissionsCommand.php`
  - `SchoolTestMigrateIncrementalCommand.php`
  - `UpgradeSchoolPermissionsTest.php`

---

## 1. تدقيق التقنيات والمعمارية والبيئة

### 1.1 الإصدارات والحزم الأساسية

| البند | القيمة | المصدر |
|---|---|---|
| PHP | `^8.3` | `composer.json` |
| Laravel | `laravel/framework ^13.0` | `composer.json` |
| حزم التشغيل | `laravel/tinker ^3.0` **فقط** | `composer.json` |
| حزم التطوير | faker، pail، pint، mockery، collision، `phpunit/phpunit ^12.5.12` | `composer.json` |
| الواجهة الأمامية | vite 7، ‏tailwindcss 4، ‏laravel-vite-plugin 2، ‏axios. لا يوجد إطار عمل (لا Vue ولا React ولا Inertia ولا Livewire) | `package.json` |
| قاعدة البيانات | `DB_CONNECTION=pgsql`، ‏`search_path=public`. التعليقات تذكر PostgreSQL 18، والميزة `NULLS NOT DISTINCT` تتطلب الإصدار 15 أو أحدث | `.env.example`، ‏`config/database.php` |
| الجلسات والطوابير والكاش | مشغّل `database` | `.env.example` |

**حزم غير موجودة:**
- Spatie Permission (يوجد بدلها نظام RBAC مخصّص)
- Sanctum وPassport
- مولّد PDF (dompdf أو snappy)
- مكتبة Excel (maatwebsite)
- Livewire وInertia وFilament
- Horizon وTelescope
- حزم قنوات الإشعارات
- حزم سجل النشاط

### 1.2 النمط المعماري

- **API بصيغة JSON فقط، عبر حارس الجلسة `web`.**
  - الملف `routes/school.php` يُحمَّل داخل `Route::middleware('auth:web')` في `bootstrap/app.php`.
  - كل مسار يضيف `'web'` (جلسة + CSRF) بعد `can:has-permission,...`.
  - لا توجد واجهة API بالتوكن، ولا يوجد ملف `routes/api.php`.
- **متحكمات سمينة (Fat Controllers).**
  - كل منطق العمل، والأقفال، والتحقق من القواعد بين الكيانات، وتشكيل الاستجابات موجودة داخل 20 متحكماً في `app/Http/Controllers/`.
  - توجد خدمة **واحدة** فقط: `app/Services/HistoricalSectionEnrollment.php`، ويستخدمها `StudentAttendanceController` و`StudentMarkController`.
  - لا توجد طبقات Actions أو Repositories أو API Resources أو Policies أو Events أو Jobs أو Notifications أو Observers.
- **لا توجد واجهة مستخدم إطلاقاً.**
  - `resources/views/welcome.blade.php` هي صفحة Laravel الافتراضية.
  - `resources/js/app.js` يستورد axios فقط.
  - لا يوجد SPA.
- **"الوحدة المتجانسة المعيارية مع وحدات اختيارية" غير مطبّقة** (القاعدة 4 في AGENTS.md):
  - لا يوجد سجل وحدات ولا مفاتيح تفعيل للميزات ولا مزوّدو خدمات خاصون بالوحدات.
  - `bootstrap/providers.php` يسجّل `AppServiceProvider` فقط.

**عدم اتساق بين الوحدات:**

1. **أسلوب الوصول للبيانات مختلط.**
   - Eloquent يُستخدم في: السنوات، الفصول، المراحل، الصفوف، الشعب، المواد، المناهج، المعلمين، الطلاب، التسجيلات، التقييمات.
   - `DB::table()` الخام يُستخدم في:
     - `school_settings` (`SchoolSettingsController`)
     - `guardian_student` (`GuardianController::links()`)
     - `school_periods` و`weekly_timetable_entries` (`SchoolTimetableController::termRows()`)
     - كل جداول الحضور (`StudentAttendanceController`)
     - `student_marks` و`student_mark_corrections` (`StudentMarkController`)
2. **التحقق من المعرّفات مختلف.**
   - `filter_var(FILTER_VALIDATE_INT)` في: AcademicYear، AcademicTerm، ClassSection، Curriculum، TCA، Timetable، Attendance، Assessment، StudentMark.
   - تعبير نمطي لنص bigint (`validId()` و`isValidIdentifier()`) في: Student، Teacher، Subject، Guardian، StudentEnrollment.
3. **تسلسل المعرّفات في JSON مختلف.**
   - **نصوص** في: Student، Teacher، Subject، Guardian، StudentEnrollment، StudentSectionTransfer.
   - **أعداد صحيحة** في: Year، Term، Stage، Grade، Section، Curriculum، TCA، Timetable، Attendance، Assessment، StudentMark.
4. **الترقيم (pagination) غير موحّد.**
   - ترقيم بالمفتاح (`after_id` بحد 50) موجود فقط في `index` لكل من Student وTeacher وSubject وGuardian وStudentEnrollment.
   - بقية دوال `index` بلا حد.
5. **التفويض غير موحّد.**
   - `AssessmentRequest::authorize()` و`StudentMarkRequest::authorize()` يفرضان حرفياً الشرط `roles.name = 'school_admin' AND is_system = true`، فوق وسيط الصلاحيات.
   - لا يوجد FormRequest آخر يحتوي `authorize()`.
6. **معالجة الأخطاء مركزية لكنها هشّة.**
   - حوالي 300 سطر في `withExceptions()` داخل `bootstrap/app.php` تطابق رموز SQLSTATE وأجزاءً من أسماء القيود (مثل `"uq_student_marks_assessment_student"`) حسب تعبيرات نمطية للروابط.
   - توجد دالة `render(\PDOException ...)` ثانية منفصلة للسنوات والفصول والشعب والمراحل والصفوف.
   - النتيجة نظامان متوازيان لربط الأخطاء.
7. **شيفرة مساعدة مكرّرة.** الدوال `afterId()` و`validId()` و`recordId()` و`rejectConflictIf()`/`conflictIf()` ودوال تغليف الاستجابة `*Response()` منسوخة في 8 إلى 15 متحكماً.

### 1.3 استخدام PostgreSQL (**قوي**)

**مستخدَم بشكل جيد:**
- **قيود CHECK في كل مكان،** مثل:
  - `chk_school_profile_singleton`
  - `chk_academic_years_dates`
  - `chk_se_status`
  - `chk_student_marks_score`
  - `chk_assessments_maximum_score`
- **فهارس فريدة جزئية:**
  - `idx_academic_years_single_current`
  - `idx_academic_terms_single_current_per_year`
  - `idx_guardian_student_single_active_primary`
  - `idx_student_enrollments_single_active`
- **مفاتيح أجنبية مركّبة تفرض الاتساق بين الكيانات:**
  - `fk_tca_section_year_grade`
  - `fk_tca_curriculum`
  - `fk_se_section_year_grade`
  - `fk_sst_from_enrollment`
  - `fk_timetable_assignment`
  - `fk_student_marks_assessment` (ثمانية أعمدة)
- **قيود `EXCLUDE` من نوع GiST** باستخدام حيلة النطاقات:
  - `ex_school_period_times`
  - `ex_timetable_section_slot`
  - `ex_timetable_teacher_slot`
- **عمود نطاق تواريخ مولَّد ومخزَّن** (`GENERATED ALWAYS ... STORED`): `weekly_timetable_entries.lesson_dates`.
- **`UNIQUE NULLS NOT DISTINCT`:** القيد `uq_tca_prevent_exact_duplicate`.
- **مشغلات PL/pgSQL:**
  - `trg_prevent_sst_mutation` (سجل النقل للإضافة فقط)
  - `check_weekly_timetable_assignment`
  - `protect_attendance_on_transfer`
  - `protect_marks_on_transfer`
  - `prevent_student_mark_history_mutation`
- **أنواع الأعمدة:**
  - `jsonb` في `school_settings.value`
  - `numeric(12,4)` للدرجات
  - `timestamptz` في كل جداول المجال
  - `restrictOnDelete` في معظم المفاتيح الأجنبية تقريباً
- **التزامن:**
  - أقفال صريحة: `LOCK TABLE ... NOWAIT` و`FOR SHARE/UPDATE/NO KEY UPDATE NOWAIT`.
  - تأكيد مستوى العزل READ COMMITTED (مثلاً في `StudentEnrollmentController::lockEnrollmentTables()`).
  - كل كتابة على أكثر من جدول داخل `DB::transaction()`.

**مُهمَل أو ضعيف:**
- **جداول الإطار** (`users` و`sessions` و`cache` و`jobs` في `0001_01_01_00000*`):
  - تستخدم `timestamp` بدون منطقة زمنية.
  - العمود `sessions.user_id` بلا مفتاح أجنبي.
- **البريد الإلكتروني حسّاس لحالة الأحرف.**
  - `users.email` من نوع `varchar` فريد بدون `citext` وبدون فهرس `lower()`.
  - `AuthenticationController::login()` يحوّل البريد لأحرف صغيرة لمفتاح تحديد المعدّل فقط.
  - النتيجة: الحسابان `A@x.com` و`a@x.com` يمكن أن يتعايشا، والبحث عند الدخول حسّاس لحالة الأحرف.
- **التقويم بلا قيود استبعاد.** الجدولان `academic_years` و`academic_terms` بلا قيد EXCLUDE، لذا:
  - يمكن أن تتداخل السنوات الدراسية مع بعضها.
  - يمكن أن تتداخل الفصول داخل السنة نفسها.
- **المخطط مكتوب حرفياً.**
  - migrations المكتوبة بـ SQL خام (`2026_11_13_*`) تكتب المخطط `public.` حرفياً.
  - الـ Models تعيّن `$table = 'public.xxx'`.
  - هذا يمنع العزل عبر المخططات.
- **أعمدة الحالات** من نوع `varchar` مقيّدة بـ CHECK بدل أنواع enum أو domain. هذا مقبول.

---

## 2. مصفوفة الإنجاز لكل وحدة

**معنى "مكتمل على مستوى API":** يوجد المسار، والـ FormRequest، ومنطق المتحكم، ووسيط الصلاحيات، والـ migration، وملف اختبار Feature.

**لا توجد واجهة مستخدم لأي وحدة.** لذلك، حسب التعريف الصارم، لا شيء [مكتمل] من البداية إلى النهاية. البنود الموسومة [مكتمل] أدناه مكتملة **على مستوى API فقط**.

### 2.1 المصادقة والأدوار والصلاحيات (RBAC)

- **[مكتمل – API] الدخول والخروج وعرض المستخدم الحالي بالجلسة.**
  - المسارات: `api/auth/{login,logout,me}` في `routes/web.php`، وتقود إلى `AuthenticationController::login|logout|me`.
  - التحقق عبر `LoginRequest`.
  - تحديد المعدّل: 5 محاولات كل 60 ثانية لكل بريد مع IP (`RateLimiter`).
  - الخروج يُبطل الجلسة ويعيد توليد رمز CSRF.
  - الاختبار: `tests/Feature/AuthenticationTest.php`.
- **[مكتمل – API] بوابة الصلاحيات.**
  - `Gate::define('has-permission')` في `AppServiceProvider::boot()` يستدعي `User::hasPermission()`.
  - `hasPermission()` ينفّذ `whereHas` على الأدوار ثم الصلاحيات مع `useWritePdo()`.
  - تُطبَّق كـ `can:has-permission,'x.y'` على كل مسار في `routes/school.php`.
- **[مكتمل – CLI] كتالوج الصلاحيات.**
  - `config/school_rbac.php`: الإصدار 1، فيه 4 صلاحيات `school.*`.
  - `config/school_rbac_upgrades.php`: الإصدارات 2 إلى 17، فيها 32 صلاحية `academic.*`.
  - يطبّقها الأمر `UpgradeSchoolPermissionsCommand` (`school:upgrade-permissions --to=N`).
- **[مكتمل – CLI] تهيئة المدير.** الأمران `school:provision-admin` (`ProvisionSchoolAdministratorCommand`) و`school:activate-admin` (`ActivateSchoolAdministratorCommand`).
- **[جزئي] نموذج RBAC.**
  - يوجد دور واحد فقط: `school_admin` (`UpgradeSchoolPermissionsCommand::ROLE`).
  - الأمر يشترط أن يكون مدير الإصدار 1 **العضو الوحيد** في الدور (السطر 335 تقريباً). لا يمكن وجود أكثر من مدير.
  - نموذجا `Role` و`Permission` بلا `$fillable` وبلا `$casts`.
  - لا توجد API لإدارة المستخدمين أو الأدوار أو إسناد الأدوار أو إسناد الصلاحيات.
  - `AssessmentRequest::authorize()` و`StudentMarkRequest::authorize()` يفرضان `school_admin` حرفياً. منح صلاحيات `academic.assessments.*` أو `academic.marks.*` لأي دور آخر لا يُحدث أي أثر.
- **[مفقود]**
  - إعادة تعيين كلمة المرور: الجدول `password_reset_tokens` موجود، لكن بلا مسارات ولا متحكم ولا إشعار.
  - التحقق من البريد وتغيير كلمة المرور.
  - إدارة المستخدمين وتعطيلهم: لا يوجد `users.is_active`، فلا يمكن تعطيل أي مستخدم.
  - أدوار وبوابات دخول للمعلم وولي الأمر والطالب: الأعمدة `teachers.user_id` و`guardians.user_id` و`students.user_id` لا تُكتب أبداً.
  - مصادقة بالتوكن للموبايل (Sanctum).
  - المصادقة الثنائية (2FA).
  - سجل الدخول وسجل التدقيق.

### 2.2 السنوات الدراسية والفصول وإعدادات المدرسة

- **[مكتمل – API] السنوات الدراسية.**
  - عرض القائمة، عرض سجل، إنشاء، تعديل (PATCH)، وتعيين السنة الحالية، عبر `AcademicYearController`.
  - التحقق عبر `StoreAcademicYearRequest` و`UpdateAcademicYearRequest`.
  - التواريخ تُجمَّد عند وجود فصول أو شعب أو مناهج (`update()`).
  - الاختبار: `AcademicYearTest.php`.
- **[مكتمل – API] الفصول الدراسية.**
  - متداخلة تحت السنة: عرض القائمة، عرض سجل، إنشاء، تعديل، وتعيين الفصل الحالي، عبر `AcademicTermController`.
  - الاختبار: `AcademicTermTest.php`.
- **[مكتمل – API] ملف المدرسة.**
  - سجل وحيد مع GET وPUT، عبر `SchoolProfileController` و`UpdateSchoolProfileRequest`، مع قفل وupsert.
  - الاختبار: `SchoolProfileTest.php`.
- **[جزئي] إعدادات المدرسة.**
  - `SchoolSettingsController` يدعم إعداداً **واحداً** فقط: `academic.terms_count` (`config/school_settings.php`).
  - لا يوجد نموذج `SchoolSetting`.
  - لا توجد API عامة (مفتاح/قيمة)، رغم أن مخطط `school_settings` عام (فيه `group` و`is_public` و`is_system` و`description`).
  - **`terms_count` لا يُفرض أبداً.** الدالة `AcademicTermController::store()` لا تقرأه، فيمكن إنشاء أي عدد من الفصول.
- **[جزئي] قفل السنة والفصل.**
  - `is_locked` يُفحص في حوالي 10 متحكمات (`abort_if($year->is_locked ...)`).
  - **لا يوجد أي مسار كود يعيّنه:** لا endpoint، ولا أمر CLI، وهو غير قابل للتعبئة (fillable).
  - النتيجة: كل فحوص القفل ميتة فعلياً.
- **[جزئي] حقول ملف المدرسة.**
  - `#[Fillable]` في `SchoolProfile` يستبعد: `code`، ‏`establishment_year`، ‏`logo_path`، ‏`timezone`، ‏`currency_code`، ‏`locale`، ‏`tax_number`، ‏`license_number`، ‏`is_active`.
  - لا يمكن كتابة هذه الأعمدة ولا قراءتها عبر API.
  - رفع الشعار مفقود.
- **[جزئي] سلامة التقويم.**
  - يمكن أن تتداخل الفصول داخل السنة: لا فحص في `AcademicTermController::validateDates()` ولا قيد EXCLUDE.
  - يمكن أن تتداخل السنوات الدراسية مع بعضها.
- **[مفقود]**
  - العطل والفعاليات والأيام غير الدراسية.
  - إغلاق السنة وترحيلها.
  - endpoints الحذف للسنوات والفصول.

### 2.3 المراحل التعليمية والصفوف والشعب والقاعات

- **[مكتمل – API] المراحل التعليمية.**
  - عبر `EducationalStageController` (index/show/store/update).
  - الرموز محصورة في `EducationalStage::CODES = ['primary','middle','secondary']` (`StoreEducationalStageRequest`).
  - التعطيل ممنوع عند وجود تسجيلات نشطة.
  - الاختبار: `EducationalStageTest.php`.
- **[مكتمل – API] الصفوف.**
  - متداخلة تحت المرحلة عبر `GradeLevelController`.
  - الاختبار: `GradeLevelTest.php`.
- **[مكتمل – API] الشعب.**
  - متداخلة تحت السنة عبر `ClassSectionController`، مع فلتر `?grade_level_id=`.
  - السعة والجنس والتعطيل تُفحص مقابل التسجيلات وتكليفات المعلمين في `checkDependencies()`.
  - الاختبار: `ClassSectionTest.php`.
- **[جزئي] تصنيف المراحل.**
  - مكتوب حرفياً بثلاثة رموز. رياض الأطفال أو أي نظام تعليمي آخر غير ممكن دون تعديل الكود.
  - فروع "الرموز القديمة" (`ensureWritableStage()`) تشير إلى بيانات لا يمكن إنشاؤها عبر API.
- **[مفقود]**
  - القاعات/الغرف ككيان مستقل: يوجد فقط النص الحر `class_sections.room_number`، بلا جدول غرف وبلا فحص تعارض الغرف في الجدول الدراسي.
  - تعيين معلم الفصل (رائد الشعبة).
  - endpoints الحذف.

### 2.4 الطلاب والقبول والتسجيل وأولياء الأمور

- **[مكتمل – API] ملف الطالب: إنشاء، تعديل، قائمة، عرض.**
  - عبر `StudentController` و`StoreStudentRequest`/`UpdateStudentRequest`، مع ترقيم بالمفتاح.
  - الاختبار: `StudentTest.php`.
- **[جزئي] دورة حياة الطالب.**
  - `#[Fillable]` في `Student` يضم فقط: `name_ar, name_en, gender, birth_date, admission_date`.
  - لذلك **لا يمكن تغيير** `status` عبر API أبداً. القيم المسموحة في CHECK هي: active، ‏graduated، ‏transferred_out، ‏withdrawn، ‏suspended.
  - الأعمدة `national_id` و`birth_place` و`nationality` و`user_id` لا تُكتب أبداً.
  - لا يوجد بحث أو فلترة بالاسم أو الرقم.
  - لا يوجد endpoint للحذف المرن أو الأرشفة.
  - لا توجد صورة، ولا بيانات طبية أو بيانات اتصال.
- **[مفقود] القبول وطلبات الالتحاق.** لا جدول طلبات، ولا سير عمل، ولا رفع مستندات.
- **[مكتمل – API] التسجيل: إنشاء، قائمة، عرض.**
  - `StudentEnrollmentController::store()` يفحص الجنس والسعة ونشاط البنية الأكاديمية.
  - يرفض أي تسجيل ثانٍ للطالب في السنة نفسها.
  - الاختبار: `StudentEnrollmentTest.php`.
- **[جزئي] دورة حياة التسجيل.**
  - لا توجد endpoints للتعديل أو الانسحاب أو الإيقاف أو الترفيع أو الإعادة أو التخرج، رغم أن `chk_se_status` يعرّف هذه الحالات.
  - الحالة لا تخرج من `active` إلا عبر النقل.
  - `StoreStudentEnrollmentRequest` يحصر `enrollment_type` في `regular` و`new_admission`. القيم `transfer_external` و`re_enrollment` و`repeater` غير قابلة للوصول.
  - العمود `notes` لا يُكتب أبداً.
  - `index()` بلا فلتر للشعبة، ولا يوجد endpoint لكشف أسماء طلاب الشعبة.
- **[مكتمل – API] النقل الداخلي بين الشعب.**
  - `POST .../enrollments/{id}/transfer` يستدعي `StudentSectionTransferController::store()`.
  - يغلق التسجيل المصدر، وينشئ التسجيل الهدف، ويكتب سجل تدقيق غير قابل للتعديل.
  - مشغلات قاعدة البيانات تمنع النقل الذي يتعارض مع حضور أو درجات مسجّلة.
  - الاختبارات: `StudentSectionTransferTest.php` و`Schema/StudentSectionTransferConstraintTest.php`.
- **[مفقود] الترفيع في نهاية السنة.** لا يوجد ترفيع جماعي إلى صف وشعبة السنة التالية.
- **[مكتمل – API] أولياء الأمور.**
  - إنشاء، تعديل، قائمة، عرض، وربط بطالب، عبر `GuardianController`.
  - الاختبار: `GuardianTest.php`.
- **[جزئي] الربط بين ولي الأمر والطالب.**
  - لا توجد endpoints لفك الربط أو تعطيله أو تعديله.
  - `has_custody` و`can_pickup` لا يُعيَّنان أبداً. الدالة `linkStudent()` تُدخل فقط `relationship_type` و`is_primary_contact` و`is_emergency_contact`.
  - `guardians.is_active` غير قابل للتعبئة ولا يمكن تغييره.
  - `detail()` يُسقط `national_id`.
  - لا يوجد endpoint من الطالب إلى أولياء أموره (يوجد فقط من ولي الأمر إلى طلابه).
  - `relationship_type` نص حر بلا CHECK وبلا `Rule::in`.
  - `guardians.user_id` لا يُربط أبداً، فلا توجد بوابة لأولياء الأمور.

### 2.5 المعلمون والموظفون وإسناد المواد

- **[مكتمل – API] ملف المعلم: إنشاء، تعديل، قائمة، عرض.**
  - عبر `TeacherController`.
  - الاختبار: `TeacherTest.php`.
- **[جزئي] دورة حياة المعلم.**
  - `#[Fillable]` في `Teacher` يستبعد `is_active`، لذلك **لا يمكن تعطيل أي معلم**.
  - كل فحوص "المعلم غير نشط" غير قابلة للوصول، ومنها:
    - `TeacherClassAssignmentController::requireActiveContext()`
    - `SchoolTimetableController::lockEligibleAssignment()`
  - `national_id` غير قابل للتعديل بعد الإنشاء (`UpdateTeacherRequest` يحذفه من القواعد).
  - `user_id` لا يُربط أبداً، و`show()` يُسقط `national_id`.
- **[مفقود] الموظفون غير المعلمين.** لا جدول موظفين، ولا بيانات موارد بشرية، ولا عقود، ولا رواتب، ولا أقسام.
- **[مكتمل – API] كتالوج المواد.**
  - عبر `SubjectController`.
  - الاختبار: `SubjectTest.php`.
- **[مكتمل – API] المناهج.**
  - ربط (سنة + صف) بالمادة، عبر `CurriculumSubjectController`.
  - الاختبار: `CurriculumSubjectTest.php`.
- **[جزئي] تكليفات المعلمين في الشعب (TCA).** متداخلة تحت الشعبة عبر `TeacherClassAssignmentController`.
  - `start_date` و`end_date` لا يُتحقق منهما مقابل حدود السنة أو الفصل. الدالة `validateDates()` تتحقق فقط أن تاريخ النهاية ≥ تاريخ البداية.
  - `update()` يستطيع تقصير `end_date` أو تعيين `is_active=false` **دون فحص `weekly_timetable_entries`**.
    - المشغل `check_weekly_timetable_assignment` يعمل فقط عند الكتابة على حصص الجدول.
    - النتيجة: الحصص الموجودة تفقد التغطية بصمت.
  - يُسمح بأكثر من معلم أساسي (`lead`) في الوقت نفسه لنفس الشعبة والمادة. القيد `uq_tca_prevent_exact_duplicate` يمنع التكرار المطابق فقط.
  - لا يوجد عرض من منظور المعلم ("صفوفي").
  - لا يوجد فحص للنصاب مقابل `curriculum_subjects.weekly_periods`.

### 2.6 الجداول الدراسية وجدولة الحصص

- **[مكتمل – API] الحصص الزمنية لكل فصل.**
  - عرض، إنشاء، تعديل، عبر `SchoolTimetableController::periods|storePeriod|updatePeriod`.
  - التداخل يمنعه القيد `ex_school_period_times`.
- **[مكتمل – API] الحصص الأسبوعية لكل (شعبة + فصل).**
  - عرض، إنشاء، تعديل، عبر `timetable|storeLesson|updateLesson`.
  - الحجز المزدوج للشعبة أو المعلم يمنعه قيد GiST EXCLUDE.
  - تغطية التكليف تُفحص بالمشغل وبالدالة `validateRecurrence()`.
  - الاختبار: `SchoolTimetableTest.php`.
- **[جزئي]**
  - لا توجد endpoints لحذف الحصص الأسبوعية أو الحصص الزمنية.
  - لا يوجد عرض جدول المعلم، ولا شبكة للمدرسة كاملة.
  - `curriculum_subjects.weekly_periods` غير مفروض.
  - لا توجد غرف، فلا يُفحص تعارض الغرف.
  - لا يوجد نسخ الجدول إلى الفصل التالي.
  - ثغرة السلامة المذكورة في 2.5 (تعديل التكليف يُبطل الحصص القائمة) تنطبق هنا أيضاً.
- **[مفقود]**
  - حصص الاحتياط والتبديل.
  - مولّد آلي للجدول.

### 2.7 الحضور

- **[مكتمل – API] حضور الطلاب لكل حصة.**
  - `GET .../sections/{s}/attendance/{date}`: يعرض الجلسات مع سجلاتها.
  - `POST .../lessons/{lesson}`: ينشئ الجلسة والسجلات دفعة واحدة (حتى 500 سجل).
  - `PATCH .../records/{record}`: يغيّر الحالة ويكتب في `student_attendance_corrections`.
  - أهلية التسجيل في التاريخ المعني تُحسم عبر `HistoricalSectionEnrollment::eligible()`.
  - الاختبار: `StudentAttendanceTest.php`.
- **[جزئي]**
  - `student_attendance_corrections` يُكتب لكن **لا يمكن قراءته**: لا يوجد endpoint.
  - على خلاف `student_mark_corrections`، هذا الجدول **بلا مشغل حماية من التعديل**.
  - `student_attendance_records` بلا `updated_at`.
  - لا يوجد فحص ملكية المعلم: أي حامل لصلاحية `academic.attendance.manage` يستطيع تسجيل حضور أي شعبة.
  - لا يُفحص أن تكليف المعلم للحصة ما زال نشطاً أو يغطي التاريخ. `store()` يقرأ `weekly_timetable_entries` فقط.
  - لا يوجد فحص للعطل، لعدم وجود جدول عطل.
  - لا توجد ملخصات (لكل طالب أو شعبة أو شهر)، ولا حدود غياب، ولا مستندات أعذار.
- **[مفقود]**
  - نمط الحضور اليومي (حضور معلم الفصل).
  - حضور الموظفين والمعلمين.
  - إشعار أولياء الأمور بالغياب.

### 2.8 الاختبارات والتقدير وإدخال الدرجات والشهادات

- **[مكتمل – API] تعريف التقييمات.**
  - عبر `AssessmentController` (index/store/update) و`AssessmentRequest`.
  - مسموح فقط بمواد المنهج الإلزامية (`chk_assessments_mandatory_subject`).
  - التاريخ والدرجة القصوى يُجمَّدان بعد وجود درجات: المفتاح الأجنبي `ON UPDATE RESTRICT` يتحوّل إلى 409 في `bootstrap/app.php`.
  - الاختبار: `AssessmentTest.php`.
- **[جزئي – غير محفوظ في commit] إدخال الدرجات.**
  - `StudentMarkController` يدعم: العرض، الإدخال الجماعي، التصحيح بـ PATCH مع سبب إلزامي، وسجل التصحيحات.
  - `student_marks` و`student_mark_corrections` عليهما مشغلات حماية من الحذف والتفريغ (truncate).
  - الحساب يستخدم `Brick\Math\BigDecimal`.
  - كل الملفات غير متتبَّعة في git.
- **[جزئي] التقييمات.**
  - لا يوجد `show` ولا `delete`.
  - `category` نص حر: لا أوزان ولا جدول لأنواع التقييم.
  - المواد الاختيارية لا يمكن تقييمها أبداً، وهذا مقصود في التصميم (`chk_assessments_mandatory_subject`).
  - `store()` للدرجات لا يتحقق من اكتمال إدخال كل الطلاب.
- **[مفقود]**
  - سلالم التقدير (حروف ونطاقات نسب مئوية).
  - أوزان التقييمات.
  - حساب النتائج الفصلية والنهائية، والمعدل التراكمي، والترتيب.
  - الشهادات وكشوف الدرجات وتوليد PDF (لا توجد حزمة PDF).
  - سير عمل نشر النتائج واعتمادها.
  - جداول الامتحانات والقاعات.
  - قواعد الترفيع بناءً على النتائج.

### 2.9 الرسوم الدراسية والفواتير والمدفوعات والخصومات والدفتر المالي

- **[مفقود] المجال بالكامل.** لا جداول، ولا نماذج، ولا مسارات، ولا صلاحيات.
- الأثر الوحيد ذو الصلة: العمودان `school_profile.currency_code` و`school_profile.tax_number`، وكلاهما غير قابل للتعبئة.

### 2.10 الإشعارات والإعلانات والتقارير والتصدير

- **[مفقود]**
  - لا يوجد جدول `notifications`، ولا أصناف `Notification`. السمة `Notifiable` موجودة على `User` لكنها غير مستخدمة.
  - لا قوالب بريد (`MAIL_MAILER=log`)، ولا رسائل نصية SMS.
  - لا إعلانات ولا مراسلات.
  - لا تقارير ولا لوحات معلومات.
  - لا تصدير CSV أو Excel أو PDF (لا توجد حزم لذلك).
  - الطوابير مهيأة (`QUEUE_CONNECTION=database`)، لكن لا توجد أصناف Job.

---

## 3. تدقيق مخطط قاعدة البيانات وسلامة Eloquent

### 3.1 جرد الجداول

| الجدول | الـ Migration | النموذج | الـ Factory | الـ Seeder |
|---|---|---|---|---|
| users | `0001_01_01_000000` | `User` | `UserFactory` | `DatabaseSeeder` (مستخدم تجريبي فقط) |
| password_reset_tokens، ‏sessions | `0001_01_01_000000` | — | — | — |
| cache، ‏cache_locks | `0001_01_01_000001` | — | — | — |
| jobs، ‏job_batches، ‏failed_jobs | `0001_01_01_000002` | — | — | — |
| school_profile | `2026_11_09_000001` | `SchoolProfile` | ✗ | ✗ |
| school_settings | `2026_11_09_000002` | **✗** (`DB::table`) | ✗ | ✗ |
| roles، ‏permissions، ‏role_user، ‏permission_role | `2026_11_09_000003` | `Role`، ‏`Permission` (بلا نماذج pivot) | ✗ | ✗ (تُملأ بأوامر CLI) |
| academic_years، ‏academic_terms | `2026_11_09_000004` | `AcademicYear`، ‏`AcademicTerm` | ✗ | ✗ |
| educational_stages، ‏grade_levels، ‏class_sections | `2026_11_09_000005` | `EducationalStage`، ‏`GradeLevel`، ‏`ClassSection` | ✗ | ✗ |
| subjects، ‏curriculum_subjects | `2026_11_09_000006` | `Subject`، ‏`CurriculumSubject` | ✗ | ✗ |
| teachers | `2026_11_09_000007` | `Teacher` | ✗ | ✗ |
| teacher_class_assignments | `2026_11_09_000008` | `TeacherClassAssignment` | ✗ | ✗ |
| guardians | `2026_11_09_000009` | `Guardian` | ✗ | ✗ |
| students | `2026_11_09_000010` | `Student` | ✗ | ✗ |
| guardian_student | `2026_11_09_000011` | **✗** (`DB::table`) | ✗ | ✗ |
| student_enrollments | `2026_11_09_000012` | `StudentEnrollment` | ✗ | ✗ |
| student_section_transfers | `2026_11_09_000013` | `StudentSectionTransfer` | ✗ | ✗ |
| school_periods | `2026_11_13_000001` | **✗** | ✗ | ✗ |
| weekly_timetable_entries | `2026_11_13_000002` | **✗** | ✗ | ✗ |
| attendance_sessions، ‏student_attendance_records، ‏student_attendance_corrections | `2026_11_13_000003` | **✗** | ✗ | ✗ |
| assessments | `2026_11_13_000004` | `Assessment` | ✗ | ✗ |
| student_marks، ‏student_mark_corrections | `2026_11_13_000005` (غير متتبَّع) | **✗** | ✗ | ✗ |

**تغطية الـ Factories والـ Seeders:**
- يوجد Factory واحد (`UserFactory`) وSeeder واحد.
- `DatabaseSeeder::run()` ينشئ المستخدم `test@example.com` بكلمة المرور `password` عبر `UserFactory`.
  - يجب ألا يُشغَّل هذا الـ Seeder أبداً على قاعدة بيانات مدرسة.
  - يتعارض مع شرط "العضو الوحيد" في `school:provision-admin`.
- لا يوجد Seeder لبيانات تجريبية أو مرجعية (المراحل، الصلاحيات، الإعدادات).

### 3.2 عدم تطابق العلاقات والنماذج

- **لا توجد أي علاقات Eloquent للمجال.**
  - العلاقات الوحيدة في `app/Models` هي: `User::roles()`، ‏`Role::users()`، ‏`Role::permissions()`، ‏`Permission::roles()`.
  - كل عمليات الربط استعلامات يدوية.
  - العلاقات المفقودة:
    - `AcademicYear` ← hasMany للفصول والشعب
    - `GradeLevel` ← belongsTo إلى `EducationalStage`
    - `ClassSection` ← belongsTo إلى السنة والصف
    - `Student` ← hasMany للتسجيلات، وbelongsToMany لأولياء الأمور
    - `Teacher` ← hasMany للتكليفات
    - `StudentEnrollment` ← belongsTo إلى الطالب والشعبة
    - `Assessment` ← belongsTo إلى المادة والشعبة
    - كل عمود `user_id` ← belongsTo إلى `User`
- **`$fillable` مفقود في:** `Role` و`Permission`.
- **`$casts` مفقود أو ناقص:**
  - `SchoolProfile`: بلا أي casts (يحتاج `is_active` و`establishment_year`).
  - `StudentEnrollment`: بلا casts عددية لأعمدة المفاتيح الأجنبية، فالمتحكمات تحوّل يدوياً بـ `(string)`.
  - `CurriculumSubject` و`Assessment` و`TeacherClassAssignment` و`Teacher` و`Student`: بلا casts عددية للمفاتيح الأجنبية.
  - في المقابل `AcademicTerm` و`ClassSection` و`GradeLevel` تحوّلها. هذا عدم اتساق يفرض تحويلات `(int)` و`(string)` يدوية في المتحكمات.
- **أعمدة لا تُكتب أبداً من طبقة التطبيق:**
  - `school_profile`: ‏`code`، ‏`establishment_year`، ‏`logo_path`، ‏`timezone`، ‏`currency_code`، ‏`locale`، ‏`tax_number`، ‏`license_number`، ‏`is_active`
  - `school_settings`: ‏`description` (بقية البيانات الوصفية ثابتة من ملف الإعدادات)
  - `academic_years.is_locked` و`academic_terms.is_locked` (تُقرأ ولا تُكتب)
  - `students`: ‏`user_id`، ‏`national_id`، ‏`birth_place`، ‏`nationality`، ‏`status` (قراءة فقط)
  - `teachers`: ‏`user_id`، ‏`is_active` (قراءة فقط)
  - `guardians`: ‏`user_id`، ‏`is_active` (قراءة فقط)
  - `guardian_student`: ‏`has_custody`، ‏`can_pickup`، ‏`is_active` (قراءة فقط)
  - `student_enrollments.notes`
  - `student_section_transfers.reason` (غير قابل للتعبئة وغير موجود في الطلب)
  - `class_sections.room_number` (يُكتب لكنه لا يُستخدم في الجدولة)

### 3.3 مخاطر سلامة البيانات

1. **تداخل السنوات والفصول الدراسية.** لا يوجد `EXCLUDE USING gist (daterange(...))` على `academic_years`، ولا على `academic_terms` لكل `academic_year_id`.
2. **انحراف تكليف المعلم عن الجدول الدراسي.**
   - تعديلات `teacher_class_assignments` غير مقيّدة مقابل `weekly_timetable_entries`.
   - المشغل `trg_weekly_timetable_assignment` موجود فقط على جدول الحصص.
   - `TeacherClassAssignmentController::update()` لا يجري أي فحص.
3. **تواريخ تكليف المعلم غير مربوطة بتواريخ السنة أو الفصل.** لا CHECK، ولا مفتاح أجنبي، ولا فحص في التطبيق.
4. **الأعمدة المكرّرة في `attendance_sessions` غير مربوطة بالحصة المصدر.**
   - `weekly_timetable_entry_id` و`school_period_id` و`teacher_class_assignment_id` مفاتيح أجنبية أحادية العمود.
   - الأعمدة `class_section_id` و`academic_term_id` و`teacher_id` و`subject_id` و`start_time` و`end_time` **لا** يتحقق مفتاح أجنبي مركّب من مطابقتها لسجل `weekly_timetable_entries` المشار إليه.
   - الاتساق يضمنه كود التطبيق فقط.
5. **`student_attendance_corrections` قابل للتعديل والحذف.** لا مشغل حماية، على خلاف `trg_protect_student_mark_corrections`.
6. **يُسمح بأكثر من معلم أساسي (`lead`)** في الوقت نفسه لكل (شعبة/مادة/فصل).
7. **`guardian_student.relationship_type`** بلا CHECK وبلا enum.
8. **إمكانية تكرار بريد المستخدم باختلاف حالة الأحرف.** القيد الفريد على `users.email` حسّاس لحالة الأحرف.
9. **فهارس مفقودة على أعمدة مفاتيح أجنبية أو أعمدة كثيرة الاستعلام:**
   - `student_enrollments.academic_year_id`:
     - `StudentEnrollmentController::index()` يفلتر بالسنة ويرتّب بالمعرّف.
     - الموجود فقط فهرسان: الجزئي `(student_id, academic_year_id) WHERE status='active'` و`(class_section_id, status)`.
   - `teacher_class_assignments`: يحتاج فهرس `(academic_year_id, grade_level_id, subject_id)` للمفتاح `fk_tca_curriculum`، وفهرس `academic_term_id`.
   - `curriculum_subjects.subject_id` و`curriculum_subjects.grade_level_id`. الأخير يتصدّر فقط داخل القيد الفريد الذي يبدأ بالسنة.
   - `class_sections.grade_level_id`: توجد فقط فهارس مركّبة تبدأ بالسنة، والدالة `hasActiveEnrollments()` تربط عليه.
   - `student_enrollments.grade_level_id`: `GradeLevelController::update()` يفلتر به.
   - `attendance_sessions.teacher_class_assignment_id` و`school_period_id` و`recorded_by_user_id`.
   - أعمدة مفاتيح أجنبية إلى `users` بنمط RESTRICT، كلها بلا فهارس:
     - `student_attendance_records.recorded_by_user_id`
     - `student_marks.recorded_by_user_id`
     - `student_mark_corrections.corrected_by_user_id`
     - `student_section_transfers.transferred_by_user_id`
   - ملاحظة: `guardian_student.guardian_id` مغطّى لأنه يتصدّر القيد `uq_guardian_student_pair`، فهو سليم.
10. **السجلات المحذوفة حذفاً مرناً تحتفظ بالقيود الفريدة العامة** (`students.student_number` و`teachers.employee_number` و`national_id`).
    - هذا مقصود بحسب التعليقات.
    - لا يوجد endpoint للحذف المرن أصلاً.

---

## 4. الثغرات الأمنية والأكواد الفارغة والديون التقنية

### 4.1 الأكواد الفارغة والكود الميت

- `TODO` و`FIXME` و`HACK` و`XXX`: **لا يوجد أي منها** في `app/` و`routes/` و`config/` و`database/` و`resources/` و`tests/`.
- `app/Providers/AppServiceProvider.php::register()`: فارغة (`//`).
- `app/Http/Controllers/Controller.php`: صنف أساسي مجرد فارغ.
- `routes/console.php`: يحتوي فقط أمر `inspire` الافتراضي.
- `resources/views/welcome.blade.php`: صفحة Laravel الافتراضية، تُقدَّم على `GET /` (`routes/web.php`).
- `tests/Feature/ExampleTest.php` و`tests/Unit/ExampleTest.php`: أمثلة افتراضية.
- **المرجع `route('login')` في `redirectGuestsTo(...)` داخل `bootstrap/app.php`:**
  - **لا يوجد مسار باسم `login`.**
  - هذا الكود ميت حالياً، لأن كل مسارات المدرسة تطابق قائمة JSON البيضاء.
  - لكن أي مسار محمي جديد خارج القائمة سيرمي `RouteNotFoundException`، أي خطأ 500.
- **فحوص ميتة (شروط لا يمكن الوصول إليها):**
  - كل فحوص `is_locked`.
  - كل فحوص `teacher->is_active`.
  - فحص `is_active` لولي الأمر في `linkStudent()`.
  - فحوص `status !== 'active'` للطالب، لأن الحالة لا يمكن أن تصبح غير نشطة عبر API.
- **فروع "الرموز القديمة"** في `EducationalStageController` و`GradeLevelController` و`ClassSectionController`: لا يمكن الوصول إليها عبر API.
- **سكربتات عشوائية متتبَّعة في git في جذر المستودع:** `preflight_phase_a.sql`، ‏`verify_task03_3.sql`، ‏`run_task03_3_verification.ps1`.
- **`.env.testing` يحتوي `APP_KEY` حقيقياً.** الملف مستثنى من git، لكنه موجود على القرص.

### 4.2 ثغرات التفويض والتحقق

- **لا يوجد تفويض على مستوى السجل في أي مكان.**
  - لا يوجد مجلد `app/Policies`، ولا تقييد بالملكية.
  - كل صلاحية عامة: أي مستخدم يملك `academic.attendance.manage` أو `academic.marks.manage` يستطيع الكتابة في كل الشعب ولكل الطلاب.
  - هذا غير ضار الآن (مدير واحد فقط).
  - **لكنه خطر IDOR وتصعيد صلاحيات بمجرد إضافة أدوار للمعلمين.**
- **فحص الدور المكتوب حرفياً** في `AssessmentRequest::authorize()` و`StudentMarkRequest::authorize()` يناقض نموذج الصلاحيات.
- **لا يوجد تعطيل للمستخدمين.** `AuthenticationController::login()` لا يستطيع رفض الحسابات المعطّلة.
- **تحديد المعدّل موجود في الدخول فقط.** لا يوجد وسيط `throttle` على أي مسار `api/*`، بما فيها endpoints الإدخال الجماعي للحضور والدرجات (500 سجل).
- **endpoints بلا FormRequest (تحقق يدوي فقط):**
  - كل دوال `index` و`show` (المعرّفات في المسار يُتحقق منها يدوياً).
  - `AcademicYearController::setCurrent()` و`AcademicTermController::setCurrent()` (فحص يدوي أن جسم الطلب فارغ).
  - `ClassSectionController::index()` (محلل يدوي لـ `QUERY_STRING` في `gradeFilter()`).
  - `afterId()` في 5 متحكمات (تحليل يدوي لنص الاستعلام الخام).
- **كشف بيانات شخصية:**
  - `StudentMarkController::corrections()` يعيد `corrected_by_user_id`.
  - تفاصيل أولياء الأمور والمعلمين يقرؤها أي حامل لصلاحية `*.view`، بلا تقييد على مستوى الحقول.
- **CSRF:**
  - كل المسارات التي تغيّر الحالة تعتمد على جلسة `web` مع رمز CSRF.
  - لا توجد آلية موثّقة لتمهيد الرمز في SPA، ولا إعداد CORS أو `statefulApi`.
- **لا يوجد سجل تدقيق لعمليات الإدارة**، باستثناء جداول النقل وتصحيحات الحضور وتصحيحات الدرجات.

### 4.3 مخاطر الأداء والأخطاء البرمجية

- **N+1:** لا توجد حالياً، لأنه لا توجد علاقات تُحمَّل كسولاً. كل قائمة تستخدم استعلاماً أو اثنين. `StudentAttendanceController::index()` يستخدم استعلامين مع `groupBy`، وهذا صحيح.
- **endpoints قوائم بلا ترقيم:**
  - `AcademicYearController::index` و`AcademicTermController::index`
  - `EducationalStageController::index` و`GradeLevelController::index` و`ClassSectionController::index`
  - `CurriculumSubjectController::index` و`TeacherClassAssignmentController::index`
  - `SchoolTimetableController::periods|timetable`
  - `AssessmentController::index` و`StudentMarkController::index|corrections` و`StudentAttendanceController::index`
- **أقفال `LOCK TABLE ... NOWAIT` عدوانية** في كل عمليات الكتابة تقريباً.
  - أمثلة: `StudentEnrollmentController::lockEnrollmentTables()` يقفل 6 جداول، و`TeacherClassAssignmentController::lockSectionContext()` يقفل 10 جداول.
  - الكتابات المتزامنة البريئة تعيد **409** بدل الانتظار.
  - العملاء يحتاجون منطق إعادة محاولة، والعمل الإداري الجماعي أو المتوازي سيواجه تعارضات زائفة متكررة.
- **ربط الأخطاء هشّ.** المطابقة بأسماء القيود كنصوص في `bootstrap/app.php` تعني أن إعادة تسمية أي قيد تحوّل استجابة 409 إلى 500 بصمت.
- **خطأ: تعديل تكليف المعلم يمكن أن يُبطل حصص الجدول القائمة** (§3.3 رقم 2). نتيجة لذلك يمكن تسجيل حضور لحصص لم يعد تكليفها يغطي التاريخ.
- **خطأ: إعداد `terms_count` غير مفروض** (§2.2).
- **خطأ: بريد الدخول حسّاس لحالة الأحرف** (§1.3).
- **الحسابات المالية:** لا تنطبق (لا توجد وحدة مالية).
- **حساب الدرجات آمن:** `BigDecimal` مع CHECK في قاعدة البيانات.
- **المعاملات:** كل كتابة على أكثر من جدول داخل `DB::transaction()`. تم التحقق في: النقل، إدخال وتعديل الحضور، إدخال وتعديل الدرجات، الملف الشخصي للمدرسة، الإعدادات. لم توجد ثغرات.

---

## 5. قائمة المهام التقنية مرتّبة حسب الأولوية والاعتمادية

### المرحلة 1: إصلاحات قاعدة البيانات، المصادقة، RBAC والبيانات الأساسية

1. **عمل الدرجات غير المحفوظ:** احفظه في commit أو اتخذ قراراً بشأنه. يشمل `StudentMarkController` و`StudentMarkRequest` و`HistoricalSectionEnrollment` والـ migration ‏`2026_11_13_000005` و`StudentMarkTest`. ثم شغّل الاختبارات كاملة على قاعدة الاختبار المعزولة عبر `school:test-migrate`.
2. **migration للبريد:** قيد فريد غير حسّاس لحالة الأحرف على `users.email` (`citext` أو فهرس فريد على `lower(email)`)، مع توحيد صيغة البريد في `LoginRequest`.
3. **migration لتعطيل المستخدمين:** عمود `users.is_active` (أو `disabled_at`)، وفرضه في `AuthenticationController::login()`.
4. **migration للتقويم:** قيود EXCLUDE تمنع تداخل `academic_years`، وتمنع تداخل `academic_terms` داخل كل سنة. أضف الفحص نفسه في `AcademicTermController::validateDates()`.
5. **migration لحماية تصحيحات الحضور:** مشغل يمنع تعديل `student_attendance_corrections`، على غرار `prevent_student_mark_history_mutation`.
6. **migration لربط جلسات الحضور بالحصة:**
   - مفتاح أجنبي مركّب من `attendance_sessions` إلى `weekly_timetable_entries` على الأعمدة: `(id, academic_year_id, academic_term_id, class_section_id, teacher_class_assignment_id, teacher_id, subject_id, school_period_id, start_time, end_time)`.
   - مع قيد UNIQUE مطابق على جدول الحصص.
7. **migration للفهارس:** أضف الفهارس المفقودة المذكورة في §3.3 رقم 9.
8. **الـ Seeders:**
   - احذف المستخدم التجريبي من `DatabaseSeeder`.
   - أضف Seeders مرجعية idempotent وآمنة على قواعد بيانات المدارس: المراحل، وكتالوج الصلاحيات عبر الأمر الموجود، والإعدادات الافتراضية.
9. **استبدل `route('login')`** في `bootstrap/app.php باستجابة JSON للزائر غير المسجّل.
10. **إعادة تصميم RBAC:**
    - أضف الأدوار: `teacher`، ‏`registrar`، ‏`accountant`، ‏`guardian`، ‏`student`.
    - أزل شرط "العضو الوحيد" من `UpgradeSchoolPermissionsCommand` و`ProvisionSchoolAdministratorCommand`.
    - أضف `$fillable` إلى `Role` و`Permission`.
    - أضف API لإدارة المستخدمين والأدوار مع FormRequests.
11. **أزل فحص `school_admin` المكتوب حرفياً** من `AssessmentRequest::authorize()` و`StudentMarkRequest::authorize()`.
12. **أضف Policies بتقييد على مستوى السجل:** المعلم يعمل فقط على الشعب والمواد التي يغطيها تكليف نشط له.
13. **أضف endpoints** لإعادة تعيين كلمة المرور، وتغييرها، وإدارة الجلسات.
14. **أضف وسيط `throttle`** لكل مجموعات `api/*`.
15. **اجعل حالة القفل قابلة للكتابة:**
    - `PUT .../years/{id}/lock` و`.../terms/{id}/lock`، ومعهما فك القفل.
    - بصلاحيات مخصّصة لذلك.
16. **ملف المدرسة:**
    - اكشف الحقول `code`، ‏`establishment_year`، ‏`timezone`، ‏`currency_code`، ‏`locale`، ‏`tax_number`، ‏`license_number`.
    - أضف رفع الشعار (قرص ملفات مع تحقق).
17. **الإعدادات:**
    - أنشئ نموذج `SchoolSetting` وسجلاً عاماً للإعدادات المُنمّطة.
    - افرض `academic.terms_count` في `AcademicTermController::store()`.
18. **إعادة هيكلة عامة:**
    - استخرج دوال المعرّفات والترقيم والاستجابة المشتركة (Trait أو متحكم أساسي).
    - وحّد تسلسل المعرّفات (نصوص في كل مكان).
    - انقل ربط القيود بأكواد HTTP إلى صنف سجل واحد.

### المرحلة 2: البنية الأكاديمية، الطلاب، المعلمون والجدولة

19. **أضف علاقات Eloquent** لكل نماذج المجال (§3.2)، مع casts عددية موحّدة للمفاتيح الأجنبية.
20. **الطلاب:**
    - اجعل `status` و`national_id` و`birth_place` و`nationality` قابلة للكتابة، مع قواعد FormRequest.
    - أضف بحثاً وفلترة (بالاسم، الرقم، الحالة).
    - أضف endpoint للأرشفة (حذف مرن).
21. **القبول:** جدول طلبات الالتحاق، وآلة حالات، ورفع مستندات، وتحويل الطلب إلى طالب مع تسجيل.
22. **endpoints دورة حياة التسجيل:**
    - الانسحاب والإيقاف وإعادة التفعيل، مع `end_date` و`notes`.
    - تفعيل أنواع التسجيل `transfer_external` و`re_enrollment` و`repeater`.
    - endpoint لكشف أسماء طلاب الشعبة.
    - فلتر التسجيلات حسب الشعبة أو الصف.
23. **الترفيع في نهاية السنة:**
    - خدمة جماعية تنشئ تسجيلات السنة التالية (ترفيع، إعادة، تخرّج) داخل معاملة واحدة.
    - تعتمد على البند 22 وعلى البند 33 في المرحلة 3.
24. **أولياء الأمور:**
    - تعديل الربط وتعطيله، وتعيين `has_custody` و`can_pickup`.
    - جعل `is_active` لولي الأمر قابلاً للكتابة.
    - endpoint من الطالب إلى أولياء أموره.
    - تقييد `relationship_type` بـ CHECK و`Rule::in`.
    - ربط `user_id` للبوابة (يعتمد على البند 10).
25. **المعلمون:**
    - جعل `is_active` قابلاً للكتابة. التعطيل يجب أن يفحص التكليفات النشطة وحصص الجدول.
    - السماح بتصحيح `national_id`.
    - ربط `user_id` (يعتمد على البند 10).
26. **الموظفون:** كيان للموظفين غير المعلمين، مع الأقسام والمسميات الوظيفية.
27. **القاعات:**
    - جدول `rooms`.
    - مفتاح أجنبي إليه من `class_sections` ومن حصص الجدول.
    - قيد EXCLUDE للغرف في الجدول الدراسي.
28. **تكليفات المعلمين:**
    - التحقق من وقوع التواريخ ضمن السنة والفصل.
    - منع تغيير `end_date` أو `is_active` إذا كان سيكشف حصصاً قائمة في `weekly_timetable_entries` (فحص في التطبيق + مشغل على `teacher_class_assignments`).
    - قيد يسمح بمعلم أساسي نشط واحد فقط.
    - عرض من منظور المعلم.
29. **الجدول الدراسي:**
    - endpoints لحذف الحصص الأسبوعية والحصص الزمنية (تُمنع عند وجود حضور).
    - عرض جدول المعلم وعرض المدرسة كاملة.
    - فرض النصاب `weekly_periods`.
    - نسخ الجدول إلى الفصل التالي.
30. **التقويم:** جدول للعطل والأيام غير الدراسية، يفرضه نظاما الحضور والتقييمات.
31. **الترقيم:** أضف ترقيماً لكل endpoints القوائم غير المحدودة المذكورة في §4.3.

### المرحلة 3: الحضور، الاختبارات والتقدير، وإدارة الرسوم والمالية

32. **الحضور:**
    - endpoint لسجل التصحيحات.
    - التحقق في `StudentAttendanceController::store()` من أن تكليف المعلم نشط ويغطي تاريخ الحضور.
    - تفويض مقيّد بالمعلم (البند 12).
    - نمط الحضور اليومي.
    - ملخصات لكل طالب وشعبة وشهر.
    - حضور الموظفين.
33. **التقدير:**
    - جدول سلالم التقدير (نطاقات ودرجات نجاح).
    - جدول لأنواع وأوزان التقييمات يحل محل `category` الحر.
    - `show` و`delete` للتقييم (الحذف ممنوع عند وجود درجات).
    - فحص اكتمال إدخال الدرجات.
34. **النتائج:**
    - خدمة تجميع للنتائج الفصلية والنهائية (موزونة، بحساب `numeric`).
    - الترتيب والنجاح والرسوب.
    - سير عمل لنشر النتائج واعتمادها، مع لقطة مقفلة.
35. **الشهادات وكشوف الدرجات:**
    - حزمة PDF وقوالب تدعم العربية واتجاه RTL.
    - endpoint تحميل لكل طالب وفصل وسنة.
36. **المالية (المخطط أولاً):**
    - الجداول: `fee_categories`، ‏`fee_structures` (سنة × صف)، ‏`student_fee_assignments`، ‏`discounts`/`scholarships`، ‏`invoices`، ‏`invoice_lines`، ‏`payments`، ‏`payment_allocations`، ‏`refunds`.
    - جدول `ledger_entries` للإضافة فقط، مع مشغل حماية من التعديل.
    - أعمدة مالية `numeric(14,2)` مع `CHECK >= 0`، واستخدام `school_profile.currency_code`.
37. **منطق المالية:**
    - خدمة توليد الفواتير، وتخصيص المدفوعات، وتطبيق الخصومات، كلها داخل `DB::transaction()` مع أقفال على الصفوف.
    - ترقيم الإيصالات عبر sequence.
    - endpoints للأرصدة وكشوف الحساب.
38. **صلاحيات المالية:** صلاحيات `finance.*` ودور `accountant` (يعتمد على البند 10).

### المرحلة 4: التحصين الأمني، الـ Seeders، التقارير والاختبارات

39. **الإشعارات:**
    - جدول `notifications`.
    - قنوات بريد وSMS.
    - Jobs في الطابور لتنبيهات الغياب، ونشر النتائج، وتذكيرات الرسوم.
40. **وحدة الإعلانات والمراسلات:** على مستوى المدرسة، والشعبة، وولي الأمر.
41. **التقارير والتصدير:**
    - حزمة Excel/CSV.
    - تقارير التسجيل، والحضور، والدرجات، والمالية.
    - endpoint لتجميعات لوحة المعلومات.
42. **سجل تدقيق** لكل عمليات الكتابة الإدارية (المنفّذ، الكيان، القيمة قبل وبعد)، عبر Observer لأحداث النماذج أو مشغلات قاعدة البيانات.
43. **الواجهة الأمامية:**
    - اختيار تقنية الواجهة وبناؤها؛ المستودع لا يحتوي أي واجهة حالياً.
    - مصادقة SPA يجب أن تستخدم تدفق الجلسة/CSRF الحالي مع تمهيد موثّق لـ `XSRF-TOKEN`، أو تستخدم Sanctum.
44. **Factories وبيانات تجريبية:** Factories لكل نماذج المجال، وSeeder لبيانات تجريبية محصور في `APP_ENV=local` و`testing`.
45. **الاختبارات:**
    - اختبارات Policies وIDOR لكل دور.
    - اختبارات للقيود الجديدة: التداخل، انحراف تكليف المعلم عن الجدول، عدم قابلية تعديل تصحيحات الحضور.
    - ثوابت المالية.
    - اختبارات التزامن لمسارات NOWAIT التي تعيد 409.
    - حذف اختبارات `ExampleTest` الافتراضية.
46. **التشغيل:**
    - حذف أو نقل سكربتات SQL وPowerShell العشوائية من جذر المستودع.
    - تحديد سياسة الأقفال لعمليات الكتابة التي يواجهها المستخدم: NOWAIT أو `lock_timeout`.
    - توثيق النشر لكل قاعدة بيانات مدرسة (حسب القاعدة 2 في `AGENTS.md`).
