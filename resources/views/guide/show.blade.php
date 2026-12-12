@extends($layout)

@section('title', $workflow['title'] . ' — Platform Guide')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 {{ $isPublic ? 'py-8 px-4' : '' }}" x-data="{ activeStep: 1 }">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ $isPublic ? route('public.workflows') : route('guide.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">
                    &larr; Back to All Workflows
                </a>
                <h1 class="text-2xl font-extrabold text-gray-900 mt-1">{{ $workflow['title'] }}</h1>
                <p class="text-sm text-gray-500 mt-1">{{ $workflow['subtitle'] }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700">{{ $workflow['category'] }}</span>
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-700">⏱ {{ $workflow['estimated_setup_time'] }}</span>
            </div>
        </div>

        {{-- Visual End-to-End Pipeline Flowchart --}}
        <div class="pt-4 border-t border-gray-100">
            <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Visual End-to-End Pipeline</div>
            <div class="flex flex-col md:flex-row items-stretch md:items-center gap-2 overflow-x-auto pb-2">
                @foreach($workflow['visual_flow_nodes'] as $idx => $node)
                    <button type="button"
                            @click="activeStep = Math.min({{ count($workflow['steps']) }}, {{ $idx + 1 }})"
                            :class="activeStep === {{ $idx + 1 }} ? 'border-indigo-500 bg-indigo-50 shadow-sm' : 'border-gray-200 bg-gray-50 hover:bg-gray-100'"
                            class="flex-1 min-w-[155px] text-left p-3 rounded-xl border transition">
                        <div class="flex items-center gap-2">
                            <span class="text-lg">{{ $node['icon'] }}</span>
                            <span class="text-xs font-bold text-gray-900">{{ $node['label'] }}</span>
                        </div>
                        <div class="text-[11px] text-indigo-700 font-semibold mt-1">{{ $node['actor'] }}</div>
                        <div class="text-[11px] text-gray-500 truncate">{{ $node['output'] }}</div>
                    </button>
                    @if(!$loop->last)
                        <div class="hidden md:flex items-center text-gray-400 font-bold px-1">&rarr;</div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    {{-- Step-by-Step Walkthrough + Visual UI Preview Mockups --}}
    <div class="space-y-5">
        @foreach($workflow['steps'] as $step)
            @php
                $canLaunch = !$isPublic
                    && auth()->check()
                    && (!$step['permission'] || auth()->user()->hasPermission($step['permission']) || auth()->user()->isSchoolAdmin())
                    && (!$tenant || !$workflow['plan_feature'] || ($tenant->plan?->hasFeature($workflow['plan_feature']) ?? false));
            @endphp
            <div @click="activeStep = {{ $step['step_number'] }}"
                 :class="activeStep === {{ $step['step_number'] }} ? 'border-indigo-400 ring-2 ring-indigo-100' : 'border-gray-200'"
                 class="bg-white rounded-2xl border shadow-sm p-6 transition grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 space-y-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">
                            {{ $step['step_number'] }}
                        </span>
                        <h2 class="text-lg font-bold text-gray-900">{{ $step['title'] }}</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-700 text-[11px] font-semibold">{{ $step['actor_role'] }}</span>
                    </div>

                    <p class="text-sm text-gray-600">{{ $step['description'] }}</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-100">
                            <div class="text-[11px] font-bold text-blue-900 uppercase mb-1.5">What You Do</div>
                            <ul class="list-disc pl-4 space-y-1 text-xs text-blue-900">
                                @foreach($step['key_actions'] as $act)
                                    <li>{{ $act }}</li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-100">
                            <div class="text-[11px] font-bold text-emerald-900 uppercase mb-1.5">What the System Automates</div>
                            <p class="text-xs text-emerald-900 leading-relaxed">{{ $step['system_automation'] }}</p>
                        </div>
                    </div>

                    @if($canLaunch && !empty($step['route_name']) && \Illuminate\Support\Facades\Route::has($step['route_name']))
                        <div class="pt-2">
                            <a href="{{ route($step['route_name']) }}"
                               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700">
                                {{ $step['route_label'] }}
                            </a>
                        </div>
                    @endif
                </div>

                <div class="lg:col-span-5">
                    @include('guide.partials.ui_preview', ['type' => $step['ui_preview_type']])
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
