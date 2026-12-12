<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'EduSaaS — Multi-Tenant School Management Platform')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-50 text-gray-900 font-sans antialiased flex flex-col min-h-screen">
    <!-- Navbar -->
    <header class="bg-white border-b border-gray-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="{{ route('central.landing') }}" class="flex items-center gap-2">
                <div class="w-9 h-9 rounded-lg bg-blue-600 flex items-center justify-center text-white font-bold text-xl shadow">
                    🎓
                </div>
                <span class="text-xl font-bold tracking-tight text-gray-900">Edu<span class="text-blue-600">SaaS</span></span>
            </a>

            <nav class="hidden md:flex items-center gap-8 text-sm font-medium text-gray-600">
                <a href="{{ route('central.landing') }}#features" class="hover:text-blue-600 transition">Features</a>
                <a href="{{ route('public.workflows') }}" class="hover:text-blue-600 transition {{ request()->routeIs('public.workflows*') ? 'text-blue-600 font-semibold' : '' }}">How It Works</a>
                <a href="{{ route('central.landing') }}#pricing" class="hover:text-blue-600 transition">Pricing</a>
                <a href="{{ route('central.landing') }}#faq" class="hover:text-blue-600 transition">FAQ</a>
            </nav>

            <div class="flex items-center gap-3">
                <a href="{{ route('super-admin.login') }}" class="text-xs font-semibold px-3 py-1.5 rounded text-gray-600 hover:text-gray-900 transition">
                    Platform Super-Admin
                </a>
                <a href="{{ route('register') }}" class="inline-flex items-center justify-center px-4 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 shadow-sm transition">
                    Start 1-Month Free Trial
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-grow">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="bg-gray-900 text-gray-400 py-12 border-t border-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <span class="text-white font-bold text-lg">Edu<span class="text-blue-500">SaaS</span></span>
                <span class="text-xs text-gray-500">| Complete Cloud School Administration</span>
            </div>
            <p class="text-sm">© {{ date('Y') }} EduSaaS Technologies. Built for modern educational institutions.</p>
        </div>
    </footer>
</body>
</html>
