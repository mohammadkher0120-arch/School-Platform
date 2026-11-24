<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8">@include('reports._style')</head>
<body>
    <h1>{{ $school->name }}</h1>
    <h2>السجل الأكاديمي</h2>

    <table class="info">
        <tr><td>اسم الطالب: {{ $student->name_ar }}</td><td>رقم الطالب: {{ $student->student_number }}</td></tr>
        @if ($student->birth_date)<tr><td colspan="2">تاريخ الميلاد: {{ $student->birth_date }}</td></tr>@endif
    </table>

    @foreach ($years as $rows)
        <h3>العام الدراسي {{ $rows->first()->year_name }} — {{ $rows->first()->grade_name }}</h3>
        <table>
            <thead><tr><th>الفترة</th><th>المعدل</th><th>التقدير</th><th>الترتيب</th><th>النتيجة</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="name">{{ $row->kind === 'final' ? 'النتيجة السنوية' : $row->term_name }}</td>
                    <td>{{ $row->average_percentage === null ? '—' : number_format((float) $row->average_percentage, 2) }}</td>
                    <td>{{ $row->letter ?? '—' }}</td>
                    <td>{{ $row->rank ?? '—' }} / {{ $row->students_count }}</td>
                    <td class="{{ $row->passed ? 'pass' : 'fail' }}">{{ $row->passed ? 'ناجح' : 'راسب' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        @php($closing = $rows->firstWhere('kind', 'final') ?? $rows->last())
        <table>
            <thead><tr><th>المادة</th><th>النسبة المئوية</th><th>التقدير</th></tr></thead>
            <tbody>
            @foreach ($subjects->get($closing->publication_id, collect()) as $subject)
                <tr><td class="name">{{ $subject->name_ar }}</td><td>{{ $subject->percentage === null ? '—' : number_format((float) $subject->percentage, 2) }}</td><td>{{ $subject->letter ?? '—' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endforeach

    <div class="footer">تاريخ الإصدار: {{ $generatedAt }}</div>
</body>
</html>
