<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $currentTenant->school_name . ' Portal')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        :root {
            --tenant-primary: {{ $currentTenant->primary_color ?? '#1E40AF' }};
        }
        .bg-tenant-primary { background-color: var(--tenant-primary); }
        .text-tenant-primary { color: var(--tenant-primary); }
        .border-tenant-primary { border-color: var(--tenant-primary); }
    </style>
</head>
<body class="bg-gray-100 font-sans antialiased text-gray-900 flex min-h-screen">

    <!-- Sidebar -->
    <aside class="w-64 bg-white border-r border-gray-200 flex flex-col justify-between hidden md:flex">
        <div>
            <!-- School Brand Header -->
            <div class="p-6 border-b border-gray-100 flex items-center gap-3">
                @if($currentTenant->logo_path)
                    <img src="{{ $currentTenant->logo_path }}" alt="Logo" class="w-10 h-10 object-contain rounded-lg">
                @else
                    <div class="w-10 h-10 rounded-lg bg-tenant-primary text-white flex items-center justify-center font-bold text-lg shadow-sm">
                        {{ substr($currentTenant->school_name, 0, 1) }}
                    </div>
                @endif
                <div class="overflow-hidden">
                    <h1 class="text-sm font-bold text-gray-900 truncate" title="{{ $currentTenant->school_name }}">{{ $currentTenant->school_name }}</h1>
                    <span class="text-xs text-gray-400 block truncate">{{ $currentTenant->domain }}</span>
                    <span class="text-[10px] font-semibold text-gray-500 block truncate mt-0.5">🌐 {{ $currentTenant->country() }} &bull; {{ $currentTenant->currency() }}</span>
                </div>
            </div>

            <!-- Navigation Links -->
            @if(auth()->user()->isParent())
                @php
                    $myChildren = auth()->user()->children();
                    $activeChildId = session('active_child_id', $myChildren->first()?->id);
                @endphp
                <div class="p-4 space-y-4">
                    @if($myChildren->count() > 1)
                        <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl">
                            <span class="text-[10px] font-bold text-blue-900 uppercase block mb-1">👨‍👧‍👦 Active Child</span>
                            <div class="space-y-1">
                                @foreach($myChildren as $ch)
                                    <a href="{{ route('tenant.dashboard', ['child_id' => $ch->id]) }}"
                                       class="flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-bold transition {{ $ch->id == $activeChildId ? 'bg-tenant-primary text-white shadow-sm' : 'text-blue-900 hover:bg-blue-100' }}">
                                        <span class="truncate">{{ $ch->full_name }}</span>
                                        <span class="text-[10px] opacity-80 font-normal">({{ $ch->currentEnrollment?->schoolClass?->name ?? 'Student' }})</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @elseif($myChildren->isNotEmpty())
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-xl">
                            <span class="text-[10px] text-gray-400 uppercase font-bold block">Student</span>
                            <span class="text-xs font-bold text-gray-800 block">{{ $myChildren->first()->full_name }}</span>
                            <span class="text-[11px] text-gray-500 block">{{ $myChildren->first()->currentEnrollment?->schoolClass?->name }} (Sec {{ $myChildren->first()->currentEnrollment?->section?->name }})</span>
                        </div>
                    @endif

                    <nav class="space-y-1 text-sm font-medium">
                        <a href="{{ route('tenant.dashboard') }}"
                           class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.dashboard') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                            <span>🏠</span>
                            <span>Child Overview</span>
                        </a>
                        <a href="{{ route('tenant.dashboard') }}#fees-section"
                           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-gray-600 hover:bg-gray-50">
                            <span>💳</span>
                            <span>Fees &amp; Invoices</span>
                        </a>
                        <a href="{{ route('tenant.dashboard') }}#receipts-section"
                           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-gray-600 hover:bg-gray-50">
                            <span>🧾</span>
                            <span>Payment Receipts</span>
                        </a>
                    </nav>
                </div>
            @else
            <nav class="p-4 space-y-1 text-sm font-medium">
                <a href="{{ route('tenant.dashboard') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.dashboard') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📊</span>
                    <span>Dashboard</span>
                </a>

                <a href="{{ route('tenant.students.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.students.*') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>👨‍🎓</span>
                    <span>Students</span>
                </a>

                <a href="{{ route('tenant.academic-years.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.academic-years.*') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📅</span>
                    <span>Academic Sessions</span>
                </a>

                <a href="{{ route('tenant.classes.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.classes.*') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>🏫</span>
                    <span>Classes & Sections</span>
                </a>

                @if(auth()->user()->isSchoolAdmin())
                <a href="{{ route('tenant.staff.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.staff.*') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>👥</span>
                    <span>Faculty & Staff</span>
                </a>
                @endif

                @if($currentTenant->plan?->hasFeature('attendance'))
                <a href="{{ route('tenant.attendance') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.attendance') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📋</span>
                    <span>Daily Attendance</span>
                </a>
                @endif

                @if($currentTenant->plan?->hasFeature('fees'))
                <a href="{{ route('tenant.fees') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.fees') || request()->routeIs('tenant.finance.structures') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>💳</span>
                    <span>Fee Structures</span>
                </a>
                <a href="{{ route('tenant.finance.class-fees') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.finance.class-fees') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📑</span>
                    <span>Class Student Fees</span>
                </a>
                <a href="{{ route('tenant.finance.settings') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.finance.settings') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>⚙️</span>
                    <span>Finance & Taxes</span>
                </a>
                @endif

                @if($currentTenant->plan?->hasFeature('bulk_import'))
                <a href="{{ route('tenant.bulk-import') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.bulk-import') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📥</span>
                    <span>Bulk Excel Import</span>
                </a>
                @endif

                @if($currentTenant->plan?->hasFeature('sms_alerts'))
                <a href="{{ route('tenant.sms-alerts') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.sms-alerts') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📱</span>
                    <span>SMS Alerts</span>
                </a>
                @endif

                @if(auth()->user()->isSchoolAdmin())
                <a href="{{ route('tenant.settings.edit') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.settings.edit') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>⚙️</span>
                    <span>School Settings</span>
                </a>
                @endif

                @if(auth()->user()->isSchoolAdmin() || auth()->user()->hasPermission('roles.manage'))
                <a href="{{ route('tenant.roles.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.roles.*') ? 'bg-gray-100 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>🛡️</span>
                    <span>Roles & Permissions</span>
                </a>
                @endif
            </nav>
            @endif
        </div>

        <!-- User Profile & Logout -->
        <div class="p-4 border-t border-gray-100">
            <div class="flex items-center justify-between mb-3">
                <div class="overflow-hidden">
                    <p class="text-xs font-bold text-gray-900 truncate">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-gray-400 capitalize">{{ str_replace('_', ' ', auth()->user()->role) }}</p>
                </div>
            </div>
            <form action="{{ route('tenant.logout') }}" method="POST">
                @csrf
                <button type="submit" class="w-full py-2 px-3 text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition text-center">
                    Sign Out
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Section -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Banner: Trial or Impersonation -->
        @if(session('status'))
            <div class="bg-blue-600 text-white text-xs font-bold px-4 py-2.5 text-center flex items-center justify-center gap-2">
                ℹ️ {{ session('status') }}
            </div>
        @endif

        @if($currentTenant->isTrial())
            <div class="bg-amber-500 text-white text-xs font-bold px-4 py-2 text-center flex items-center justify-center gap-2 shadow-inner">
                ⏳ Free Trial: {{ $currentTenant->daysRemaining() }} days remaining — Plan: {{ $currentTenant->plan?->name }}
            </div>
        @endif

        <main class="p-6 sm:p-10 flex-1">
            @yield('content')
        </main>
    </div>

</body>
</html>
