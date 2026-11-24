@extends('layouts.tenant')

@section('title', 'Student Directory — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Student Directory</h1>
            <p class="text-sm text-gray-500 mt-1">Manage enrolled student profiles, academic sections, and guardian contacts.</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-xs px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 font-bold">
                Capacity: {{ $tenant->students()->where('status', 'active')->count() }} / {{ $tenant->plan->max_students }} Students
            </span>
            <a href="{{ route('tenant.students.create') }}"
               class="px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
                + Admit New Student
            </a>
        </div>
    </div>

    <!-- Search & Filters -->
    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-gray-200 shadow-sm">
        <form action="{{ route('tenant.students.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div class="sm:col-span-2">
                <label for="search" class="block text-xs font-semibold text-gray-700">Search Students or Guardians</label>
                <input type="text" name="search" id="search" value="{{ request('search') }}"
                       placeholder="Admission #, Student Name, Guardian Phone..."
                       class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
            </div>

            <div>
                <label for="school_class_id" class="block text-xs font-semibold text-gray-700">Filter by Class</label>
                <select name="school_class_id" id="school_class_id" class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2 text-sm outline-none">
                    <option value="">All Classes</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ request('school_class_id') === $c->id ? 'selected' : '' }}>
                            {{ $c->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="w-full py-2 px-4 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition">
                    Filter
                </button>
                <a href="{{ route('tenant.students.index') }}" class="py-2 px-3 text-sm font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Students Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Admission #</th>
                        <th class="px-6 py-3.5">Student Name</th>
                        <th class="px-6 py-3.5">Class & Section</th>
                        <th class="px-6 py-3.5">Primary Guardian</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($students as $st)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-mono font-bold text-xs text-blue-600">
                            {{ $st->admission_number }}
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-gray-900">{{ $st->full_name }}</div>
                            <div class="text-[11px] text-gray-400 capitalize">{{ $st->gender }} • DOB: {{ $st->dob->format('M d, Y') }}</div>
                        </td>
                        <td class="px-6 py-4 text-xs font-semibold text-gray-800">
                            @if($st->currentEnrollment)
                                {{ $st->currentEnrollment->schoolClass?->name }} — Sec {{ $st->currentEnrollment->section?->name }}
                                @if($st->currentEnrollment->roll_number)
                                    <span class="text-gray-400 block text-[10px]">Roll: {{ $st->currentEnrollment->roll_number }}</span>
                                @endif
                            @else
                                <span class="text-gray-400 italic">Not enrolled</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-xs">
                            @php $g = $st->guardians->first(); @endphp
                            @if($g)
                                <div class="font-semibold text-gray-900">{{ $g->full_name }} ({{ ucfirst($g->relationship) }})</div>
                                <div class="text-gray-500 font-mono text-[11px]">{{ $g->phone }}</div>
                            @else
                                <span class="text-gray-400 italic">None</span>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold
                                {{ $st->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                                {{ ucfirst($st->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('tenant.students.show', $st) }}"
                               class="text-xs font-bold text-blue-600 hover:text-blue-800 bg-blue-50 px-3 py-1.5 rounded-lg transition">
                                Profile &rarr;
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-400">
                            No student dossiers found. Click "+ Admit New Student" to create your first admission.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->hasPages())
        <div class="p-4 border-t border-gray-200">
            {{ $students->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
