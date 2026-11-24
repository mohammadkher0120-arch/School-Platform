<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8">@include('reports._style')</head>
<body>
    <h1>{{ $school->name }}</h1>
    <h2>{{ $row->kind === 'final' ? 'الشهادة السنوية' : 'شهادة '.$row->term_name }} — {{ $row->year_name }}</h2>

    <table class="info">
        <tr><td>اسم الطالب: {{ $student->name_ar }}</td><td>رقم الطالب: {{ $student->student_number }}</td></tr>
        <tr><td>الصف: {{ $row->grade_name }}</td><td>الشعبة: {{ $row->section_name }}</td></tr>
    </table>

    <table>
        <thead><tr><th>المادة</th><th>النسبة المئوية</th><th>التقدير</th><th>النتيجة</th></tr></thead>
        <tbody>
        @foreach ($subjects as $subject)
            <tr>
                <td class="name">{{ $subject->name_ar }}</td>
                <td>{{ $subject->percentage === null ? '—' : number_format((float) $subject->percentage, 2) }}</td>
                <td>{{ $subject->letter ?? '—' }}</td>
                <td class="{{ $subject->passed === null ? '' : ($subject->passed ? 'pass' : 'fail') }}">{{ $subject->passed === null ? '—' : ($subject->passed ? 'ناجح' : 'راسب') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table>
        <tr>
            <th>المعدل</th><td>{{ $row->average_percentage === null ? '—' : number_format((float) $row->average_percentage, 2) }}%</td>
            <th>التقدير</th><td>{{ $row->letter ?? '—' }}</td>
            <th>الترتيب</th><td>{{ $row->rank ?? '—' }} / {{ $row->students_count }}</td>
            <th>النتيجة</th><td class="{{ $row->passed ? 'pass' : 'fail' }}">{{ $row->passed ? 'ناجح' : 'راسب' }}</td>
        </tr>
    </table>

    <h3>سلم التقدير (النجاح من {{ number_format((float) $row->pass_percentage, 2) }}%)</h3>
    <table>
        <tr>@foreach ($scale['bands'] as $band)<th>{{ $band['label'] }}</th>@endforeach</tr>
        <tr>@foreach ($scale['bands'] as $band)<td>{{ number_format((float) $band['min'], 2) }} – {{ number_format((float) $band['max'], 2) }}</td>@endforeach</tr>
    </table>

    <div class="footer">تاريخ الإصدار: {{ $generatedAt }}</div>
</body>
</html>
