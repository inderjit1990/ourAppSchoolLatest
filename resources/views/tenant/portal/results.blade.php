@extends('layouts.tenant')

@section('title', 'Report Cards')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Published Report Cards — {{ $student->full_name }}</h1>
        <p class="text-sm text-gray-500">Download official PDF report cards for published examination terms.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse($results as $res)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-gray-900">{{ $res->term?->name }}</h2>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">{{ strtoupper($res->result_status) }}</span>
                </div>
                <div class="text-sm text-gray-600">
                    Score: <strong>{{ $res->total_obtained_marks }} / {{ $res->total_max_marks }}</strong> ({{ $res->overall_percentage }}%) · Grade: <strong>{{ $res->overall_grade }}</strong>
                    @if($res->class_rank) · Rank: <strong>#{{ $res->class_rank }}</strong> @endif
                </div>
                <div class="pt-2">
                    <a href="{{ route('tenant.portal.results.pdf', $res) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700">
                        📄 Download PDF Report Card
                    </a>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500">
                No published report cards available yet.
            </div>
        @endforelse
    </div>
</div>
@endsection
