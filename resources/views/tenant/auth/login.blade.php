<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — {{ $tenant->school_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --tenant-primary: {{ $tenant->primary_color ?? '#1E40AF' }};
        }
        .btn-primary { background-color: var(--tenant-primary); }
        .text-primary { color: var(--tenant-primary); }
    </style>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen p-4">
    <div class="max-w-md w-full">
        <!-- School Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
            <div class="text-center mb-6">
                @if($tenant->logo_path)
                    <img src="{{ $tenant->logo_path }}" alt="{{ $tenant->school_name }}" class="h-16 mx-auto mb-3 object-contain">
                @else
                    <div class="w-14 h-14 rounded-2xl btn-primary text-white flex items-center justify-center text-2xl font-bold mx-auto mb-3 shadow">
                        {{ substr($tenant->school_name, 0, 1) }}
                    </div>
                @endif
                <h1 class="text-xl font-bold text-gray-900">{{ $tenant->school_name }}</h1>
                <p class="text-xs text-gray-400 mt-1">{{ $tenant->domain }}</p>
            </div>

            @if(request()->query('verified') == 1)
                <div class="mb-5 p-3.5 bg-green-50 border border-green-200 rounded-xl text-xs text-green-700 font-semibold text-center">
                    ✓ Email verified! Your 30-day free trial is now active. Please sign in below.
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-5 p-3.5 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif

            <form action="{{ route('tenant.login') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-gray-700">Email Address</label>
                    <input type="email" name="email" id="email" value="{{ old('email') }}" required autofocus
                           placeholder="admin@school.com"
                           class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-gray-700">Password</label>
                    <input type="password" name="password" id="password" required
                           placeholder="••••••••"
                           class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                </div>

                <div class="flex items-center justify-between text-xs">
                    <label class="flex items-center gap-2 text-gray-600 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Remember me</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-3 px-4 text-sm font-bold text-white btn-primary rounded-xl hover:opacity-90 shadow-md transition">
                    Sign In to School Portal
                </button>
            </form>
        </div>

        <div class="text-center mt-6 text-xs text-gray-400">
            Powered by <a href="http://{{ config('app.central_domain') }}" class="underline hover:text-gray-600">EduSaaS Platform</a>
        </div>
    </div>
</body>
</html>
