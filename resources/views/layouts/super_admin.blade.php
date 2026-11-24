<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Super-Admin Console — EduSaaS')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-100 font-sans antialiased text-gray-900 flex min-h-screen">

    <!-- Super Admin Sidebar -->
    <aside class="w-64 bg-gray-900 text-gray-300 flex flex-col justify-between hidden md:flex border-r border-gray-800">
        <div>
            <div class="p-6 border-b border-gray-800 flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-lg shadow">
                    🛡️
                </div>
                <div>
                    <h1 class="text-sm font-bold text-white tracking-wide">EduSaaS Control</h1>
                    <span class="text-xs text-blue-400 font-medium">Platform Super-Admin</span>
                </div>
            </div>

            <nav class="p-4 space-y-1 text-sm font-medium">
                <a href="{{ route('super-admin.dashboard') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('super-admin.dashboard') ? 'bg-blue-600 text-white font-bold' : 'hover:bg-gray-800 hover:text-white' }} transition">
                    <span>📊</span>
                    <span>Platform Overview</span>
                </a>

                <a href="{{ route('super-admin.tenants.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('super-admin.tenants.*') ? 'bg-blue-600 text-white font-bold' : 'hover:bg-gray-800 hover:text-white' }} transition">
                    <span>🏫</span>
                    <span>School Directory</span>
                </a>

                <a href="{{ route('super-admin.plans.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('super-admin.plans.*') ? 'bg-blue-600 text-white font-bold' : 'hover:bg-gray-800 hover:text-white' }} transition">
                    <span>💳</span>
                    <span>Subscription Plans</span>
                </a>
            </nav>
        </div>

        <div class="p-4 border-t border-gray-800">
            <div class="mb-3 px-2">
                <p class="text-xs font-bold text-white truncate">{{ auth()->user()->name }}</p>
                <p class="text-xs text-gray-400 truncate">{{ auth()->user()->email }}</p>
            </div>
            <form action="{{ route('super-admin.logout') }}" method="POST">
                @csrf
                <button type="submit" class="w-full py-2 px-3 text-xs font-semibold text-red-400 bg-red-950/40 hover:bg-red-900/50 rounded-lg transition text-center">
                    Sign Out Super-Admin
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @if(session('status'))
            <div class="bg-green-600 text-white text-xs font-bold px-4 py-2.5 text-center flex items-center justify-center gap-2">
                ✓ {{ session('status') }}
            </div>
        @endif
        @if(session('error'))
            <div class="bg-red-600 text-white text-xs font-bold px-4 py-2.5 text-center flex items-center justify-center gap-2">
                ⚠️ {{ session('error') }}
            </div>
        @endif

        <main class="p-6 sm:p-10 flex-1">
            @yield('content')
        </main>
    </div>

</body>
</html>
