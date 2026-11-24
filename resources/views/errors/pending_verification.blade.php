<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification Required — {{ $tenant->school_name ?? 'School Portal' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen p-4">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-sm border border-gray-200 p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-amber-100 text-amber-600 flex items-center justify-center text-3xl mx-auto mb-6">
            ⏳
        </div>
        <h1 class="text-2xl font-bold text-gray-900">Email Verification Required</h1>
        <p class="mt-3 text-sm text-gray-600">
            Please verify your email address to activate your 1-month free trial for <strong>{{ $tenant->school_name }}</strong>.
        </p>

        @if (session('status'))
            <div class="mt-4 p-3 bg-green-50 border border-green-200 rounded-xl text-xs text-green-700 font-semibold">
                {{ session('status') }}
            </div>
        @endif

        <div class="mt-6 pt-6 border-t border-gray-100">
            <form action="{{ route('tenant.resend-verification') }}" method="POST">
                @csrf
                <input type="hidden" name="email" value="{{ $tenant->users()->first()?->email }}">
                <button type="submit"
                        class="w-full py-3 px-4 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition">
                    Resend Verification Email
                </button>
            </form>
        </div>
    </div>
</body>
</html>
