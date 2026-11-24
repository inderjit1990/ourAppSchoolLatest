<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscription Expired — {{ $tenant->school_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen p-4">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-sm border border-amber-200 p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-amber-100 text-amber-600 flex items-center justify-center text-3xl mx-auto mb-6">
            ⚠️
        </div>
        <h1 class="text-2xl font-bold text-gray-900">Subscription Notice</h1>
        <p class="mt-3 text-sm text-gray-600">
            The subscription or free trial for <strong>{{ $tenant->school_name }}</strong> has expired.
        </p>
        <p class="mt-4 text-xs text-gray-500">
            To renew or upgrade your plan, please contact the platform administration or your account manager.
        </p>

        <div class="mt-6 pt-6 border-t border-gray-100 flex justify-center">
            <form action="{{ route('tenant.logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-xs font-semibold text-gray-500 hover:text-gray-900">
                    Log out of {{ $tenant->school_name }}
                </button>
            </form>
        </div>
    </div>
</body>
</html>
