<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Report Card — {{ $student->full_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 20px; }
        .header { border-bottom: 3px solid {{ $tenant->primary_color ?? '#1E40AF' }}; padding-bottom: 12px; margin-bottom: 16px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: middle; width: 70%; }
        .header-right { display: table-cell; vertical-align: middle; text-align: right; width: 30%; }
        .school-name { font-size: 18px; font-weight: bold; color: {{ $tenant->primary_color ?? '#1E40AF' }}; margin: 0; }
        .term-title { font-size: 13px; font-weight: bold; margin-top: 4px; color: #374151; }
        .box { border: 1px solid #d1d5db; border-radius: 6px; padding: 10px; margin-bottom: 14px; background: #f9fafb; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        th { background-color: #f3f4f6; font-weight: bold; font-size: 10px; text-transform: uppercase; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .summary-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-grid td { border: 1px solid #d1d5db; padding: 8px; text-align: center; background: #eff6ff; }
        .signatures { width: 100%; margin-top: 36px; border: none; }
        .signatures td { border: none; text-align: center; width: 33%; padding-top: 24px; }
        .sig-line { border-top: 1px solid #6b7280; width: 75%; margin: 0 auto 4px auto; }
        .legend { font-size: 9px; color: #4b5563; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <h1 class="school-name">{{ $tenant->school_name }}</h1>
            <div class="term-title">Academic Report Card — {{ $term->name }} ({{ $term->academicYear?->name }})</div>
        </div>
        <div class="header-right">
            <strong>Status:</strong> {{ strtoupper($result->result_status) }}<br>
            <span>Compiled: {{ $result->compiled_at?->format('d M Y') }}</span>
        </div>
    </div>

    <div class="box">
        <table style="margin-bottom: 0; border: none;">
            <tr>
                <td style="border: none; padding: 2px 4px;"><strong>Student Name:</strong> {{ $student->full_name }}</td>
                <td style="border: none; padding: 2px 4px;"><strong>Admission No:</strong> {{ $student->admission_number }}</td>
            </tr>
            <tr>
                <td style="border: none; padding: 2px 4px;"><strong>Class &amp; Section:</strong> {{ $section?->schoolClass?->name }} — {{ $section?->name }}</td>
                <td style="border: none; padding: 2px 4px;"><strong>DOB:</strong> {{ $student->dob?->format('d M Y') ?? '-' }}</td>
            </tr>
        </table>
    </div>

    <table>
        <thead>
            <tr>
                <th>Subject</th>
                <th class="text-right">Theory</th>
                <th class="text-right">Practical</th>
                <th class="text-right">Weighted Total</th>
                <th class="text-right">Max Marks</th>
                <th class="text-center">Grade</th>
                <th>Remark</th>
            </tr>
        </thead>
        <tbody>
            @foreach($subjectRows as $row)
                <tr>
                    <td><strong>{{ $row['subject_name'] }}</strong> <span style="color:#6b7280; font-size:9px;">({{ $row['subject_code'] }})</span></td>
                    <td class="text-right">{{ number_format($row['theory_obtained'], 2) }}</td>
                    <td class="text-right">{{ number_format($row['practical_obtained'], 2) }}</td>
                    <td class="text-right"><strong>{{ number_format($row['weighted_obtained'], 2) }}</strong></td>
                    <td class="text-right">{{ number_format($row['weighted_max'], 2) }}</td>
                    <td class="text-center"><strong>{{ $row['grade'] }}</strong></td>
                    <td>{{ $row['remark'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="summary-grid">
        <tr>
            <td><strong>Total Marks</strong><br>{{ number_format($result->total_obtained_marks, 2) }} / {{ number_format($result->total_max_marks, 2) }}</td>
            <td><strong>Overall %</strong><br>{{ number_format($result->overall_percentage, 2) }}%</td>
            <td><strong>Grade / GPA</strong><br>{{ $result->overall_grade }} @if($result->gpa) ({{ $result->gpa }}) @endif</td>
            <td><strong>Class Rank</strong><br>{{ $result->class_rank ? '#' . $result->class_rank : '—' }}</td>
            <td><strong>Attendance</strong><br>{{ $result->attendance_days_present }} / {{ $result->attendance_total_days }} days</td>
        </tr>
    </table>

    @if($result->class_teacher_remark || $result->principal_remark)
        <div class="box">
            @if($result->class_teacher_remark)
                <div><strong>Class Teacher's Remark:</strong> {{ $result->class_teacher_remark }}</div>
            @endif
            @if($result->principal_remark)
                <div style="margin-top: 4px;"><strong>Principal's Remark:</strong> {{ $result->principal_remark }}</div>
            @endif
        </div>
    @endif

    @if($bands->isNotEmpty())
        <div class="legend">
            <strong>Grading Scale ({{ $term->gradingScale?->name }}):</strong>
            @foreach($bands as $b)
                {{ $b->grade_label }} ({{ $b->min_percentage }}%-{{ $b->max_percentage }}%)@if(!$loop->last), @endif
            @endforeach
        </div>
    @endif

    <table class="signatures">
        <tr>
            <td><div class="sig-line"></div>Class Teacher</td>
            <td><div class="sig-line"></div>Principal</td>
            <td><div class="sig-line"></div>Parent / Guardian</td>
        </tr>
    </table>
</body>
</html>
