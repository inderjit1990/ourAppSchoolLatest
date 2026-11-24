@extends('layouts.tenant')

@section('title', $student->full_name . ' — Student Dossier')

@section('content')
<div class="max-w-5xl mx-auto space-y-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="{{ route('tenant.students.index') }}" class="text-xs font-semibold text-blue-600 hover:underline mb-1 inline-block">&larr; Back to Directory</a>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">{{ $student->full_name }}</h1>
            <p class="text-xs font-mono text-gray-500 mt-0.5">Admission #: <strong>{{ $student->admission_number }}</strong></p>
        </div>
        <div class="flex items-center gap-3">
            <span class="px-3 py-1 rounded-full text-xs font-bold
                {{ $student->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                Status: {{ ucfirst($student->status) }}
            </span>
            @if($currentTenant->plan?->hasFeature('fees'))
            <a href="{{ route('tenant.students.fees.index', $student) }}"
               class="px-3.5 py-1.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition flex items-center gap-1.5">
                <span>💳</span>
                <span>Fee Account</span>
            </a>
            @endif
        </div>
    </div>

    <!-- Student Profile Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Profile Overview -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-4">
            <div class="flex items-center gap-4">
                @if($student->photo_path)
                    <img src="{{ $student->photo_path }}" class="w-16 h-16 object-cover rounded-2xl border border-gray-200 p-1">
                @else
                    <div class="w-16 h-16 rounded-2xl bg-blue-100 text-blue-600 flex items-center justify-center font-bold text-2xl">
                        {{ substr($student->first_name, 0, 1) }}{{ substr($student->last_name, 0, 1) }}
                    </div>
                @endif
                <div>
                    <h2 class="font-bold text-gray-900 text-base">{{ $student->full_name }}</h2>
                    <span class="text-xs text-gray-400 capitalize">{{ $student->gender }}</span>
                </div>
            </div>

            <div class="border-t border-gray-100 pt-3 text-xs space-y-1.5 text-gray-600">
                <div>DOB: <strong class="text-gray-900">{{ $student->dob->format('M d, Y') }}</strong></div>
                <div>Blood Group: <strong class="text-gray-900">{{ $student->blood_group ?? 'Not recorded' }}</strong></div>
                <div>Admission Date: <strong class="text-gray-900">{{ $student->admission_date->format('M d, Y') }}</strong></div>
            </div>
        </div>

        <!-- Current Placement -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-400">Current Academic Placement</h2>
            @if($student->currentEnrollment)
                <div class="space-y-2">
                    <p class="text-xl font-extrabold text-gray-900">
                        {{ $student->currentEnrollment->schoolClass?->name }}
                    </p>
                    <p class="text-xs font-bold text-blue-600">
                        Section {{ $student->currentEnrollment->section?->name }}
                    </p>
                    <div class="text-xs text-gray-500 pt-2 border-t border-gray-100">
                        Roll Number: <strong class="text-gray-900">{{ $student->currentEnrollment->roll_number ?? 'N/A' }}</strong>
                    </div>
                    <div class="text-xs text-gray-500">
                        Academic Year: <strong>{{ $student->currentEnrollment->academicYear?->name }}</strong>
                    </div>
                </div>
            @else
                <p class="text-xs text-gray-400 italic">No active session enrollment recorded.</p>
            @endif
        </div>

        <!-- Primary Guardian Info -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-400">Guardian & Emergency Contact</h2>
            @php $guardian = $student->guardians->first(); @endphp
            @if($guardian)
                <div>
                    <p class="font-bold text-gray-900 text-sm">{{ $guardian->full_name }} ({{ ucfirst($guardian->relationship) }})</p>
                    <p class="text-xs text-gray-600 font-mono mt-1">📞 {{ $guardian->phone }}</p>
                    @if($guardian->email)
                        <p class="text-xs text-gray-500 mt-0.5">✉️ {{ $guardian->email }}</p>
                    @endif
                    @if($guardian->address)
                        <p class="text-xs text-gray-400 mt-2">🏠 {{ $guardian->address }}</p>
                    @endif
                </div>
            @else
                <p class="text-xs text-gray-400 italic">No guardian linked.</p>
            @endif
        </div>
    </div>

    <!-- Linked Siblings Section -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <h2 class="text-base font-bold text-gray-900 mb-1">Linked Siblings in School</h2>
        <p class="text-xs text-gray-500 mb-4">Students sharing the same guardian contacts in this institution.</p>

        @if($siblings->isNotEmpty())
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($siblings as $sibling)
                <a href="{{ route('tenant.students.show', $sibling) }}"
                   class="p-4 rounded-xl border border-gray-200 hover:border-blue-400 hover:shadow-sm transition bg-gray-50/50 flex items-center justify-between group">
                    <div>
                        <p class="text-sm font-bold text-gray-900 group-hover:text-blue-600 transition">{{ $sibling->full_name }}</p>
                        <p class="text-xs text-gray-500 font-mono">Adm: {{ $sibling->admission_number }}</p>
                        <p class="text-xs text-gray-600 mt-1">
                            {{ $sibling->currentEnrollment?->schoolClass?->name }} (Sec {{ $sibling->currentEnrollment?->section?->name }})
                        </p>
                    </div>
                    <span class="text-blue-600 text-sm">&rarr;</span>
                </a>
                @endforeach
            </div>
        @else
            <p class="text-xs text-gray-400 italic">No other enrolled siblings detected under this guardian's phone number.</p>
        @endif
    </div>

    <!-- Enrollment History Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-900">Academic History & Progression</h2>
            <p class="text-xs text-gray-500 mt-0.5">Yearly progression across classes and sections.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Academic Session</th>
                        <th class="px-6 py-3.5">Class & Section</th>
                        <th class="px-6 py-3.5">Roll Number</th>
                        <th class="px-6 py-3.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($student->enrollments as $enr)
                    <tr class="hover:bg-gray-50 transition text-xs">
                        <td class="px-6 py-4 font-bold text-gray-900">{{ $enr->academicYear?->name }}</td>
                        <td class="px-6 py-4">{{ $enr->schoolClass?->name }} — Section {{ $enr->section?->name }}</td>
                        <td class="px-6 py-4 font-mono">{{ $enr->roll_number ?? '—' }}</td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 capitalize">
                                {{ $enr->status }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="px-6 py-6 text-center text-xs text-gray-400">No enrollment records logged.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
