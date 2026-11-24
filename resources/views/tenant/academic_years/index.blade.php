@extends('layouts.tenant')

@section('title', 'Academic Sessions — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{ showCreateModal: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Academic Sessions</h1>
            <p class="text-sm text-gray-500 mt-1">Configure academic years and manage the current active session.</p>
        </div>
        <button type="button" @click="showCreateModal = true"
                class="px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
            + New Academic Year
        </button>
    </div>

    <!-- Sessions List -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Session Name</th>
                        <th class="px-6 py-3.5">Start Date</th>
                        <th class="px-6 py-3.5">End Date</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($academicYears as $year)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-bold text-gray-900 text-sm">
                            {{ $year->name }}
                        </td>
                        <td class="px-6 py-4 text-xs text-gray-600">{{ $year->start_date->format('M d, Y') }}</td>
                        <td class="px-6 py-4 text-xs text-gray-600">{{ $year->end_date->format('M d, Y') }}</td>
                        <td class="px-6 py-4">
                            @if($year->is_current)
                                <span class="px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700">
                                    ✓ Current Active Session
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">
                                    Inactive
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-right">
                            @if(!$year->is_current)
                            <form action="{{ route('tenant.academic-years.set-current', $year) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-xs font-bold text-blue-600 hover:text-blue-800 bg-blue-50 px-3 py-1 rounded-lg">
                                    Set as Current
                                </button>
                            </form>
                            @else
                                <span class="text-xs text-green-600 font-semibold">Active</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-400">
                            No academic years defined yet. Click "New Academic Year" to begin.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create Modal -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showCreateModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Add Academic Year</h3>
            <form action="{{ route('tenant.academic-years.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Session Name</label>
                    <input type="text" name="name" required placeholder="e.g. 2026-2027"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none focus:border-blue-600 focus:ring-1 focus:ring-blue-600">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Start Date</label>
                        <input type="date" name="start_date" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">End Date</label>
                        <input type="date" name="end_date" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                </div>

                <div class="p-3 bg-gray-50 rounded-xl border border-gray-200">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-800">
                        <input type="checkbox" name="is_current" value="1" checked class="rounded border-gray-300 text-blue-600">
                        <span>Set as Current Active Session</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showCreateModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Save Session</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
