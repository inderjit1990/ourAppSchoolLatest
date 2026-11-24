@extends('layouts.tenant')

@section('title', 'Classes & Sections — ' . $tenant->school_name)

@section('content')
<div class="space-y-8" x-data="{ showClassModal: false, activeClassForSection: null }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Academic Structure</h1>
            <p class="text-sm text-gray-500 mt-1">Manage school grades/classes, section capacities, and assigned class teachers.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('tenant.staff.index') }}" class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 rounded-xl transition">
                Manage Staff / Teachers
            </a>
            <button type="button" @click="showClassModal = true"
                    class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
                + Add Class
            </button>
        </div>
    </div>

    <!-- Classes Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($classes as $class)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xl font-bold text-gray-900">{{ $class->name }}</h3>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold">
                        Order #{{ $class->numeric_order }}
                    </span>
                </div>

                <div class="mt-4 border-t border-gray-100 pt-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-400">Sections ({{ $class->sections->count() }})</span>
                        <button type="button" @click="activeClassForSection = {{ json_encode($class) }}"
                                class="text-xs font-bold text-blue-600 hover:underline">
                            + Add Section
                        </button>
                    </div>

                    <div class="space-y-2">
                        @forelse($class->sections as $sec)
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between text-xs">
                            <div>
                                <span class="font-bold text-gray-900">Section {{ $sec->name }}</span>
                                <span class="text-gray-400 block text-[11px]">Cap: {{ $sec->capacity }} students</span>
                            </div>
                            <div class="text-right">
                                @if($sec->classTeacher)
                                    <span class="text-blue-700 font-medium block">👨‍🏫 {{ $sec->classTeacher->name }}</span>
                                @else
                                    <span class="text-gray-400 italic block">No Teacher</span>
                                @endif
                            </div>
                        </div>
                        @empty
                        <p class="text-xs text-gray-400 italic">No sections created.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl p-12 text-center border border-gray-200">
            <p class="text-gray-400 text-sm">No classes created yet. Click "+ Add Class" to set up your grades and sections.</p>
        </div>
        @endforelse
    </div>

    <!-- Create Class Modal -->
    <div x-show="showClassModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl" @click.away="showClassModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Add Class / Grade</h3>
            <form action="{{ route('tenant.classes.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Class Name</label>
                    <input type="text" name="name" required placeholder="e.g. Grade 1, Class 10"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Numeric Order (Sorting)</label>
                    <input type="number" name="numeric_order" value="1" min="1" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <p class="text-[11px] text-gray-500">Note: Section 'A' will be generated automatically.</p>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showClassModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Create Class</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Section Modal -->
    <div x-show="activeClassForSection" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl" @click.away="activeClassForSection = null">
            <h3 class="text-lg font-bold text-gray-900 mb-2">Add Section</h3>
            <p class="text-xs text-gray-500 mb-4">For class: <strong x-text="activeClassForSection?.name"></strong></p>

            <template x-if="activeClassForSection">
                <form :action="'{{ url('/classes') }}/' + activeClassForSection.id + '/sections'" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Section Name</label>
                        <input type="text" name="name" required placeholder="B, C, Red..."
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none uppercase">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Student Capacity</label>
                        <input type="number" name="capacity" value="40" min="1" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Class Teacher (Optional)</label>
                        <select name="class_teacher_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                            <option value="">-- Unassigned --</option>
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->email }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="activeClassForSection = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Add Section</button>
                    </div>
                </form>
            </template>
        </div>
    </div>
</div>
@endsection
