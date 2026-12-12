@extends('layouts.tenant')

@section('title', 'Notice Board — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">School Notice Board</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Official announcements and circulars for {{ $tenant->school_name }}.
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

    @if(auth()->user()->hasPermission('notices.manage'))
        <form method="POST" action="{{ route('tenant.notices.store') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            @csrf
            <h2 class="text-base font-bold text-gray-900">Publish New Notice</h2>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Title *</label>
                <input type="text" name="title" required maxlength="255" placeholder="e.g. Annual Sports Day Schedule"
                       class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Announcement Content *</label>
                <textarea name="content" rows="3" required maxlength="5000" placeholder="Write notice details..."
                          class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none"></textarea>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                    📢 Publish Notice
                </button>
            </div>
        </form>
    @endif

    <div class="space-y-4">
        @forelse($notices as $notice)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">{{ $notice->title }}</h3>
                        <span class="text-[11px] text-gray-400 font-mono">{{ $notice->created_at->format('M d, Y H:i') }}</span>
                    </div>
                    @if(auth()->user()->hasPermission('notices.manage'))
                        <form method="POST" action="{{ route('tenant.notices.destroy', $notice) }}"
                              onsubmit="return confirm('Are you sure you want to delete the notice \'{{ addslashes($notice->title) }}\'?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Delete</button>
                        </form>
                    @endif
                </div>
                <p class="mt-3 text-sm text-gray-700 whitespace-pre-line">{{ $notice->content }}</p>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-400">
                No notices published yet.
            </div>
        @endforelse
    </div>

    {{ $notices->links() }}
</div>
@endsection
