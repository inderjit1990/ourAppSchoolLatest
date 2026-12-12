@extends('layouts.tenant')

@section('title', 'Publish Lecture Note — ' . $tenant->school_name)

@section('content')
<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Publish Lecture Note</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Publishing notes automatically generates Absentee Catchup Packs for any students marked absent on that date.
        </p>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('tenant.classroom.notes.store') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-5">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Class &amp; Section *</label>
                <select name="section_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    @foreach($classes as $cls)
                        @foreach($cls->sections as $sec)
                            <option value="{{ $sec->id }}">{{ $cls->name }} — {{ $sec->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Subject *</label>
                <select name="subject_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    @foreach($subjects as $sub)
                        <option value="{{ $sub->id }}">{{ $sub->name }} ({{ $sub->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Lecture Date *</label>
                <input type="date" name="lecture_date" value="{{ date('Y-m-d') }}" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-xl border border-gray-200">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Existing Chapter (Optional)</label>
                <select name="syllabus_chapter_id" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    <option value="">-- Or quick-create chapter on right --</option>
                    @foreach($chapters as $ch)
                        <option value="{{ $ch->id }}">Ch {{ $ch->chapter_number }}: {{ $ch->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Quick-Create New Chapter Title</label>
                <input type="text" name="new_chapter_title" placeholder="e.g. Quadratic Equations" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Topic Title *</label>
            <input type="text" name="topic_title" required placeholder="e.g. Solving Quadratics by Completing the Square" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Class Summary &amp; Key Takeaways *</label>
            <textarea name="summary_markdown" rows="5" required placeholder="Key formulas, concepts covered, and board notes..." class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"></textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-gray-700 mb-1">Homework Assignment (Optional)</label>
                <input type="text" name="homework_text" placeholder="e.g. Exercise 4.2 Q1-Q10" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Due Date</label>
                <input type="date" name="homework_due_date" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Attachments (PDFs, Whiteboard Photos, Slides, Audio Recaps)</label>
            <input type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.ppt,.pptx,.mp3,.wav,.m4a,.txt,.doc,.docx"
                   class="w-full rounded-xl border border-gray-300 p-2 text-xs bg-gray-50">
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
            <a href="{{ route('tenant.classroom.notes.index') }}" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-xl">Cancel</a>
            <button type="submit" class="px-5 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                ✓ Publish Lecture Note
            </button>
        </div>
    </form>
</div>
@endsection
