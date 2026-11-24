<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super-Admin Sign In — EduSaaS Platform</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 flex items-center justify-center min-h-screen p-4 text-gray-100">
    <div class="max-w-md w-full">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-xl p-8">
            <div class="text-center mb-6">
                <div class="w-14 h-14 rounded-2xl bg-blue-600 text-white flex items-center justify-center text-2xl font-bold mx-auto mb-3 shadow">
                    🛡️
                </div>
                <h1 class="text-xl font-bold text-white">Super-Admin Console</h1>
                <p class="text-xs text-gray-400 mt-1">Platform Governance & School Provisioning</p>
            </div>

            @if ($errors->any())
                <div class="mb-5 p-3.5 bg-red-900/40 border border-red-700 rounded-xl text-xs text-red-300 font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif

            <form action="{{ route('super-admin.login') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-gray-300">Admin Email</label>
                    <input type="email" name="email" id="email" value="{{ old('email', 'admin@schoolsaas.test') }}" required autofocus
                           placeholder="admin@schoolsaas.test"
                           class="mt-1 block w-full rounded-xl bg-gray-900 border border-gray-700 px-3.5 py-2.5 text-sm text-white focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none">
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-gray-300">Password</label>
                    <input type="password" name="password" id="password" required
                           value="Password123!"
                           placeholder="••••••••"
                           class="mt-1 block w-full rounded-xl bg-gray-900 border border-gray-700 px-3.5 py-2.5 text-sm text-white focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none">
                </div>

                <div class="flex items-center text-xs">
                    <label class="flex items-center gap-2 text-gray-400 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded bg-gray-900 border-gray-700 text-blue-600 focus:ring-blue-500">
                        <span>Remember session</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-3 px-4 text-sm font-bold text-white bg-blue-600 hover:bg-blue-500 rounded-xl shadow transition">
                    Authenticate Super-Admin &rarr;
                </button>
            </form>
        </div>

        <div class="text-center mt-6 text-xs text-gray-500">
            <a href="{{ route('central.landing') }}" class="underline hover:text-gray-300">&larr; Return to SaaS Public Website</a>
        </div>
    </div>
</body>
</html>
