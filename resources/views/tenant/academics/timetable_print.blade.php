<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Printable Timetable — {{ $tenant->school_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-white p-8 text-gray-900">
    <div class="max-w-6xl mx-auto space-y-6">
        <div class="flex items-center justify-between border-b pb-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $tenant->school_name }}</h1>
                <p class="text-sm text-gray-600">
                    @if($section)
                        Class Timetable: {{ $section->schoolClass?->name }} — {{ $section->name }}
                    @elseif($teacher)
                        Teacher Timetable: {{ $teacher->name }}
                    @else
                        Weekly Timetable
                    @endif
                </p>
            </div>
            <button onclick="window.print()" class="print:hidden px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Print / Save PDF</button>
        </div>

        <table class="w-full border-collapse border border-gray-300 text-sm">
            <thead>
                <tr class="bg-gray-100">
                    <th class="border border-gray-300 p-2 text-left">Period</th>
                    @foreach($days as $dayName)
                        <th class="border border-gray-300 p-2 text-left">{{ $dayName }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($periods as $period)
                    <tr>
                        <td class="border border-gray-300 p-2 font-semibold">
                            {{ $period->name }}<br>
                            <span class="text-xs text-gray-500">{{ \Illuminate\Support\Str::substr($period->start_time, 0, 5) }} - {{ \Illuminate\Support\Str::substr($period->end_time, 0, 5) }}</span>
                        </td>
                        @foreach($days as $dayNum => $dayName)
                            @php $slot = $slots->get($dayNum . ':' . $period->id)?->first(); @endphp
                            <td class="border border-gray-300 p-2">
                                @if($period->is_break)
                                    <span class="text-xs text-gray-500">Break</span>
                                @elseif($slot)
                                    <div class="font-semibold">{{ $slot->subject?->name }}</div>
                                    <div class="text-xs text-gray-600">
                                        {{ $teacher ? ($slot->schoolClass?->name . ' ' . $slot->section?->name) : $slot->teacher?->name }}
                                    </div>
                                @else
                                    —
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</body>
</html>
