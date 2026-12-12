@extends('layouts.tenant')

@section('title', 'Classes & Sections — ' . $tenant->school_name)

@section('content')
<div class="space-y-8" x-data="{
    showClassModal: false,
    activeClassForSection: null,
    editingClass: null,
    editingSection: null,
    deletingClass: null,
    deletingSection: null
}">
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

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Classes Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($classes as $class)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <h3 class="text-xl font-bold text-gray-900 truncate">{{ $class->name }}</h3>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold shrink-0">
                            Order #{{ $class->numeric_order }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button"
                                @click="editingClass = {{ json_encode(['id' => $class->id, 'name' => $class->name, 'numeric_order' => $class->numeric_order]) }}"
                                class="px-2 py-1 text-[11px] font-bold text-gray-600 hover:text-blue-700 hover:bg-blue-50 rounded-lg transition"
                                title="Edit Class">
                            ✏️ Edit
                        </button>
                        <button type="button"
                                @click="deletingClass = {{ json_encode(['id' => $class->id, 'name' => $class->name, 'sections_count' => $class->sections->count()]) }}"
                                class="px-2 py-1 text-[11px] font-bold text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition"
                                title="Delete Class">
                            🗑️
                        </button>
                    </div>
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
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <span class="font-bold text-gray-900">Section {{ $sec->name }}</span>
                                <span class="text-gray-400 block text-[11px]">Cap: {{ $sec->capacity }} students</span>
                                @if($sec->classTeacher)
                                    <span class="text-blue-700 font-medium block mt-0.5">👨‍🏫 {{ $sec->classTeacher->name }}</span>
                                @else
                                    <span class="text-gray-400 italic block mt-0.5">No Teacher</span>
                                @endif
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button"
                                        @click="editingSection = {{ json_encode(['id' => $sec->id, 'class_name' => $class->name, 'name' => $sec->name, 'capacity' => $sec->capacity, 'class_teacher_id' => $sec->class_teacher_id ?? '']) }}"
                                        class="px-2 py-1 text-[11px] font-bold text-gray-600 hover:text-blue-700 hover:bg-blue-100/60 rounded-lg transition"
                                        title="Edit Section">
                                    ✏️
                                </button>
                                <button type="button"
                                        @click="deletingSection = {{ json_encode(['id' => $sec->id, 'class_name' => $class->name, 'name' => $sec->name]) }}"
                                        class="px-2 py-1 text-[11px] font-bold text-red-600 hover:text-red-800 hover:bg-red-100/60 rounded-lg transition"
                                        title="Delete Section">
                                    🗑️
                                </button>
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

    <!-- Edit Class Modal -->
    <div x-show="editingClass" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl" @click.away="editingClass = null">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Edit Class / Grade</h3>
            <template x-if="editingClass">
                <form :action="'{{ url('/classes') }}/' + editingClass.id" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Class Name</label>
                        <input type="text" name="name" x-model="editingClass.name" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Numeric Order (Sorting)</label>
                        <input type="number" name="numeric_order" x-model="editingClass.numeric_order" min="1" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="editingClass = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Save Changes</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Delete Class Confirmation Modal -->
    <div x-show="deletingClass" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4" @click.away="deletingClass = null">
            <div class="flex items-center gap-3 text-red-700">
                <span class="text-2xl">⚠️</span>
                <h3 class="text-lg font-bold">Confirm Delete Class</h3>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed">
                You are about to archive class <strong class="text-gray-900" x-text="deletingClass?.name"></strong>
                along with its <strong x-text="deletingClass?.sections_count"></strong> section(s).
                This is an important structural change and will affect class timetables and fee schedules.
                (Classes with active enrolled students cannot be deleted.)
            </p>
            <template x-if="deletingClass">
                <form :action="'{{ url('/classes') }}/' + deletingClass.id" method="POST" class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    @csrf
                    @method('DELETE')
                    <button type="button" @click="deletingClass = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg">Yes, Archive Class</button>
                </form>
            </template>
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

    <!-- Edit Section Modal -->
    <div x-show="editingSection" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl" @click.away="editingSection = null">
            <h3 class="text-lg font-bold text-gray-900 mb-1">Edit Section</h3>
            <p class="text-xs text-gray-500 mb-4">Class: <strong x-text="editingSection?.class_name"></strong></p>
            <template x-if="editingSection">
                <form :action="'{{ url('/sections') }}/' + editingSection.id" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Section Name</label>
                        <input type="text" name="name" x-model="editingSection.name" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Student Capacity</label>
                        <input type="number" name="capacity" x-model="editingSection.capacity" min="1" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Class Teacher (Optional)</label>
                        <select name="class_teacher_id" x-model="editingSection.class_teacher_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                            <option value="">-- Unassigned --</option>
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="editingSection = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Save Section</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Delete Section Confirmation Modal -->
    <div x-show="deletingSection" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4" @click.away="deletingSection = null">
            <div class="flex items-center gap-3 text-red-700">
                <span class="text-2xl">⚠️</span>
                <h3 class="text-lg font-bold">Confirm Delete Section</h3>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed">
                Are you sure you want to archive <strong class="text-gray-900" x-text="deletingSection?.class_name + ' — Section ' + deletingSection?.name"></strong>?
                (Sections with active enrolled students cannot be deleted.)
            </p>
            <template x-if="deletingSection">
                <form :action="'{{ url('/sections') }}/' + deletingSection.id" method="POST" class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    @csrf
                    @method('DELETE')
                    <button type="button" @click="deletingSection = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg">Yes, Archive Section</button>
                </form>
            </template>
        </div>
    </div>
</div>
@endsection
