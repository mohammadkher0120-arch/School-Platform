<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills a development database with one realistic sample school: a current academic year with two terms, two stages,
 * four grades with two sections each, subjects and curriculum, teachers with timetables, 64 students with guardians,
 * a week of daily attendance, two assessments with marks, a grading scale and fee structures.
 *
 * It refuses to run outside the local and testing environments, and it is idempotent: each row is found by its natural
 * key and created only when missing, so a second run changes nothing. Login accounts are created for the teachers and
 * the first guardians. Their password is DEMO_SEED_PASSWORD when set, and a random one nobody knows otherwise.
 */
class DemoSchoolSeeder extends Seeder
{
    public const ENVIRONMENTS = ['local', 'testing'];

    private const YEAR_START = '2026-09-01';

    private const YEAR_END = '2027-06-30';

    /** @var list<array{0: string, 1: string, 2: string, 3: int}> stage code, grade code, Arabic name, order within the stage */
    private const GRADES = [
        ['PRIMARY', 'G1', 'الصف الأول', 1], ['PRIMARY', 'G2', 'الصف الثاني', 2], ['PRIMARY', 'G3', 'الصف الثالث', 3], ['MIDDLE', 'G7', 'الصف السابع', 1],
    ];

    /** @var array<string, string> */
    private const SUBJECTS = ['ARB' => 'اللغة العربية', 'MATH' => 'الرياضيات', 'SCI' => 'العلوم', 'ENG' => 'اللغة الإنجليزية', 'ISL' => 'التربية الإسلامية'];

    private const STUDENTS_PER_SECTION = 8;

    /** Sunday to Thursday, as ISO weekdays. */
    private const WEEK = [7, 1, 2, 3, 4];

    private const PERIODS = [['08:00', '08:45'], ['08:50', '09:35'], ['09:40', '10:25'], ['10:45', '11:30'], ['11:35', '12:20'], ['12:25', '13:10']];

    private string $passwordHash;

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            throw new RuntimeException('The demo school can only be seeded in the '.implode(' and ', self::ENVIRONMENTS).' environments.');
        }
        $this->passwordHash = Hash::make((string) (config('school_demo.password') ?: Str::random(32)));

        DB::transaction(function (): void {
            $year = $this->year();
            $terms = $this->terms($year);
            $sections = $this->structure($year);
            $subjects = $this->subjects($year, $sections);
            $teachers = $this->teachers($subjects);
            $this->assignments($year, $sections, $subjects, $teachers);
            $this->students($year, $sections);
            $this->timetable($year, $terms[1], $sections, $subjects, $teachers);
            $this->attendance($year, $terms[1], $sections, $teachers[0]['user']);
            $this->marks($year, $terms[1], $sections, $subjects, $teachers[0]['user']);
            $this->fees($year, $sections);
        });
    }

    /**
     * The row matching the keys, created from keys and values when there is none.
     *
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $values
     */
    private function find(string $table, array $keys, array $values = []): int
    {
        $row = DB::table($table)->where($keys)->first(['id']);

        return $row !== null ? (int) $row->id : (int) DB::table($table)->insertGetId($keys + $values);
    }

    private function year(): int
    {
        DB::table('school_profile')->updateOrInsert(['id' => 1], ['name' => 'مدرسة النور النموذجية', 'code' => 'DEMO', 'currency_code' => 'JOD', 'country_code' => 'JO', 'city' => 'عمّان']);
        $hasCurrent = DB::table('academic_years')->where('is_current', true)->exists();

        return $this->find('academic_years', ['name' => '2026/2027'], ['start_date' => self::YEAR_START, 'end_date' => self::YEAR_END, 'is_current' => ! $hasCurrent, 'is_locked' => false]);
    }

    /** @return array<int, int> term order => id */
    private function terms(int $year): array
    {
        $terms = [];
        foreach ([1 => ['الفصل الأول', 'First term', '2026-09-01', '2026-12-31'], 2 => ['الفصل الثاني', 'Second term', '2027-01-10', '2027-05-31']] as $order => [$ar, $en, $start, $end]) {
            $terms[$order] = $this->find('academic_terms', ['academic_year_id' => $year, 'term_order' => $order], ['name_ar' => $ar, 'name_en' => $en, 'start_date' => $start, 'end_date' => $end]);
        }

        return $terms;
    }

    /**
     * Stages, grades, rooms and sections.
     *
     * @return array<string, int> "G1-A" => section id
     */
    private function structure(int $year): array
    {
        $stages = [];
        foreach (['PRIMARY' => ['المرحلة الأساسية', 1], 'MIDDLE' => ['المرحلة المتوسطة', 2]] as $code => [$name, $order]) {
            $stages[$code] = $this->find('educational_stages', ['code' => $code], ['name_ar' => $name, 'display_order' => $order]);
        }
        $sections = [];
        foreach (self::GRADES as [$stage, $code, $name, $order]) {
            $grade = $this->find('grade_levels', ['educational_stage_id' => $stages[$stage], 'code' => $code], ['name_ar' => $name, 'level_order' => $order]);
            foreach (['A' => 'أ', 'B' => 'ب'] as $letter => $label) {
                $room = $this->find('rooms', ['code' => "R-{$code}{$letter}"], ['name_ar' => "قاعة {$name} {$label}", 'room_type' => 'classroom', 'capacity' => 30]);
                $sections["{$code}-{$letter}"] = $this->find('class_sections', ['academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => $letter], [
                    'name_ar' => "{$name} - شعبة {$label}", 'capacity' => 30, 'gender' => 'mixed', 'is_active' => true, 'room_id' => $room,
                ]);
            }
        }

        return $sections;
    }

    /**
     * Subjects, and the curriculum of every grade.
     *
     * @param  array<string, int>  $sections
     * @return array<string, int> subject code => id
     */
    private function subjects(int $year, array $sections): array
    {
        $subjects = [];
        foreach (self::SUBJECTS as $code => $name) {
            $subjects[$code] = $this->find('subjects', ['code' => $code], ['name_ar' => $name, 'is_active' => true]);
        }
        foreach (array_unique(DB::table('class_sections')->whereIn('id', $sections)->pluck('grade_level_id')->all()) as $grade) {
            foreach ($subjects as $subject) {
                $this->find('curriculum_subjects', ['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $subject], ['weekly_periods' => 5, 'is_elective' => false]);
            }
        }

        return $subjects;
    }

    /**
     * One teacher per subject, each with a login account.
     *
     * @param  array<string, int>  $subjects
     * @return list<array{id: int, user: int}>
     */
    private function teachers(array $subjects): array
    {
        $role = Role::query()->where('name', 'teacher')->first();
        $teachers = [];
        foreach (array_keys($subjects) as $index => $code) {
            $number = $index + 1;
            $user = $this->account("demo.teacher{$number}@school.test", "معلم {$number}");
            $role?->users()->syncWithoutDetaching([$user]);
            $teachers[] = [
                'id' => $this->find('teachers', ['employee_number' => sprintf('DEMO-T%02d', $number)], [
                    'user_id' => $user, 'name_ar' => 'معلم '.self::SUBJECTS[$code], 'name_en' => "Teacher {$number}", 'national_id' => sprintf('DEMO-TN%02d', $number),
                    'gender' => $number % 2 === 0 ? 'female' : 'male', 'is_active' => true, 'hire_date' => '2020-09-01',
                ]),
                'user' => $user,
            ];
        }

        return $teachers;
    }

    private function account(string $email, string $name): int
    {
        return $this->find('users', ['email' => $email], ['name' => $name, 'password' => $this->passwordHash, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Every section has the teacher of each subject as lead.
     *
     * @param  array<string, int>  $sections
     * @param  array<string, int>  $subjects
     * @param  list<array{id: int, user: int}>  $teachers
     */
    private function assignments(int $year, array $sections, array $subjects, array $teachers): void
    {
        foreach ($sections as $section) {
            $grade = DB::table('class_sections')->where('id', $section)->value('grade_level_id');
            foreach (array_values($subjects) as $index => $subject) {
                $this->find('teacher_class_assignments', ['class_section_id' => $section, 'subject_id' => $subject, 'role_in_class' => 'lead'], [
                    'academic_year_id' => $year, 'grade_level_id' => $grade, 'teacher_id' => $teachers[$index]['id'], 'start_date' => self::YEAR_START, 'is_active' => true,
                ]);
            }
        }
    }

    /**
     * Students with their guardians and enrollments. The first guardians get login accounts.
     *
     * @param  array<string, int>  $sections
     */
    private function students(int $year, array $sections): void
    {
        $role = Role::query()->where('name', 'guardian')->first();
        $sequence = 0;
        foreach ($sections as $section) {
            $grade = DB::table('class_sections')->where('id', $section)->value('grade_level_id');
            foreach (range(1, self::STUDENTS_PER_SECTION) as $ignored) {
                $sequence++;
                $number = sprintf('%04d', $sequence);
                $female = $sequence % 2 === 0;
                $student = $this->find('students', ['student_number' => "DEMO-S{$number}"], [
                    'name_ar' => ($female ? 'طالبة ' : 'طالب ').$number, 'name_en' => "Student {$number}", 'national_id' => "DEMO-SN{$number}",
                    'gender' => $female ? 'female' : 'male', 'birth_date' => (2016 - intdiv($sequence - 1, 16)).'-0'.(1 + $sequence % 9).'-15', 'admission_date' => self::YEAR_START, 'status' => 'active',
                ]);
                $user = $sequence <= 3 ? $this->account("demo.guardian{$sequence}@school.test", "ولي أمر {$number}") : null;
                if ($user !== null) {
                    $role?->users()->syncWithoutDetaching([$user]);
                }
                $guardian = $this->find('guardians', ['national_id' => "DEMO-GN{$number}"], [
                    'user_id' => $user, 'name_ar' => 'ولي أمر '.$number, 'name_en' => "Guardian {$number}", 'primary_phone' => '0790'.sprintf('%06d', $sequence),
                    'email' => "guardian{$number}@school.test", 'is_active' => true,
                ]);
                $this->find('guardian_student', ['guardian_id' => $guardian, 'student_id' => $student], [
                    'relationship_type' => 'father', 'is_primary_contact' => true, 'is_emergency_contact' => true, 'has_custody' => true, 'can_pickup' => true, 'is_active' => true,
                ]);
                $this->find('student_enrollments', ['student_id' => $student, 'academic_year_id' => $year], [
                    'grade_level_id' => $grade, 'class_section_id' => $section, 'enrollment_date' => self::YEAR_START, 'enrollment_type' => 'new_admission', 'status' => 'active',
                ]);
            }
        }
    }

    /**
     * Six periods, and the first grade's two sections: one lesson per subject and day. Section B runs one period after
     * section A, so a teacher is never in two rooms at once.
     *
     * @param  array<string, int>  $sections
     * @param  array<string, int>  $subjects
     * @param  list<array{id: int, user: int}>  $teachers
     */
    private function timetable(int $year, int $term, array $sections, array $subjects, array $teachers): void
    {
        $dates = DB::table('academic_terms')->where('id', $term)->first(['start_date', 'end_date']);
        $periods = [];
        foreach (self::PERIODS as $index => [$start, $end]) {
            $periods[$index + 1] = $this->find('school_periods', ['academic_term_id' => $term, 'period_number' => $index + 1], ['academic_year_id' => $year, 'start_time' => $start, 'end_time' => $end]);
        }
        foreach (['G1-A' => 1, 'G1-B' => 2] as $key => $offset) {
            foreach (array_values($subjects) as $index => $subject) {
                $assignment = DB::table('teacher_class_assignments')->where('class_section_id', $sections[$key])->where('subject_id', $subject)->where('role_in_class', 'lead')->value('id');
                [$start, $end] = self::PERIODS[$index + $offset - 1];
                foreach (self::WEEK as $weekday) {
                    $this->find('weekly_timetable_entries', ['academic_term_id' => $term, 'class_section_id' => $sections[$key], 'school_period_id' => $periods[$index + $offset], 'weekday' => $weekday], [
                        'academic_year_id' => $year, 'teacher_class_assignment_id' => $assignment, 'teacher_id' => $teachers[$index]['id'], 'subject_id' => $subject,
                        'start_time' => $start, 'end_time' => $end, 'term_start_date' => $dates->start_date, 'term_end_date' => $dates->end_date,
                    ]);
                }
            }
        }
    }

    /**
     * The first week of the term for the first grade: mostly present, with a few absences and late arrivals.
     *
     * @param  array<string, int>  $sections
     */
    private function attendance(int $year, int $term, array $sections, int $recorder): void
    {
        foreach (['G1-A', 'G1-B'] as $key) {
            $enrollments = DB::table('student_enrollments')->where('class_section_id', $sections[$key])->where('academic_year_id', $year)->orderBy('student_id')->get(['id', 'student_id']);
            foreach (['2026-09-06', '2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10'] as $day => $date) {
                foreach ($enrollments as $index => $enrollment) {
                    $status = match (($index + $day) % 9) {
                        0 => 'absent',
                        4 => 'late',
                        default => 'present',
                    };
                    DB::table('daily_attendance_records')->insertOrIgnore([
                        'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $sections[$key], 'student_enrollment_id' => $enrollment->id,
                        'student_id' => $enrollment->student_id, 'attendance_date' => $date, 'status' => $status, 'recorded_by_user_id' => $recorder,
                    ]);
                }
            }
        }
    }

    /**
     * A grading scale, an exam type with its weight, and exams in Arabic and mathematics for the first section, with marks.
     *
     * @param  array<string, int>  $sections
     * @param  array<string, int>  $subjects
     */
    private function marks(int $year, int $term, array $sections, array $subjects, int $recorder): void
    {
        $scale = $this->find('grading_scales', ['code' => 'STD'], ['name_ar' => 'السلم المعتمد', 'pass_percentage' => '50.00', 'is_default' => ! DB::table('grading_scales')->where('is_default', true)->exists(), 'is_active' => true]);
        foreach ([['F', '0.00', '49.99'], ['D', '50.00', '59.99'], ['C', '60.00', '69.99'], ['B', '70.00', '79.99'], ['A', '80.00', '100.00']] as [$label, $min, $max]) {
            $this->find('grading_scale_bands', ['grading_scale_id' => $scale, 'label' => $label], ['min_percentage' => $min, 'max_percentage' => $max]);
        }
        $type = $this->find('assessment_types', ['code' => 'EXAM'], ['name_ar' => 'اختبار', 'name_en' => 'Exam', 'is_active' => true]);
        $section = DB::table('class_sections')->where('id', $sections['G1-A'])->first(['grade_level_id']);
        $dates = DB::table('academic_terms')->where('id', $term)->first(['start_date', 'end_date']);
        $enrollments = DB::table('student_enrollments')->where('class_section_id', $sections['G1-A'])->where('academic_year_id', $year)->orderBy('student_id')->get(['id', 'student_id']);

        foreach (['ARB' => '2026-10-18', 'MATH' => '2026-10-15'] as $code => $date) {
            $subject = $subjects[$code];
            $this->find('assessment_weights', ['academic_term_id' => $term, 'grade_level_id' => $section->grade_level_id, 'subject_id' => $subject, 'assessment_type_id' => $type], ['academic_year_id' => $year, 'weight' => '100.00']);
            $assessment = $this->find('assessments', ['class_section_id' => $sections['G1-A'], 'subject_id' => $subject, 'title' => 'اختبار منتصف الفصل'], [
                'academic_year_id' => $year, 'academic_term_id' => $term, 'grade_level_id' => $section->grade_level_id, 'term_start_date' => $dates->start_date, 'term_end_date' => $dates->end_date,
                'scheduled_date' => $date, 'maximum_score' => '100', 'category' => 'exam', 'assessment_type_id' => $type,
            ]);
            foreach ($enrollments as $index => $enrollment) {
                $this->find('student_marks', ['assessment_id' => $assessment, 'student_id' => $enrollment->student_id], [
                    'student_enrollment_id' => $enrollment->id, 'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $sections['G1-A'],
                    'grade_level_id' => $section->grade_level_id, 'subject_id' => $subject, 'scheduled_date' => $date, 'maximum_score' => '100', 'status' => 'graded',
                    'score' => (string) (55 + ($index * 7 + strlen($code) * 5) % 45), 'recorded_by_user_id' => $recorder,
                ]);
            }
        }
    }

    /**
     * Tuition and books for every grade, and an optional bus fee.
     *
     * @param  array<string, int>  $sections
     */
    private function fees(int $year, array $sections): void
    {
        $categories = [];
        foreach (['TUITION' => ['الرسوم الدراسية', true], 'BOOKS' => ['الكتب', true], 'BUS' => ['النقل', false]] as $code => [$name, $mandatory]) {
            $categories[$code] = [$this->find('fee_categories', ['code' => $code], ['name_ar' => $name, 'is_active' => true]), $mandatory];
        }
        foreach (array_values(array_unique(DB::table('class_sections')->whereIn('id', $sections)->pluck('grade_level_id')->all())) as $index => $grade) {
            foreach (['TUITION' => 600 + $index * 50, 'BOOKS' => 45, 'BUS' => 120] as $code => $amount) {
                $this->find('fee_structures', ['academic_year_id' => $year, 'grade_level_id' => $grade, 'fee_category_id' => $categories[$code][0]], [
                    'amount' => number_format($amount, 2, '.', ''), 'is_mandatory' => $categories[$code][1], 'is_active' => true,
                ]);
            }
        }
    }
}
