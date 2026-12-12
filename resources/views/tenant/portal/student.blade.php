@extends('layouts.tenant')

@section('title', 'Student Portal — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-gray-900">Welcome, {{ $student->full_name }}</h1>
            <p class="text-xs text-gray-500 mt-1">
                Admission No: <strong class="font-mono text-gray-800">{{ $student->admission_number }}</strong> &bull;
                {{ $student->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }} - {{ $student->currentEnrollment?->section?->name ?? '-' }}
            </p>
        </div>
        <a href="{{ route('tenant.portal.student.notes') }}" class="px-5 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
            📓 Open Time-Travel Notebook
        </a>
    </div>

    <!-- Catchup Packs -->
    @include('tenant.partials.today_schedule')

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-bold text-gray-900">📦 Absentee Catchup Packs</h2>
        @forelse($catchupPacks as $pack)
            <div class="p-4 rounded-xl border border-gray-200 flex items-center justify-between">
                <div>
                    <div class="text-sm font-bold text-gray-900">Missed Class Date: {{ $pack->catchup_date->format('M d, Y') }}</div>
                    <span class="text-xs uppercase font-bold {{ $pack->status === 'completed' ? 'text-emerald-700' : 'text-amber-700' }}">Status: {{ $pack->status }}</span>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.portal.student.notes') }}" class="px-3 py-1.5 text-xs font-bold text-blue-700 bg-blue-50 rounded-lg">View Notes</a>
                    @if($pack->status !== 'completed')
                        <form method="POST" action="{{ route('tenant.portal.student.catchup.complete', $pack) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 rounded-lg">✓ Mark Completed</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-xs text-gray-400">No pending catchup packs.</p>
        @endforelse
    </div>

    <!-- Notices -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-bold text-gray-900">📢 School Notices</h2>
        @forelse($notices as $n)
            <div class="border-b border-gray-100 pb-3 last:border-0">
                <div class="font-bold text-sm text-gray-900">{{ $n->title }}</div>
                <p class="text-xs text-gray-600 mt-1">{{ $n->body ?? $n->content }}</p>
            </div>
        @empty
            <p class="text-xs text-gray-400">No notices published yet.</p>
        @endforelse
    </div>
</div>
@endsection
