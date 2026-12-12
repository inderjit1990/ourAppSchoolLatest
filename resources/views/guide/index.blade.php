@extends($layout)

@section('title', 'Platform Guide & Workflows')

@section('content')
<div class="max-w-7xl mx-auto space-y-6"
     x-data="{
         roleFilter: 'All',
         categoryFilter: 'All',
         search: '',
         matches(roles, category, text) {
             const roleOk = this.roleFilter === 'All' || roles.includes(this.roleFilter);
             const catOk = this.categoryFilter === 'All' || category === this.categoryFilter;
             const q = this.search.trim().toLowerCase();
             const searchOk = q === '' || text.toLowerCase().includes(q);
             return roleOk && catOk && searchOk;
         }
     }">

    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm {{ $isPublic ? 'mt-6' : '' }}">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 mb-2">
                    🧭 Interactive Product Tour
                </span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Platform Guide &amp; Visual Workflows</h1>
                <p class="text-sm text-gray-500 mt-1">Explore every module step-by-step with visual process flowcharts, UI previews, and direct screen links.</p>
            </div>
            @if($isPublic)
                <a href="{{ route('register') }}" class="px-5 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-bold hover:bg-blue-700 shadow-sm shrink-0">
                    Start 1-Month Free Trial &rarr;
                </a>
            @endif
        </div>

        {{-- Role Filter Pills & Live Search --}}
        <div class="mt-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 pt-5 border-t border-gray-100">
            <div class="flex flex-wrap gap-2">
                @foreach(['All', 'School Admin', 'Accountant', 'Teacher', 'Parent', 'Student'] as $role)
                    <button type="button"
                            @click="roleFilter = '{{ $role }}'"
                            :class="roleFilter === '{{ $role }}' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition">
                        {{ $role === 'All' ? 'All Workflows' : $role }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select x-model="categoryFilter" class="rounded-xl border-gray-300 text-xs font-semibold text-gray-700">
                    <option value="All">All Categories</option>
                    <option value="Core ERP">Core ERP</option>
                    <option value="Academics & Timetable">Academics &amp; Timetable</option>
                    <option value="Digital Classroom & AI">Digital Classroom &amp; AI</option>
                    <option value="Finance & Communications">Finance &amp; Communications</option>
                </select>
                <input type="text"
                       x-model="search"
                       placeholder="Search workflows: report card, proxy, AI tutor..."
                       class="w-full sm:w-64 rounded-xl border-gray-300 text-xs">
            </div>
        </div>
    </div>

    {{-- Workflow Cards Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 {{ $isPublic ? 'pb-12' : '' }}">
        @foreach($workflows as $wf)
            @php
                $hasPlanAccess = !$tenant || !$wf['plan_feature'] || ($tenant->plan?->hasFeature($wf['plan_feature']) ?? false);
                $searchBlob = $wf['title'] . ' ' . $wf['subtitle'] . ' ' . $wf['category'] . ' ' . implode(' ', array_column($wf['steps'], 'title'));
                $detailUrl = $isPublic ? route('public.workflows.show', $wf['slug']) : route('guide.show', $wf['slug']);
            @endphp
            <div x-show="matches(@js($wf['roles']), @js($wf['category']), @js($searchBlob))"
                 class="bg-white rounded-2xl border border-gray-200 shadow-sm hover:border-indigo-300 hover:shadow-md transition p-6 flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700">
                            {{ $wf['category'] }}
                        </span>
                        @if(!$isPublic)
                            @if($hasPlanAccess)
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700">✓ Included in Your Plan</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700">Enterprise Add-On</span>
                            @endif
                        @else
                            <span class="text-[11px] text-gray-400 font-semibold">⏱ {{ $wf['estimated_setup_time'] }}</span>
                        @endif
                    </div>

                    <h2 class="text-lg font-bold text-gray-900 leading-snug">{{ $wf['title'] }}</h2>
                    <p class="text-xs text-gray-600 leading-relaxed">{{ $wf['subtitle'] }}</p>

                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach($wf['roles'] as $r)
                            <span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 text-[10px] font-semibold">{{ $r }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1 text-[11px] font-semibold text-gray-500">
                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">{{ count($wf['steps']) }} Steps</span>
                        <span>· {{ count($wf['visual_flow_nodes']) }} Nodes</span>
                    </div>
                    <a href="{{ $detailUrl }}"
                       class="px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700 transition">
                        Explore Flow &rarr;
                    </a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
