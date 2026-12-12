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
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-100 font-sans antialiased text-gray-900 flex min-h-screen" x-data="{ sidebarOpen: false }">

    <!-- Mobile Slide-Over Drawer Backdrop -->
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-40 bg-black/40 lg:hidden"></div>

    <!-- Mobile Slide-Over Sidebar -->
    <aside x-show="sidebarOpen" x-cloak
           x-transition:enter="transition ease-out duration-200"
           x-transition:enter-start="-translate-x-full"
           x-transition:enter-end="translate-x-0"
           x-transition:leave="transition ease-in duration-150"
           x-transition:leave-start="translate-x-0"
           x-transition:leave-end="-translate-x-full"
           class="fixed inset-y-0 left-0 z-50 w-72 bg-white border-r border-gray-200 flex flex-col justify-between lg:hidden overflow-y-auto">
        <div>
            <div class="p-4 border-b border-gray-100 flex items-center justify-between">
                <span class="font-bold text-sm text-gray-900 truncate">{{ $currentTenant->school_name }}</span>
                <button type="button" @click="sidebarOpen = false" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100">&times;</button>
            </div>
            @include('layouts.partials.tenant-sidebar')
        </div>
    </aside>

    <!-- Desktop Sidebar -->
    <aside class="w-72 bg-white border-r border-gray-200 hidden lg:flex flex-col justify-between shrink-0">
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
            @include('layouts.partials.tenant-sidebar')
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
        <!-- Mobile Top Bar -->
        <header class="lg:hidden bg-white border-b border-gray-200 px-4 py-3 flex items-center justify-between">
            <button type="button" @click="sidebarOpen = true" class="p-2 rounded-lg text-gray-600 hover:bg-gray-100" aria-label="Open menu">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
            <span class="text-sm font-bold text-gray-900 truncate">{{ $currentTenant->school_name }}</span>
            <span class="w-8"></span>
        </header>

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
